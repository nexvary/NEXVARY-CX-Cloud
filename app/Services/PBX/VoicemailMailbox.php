<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SimpleXMLElement;

class VoicemailMailbox
{
    public const PROMPT_SETTINGS = [
        'sound_prefix=$${sounds_dir}/en/us/callie',
        'sound_prefix_enforced=true',
    ];

    public function __construct(private readonly FreeSwitchService $switch) {}

    public function messages(Tenant $tenant, Extension $box): array
    {
        return array_map(fn (array $entry) => Arr::except($entry, ['path']), $this->records($tenant, $box));
    }

    public function audioPath(Tenant $tenant, Extension $box, string $id): string
    {
        $entry = $this->findMessage($tenant, $box, $id);
        $root = rtrim((string) config('nexvary.freeswitch.voicemail_dir'), '/');
        $filename = basename($entry['path']);
        $path = $root.'/'.$tenant->sipDomain().'/'.$box->number.'/'.$filename;
        clearstatcache(true);
        abort_unless($root !== '' && str_starts_with($root, '/') && preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,191}\.wav\z/D', $filename)
            && $entry['path'] === $path && realpath($path) === $path && is_file($path) && is_readable($path), 404);
        // Canonical paths alone do not detect hard links to another mailbox.
        abort_unless((@lstat($path)['nlink'] ?? 0) === 1 && WaveAudio::hasSamples($path), 404);

        return $path;
    }

    public function delivery(Tenant $tenant, Extension $box, string $id): string|\SplTempFileObject
    {
        $path = $this->audioPath($tenant, $box, $id);
        $limit = $this->durationLimit();

        return $limit === null ? $path : VoicemailAudio::bounded($path, $limit);
    }

    private function durationLimit(): ?int
    {
        $raw = config('nexvary.freeswitch.voicemail_max_seconds');
        if ($raw === null) {
            return null;
        }
        $seconds = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3600]]);
        abort_if(is_bool($raw) || $seconds === false, 503, __('voicemail.unavailable'));

        return $seconds;
    }

    private function mutate(Tenant $tenant, Extension $box, string $id, ?string $revision, callable $change): void
    {
        abort_unless(Str::isUuid($id), 404);
        $key = 'pbx:voicemail:'.$tenant->id.':'.$box->id.':'.strtolower($id);
        $lock = Cache::lock($key, 60);
        abort_unless($lock->get(), 409, __('voicemail.unavailable'));
        try {
            $record = $this->findMessage($tenant, $box, $id);
            abort_if($revision !== null && !hash_equals($record['revision'], $revision), 409, __('voicemail.unavailable'));
            $change($record);
        } finally {
            $lock->release();
        }
    }

    private function position(Tenant $tenant, Extension $box, string $id, string $folder): void
    {
        DB::table('voicemail_folders')->updateOrInsert([
            'tenant_id' => $tenant->id, 'extension_id' => $box->id, 'message_id' => $id,
        ], ['folder' => $folder, 'version' => (string) Str::uuid(), 'updated_at' => now()]);
    }

    // Keep one native message. Only a verified native read may clear its MWI.
    public function move(Tenant $tenant, Extension $box, string $id, string $folder, string $revision): void
    {
        abort_unless(in_array($folder, ['inbox', 'saved', 'archive', 'trash'], true), 422);
        $this->mutate($tenant, $box, $id, $revision, function (array $record) use ($tenant, $box, $id, $folder) {
            abort_if($record['folder'] === 'trash' && $folder !== 'inbox', 409);
            if ($folder !== 'inbox' && !$record['read']) {
                $identity = $this->identity($tenant, $box, $tenant->sipDomain());
                $this->switch->api("vm_read {$identity} read {$id}");
                abort_unless($this->findMessage($tenant, $box, $id)['read'], 503, __('voicemail.unavailable'));
            }
            $this->position($tenant, $box, $id, $folder);
        });
    }

    public function setRead(Tenant $tenant, Extension $box, string $id, bool $read, ?string $revision = null): void
    {
        $this->mutate($tenant, $box, $id, $revision, function (array $record) use ($tenant, $box, $id, $read) {
            abort_if($record['folder'] !== 'inbox', 409, __('voicemail.unavailable'));
            if ($record['read'] === $read) {
                return;
            }
            $identity = $this->identity($tenant, $box, $tenant->sipDomain());
            $state = $read ? 'read' : 'unread';
            $this->switch->api("vm_read {$identity} {$state} {$id}");
            $updated = $this->findMessage($tenant, $box, $id);
            abort_unless($updated['read'] === $read, 503, __('voicemail.unavailable'));
            $this->position($tenant, $box, $id, 'inbox');
        });
    }

    private function findMessage(Tenant $tenant, Extension $box, string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        foreach ($this->records($tenant, $box) as $entry) {
            if ($entry['id'] === $id) {
                return $entry;
            }
        }
        abort(404);
    }

    private function records(Tenant $tenant, Extension $box): array
    {
        $domain = $tenant->sipDomain();
        $identity = $this->identity($tenant, $box, $domain);
        $raw = $this->switch->api('vm_list '.$identity.' xml');
        abort_unless(is_string($raw) && strlen($raw) <= 2 * 1024 * 1024
            && !str_contains($raw, "\0") && !preg_match('/<!DOCTYPE|<!ENTITY/i', $raw), 503, __('voicemail.unavailable'));
        $xml = simplexml_load_string(trim($raw), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        abort_unless($xml !== false && $xml->getName() === 'voicemail', 503, __('voicemail.unavailable'));
        $messages = [];
        foreach ($xml->message as $item) {
            $entry = $this->message($item, $box, $domain);
            if ($entry !== null) {
                // A second path or read state for the same message is ambiguous.
                $key = strtolower($entry['id']);
                abort_if(isset($messages[$key]), 503, __('voicemail.unavailable'));
                $messages[$key] = $entry;
            }
        }
        // Rotate even when a message returns to an earlier state within the same second.
        $folders = DB::table('voicemail_folders')->where('tenant_id', $tenant->id)
            ->where('extension_id', $box->id)->whereIn('message_id', array_keys($messages))
            ->get()->keyBy('message_id');
        foreach ($messages as $key => $entry) {
            $position = $folders->get($key);
            $messages[$key]['folder'] = $position?->folder ?? 'inbox';
            if ($position) {
                $messages[$key]['revision'] = hash('sha256', $entry['revision'].'|'.$position->version);
            }
        }
        uasort($messages, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at'] ?: strcmp($a['id'], $b['id']));

        return array_values($messages);
    }

    public function delete(Tenant $tenant, Extension $box, string $messageId, ?User $actor, ?string $revision = null): void
    {
        $this->mutate($tenant, $box, $messageId, $revision, function (array $message) use ($tenant, $box, $messageId, $actor, $revision) {
            if ($actor !== null && $message['folder'] !== 'inbox') {
                abort_unless($message['folder'] === 'trash' && $revision !== null, 409);
            }
            if ($actor === null && !$message['read']) {
                return;
            }
            $audit = Str::uuid()->toString();
            DB::table('audit_logs')->insert([
                'tenant_id' => $tenant->id,
                'id' => $audit, 'user_id' => $actor?->id, 'action' => 'voicemail.message.delete_requested',
                'new_values' => json_encode(['tenant_id' => $tenant->id, 'mailbox_id' => $box->id, 'message_id' => $messageId], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $identity = $this->identity($tenant, $box, $tenant->sipDomain());
            $this->switch->api("vm_delete {$identity} {$messageId}");
            abort_if(in_array($messageId, array_column($this->messages($tenant, $box), 'id'), true), 503, __('voicemail.unavailable'));
            DB::table('voicemail_folders')->where('tenant_id', $tenant->id)->where('extension_id', $box->id)
                ->where('message_id', $messageId)->delete();
            DB::table('audit_logs')->where('id', $audit)->update(['action' => 'voicemail.message.deleted', 'updated_at' => now()]);
        });
    }

    public function expire(Tenant $tenant, Extension $box): void
    {
        if (!$box->vm_retention_days && !$box->vm_max_messages) {
            return;
        }
        $cutoff = now()->subDays((int) $box->vm_retention_days);
        $removed = 0;
        foreach ($this->messages($tenant, $box) as $index => $message) {
            if (!$message['read'] || !(($box->vm_max_messages && $index >= $box->vm_max_messages)
                || ($box->vm_retention_days && $cutoff->gt($message['created_at'])))) {
                continue;
            }
            if ($removed >= 20) {
                break;
            }
            $this->delete($tenant, $box, $message['id'], null, $message['revision']);
            $removed++;
        }
    }

    public function fallback(Tenant $tenant, Extension $box): string
    {
        $domain = $tenant->sipDomain();
        $address = $this->identity($tenant, $box, $domain);
        abort_if(!$box->enabled || $box->forward_enabled || $box->follow_me_destinations || $box->dnd_enabled, 409);
        $pattern = htmlspecialchars(preg_quote($domain, '~'), ENT_XML1);
        $timeout = max(5, min(120, (int) ($box->call_timeout ?? 30)));
        $guard = isset($tenant->settings['voicemail_capacity'])
            ? '<action application="lua" data="$${conf_dir}/dialplan/'.$domain.'/mailbox-capacity-'.$box->id.'.lua"/>'
            : '<action application="voicemail" data="default '.$domain.' '.$box->number.'"/>';
        $welcome = '';
        if ($box->vm_prompt_id) {
            $clip = \App\Models\PbxAnnouncement::forTenant($tenant->id)->where('enabled', true)->findOrFail($box->vm_prompt_id);
            $welcome = '<action application="playback" data="'.app(AnnouncementMedia::class)->playback($clip).'"/>'
                .'<action application="set" data="vm_skip_greeting=true"/>';
        }
        $xml = <<<XML
<include>
  <extension name="nexvary-mailbox-{$box->id}">
    <condition field="\${domain_name}" expression="^{$pattern}$" break="on-false"/>
    <condition field="destination_number" expression="^{$box->number}$" break="on-false"/>
    <condition field="\${user_data({$address} var do_not_disturb)}" expression="^false$" break="on-false"/>
    <condition field="\${user_data({$address} var call_forward_all_enabled)}" expression="^false$" break="on-false"/>
    <condition field="\${user_data({$address} var nexvary_extension_id)}" expression="^{$box->id}$">
      <action application="set" data="hangup_after_bridge=true"/>
      <action application="set" data="continue_on_fail=USER_BUSY,NO_ANSWER,NO_USER_RESPONSE,USER_NOT_REGISTERED,SUBSCRIBER_ABSENT"/>
      <action application="set" data="call_timeout={$timeout}"/>
      <action application="bridge" data="user/{$address}"/>
      <action application="answer"/>
      <action application="set" data="sound_prefix=\$\${sounds_dir}/en/us/callie"/>
      {$welcome}
      {$guard}
      <action application="hangup" data="NORMAL_CLEARING"/>
    </condition>
  </extension>
</include>
XML;

        return $box->vm_schedule ? app(MailboxSchedule::class)->render($xml, $tenant, $box) : $xml;
    }

    private function identity(Tenant $tenant, Extension $box, string $domain): string
    {
        PbxMode::requireLocalManagement();
        abort_unless($tenant->isActive() && $box->tenant_id === $tenant->id && $box->voicemail_enabled && $box->deleted_at === null
            && FusionPbxConfigService::validExtensionIdentity($box->number, $domain), 404);

        return $box->number.'@'.$domain;
    }

    private function message(SimpleXMLElement $item, Extension $box, string $domain): ?array
    {
        foreach (['username', 'domain', 'folder', 'uuid', 'path', 'created_epoch', 'read_epoch', 'message-len'] as $field) {
            abort_unless(count($item->{$field}) === 1, 503, __('voicemail.unavailable'));
        }
        foreach (['cid-name', 'cid-number'] as $field) {
            abort_if(count($item->{$field}) > 1, 503, __('voicemail.unavailable'));
        }
        // The switch reply carries the mailbox identity. Check it before using any message fields.
        abort_unless((string) $item->username === $box->number && (string) $item->domain === $domain,
            503, __('voicemail.unavailable'));
        if ((string) $item->folder !== 'inbox') {
            return null;
        }
        $id = (string) $item->uuid;
        $created = filter_var((string) $item->created_epoch, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $read = filter_var((string) $item->read_epoch, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $duration = filter_var((string) $item->{'message-len'}, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        abort_unless(Str::isUuid($id) && $created !== false && $read !== false && $duration !== false, 503, __('voicemail.unavailable'));

        return [
            'id' => $id,
            'revision' => hash_hmac('sha256', json_encode([
                $box->tenant_id, $box->id, $id, $created, $read, $duration, (string) $item->path,
            ], JSON_THROW_ON_ERROR), app('encrypter')->getKey()),
            'path' => (string) $item->path,
            'created_at' => CarbonImmutable::createFromTimestampUTC($created)->toIso8601String(),
            'read' => $read > 0,
            'duration_seconds' => min($duration, $this->durationLimit() ?? $duration),
            'caller_name' => Str::limit((string) $item->{'cid-name'}, 128, ''),
            'caller_number' => Str::limit((string) $item->{'cid-number'}, 64, ''),
        ];
    }
}

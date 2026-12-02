<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SimpleXMLElement;

class VoicemailMailbox
{
    public function __construct(private readonly FreeSwitchService $switch) {}

    public function messages(Tenant $tenant, Extension $box): array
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
                $messages[$entry['id']] = $entry;
            }
        }
        uasort($messages, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at'] ?: strcmp($a['id'], $b['id']));

        return array_values($messages);
    }

    public function delete(Tenant $tenant, Extension $box, string $messageId, User $actor): void
    {
        abort_unless(Str::isUuid($messageId), 404);
        $messages = $this->messages($tenant, $box);
        abort_unless(in_array($messageId, array_column($messages, 'id'), true), 404);
        $audit = Str::uuid()->toString();
        DB::table('audit_logs')->insert([
            'id' => $audit, 'user_id' => $actor->id, 'action' => 'voicemail.message.delete_requested',
            'new_values' => json_encode(['tenant_id' => $tenant->id, 'mailbox_id' => $box->id, 'message_id' => $messageId], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $identity = $this->identity($tenant, $box, $tenant->sipDomain());
        $this->switch->api("vm_delete {$identity} {$messageId}");
        abort_if(in_array($messageId, array_column($this->messages($tenant, $box), 'id'), true), 503, __('voicemail.unavailable'));
        DB::table('audit_logs')->where('id', $audit)->update(['action' => 'voicemail.message.deleted', 'updated_at' => now()]);
    }

    private function identity(Tenant $tenant, Extension $box, string $domain): string
    {
        PbxMode::requireLocalManagement();
        abort_unless($tenant->isActive() && $box->tenant_id === $tenant->id && $box->voicemail_enabled
            && FusionPbxConfigService::validExtensionIdentity($box->number, $domain), 404);

        return $box->number.'@'.$domain;
    }

    private function message(SimpleXMLElement $item, Extension $box, string $domain): ?array
    {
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
            'created_at' => CarbonImmutable::createFromTimestampUTC($created)->toIso8601String(),
            'read' => $read > 0,
            'duration_seconds' => $duration,
            'caller_name' => Str::limit((string) $item->{'cid-name'}, 128, ''),
            'caller_number' => Str::limit((string) $item->{'cid-number'}, 64, ''),
        ];
    }
}

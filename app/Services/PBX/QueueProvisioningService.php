<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;

/**
 * Publishes tenant dialplan entries for FIFO and managed agent queues.
 */
class QueueProvisioningService
{
    public const MOH_PATTERN = '~\A(?:local_stream://[A-Za-z0-9][A-Za-z0-9_-]{0,63}|(?:[A-Za-z0-9][A-Za-z0-9_-]*/)*[A-Za-z0-9][A-Za-z0-9_.-]*\.wav)\z~D';

    public function __construct(
        private FusionPbxConfigService $config,
        private FreeSwitchService $fs,
        private ManagedQueueProvisioningService $managed,
    ) {}

    public static function prompt(CallQueue $queue, ?string $id): ?string
    {
        if (!$id) {
            return null;
        }
        $media = \App\Models\PbxAnnouncement::forTenant($queue->tenant_id)->where('enabled', true)->findOrFail($id);

        return app(AnnouncementMedia::class)->playback($media);
    }

    /** Optional native-language digits from the same tenant's prompt library. */
    private function positionDigits(CallQueue $queue): string
    {
        $library = \App\Models\PbxAnnouncement::forTenant($queue->tenant_id)->where('enabled', true);
        $prefix = (clone $library)->findOrFail($queue->position_sound)->name;
        $names = array_map(fn ($digit) => $prefix.' '.$digit, range(0, 9));
        $clips = $library->whereIn('name', $names)->get()->groupBy('name');
        if ($clips->isEmpty()) {
            return '';
        }
        $paths = [];
        foreach ($names as $name) {
            if ($clips->get($name)?->count() !== 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'position_sound' => __('validation.size.array', ['attribute' => $prefix, 'size' => 10]),
                ]);
            }
            $paths[] = app(AnnouncementMedia::class)->playback($clips[$name]->first());
        }

        return ' '.implode(' ', $paths);
    }

    public function provision(CallQueue $queue, bool $wasManaged = false): void
    {
        PbxMode::requireLocalManagement();
        $domain = Tenant::findOrFail($queue->tenant_id)->sipDomain();
        $dialplan = $queue->enabled ? $this->renderDialplanXml($queue, $domain) : null;
        if ($queue->usesManagedAgents() || $wasManaged) {
            $this->managed->reconcile($queue, $domain, $dialplan, $queue->usesManagedAgents() && $queue->enabled);
            return;
        }
        $this->config->reconcileQueueDialplan($domain, $queue->id, $dialplan, $this->fs->reloadDialplan(...));
    }

    public function deprovision(CallQueue $queue): void
    {
        PbxMode::requireLocalManagement();

        $domain = Tenant::findOrFail($queue->tenant_id)->sipDomain();
        if ($queue->usesManagedAgents()) {
            $this->managed->reconcile($queue, $domain, null, false);
            return;
        }
        $this->config->reconcileQueueDialplan($domain, $queue->id, null, $this->fs->reloadDialplan(...));
    }

    private function renderDialplanXml(CallQueue $queue, string $domain): string
    {
        $id = htmlspecialchars($queue->id, ENT_XML1 | ENT_QUOTES);
        $domainMatch = htmlspecialchars(preg_quote($domain, '~'), ENT_XML1 | ENT_QUOTES);
        $destinations = [preg_quote($queue->id, '~')];
        if (preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, (string) $queue->extension)) {
            $destinations[] = preg_quote($queue->extension, '~');
        }
        $destinationMatch = htmlspecialchars(implode('|', $destinations), ENT_XML1 | ENT_QUOTES);
        $timeout = max(1, (int) ($queue->timeout ?? 60));
        $moh = preg_match(self::MOH_PATTERN, (string) $queue->moh_sound) ? $queue->moh_sound : 'local_stream://default';
        $managed = $queue->usesManagedAgents();

        $overflowNumber = $queue->overflow_extension === null ? null
            : Extension::forTenant($queue->tenant_id)->where('number', $queue->overflow_extension)
                ->where('enabled', true)->when($queue->overflow_type === 'voicemail', fn ($q) => $q->where('voicemail_enabled', true))->value('number');
        $orbit = '_continue_';
        $overflow = '';
        $action = null;
        if (in_array($queue->overflow_type, ['queue', 'ivr'], true)) {
            $target = $queue->overflow_type === 'queue' ? CallQueue::class : \App\Models\IvrMenu::class;
            $destination = $target::forTenant($queue->tenant_id)->where('enabled', true)->whereKeyNot($queue->id)
                ->find($queue->overflow_id)?->id;
            if ($destination && \Illuminate\Support\Str::isUuid($destination)) {
                $action = '<action application="transfer" data="'.$destination.' XML '.$domain.'"/>';
            }
        } elseif (preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, (string) $overflowNumber)) {
            $action = $queue->overflow_type === 'voicemail'
                ? '<action application="answer"/><action application="voicemail" data="default '.$domain.' '.$overflowNumber.'"/>'
                : '<action application="bridge" data="user/'.$overflowNumber.'@'.$domain.'"/>';
        }
        if ($action !== null) {
            $orbit = "nexvary-q-overflow-{$id}";
            $timeoutGuard = $managed
                ? '    <condition field="${cc_cancel_reason}" expression="^(?:TIMEOUT|NO_AGENT_TIMEOUT|FULL|ADMISSION_FAILED)$" break="on-false"/>'."\n" : '';
            $overflow = <<<XML
  <extension name="{$orbit}">
    <condition field="\${domain_name}" expression="^{$domainMatch}$" break="on-false"/>
    <condition field="destination_number" expression="^{$orbit}$" break="on-false"/>
    <condition field="\${nexvary_overflow_used}" expression="^$" break="on-false"/>
{$timeoutGuard}    <condition field="\${nexvary_fifo_overflow}" expression="^{$id}$">
      <action application="unset" data="nexvary_fifo_overflow"/>
      <action application="set" data="hangup_after_bridge=true"/>
      <action application="set" data="nexvary_overflow_used=true"/>
      <action application="unset" data="nexvary_slot"/>
      {$action}
      <action application="hangup" data="NORMAL_CLEARING"/>
    </condition>
  </extension>
XML;
        }

        if ($managed) {
            $entry = '';
            if ($welcome = self::prompt($queue, $queue->welcome_sound)) {
                $entry .= '<action application="answer"/><action application="playback" data="'.$welcome.'"/>';
            }
            $position = self::prompt($queue, $queue->position_sound);
            $limit = max(0, (int) $queue->max_waiters);
            $estimate = $queue->estimate_seconds > 0 ? self::prompt($queue, $queue->estimate_prompt) : null;
            $entry .= '<action application="unset" data="nexvary_estimate_prompt"/>';
            if ($estimate) {
                $entry .= '<action application="set" data="nexvary_estimate_seconds='.(int) $queue->estimate_seconds.'"/>'
                    .'<action application="set" data="nexvary_estimate_prompt='.$estimate.'"/>';
            }
            if ($position || $limit || $estimate) {
                $digits = $position ? $this->positionDigits($queue) : '';
                $position ??= '-';
                $entry .= '<action application="lua" data="$${conf_dir}/autoload_configs/nexvary-callcenter/'
                    .$id.'.lua nexvary-q-'.$id.'@'.$domain.' '.$limit.' '.$position.' '.$orbit.' '.$domain.$digits.'"/>';
            }
            $cleanup = '';
            if (\Illuminate\Support\Str::isUuid($queue->record_notice ?? '')) {
                $entry .= '<action application="set" data="nexvary_queue_policy='.$queue->record_notice.'"/>'
                    .'<action application="execute_extension" data="nexvary-recording-queue XML '.$domain.'"/>';
                foreach (['nexvary_queue_policy', 'nexvary_recording_caller', 'nexvary_recording_origin',
                    'bridge_pre_execute_bleg_app', 'bridge_pre_execute_bleg_data', 'cc_export_vars'] as $variable) {
                    $cleanup .= '<action application="unset" data="'.$variable.'"/>';
                }
            }
            if ($welcome && $queue->acceptsCallbackKey(Tenant::findOrFail($queue->tenant_id))) {
                $entry .= '<action application="set" data="cc_exit_keys=9"/>'
                    .'<action application="set" data="nexvary_callback_prompt='.$queue->welcome_sound.'"/>';
                $cleanup .= '<action application="unset" data="cc_exit_keys"/>';
            }
            $transfer = $overflow === '' ? '' : "\n      <action application=\"transfer\" data=\"{$orbit} XML {$domain}\"/>";
            $dispatch = <<<XML
      <action application="unset" data="cc_cancel_reason"/>
      <action application="unset" data="cc_exit_key"/>
      <action application="unset" data="nexvary_callback_prompt"/>
      {$entry}<action application="callcenter" data="nexvary-q-{$id}@{$domain}"/>
      <action application="unset" data="nexvary_slot"/>{$cleanup}{$transfer}
XML;
        } else {
            $dispatch = <<<XML
      <action application="set" data="fifo_orbit_context={$domain}"/>
      <action application="set" data="fifo_orbit_dialplan=XML"/>
      <action application="set" data="fifo_orbit_exten={$orbit}:{$timeout}"/>
      <action application="fifo" data="nexvary-q-{$id}@{$domain} in undef {$moh}"/>
XML;
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<include>
  <extension name="nexvary-q-{$id}">
    <condition field="\${domain_name}" expression="^{$domainMatch}$" break="on-false"/>
    <condition field="destination_number" expression="^(?:{$destinationMatch})$">
      <action application="set" data="nexvary_fifo_overflow={$id}"/>
{$dispatch}
      <action application="hangup" data="NORMAL_CLEARING"/>
    </condition>
  </extension>
{$overflow}
</include>
XML;
    }
}

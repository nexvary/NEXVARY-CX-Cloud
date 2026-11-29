<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Tenant;

/**
 * Publishes tenant dialplan entries for FreeSWITCH's dynamic FIFO queues.
 */
class QueueProvisioningService
{
    public const MOH_PATTERN = '~\A(?:local_stream://[A-Za-z0-9][A-Za-z0-9_-]{0,63}|(?:[A-Za-z0-9][A-Za-z0-9_-]*/)*[A-Za-z0-9][A-Za-z0-9_.-]*\.wav)\z~D';

    public function __construct(
        private FusionPbxConfigService $config,
        private FreeSwitchService $fs,
    ) {}

    public function provision(CallQueue $queue): void
    {
        PbxMode::requireLocalManagement();

        if (!$queue->enabled) {
            $this->deprovision($queue);

            return;
        }

        $domain = Tenant::findOrFail($queue->tenant_id)->sipDomain();
        $this->config->reconcileQueueDialplan($domain, $queue->id, $this->renderDialplanXml($queue, $domain), $this->fs->reloadDialplan(...));
    }

    public function deprovision(CallQueue $queue): void
    {
        PbxMode::requireLocalManagement();

        $domain = Tenant::findOrFail($queue->tenant_id)->sipDomain();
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

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<include>
  <extension name="nexvary-q-{$id}">
    <condition field="\${domain_name}" expression="^{$domainMatch}$" break="on-false"/>
    <condition field="destination_number" expression="^(?:{$destinationMatch})$">
      <action application="set" data="fifo_orbit_exten=_continue_:{$timeout}"/>
      <action application="fifo" data="nexvary-q-{$id}@{$domain} in undef {$moh}"/>
      <action application="hangup" data="NORMAL_CLEARING"/>
    </condition>
  </extension>
</include>
XML;
    }
}

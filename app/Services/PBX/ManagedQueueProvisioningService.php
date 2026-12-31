<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Scopes\TenantScope;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Str;

class ManagedQueueProvisioningService
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $fs,
    ) {}

    public function reconcile(CallQueue $queue, string $domain, ?string $dialplan, bool $enabled): void
    {
        PbxMode::requireLocalManagement();
        $name = "nexvary-q-{$queue->id}@{$domain}";
        // Refuse destructive reconciliation before writing XML when an agent
        // already has an offer or bridge. An unavailable snapshot fails closed.
        if (!$enabled && !$this->idle($name)) {
            throw new \RuntimeException('Cannot unload a busy or unverified queue.');
        }
        $definitions = [];
        if ($enabled) {
            $this->config->assertTenantManifestsManaged($domain);
            $definitions = $this->renderDefinitions($queue, $domain, $name);
        }

        $this->config->reconcileManagedQueue($domain, $queue->id, $dialplan, $definitions,
            fn (array $files) => $this->syncSwitch($name, $queue->id, $files));
    }

    private function renderDefinitions(CallQueue $queue, string $domain, string $name): array
    {
        [$queues, $queueList] = $this->fragment();
        [$agents, $agentList] = $this->fragment();
        [$tiers, $tierList] = $this->fragment();

        $nativeQueue = $queueList->appendChild($queues->createElement('queue'));
        $nativeQueue->setAttribute('name', $name);
        $moh = preg_match(QueueProvisioningService::MOH_PATTERN, (string) $queue->moh_sound)
            ? $queue->moh_sound : 'local_stream://default';
        foreach ([
            ...($queue->strategy === 'managed-priority' ? [
                'tier-rules-apply' => 'true', 'tier-rule-wait-second' => '5',
                'tier-rule-wait-multiply-level' => 'true', 'tier-rule-no-agent-no-wait' => 'true',
            ] : []),
            ...($queue->no_agent_seconds > 0 ? [
                'max-wait-time-with-no-agent' => (string) $queue->no_agent_seconds,
                'max-wait-time-with-no-agent-time-reached' => '1',
            ] : []),
            ...($queue->announcement_sound
                ? ['announce-sound' => QueueProvisioningService::prompt($queue, $queue->announcement_sound), 'announce-frequency' => '30'] : []),
            'strategy' => CallQueue::MANAGED[$queue->strategy],
            'moh-sound' => $moh,
            'time-base-score' => 'queue',
            'max-wait-time' => (string) max(1, (int) $queue->timeout),
        ] as $key => $value) {
            $param = $nativeQueue->appendChild($queues->createElement('param'));
            $param->setAttribute('name', $key);
            $param->setAttribute('value', $value);
        }

        $members = $queue->agents()->withoutGlobalScope(TenantScope::class)->where('call_agents.tenant_id', $queue->tenant_id)
            ->wherePivot('tenant_id', $queue->tenant_id)->orderBy('call_agents.id')->get();
        $extensions = Extension::forTenant($queue->tenant_id)->whereIn('id', $members->pluck('extension_id')->filter())
            ->where('enabled', true)->get()->keyBy('id');
        foreach ($members as $member) {
            $extension = $extensions->get($member->extension_id);
            if (!$extension || !FusionPbxConfigService::validExtensionIdentity($extension->number, $domain)
                || !Str::isUuid($member->id)) {
                continue;
            }
            $available = $member->enabled && $member->status === 'available' && $member->pivot->status === 'available'
                && $member->skill_level >= ($queue->minimum_agent_skill ?? 1);
            if ($available) {
                $this->config->ensureManagedExtensionIdentity($extension, $domain);
            }
            $agent = "nx-q-{$queue->id}-{$member->id}";
            $address = "{$extension->number}@{$domain}";
            $contact = '[leg_timeout=10]${cond(${user_data('.$address.' var nexvary_extension_id)} == '.$extension->id
                .' ? user/'.$address.' : error/USER_NOT_REGISTERED)}';
            $this->append($agents, $agentList, 'agent', [
                'name' => $agent,
                'type' => 'callback',
                'contact' => $contact,
                // FreeSWITCH counts On Break as present. Keep pause reasons on the membership.
                'status' => $available ? 'Available' : 'Logged Out',
                'max-no-answer' => '0',
                'wrap-up-time' => (string) max(0, min(3600, (int) ($queue->wrap_up_seconds ?? 5))),
                'busy-delay-time' => '5',
                'no-answer-delay-time' => '5',
            ]);
            $this->append($tiers, $tierList, 'tier', [
                'agent' => $agent, 'queue' => $name,
                'level' => $queue->strategy === 'managed-priority'
                    ? (string) max(1, min(10, (int) $member->pivot->priority)) : '1',
                'position' => (string) max(1, (int) $member->pivot->priority),
            ]);
        }

        return ['queues' => $queues->saveXML($queueList), 'agents' => $agents->saveXML($agentList), 'tiers' => $tiers->saveXML($tierList)];
    }

    private function fragment(): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        return [$document, $document->appendChild($document->createElement('include'))];
    }

    private function append(DOMDocument $document, DOMElement $root, string $tag, array $attributes): void
    {
        $element = $root->appendChild($document->createElement($tag));
        foreach ($attributes as $name => $value) {
            $element->setAttribute($name, $value);
        }
    }

    private function idle(string $name): bool
    {
        $members = $this->fs->api("callcenter_config queue list members {$name}");
        if (!is_string($members) || strlen($members) > 2097152) {
            return false;
        }
        $rows = preg_split('/\r?\n/', trim($members), -1, PREG_SPLIT_NO_EMPTY);

        return array_pop($rows) === '+OK' && (!$rows || (count($rows) === 1
            && !array_diff(['uuid', 'state'], explode('|', $rows[0]))));
    }

    private function syncSwitch(string $queue, string $queueId, array $files): bool
    {
        if (!in_array(trim((string) $this->fs->api('reloadxml')), ['+OK', '+OK [Success]'], true)) {
            return false;
        }
        $previous = $this->tierAssignments($queue, $queueId);
        if ($previous === null) {
            return false;
        }
        $expected = [];
        $expectedTiers = [];
        $enabled = is_file($files['queues']);
        if ($enabled) {
            $document = new DOMDocument();
            if (!$document->load($files['agents'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
                return false;
            }
            foreach ($document->getElementsByTagName('agent') as $agent) {
                $id = $agent->getAttribute('name');
                if (!$this->ownsAgent($id, $queueId)) {
                    return false;
                }
                $expected[$id] = $agent->getAttribute('status');
            }

            $tiers = new DOMDocument();
            if (!$tiers->load($files['tiers'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $tiers->doctype !== null) {
                return false;
            }
            foreach ($tiers->getElementsByTagName('tier') as $tier) {
                $agent = $tier->getAttribute('agent');
                if (!isset($expected[$agent]) || isset($expectedTiers[$agent]) || $tier->getAttribute('queue') !== $queue) {
                    return false;
                }
                $expectedTiers[$agent] = [(int) $tier->getAttribute('level'), (int) $tier->getAttribute('position')];
            }
            if (count($expectedTiers) !== count($expected)) {
                return false;
            }
        }

        // Recheck under the configuration lock. An offer may have started since preflight.
        $removed = array_diff_key($previous, $expectedTiers);
        if ((!$enabled || $removed) && !$this->idle($queue)) {
            return false;
        }
        foreach (array_keys($removed) as $agent) {
            if (!$this->command("tier del {$queue} {$agent}") || !$this->command("agent set status {$agent} 'Logged Out'")) {
                return false;
            }
        }
        if (!$this->command($enabled ? "queue reload {$queue}" : "queue unload {$queue}")) {
            return false;
        }
        $actual = $this->tierAssignments($queue, $queueId);
        if ($actual === null || $actual != $expectedTiers) {
            return false;
        }
        foreach ($expected as $agent => $status) {
            if (trim((string) $this->fs->api("callcenter_config agent get status {$agent}")) !== $status) {
                return false;
            }
        }

        return true;
    }

    private function tierAssignments(string $queue, string $queueId): ?array
    {
        $result = $this->fs->api("callcenter_config queue list tiers {$queue}");
        if (!is_string($result) || !str_ends_with(trim($result), '+OK')) {
            return null;
        }
        $assignments = [];
        foreach (explode("\n", $result) as $line) {
            [$name, $agent, , $level, $position] = array_pad(explode('|', rtrim($line), 5), 5, '');
            if ($name !== $queue) {
                continue;
            }
            if (!$this->ownsAgent($agent, $queueId) || isset($assignments[$agent])
                || !ctype_digit($level) || !ctype_digit($position)) {
                return null;
            }
            $assignments[$agent] = [(int) $level, (int) $position];
        }

        return $assignments;
    }

    private function ownsAgent(string $agent, string $queueId): bool
    {
        $prefix = "nx-q-{$queueId}-";

        return str_starts_with($agent, $prefix) && Str::isUuid(substr($agent, strlen($prefix)));
    }

    private function command(string $arguments): bool
    {
        return trim((string) $this->fs->api('callcenter_config '.$arguments)) === '+OK';
    }
}

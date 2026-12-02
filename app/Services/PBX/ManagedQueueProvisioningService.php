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
            'strategy' => 'longest-idle-agent',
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
                'status' => $available ? 'Available' : 'Logged Out',
                'max-no-answer' => '0',
                'wrap-up-time' => '5',
                'busy-delay-time' => '5',
                'no-answer-delay-time' => '5',
            ]);
            $this->append($tiers, $tierList, 'tier', [
                'agent' => $agent, 'queue' => $name, 'level' => '1',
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

    private function syncSwitch(string $queue, string $queueId, array $files): bool
    {
        if (!in_array(trim((string) $this->fs->api('reloadxml')), ['+OK', '+OK [Success]'], true)) {
            return false;
        }
        $previous = $this->tierAgents($queue, $queueId);
        if ($previous === null) {
            return false;
        }
        $expected = [];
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
        }

        foreach (array_diff($previous, array_keys($expected)) as $agent) {
            if (!$this->command("tier del {$queue} {$agent}") || !$this->command("agent set status {$agent} Logged Out")) {
                return false;
            }
        }
        if (!$this->command($enabled ? "queue reload {$queue}" : "queue unload {$queue}")) {
            return false;
        }
        $actual = $this->tierAgents($queue, $queueId);
        if ($actual === null || array_diff($actual, array_keys($expected)) || array_diff(array_keys($expected), $actual)) {
            return false;
        }
        foreach ($expected as $agent => $status) {
            if (trim((string) $this->fs->api("callcenter_config agent get status {$agent}")) !== $status) {
                return false;
            }
        }

        return true;
    }

    private function tierAgents(string $queue, string $queueId): ?array
    {
        $result = $this->fs->api("callcenter_config queue list tiers {$queue}");
        if (!is_string($result) || !str_ends_with(trim($result), '+OK')) {
            return null;
        }
        $agents = [];
        foreach (explode("\n", $result) as $line) {
            [$name, $agent] = array_pad(explode('|', $line, 3), 2, '');
            if ($name === $queue) {
                if (!$this->ownsAgent($agent, $queueId)) {
                    return null;
                }
                $agents[] = $agent;
            }
        }

        return $agents;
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

<?php

namespace App\Services\PBX\Flow;

use App\Models\BusinessHours;
use App\Models\Extension;
use App\Models\PbxAnnouncement;
use App\Models\PbxFaxInbox;
use App\Services\PBX\AnnouncementMedia;
use App\Services\PBX\BusinessHoursDialplan;
use App\Services\PBX\FaxInbox;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\VoicemailMailbox;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FlowCompiler
{
    public function __construct(
        private readonly FlowGraph $graph,
        private readonly BusinessHoursDialplan $hours,
        private readonly AnnouncementMedia $media,
        private readonly FaxInbox $fax,
    ) {}

    public static function entry(string $id): string
    {
        return 'nexvary-flow-'.$id;
    }

    public function compile(string $tenant, string $domain, string $id, int $version, string $operation, array $input): array
    {
        abort_unless(Str::isUuid($id) && Str::isUuid($operation) && $version > 0 && FusionPbxConfigService::validExtensionIdentity('0', $domain), 422);
        $graph = $this->graph->validate($tenant, $input);
        $entryName = self::entry($id);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        $timezones = [];
        foreach ($graph['nodes'] as $node) {
            $name = $entryName.'-'.$node['id'];
            if ($node['type'] === 'trigger') {
                $entry = $this->extension($include, $entryName, $entryName);
                $this->action($entry, 'set', 'nexvary_flow_id='.$id);
                $this->action($entry, 'set', 'nexvary_flow_revision='.$version);
                $this->action($entry, 'set', 'nexvary_flow_operation='.$operation);
                $this->transfer($entry, $entryName.'-'.$node['next'], $domain);
            } elseif ($node['type'] === 'schedule') {
                $schedule = BusinessHours::forTenant($tenant)->where('enabled', true)->find($node['resource']);
                if (!$schedule || !preg_match('/\A[A-Za-z0-9_+\/-]{1,64}\z/D', (string) $schedule->timezone)) {
                    $this->unavailable();
                }
                $timezones[$schedule->timezone] = true;
                $this->schedule($include, $name, $domain, $id, $entryName, $node, $schedule);
            } elseif ($node['type'] === 'announcement') {
                $condition = $this->extension($include, $name, $name, $id);
                $announcement = PbxAnnouncement::forTenant($tenant)->where('enabled', true)->find($node['resource']);
                if ($announcement === null) {
                    $this->unavailable();
                }
                $this->action($condition, 'answer', '');
                $this->action($condition, 'playback', $this->media->playback($announcement));
                $this->transfer($condition, $entryName.'-'.$node['next'], $domain);
            } else {
                $condition = $this->extension($include, $name, $name, $id);
                $this->action($condition, 'unset', 'nexvary_flow_id');
                $this->terminal($condition, $node, $tenant, $domain);
            }
        }
        $xml = $document->saveXML();
        if ($xml === false) {
            $this->unavailable();
        }

        return ['xml' => $xml, 'timezones' => array_keys($timezones)];
    }

    private function schedule(DOMElement $include, string $name, string $domain, string $id, string $entry, array $node, BusinessHours $schedule): void
    {
        $initial = $this->extension($include, $name.'.timezone', $name, $id, true);
        $this->action($initial, 'set', 'nexvary_flow_original_timezone=${timezone}', true);
        $this->action($initial, 'set', 'nexvary_flow_original_offset=${tod_tz_offset}', true);
        $this->action($initial, 'set', 'timezone='.$schedule->timezone, true);
        $this->action($initial, 'set', 'tod_tz_offset=', true);
        foreach ($this->hours->windows($schedule) as $branch => [$open, $window]) {
            $route = $this->extension($include, $name.'.'.$branch, $name, $id);
            $condition = $window === [] ? $route : $this->node($route->parentNode, 'condition', $window);
            $this->action($condition, 'set', 'timezone=${nexvary_flow_original_timezone}');
            $this->action($condition, 'set', 'tod_tz_offset=${nexvary_flow_original_offset}');
            $this->transfer($condition, $entry.'-'.$node[$open ? 'next' : 'otherwise'], $domain);
        }
    }

    private function terminal(DOMElement $condition, array $node, string $tenant, string $domain): void
    {
        if ($node['type'] === 'hangup') {
            $this->action($condition, 'hangup', 'NORMAL_CLEARING');
            return;
        }
        if ($node['type'] === 'fax') {
            $inbox = PbxFaxInbox::forTenant($tenant)->where('enabled', true)->find($node['resource']);
            if ($inbox === null) {
                $this->unavailable();
            }
            $this->action($condition, 'set', 'domain_name='.$domain);
            $this->action($condition, 'set', 'nexvary_tenant_id='.$tenant);
            $this->action($condition, 'set', 'nexvary_fax_inbox='.$inbox->id);
            $transport = $inbox->t38_enabled ? 'true' : 'false';
            $this->action($condition, 'set', 'fax_enable_t38='.$transport);
            $this->action($condition, 'set', 'fax_enable_t38_request='.$transport);
            $this->action($condition, 'set', 'fax_enable_t38_insist=false');
            $this->action($condition, 'answer', '');
            $this->action($condition, 'rxfax', $this->fax->destination($inbox));
            $this->action($condition, 'hangup', 'NORMAL_CLEARING');

            return;
        }
        if (in_array($node['type'], ['extension', 'voicemail'], true)) {
            $number = Extension::forTenant($tenant)->where('enabled', true)
                ->when($node['type'] === 'voicemail', fn ($query) => $query->where('voicemail_enabled', true))
                ->whereKey($node['resource'])->value('number');
            if (!is_string($number) || !FusionPbxConfigService::validExtensionIdentity($number, $domain)) {
                $this->unavailable();
            }
            if ($node['type'] === 'extension') {
                $this->action($condition, 'bridge', "user/{$number}@{$domain}");
            } else {
                foreach (VoicemailMailbox::PROMPT_SETTINGS as $setting) {
                    $this->action($condition, 'set', $setting);
                }
                $this->action($condition, 'answer', '');
                $this->action($condition, 'voicemail', "default {$domain} {$number}");
            }
            $this->action($condition, 'hangup', 'NORMAL_CLEARING');
            return;
        }
        $model = FlowGraph::DESTINATIONS[$node['type']];
        $key = $model::forTenant($tenant)->where('enabled', true)->whereKey($node['resource'])->value('id');
        if (!is_string($key) || !Str::isUuid($key)) {
            $this->unavailable();
        }
        $this->transfer($condition, $key, $domain);
    }

    private function extension(DOMElement $include, string $name, string $destination, ?string $flow = null, bool $continue = false): DOMElement
    {
        $extension = $this->node($include, 'extension', ['name' => $name] + ($continue ? ['continue' => 'true'] : []));
        $condition = $this->node($extension, 'condition', ['field' => 'destination_number',
            'expression' => '\A'.preg_quote($destination).'\z', 'break' => 'on-false']);
        if ($flow !== null) {
            $condition = $this->node($extension, 'condition', ['field' => '${nexvary_flow_id}',
                'expression' => '\A'.preg_quote($flow).'\z', 'break' => 'on-false']);
        }

        return $condition;
    }

    private function transfer(DOMElement $condition, string $target, string $domain): void
    {
        $this->action($condition, 'transfer', "{$target} XML {$domain}");
    }

    private function action(DOMElement $condition, string $application, string $data, bool $inline = false): void
    {
        $this->node($condition, 'action', ['application' => $application, 'data' => $data] + ($inline ? ['inline' => 'true'] : []));
    }

    private function node(DOMElement $parent, string $tag, array $attributes): DOMElement
    {
        $child = $parent->appendChild($parent->ownerDocument->createElement($tag));
        foreach ($attributes as $name => $value) {
            $child->setAttribute($name, $value);
        }

        return $child;
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['graph' => __('pbx_flow.resource')]);
    }
}

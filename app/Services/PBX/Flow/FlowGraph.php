<?php

namespace App\Services\PBX\Flow;

use App\Models\BusinessHours;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\PbxAnnouncement;
use App\Models\PbxFaxInbox;
use App\Models\RingGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FlowGraph
{
    public const DESTINATIONS = [
        'extension' => Extension::class,
        'voicemail' => Extension::class,
        'announcement' => PbxAnnouncement::class,
        'fax' => PbxFaxInbox::class,
        'ivr' => IvrMenu::class,
        'ring_group' => RingGroup::class,
        'queue' => CallQueue::class,
        'schedule' => BusinessHours::class,
    ];

    private const NODE_FIELDS = [
        'trigger' => ['next'],
        'extension' => ['resource'],
        'voicemail' => ['resource'],
        'announcement' => ['resource', 'next'],
        'fax' => ['resource'],
        'ivr' => ['resource'],
        'ring_group' => ['resource'],
        'queue' => ['resource'],
        'schedule' => ['resource', 'next', 'otherwise'],
        'hangup' => [],
    ];

    public function validate(string $tenantId, array $input): array
    {
        $nodeId = ['string', 'regex:/\A[a-z][a-z0-9_-]{0,23}\z/D'];
        $data = Validator::make(['graph' => $input], [
            'graph' => ['required', 'array:version,start,nodes'],
            'graph.version' => ['required', 'integer', Rule::in([1])],
            'graph.start' => ['required', ...$nodeId],
            'graph.nodes' => ['required', 'array', 'list', 'min:2', 'max:64'],
            'graph.nodes.*' => ['required', 'array:id,type,next,otherwise,resource,x,y'],
            'graph.nodes.*.id' => ['required', 'distinct:strict', ...$nodeId],
            'graph.nodes.*.type' => ['required', 'string', Rule::in(array_keys(self::NODE_FIELDS))],
            'graph.nodes.*.next' => ['sometimes', 'required', ...$nodeId],
            'graph.nodes.*.otherwise' => ['sometimes', 'required', ...$nodeId],
            'graph.nodes.*.resource' => ['sometimes', 'required', 'uuid'],
            'graph.nodes.*.x' => ['sometimes', 'required', 'integer', 'between:0,2000'],
            'graph.nodes.*.y' => ['sometimes', 'required', 'integer', 'between:0,2000'],
        ])->validate()['graph'];

        $nodes = array_column($data['nodes'], null, 'id');
        if (($nodes[$data['start']]['type'] ?? null) !== 'trigger') {
            $this->invalid('graph.start', 'trigger');
        }
        foreach ($data['nodes'] as $index => $node) {
            $this->validateNode($tenantId, $index, $node, $data['start'], $nodes);
            $data['nodes'][$index] = $this->normalize($node);
        }
        $visiting = [];
        $visited = [];
        $this->visit($data['start'], $nodes, $visiting, $visited);
        if (count($visited) !== count($nodes)) {
            $this->invalid('graph.nodes', 'unreachable');
        }

        return ['version' => 1, 'start' => $data['start'], 'nodes' => $data['nodes']];
    }

    public function simulate(string $tenantId, array $input, CarbonImmutable $arrival): array
    {
        $graph = $this->validate($tenantId, $input);
        $nodes = array_column($graph['nodes'], null, 'id');
        $node = $nodes[$graph['start']];
        $path = [];
        while (true) {
            $path[] = $node['id'];
            if (in_array($node['type'], ['trigger', 'announcement'], true)) {
                $node = $nodes[$node['next']];
                continue;
            }
            if ($node['type'] === 'schedule') {
                $schedule = BusinessHours::forTenant($tenantId)->where('enabled', true)->find($node['resource']);
                if (!$schedule) {
                    $this->invalid('graph.nodes', 'resource');
                }
                $branch = $this->isOpen($schedule, $arrival) ? 'next' : 'otherwise';
                $node = $nodes[$node[$branch]];
                continue;
            }

            return ['path' => $path, 'destination' => $node['type'], 'resource' => $node['resource'] ?? null];
        }
    }

    private function validateNode(string $tenantId, int $index, array $node, string $start, array $nodes): void
    {
        $type = $node['type'];
        if ($type === 'trigger' && $node['id'] !== $start) {
            $this->invalid("graph.nodes.{$index}.type", 'trigger');
        }
        $present = array_intersect(['next', 'otherwise', 'resource'], array_keys($node));
        if (array_diff($present, self::NODE_FIELDS[$type]) || array_diff(self::NODE_FIELDS[$type], $present)) {
            $this->invalid("graph.nodes.{$index}", 'fields');
        }
        foreach (['next', 'otherwise'] as $edge) {
            if (isset($node[$edge]) && !isset($nodes[$node[$edge]])) {
                $this->invalid("graph.nodes.{$index}.{$edge}", 'edge');
            }
        }
        if (isset(self::DESTINATIONS[$type])) {
            $model = self::DESTINATIONS[$type];
            if (!$model::forTenant($tenantId)->where('enabled', true)
                ->when($type === 'voicemail', fn ($query) => $query->where('voicemail_enabled', true))
                ->whereKey($node['resource'])->exists()) {
                $this->invalid("graph.nodes.{$index}.resource", 'resource');
            }
        }
    }

    private function visit(string $id, array $nodes, array &$visiting, array &$visited): void
    {
        if (isset($visiting[$id])) {
            $this->invalid('graph.nodes', 'cycle');
        }
        if (isset($visited[$id])) {
            return;
        }
        $visiting[$id] = true;
        foreach (['next', 'otherwise'] as $edge) {
            if (isset($nodes[$id][$edge])) {
                $this->visit($nodes[$id][$edge], $nodes, $visiting, $visited);
            }
        }
        unset($visiting[$id]);
        $visited[$id] = true;
    }

    private function isOpen(BusinessHours $hours, CarbonImmutable $arrival): bool
    {
        $local = $arrival->setTimezone($hours->timezone);
        if (in_array($local->toDateString(), $hours->holidays ?? [], true)) {
            return false;
        }
        $weekday = $local->dayOfWeek + 1;
        $clock = $local->format('H:i:s');
        foreach ($hours->schedule ?? [] as $window) {
            [$first, $last] = array_pad(explode('-', $window['day'], 2), 2, null);
            if ($weekday >= (int) $first && $weekday <= (int) ($last ?? $first)
                && $clock >= str_pad($window['open_time'], 8, ':00') && $clock < str_pad($window['close_time'], 8, ':00')) {
                return true;
            }
        }

        return false;
    }

    private function normalize(array $node): array
    {
        $result = ['id' => $node['id'], 'type' => $node['type']];
        foreach (self::NODE_FIELDS[$node['type']] as $field) {
            $result[$field] = $node[$field];
        }
        foreach (['x', 'y'] as $coordinate) {
            if (isset($node[$coordinate])) {
                $result[$coordinate] = (int) $node[$coordinate];
            }
        }

        return $result;
    }

    private function invalid(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('pbx_flow.'.$key)]);
    }
}

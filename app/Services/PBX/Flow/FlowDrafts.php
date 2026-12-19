<?php

namespace App\Services\PBX\Flow;

use App\Models\PbxFlow;
use App\Models\PbxFlowRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FlowDrafts
{
    public function __construct(private readonly FlowGraph $graph) {}

    public function create(string $tenantId, User $actor, string $name): PbxFlow
    {
        $this->authorize($tenantId, $actor);
        $initial = [
            'version' => 1,
            'start' => 'start',
            'nodes' => [
                ['id' => 'start', 'type' => 'trigger', 'next' => 'end'],
                ['id' => 'end', 'type' => 'hangup'],
            ],
        ];

        return PbxFlow::create(['tenant_id' => $tenantId, 'name' => $this->name($name), 'draft' => $initial,
            'draft_version' => 1, 'updated_by' => $actor->id]);
    }

    public function save(string $tenantId, User $actor, string $id, int $expectedVersion, string $name, array $input): PbxFlow
    {
        $this->authorize($tenantId, $actor);

        return DB::transaction(function () use ($tenantId, $actor, $id, $expectedVersion, $name, $input): PbxFlow {
            $flow = PbxFlow::forTenant($tenantId)->lockForUpdate()->findOrFail($id);
            $name = $this->name($name);
            $graph = $this->graph->validate($tenantId, $input);
            if ($flow->draft === $graph && $flow->name === $name) {
                return $flow;
            }
            abort_unless($flow->draft_version === $expectedVersion, 409, __('pbx_flow.stale'));
            $flow->update(['name' => $name, 'draft' => $graph, 'draft_version' => $expectedVersion + 1,
                'updated_by' => $actor->id]);

            return $flow;
        });
    }

    public function checkpoint(string $tenantId, User $actor, string $id, int $expectedVersion): PbxFlowRevision
    {
        $this->authorize($tenantId, $actor);

        return DB::transaction(function () use ($tenantId, $actor, $id, $expectedVersion): PbxFlowRevision {
            $flow = PbxFlow::forTenant($tenantId)->lockForUpdate()->findOrFail($id);
            abort_unless($flow->draft_version === $expectedVersion, 409, __('pbx_flow.stale'));
            $graph = $this->graph->validate($tenantId, $flow->draft);

            return $flow->revisions()->firstOrCreate(['version' => $expectedVersion], [
                'graph' => $graph, 'name' => $flow->name, 'author_id' => $actor->id, 'created_at' => now(),
            ]);
        });
    }

    private function authorize(string $tenantId, User $actor): void
    {
        abort_unless($actor->hasAnyRole(['admin', 'superadmin'])
            && ($actor->tenant_id === $tenantId || $actor->isPlatformAdministrator()), 403);
    }

    private function name(string $name): string
    {
        return Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:128']])->validate()['name'];
    }
}

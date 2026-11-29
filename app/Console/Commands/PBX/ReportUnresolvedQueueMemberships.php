<?php

namespace App\Console\Commands\PBX;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ReportUnresolvedQueueMemberships extends Command
{
    protected $signature = 'nexvary:pbx:report-unresolved-queue-memberships {tenant : Tenant UUID}';

    protected $description = 'Report historical queue memberships that have no matching current membership, without modifying data';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        if (!Str::isUuid($tenant) || !Tenant::whereKey($tenant)->exists()) {
            $this->error('Supply an existing tenant UUID.');

            return self::FAILURE;
        }

        $agentLayout = Schema::hasColumns('queue_agents', ['id', 'call_queue_id', 'call_agent_id', 'penalty', 'status']);
        $extensionLayout = Schema::hasColumns('queue_agents', ['id', 'queue_id', 'extension_id', 'priority', 'status']);
        if ($agentLayout === $extensionLayout || !Schema::hasTable('call_queue_memberships')) {
            $this->error('Run the membership migration on a recognized historical layout first.');

            return self::FAILURE;
        }

        $query = $agentLayout ? $this->agentRows($tenant) : $this->extensionRows($tenant);
        $unresolved = DB::query()->fromSub($query, 'inventory')->whereNotNull('reason')->orderBy('historical_id');
        foreach ($unresolved->cursor() as $row) {
            $this->line(json_encode($row, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        return self::SUCCESS;
    }

    private function agentRows(string $tenant): Builder
    {
        return DB::table('queue_agents as h')->join('call_queues as q', 'q.id', '=', 'h.call_queue_id')
            ->where('q.tenant_id', $tenant)
            ->leftJoin('call_agents as a', 'a.id', '=', 'h.call_agent_id')
            ->leftJoin('call_queue_memberships as m', function ($join) {
                $join->on('m.call_queue_id', '=', 'q.id')->on('m.call_agent_id', '=', 'a.id')
                    ->on('m.tenant_id', '=', 'q.tenant_id');
            })
            ->selectRaw("
                h.id as historical_id, q.id as queue_id,
                case
                    when a.id is null then 'missing_agent'
                    when a.tenant_id <> q.tenant_id then 'agent_owner_mismatch'
                    when m.call_agent_id is null then 'membership_missing'
                end as reason
            ");
    }

    private function extensionRows(string $tenant): Builder
    {
        $agents = DB::table('call_agents')->where('tenant_id', $tenant)->whereNotNull('extension_id')
            ->selectRaw('extension_id, count(*) as total')->groupBy('extension_id');

        return DB::table('queue_agents as h')->join('call_queues as q', 'q.id', '=', 'h.queue_id')
            ->where('q.tenant_id', $tenant)
            ->leftJoin('extensions as e', 'e.id', '=', 'h.extension_id')
            ->leftJoinSub($agents, 'owners', 'owners.extension_id', '=', 'e.id')
            ->leftJoin('call_agents as a', function ($join) {
                $join->on('a.extension_id', '=', 'e.id')->on('a.tenant_id', '=', 'q.tenant_id')
                    ->where('owners.total', '=', 1);
            })
            ->leftJoin('call_queue_memberships as m', function ($join) {
                $join->on('m.call_queue_id', '=', 'q.id')->on('m.call_agent_id', '=', 'a.id')
                    ->on('m.tenant_id', '=', 'q.tenant_id');
            })
            ->selectRaw("
                h.id as historical_id, q.id as queue_id,
                case
                    when e.id is null then 'missing_extension'
                    when e.tenant_id is null or e.tenant_id <> q.tenant_id then 'extension_owner_mismatch'
                    when owners.total is null then 'missing_agent'
                    when owners.total > 1 then 'ambiguous_agent'
                    when m.call_agent_id is null then 'membership_missing'
                end as reason
            ");
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $agentLayout = Schema::hasColumns('queue_agents', ['id', 'call_queue_id', 'call_agent_id', 'penalty', 'status', 'created_at', 'updated_at']);
        $extensionLayout = Schema::hasColumns('queue_agents', ['id', 'queue_id', 'extension_id', 'priority', 'status', 'created_at', 'updated_at']);
        if ($agentLayout === $extensionLayout) {
            throw new RuntimeException('The historical queue_agents layout is unrecognized or ambiguous.');
        }

        Schema::table('call_queues', function (Blueprint $table) {
            $table->unique(['id', 'tenant_id'], 'call_queues_membership_owner');
        });
        Schema::table('call_agents', function (Blueprint $table) {
            $table->unique(['id', 'tenant_id'], 'call_agents_membership_owner');
        });
        Schema::create('call_queue_memberships', function (Blueprint $table) {
            $table->uuid('call_queue_id');
            $table->uuid('call_agent_id');
            $table->uuid('tenant_id');
            $table->integer('priority')->default(0);
            $table->string('status')->default('logged_out');
            $table->timestamps();

            $table->primary(['call_queue_id', 'call_agent_id']);
            $table->index(['call_agent_id', 'tenant_id']);
            $table->foreign(['call_queue_id', 'tenant_id'], 'call_queue_memberships_queue_owner')
                ->references(['id', 'tenant_id'])->on('call_queues')->cascadeOnDelete();
            $table->foreign(['call_agent_id', 'tenant_id'], 'call_queue_memberships_agent_owner')
                ->references(['id', 'tenant_id'])->on('call_agents')->cascadeOnDelete();
        });

        $source = $agentLayout ? $this->agentSource() : $this->extensionSource();
        $source->select([
            'q.id as call_queue_id', 'a.id as call_agent_id', 'q.tenant_id',
            $agentLayout ? 'm.penalty as priority' : 'm.priority',
            'm.status', 'm.created_at', 'm.updated_at',
        ])->orderByRaw('CASE WHEN m.updated_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('m.updated_at')
            ->orderByRaw('CASE WHEN m.created_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('m.created_at')
            ->orderByDesc('m.id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    $membership = (array) $row;
                    $membership['status'] = str_replace('-', '_', $row->status);

                    // Keep the newest operational row. Every historical row stays in queue_agents.
                    DB::table('call_queue_memberships')->insertOrIgnore($membership);
                }
            });
    }

    private function agentSource(): Builder
    {
        return DB::table('queue_agents as m')
            ->join('call_queues as q', 'q.id', '=', 'm.call_queue_id')
            ->join('call_agents as a', function ($join) {
                $join->on('a.id', '=', 'm.call_agent_id')->on('a.tenant_id', '=', 'q.tenant_id');
            });
    }

    private function extensionSource(): Builder
    {
        $unambiguousAgents = DB::table('call_agents')
            ->select(['tenant_id', 'extension_id'])
            ->whereNotNull('extension_id')
            ->groupBy('tenant_id', 'extension_id')
            ->havingRaw('count(*) = 1');

        return DB::table('queue_agents as m')
            ->join('call_queues as q', 'q.id', '=', 'm.queue_id')
            ->join('extensions as e', function ($join) {
                $join->on('e.id', '=', 'm.extension_id')->on('e.tenant_id', '=', 'q.tenant_id');
            })
            ->joinSub($unambiguousAgents, 'owners', function ($join) {
                $join->on('owners.extension_id', '=', 'e.id')->on('owners.tenant_id', '=', 'q.tenant_id');
            })
            ->join('call_agents as a', function ($join) {
                $join->on('a.extension_id', '=', 'owners.extension_id')->on('a.tenant_id', '=', 'owners.tenant_id');
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_queue_memberships');
        Schema::table('call_agents', function (Blueprint $table) {
            $table->dropUnique('call_agents_membership_owner');
        });
        Schema::table('call_queues', function (Blueprint $table) {
            $table->dropUnique('call_queues_membership_owner');
        });
    }
};

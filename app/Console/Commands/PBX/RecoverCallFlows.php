<?php

namespace App\Console\Commands\PBX;

use App\Models\PbxFlow;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Services\PBX\Flow\FlowPublisher;
use App\Services\PBX\PbxMode;
use Illuminate\Console\Command;
use Throwable;

class RecoverCallFlows extends Command
{
    protected $signature = 'nexvary:pbx:recover-call-flows {--include-stale : Retry pending changes outside the automatic recovery window}';

    protected $description = 'Reconcile incomplete call workflow publications';

    public function handle(FlowPublisher $publisher): int
    {
        if (!config('nexvary.installed') || PbxMode::fusionPbx()) {
            return self::SUCCESS;
        }
        $failed = false;
        $cutoff = $this->option('include-stale') ? null : now()->subMinutes(10);
        PbxFlow::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', Tenant::where('status', 'active')->select('id'))
            ->whereHas('publications', fn ($query) => $query->where('state', 'pending')
                ->when($cutoff, fn ($pending) => $pending->where('created_at', '>=', $cutoff)))
            ->eachById(function (PbxFlow $flow) use ($publisher, &$failed) {
                try {
                    $publisher->recover($flow);
                } catch (Throwable $failure) {
                    report($failure);
                    $failed = true;
                }
            });

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

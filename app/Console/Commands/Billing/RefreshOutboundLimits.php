<?php

namespace App\Console\Commands\Billing;

use App\Models\OutboundRoute;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\OutboundRouteProvisioningService;
use App\Services\PBX\PbxMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RefreshOutboundLimits extends Command
{
    protected $signature = 'nexvary:billing:refresh-outbound-limits';

    protected $description = 'Refresh posted spending checks for managed outbound call admission';

    public function handle(OutboundRouteProvisioningService $outbound, FusionPbxConfigService $config): int
    {
        if (!config('nexvary.installed') || PbxMode::fusionPbx()) {
            return self::SUCCESS;
        }
        $enforcing = (bool) config('nexvary.billing.enforce_outbound_limits');
        $failed = false;
        Tenant::query()->where('status', 'active')->whereIn('id', OutboundRoute::withoutGlobalScope(TenantScope::class)
            ->where('enabled', true)->select('tenant_id'))->eachById(function (Tenant $tenant) use ($outbound, $config, $enforcing, &$failed): void {
                try {
                    $domain = $tenant->sipDomain();
                    DB::transaction(function () use ($outbound, $tenant, $domain, $config, $enforcing): void {
                        $outbound->lock($domain);
                        if ($enforcing || $config->outboundProjectionNeedsRefresh($domain)) {
                            $outbound->reconcile($tenant->id, $domain, skipUnchanged: true);
                        }
                    });
                } catch (Throwable $failure) {
                    report($failure);
                    $failed = true;
                }
            });
        if ($failed) {
            $this->error('One or more outbound billing checks could not be refreshed.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

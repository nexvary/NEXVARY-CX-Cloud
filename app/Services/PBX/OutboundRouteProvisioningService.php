<?php

namespace App\Services\PBX;

use App\Models\CallFreeze;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Services\Billing\OutboundBillingLimits;
use Illuminate\Support\Facades\DB;

class OutboundRouteProvisioningService
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $switch,
        private readonly OutboundBillingLimits $billingLimits,
        private readonly ManagedFusionPbxGateway $managed,
    ) {}

    public function lock(string $domain): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['nexvary:outbound:'.$domain]);
        }
    }

    public function reconcile(string $tenantId, string $domain, array $removedRoutes = [], bool $skipUnchanged = false): void
    {
        $routes = OutboundRoute::forTenant($tenantId)
            ->with(['trunk' => fn ($query) => $query->forTenant($tenantId)])
            ->orderBy('priority')->orderBy('id')->get();
        if (PbxMode::fusionPbx()) {
            $enabled = $routes->contains('enabled', true);
            if ($enabled) {
                abort_unless(OutboundAdmission::url() !== null
                    && OutboundAdmission::credential($tenantId) !== null
                    && filled(config('nexvary.freeswitch.cdr_secret')), 503, 'Managed outbound routing requires the switch authorization and CDR configuration.');
            }
            $this->managed->outbound($tenantId, $enabled);

            return;
        }
        $freezes = CallFreeze::active()->where('tenant_id', $tenantId)->get(['scope', 'trunk_id']);
        $tenantFrozen = $freezes->contains('scope', 'tenant');
        $frozenTrunks = $freezes->where('scope', 'gateway')->whereNotNull('trunk_id')->pluck('trunk_id')->flip();

        $policy = Tenant::query()->findOrFail($tenantId)->settings[OutboundAdmission::POLICY] ?? null;
        $limits = $routes->contains('enabled', true) && !$tenantFrozen && !($policy['reserve_spending'] ?? false)
            ? $this->billingLimits->forTenant($tenantId) : [];
        $admission = $policy === null ? null : [
            'tenant' => $tenantId,
            'endpoint' => OutboundAdmission::url(),
            'credential' => OutboundAdmission::credential($tenantId),
        ];
        $enabled = $routes->where('enabled', true)->map(fn (OutboundRoute $route) => [
            'id' => $route->id,
            'pattern' => $route->dial_pattern,
            'gateway' => $route->trunk ? "nexvary-{$route->trunk->id}" : '',
            'prefix' => $route->trunk_prefix ?? '',
            'frozen' => $tenantFrozen || ($route->trunk && $frozenTrunks->has($route->trunk->id)),
        ] + ($limits === [] ? [] : ['billing_limits' => $limits + ['realm' => $domain]]))->values()->all();
        $legacyIds = array_unique([...$routes->modelKeys(), ...$removedRoutes]);

        $this->config->reconcileOutboundRoutes($domain, $enabled, $legacyIds, $this->switch->reloadDialplan(...), $skipUnchanged, $admission);
    }
}

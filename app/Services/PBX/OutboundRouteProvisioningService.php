<?php

namespace App\Services\PBX;

use App\Models\CallFreeze;
use App\Models\OutboundRoute;
use Illuminate\Support\Facades\DB;

class OutboundRouteProvisioningService
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $switch,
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
        $freezes = CallFreeze::active()->where('tenant_id', $tenantId)->get(['scope', 'trunk_id']);
        $tenantFrozen = $freezes->contains('scope', 'tenant');
        $frozenTrunks = $freezes->where('scope', 'gateway')->whereNotNull('trunk_id')->pluck('trunk_id')->flip();

        $enabled = $routes->where('enabled', true)->map(fn (OutboundRoute $route) => [
            'id' => $route->id,
            'pattern' => $route->dial_pattern,
            'gateway' => $route->trunk ? "nexvary-{$route->trunk->id}" : '',
            'prefix' => $route->trunk_prefix ?? '',
            'frozen' => $tenantFrozen || ($route->trunk && $frozenTrunks->has($route->trunk->id)),
        ])->values()->all();
        $legacyIds = array_unique([...$routes->modelKeys(), ...$removedRoutes]);

        $this->config->reconcileOutboundRoutes($domain, $enabled, $legacyIds, $this->switch->reloadDialplan(...), $skipUnchanged);
    }
}

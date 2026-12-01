<?php

namespace App\Services\PBX;

use App\Models\CallFreeze;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CallFreezeService
{
    private const CACHE_TTL = 60;
    private const CACHE_KEY_PREFIX = 'call_freeze_active:';

    public function __construct(private readonly OutboundRouteProvisioningService $outbound) {}

    // ── Query ─────────────────────────────────────────────────────────────────

    public function isTenantFrozen(string $tenantId): bool
    {
        return Cache::remember(
            static::CACHE_KEY_PREFIX . 'tenant:' . $tenantId,
            static::CACHE_TTL,
            fn () => CallFreeze::active()
                ->where('scope', 'tenant')
                ->where('tenant_id', $tenantId)
                ->exists()
        );
    }

    public function isGatewayFrozen(string $trunkId): bool
    {
        return Cache::remember(
            static::CACHE_KEY_PREFIX . 'gateway:' . $trunkId,
            static::CACHE_TTL,
            fn () => CallFreeze::active()
                ->where('scope', 'gateway')
                ->where('trunk_id', $trunkId)
                ->exists()
        );
    }

    /**
     * Returns true if an outbound call from $tenantId via $trunkId is frozen.
     * Tenant-level freeze takes precedence over gateway-level.
     */
    public function isCallBlocked(string $tenantId, string $trunkId): bool
    {
        return $this->isTenantFrozen($tenantId) || $this->isGatewayFrozen($trunkId);
    }

    public function managedTenants(User $actor): Builder
    {
        $tenantId = $this->administrationTenantId($actor);

        return Tenant::query()->when($tenantId !== null, fn (Builder $query) => $query->whereKey($tenantId));
    }

    public function managedGateways(User $actor): Builder
    {
        $tenantId = $this->administrationTenantId($actor);

        return Trunk::withoutGlobalScope(TenantScope::class)->whereNotNull('tenant_id')
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId));
    }

    public function managedFreezes(User $actor): Builder
    {
        return CallFreeze::forAdministration($this->administrationTenantId($actor));
    }

    private function administrationTenantId(User $actor): ?string
    {
        abort_unless($actor->hasAnyRole(['superadmin', 'admin']), 403);
        abort_if($actor->tenant_id === null && ! $actor->hasRole('superadmin'), 403);

        return $actor->tenant_id;
    }

    public function activateTenantFreeze(User $actor, string $tenantId, string $reason): CallFreeze
    {
        PbxMode::requireLocalManagement();
        $tenant = $this->managedTenants($actor)->findOrFail($tenantId);

        return $this->activate($actor, $tenant, null, $reason);
    }

    public function activateGatewayFreeze(User $actor, string $trunkId, string $reason): CallFreeze
    {
        PbxMode::requireLocalManagement();
        $trunk = $this->managedGateways($actor)->findOrFail($trunkId);

        return $this->activate($actor, Tenant::findOrFail($trunk->tenant_id), $trunk->id, $reason);
    }

    private function activate(User $actor, Tenant $tenant, ?string $trunkId, string $reason): CallFreeze
    {
        $domain = $tenant->sipDomain();
        $freeze = DB::transaction(function () use ($actor, $tenant, $domain, $trunkId, $reason) {
            $this->outbound->lock($domain);
            $freeze = CallFreeze::create([
                'scope' => $trunkId === null ? 'tenant' : 'gateway',
                'tenant_id' => $tenant->id,
                'trunk_id' => $trunkId,
                'reason' => $reason,
                'activated_by' => $actor->id,
                'activated_at' => now(),
                'active' => true,
            ]);
            $this->outbound->reconcile($tenant->id, $domain, skipUnchanged: true);

            return $freeze;
        });
        $this->clearCachedState($freeze);

        return $freeze;
    }

    public function deactivate(User $actor, string $freezeId): CallFreeze
    {
        PbxMode::requireLocalManagement();
        $scoped = $this->managedFreezes($actor)->actionable();
        $existing = (clone $scoped)->findOrFail($freezeId);
        $tenant = Tenant::findOrFail($existing->tenant_id);
        $domain = $tenant->sipDomain();

        $freeze = DB::transaction(function () use ($actor, $freezeId, $scoped, $tenant, $domain) {
            $this->outbound->lock($domain);
            $freeze = $scoped->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($freezeId);
            $freeze->update([
                'active' => false,
                'deactivated_by' => $actor->id,
                'deactivated_at' => now(),
            ]);
            $this->outbound->reconcile($tenant->id, $domain, skipUnchanged: true);

            return $freeze;
        });
        $this->clearCachedState($freeze);

        return $freeze;
    }

    private function clearCachedState(CallFreeze $freeze): void
    {
        $resourceId = $freeze->scope === 'tenant' ? $freeze->tenant_id : $freeze->trunk_id;
        Cache::forget(static::CACHE_KEY_PREFIX.$freeze->scope.':'.$resourceId);
    }
}

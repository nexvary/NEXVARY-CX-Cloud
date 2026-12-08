<?php

namespace App\Services\PBX;

use App\Models\CallFreeze;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Services\Billing\OutboundBillingLimits;

final class ManagedOutboundCalls
{
    public function __construct(
        private readonly ManagedFusionPbxGateway $broker,
        private readonly OutboundBillingLimits $billing,
        private readonly OutboundAdmission $admission,
    ) {}

    public static function credential(): ?string
    {
        $secret = (string) config('nexvary.freeswitch.admission_secret');

        return strlen($secret) >= 32 ? hash_hmac('sha256', 'fusionpbx-outbound-dispatch', $secret) : null;
    }

    public function plan(string $tenantId, string $call, string $realm, string $extension, string $dialed): string
    {
        $tenant = Tenant::query()->whereKey($tenantId)->where('status', 'active')->first();
        $context = $tenant ? $this->broker->inboundContext($tenantId) : null;
        if ($context === null || $realm !== $context) {
            return 'NX-DENY';
        }

        $freezes = CallFreeze::active()->where('tenant_id', $tenantId)->get(['scope', 'trunk_id']);
        $policy = $tenant->settings[OutboundAdmission::POLICY] ?? null;
        if ($freezes->contains('scope', 'tenant')) {
            return 'NX-DENY';
        }
        $unavailable = $freezes->where('scope', 'gateway')->pluck('trunk_id')->flip();
        $routes = OutboundRoute::forTenant($tenantId)->where('enabled', true)
            ->with(['trunk' => fn ($query) => $query->forTenant($tenantId)->where('enabled', true)])
            ->orderBy('priority')->orderBy('id')->get();
        $identity = Extension::forTenant($tenantId)->where('number', $extension)->where('enabled', true)->first();
        $matches = false;
        $targets = [];
        $destination = null;
        foreach ($routes as $route) {
            if (@preg_match('/(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)\\A(?:'.$route->dial_pattern.')\\z/D', $dialed, $groups) !== 1) {
                continue;
            }
            $matches = true;
            if (!$route->trunk || $unavailable->has($route->trunk_id)
                || ($route->allowed_roles && !$identity?->user?->hasAnyRole($route->allowed_roles))) {
                continue;
            }
            $target = ($route->trunk_prefix ?? '').($groups[1] ?? $dialed);
            if (!preg_match('/\\A\\+?[0-9]{1,29}\\z/D', $target) || ($destination !== null && $target !== $destination)) {
                continue;
            }
            $destination = $target;
            $callerId = $route->trunk->caller_id_number;
            if (!is_string($callerId) || !preg_match('/\\A\\+?[0-9]{1,29}\\z/D', $callerId)) {
                $callerId = $extension;
            }
            $callerName = $route->trunk->caller_id_name;
            $callerName = is_string($callerName) && preg_match('/\\A[\\pL\\pM\\pN ._-]{1,60}\\z/uD', $callerName)
                ? rawurlencode($callerName) : '-';
            $targets[$route->trunk_id] ??= $route->trunk_id.' '.$target.' '.$callerId.' '.$callerName;
            if (count($targets) === 8) {
                break;
            }
        }
        if (!$matches) {
            return $policy === null && $freezes->isEmpty() ? 'NX-PASS' : 'NX-DENY';
        }
        if ($targets === []) {
            return 'NX-DENY';
        }
        if (!($policy['reserve_spending'] ?? false)
            && in_array($extension, $this->billing->forTenant($tenantId)['blocked'] ?? [], true)) {
            return 'NX-DENY';
        }
        $seconds = $policy === null ? 0 : $this->admission->admit($tenantId, $call, $realm, $extension, $destination, $context);
        if (!is_int($seconds)) {
            return 'NX-DENY';
        }

        return 'NX-PLAN:'.$seconds."\n".implode("\n", $targets)."\n";
    }
}

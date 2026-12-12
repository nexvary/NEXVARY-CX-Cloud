<?php

namespace App\Services\PBX;

use App\Models\CallFreeze;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Billing\OutboundBillingLimits;
use Illuminate\Support\Str;

final class FaxRoute
{
    public const E164 = '/\A\+[1-9][0-9]{6,14}\z/D';

    public function __construct(private readonly OutboundBillingLimits $limits) {}

    public function enabled(Tenant $tenant): bool
    {
        $policy = $tenant->settings[OutboundAdmission::POLICY] ?? null;

        return !PbxMode::fusionPbx() && config('nexvary.freeswitch.fax_external_enabled')
            && filled(config('nexvary.freeswitch.cdr_secret'))
            && is_array($policy) && (int) ($policy['maximum_seconds'] ?? 0) > 0;
    }

    /** Resolve again at dispatch. A changed route or suspended gateway must never redirect a document. */
    public function resolve(Tenant $tenant, ?User $actor, Extension $source, string $destination): ?array
    {
        if (!$this->enabled($tenant) || !preg_match(self::E164, $destination)
            || !$actor?->active || $actor->deleted_at !== null || $source->tenant_id !== $tenant->id
            || !($actor->isSystemOwner() || ($actor->tenant_id === $tenant->id && $actor->hasAnyRole(['admin', 'superadmin'])))) {
            return null;
        }
        $freezes = CallFreeze::active()->where('tenant_id', $tenant->id)->get(['scope', 'trunk_id']);
        if ($freezes->contains('scope', 'tenant')
            || in_array($source->number, $this->limits->forTenant($tenant->id)['blocked'] ?? [], true)) {
            return null;
        }
        foreach (OutboundRoute::forTenant($tenant->id)->where('enabled', true)->orderBy('priority')->orderBy('id')->get() as $route) {
            $matches = @preg_match('/(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)\A(?:'.$route->dial_pattern.')\z/D',
                $destination, $groups, PREG_UNMATCHED_AS_NULL);
            if ($matches === 0) {
                continue;
            }
            if ($matches !== 1 || !$route->trunk_id || !Str::isUuid($route->trunk_id)
                || $freezes->where('scope', 'gateway')->contains('trunk_id', $route->trunk_id)
                || ($route->allowed_roles && (!$actor->hasAnyRole($route->allowed_roles)
                    || !$source->user?->hasAnyRole($route->allowed_roles)))) {
                return null;
            }
            $trunk = Trunk::forTenant($tenant->id)->where('enabled', true)->find($route->trunk_id);
            $dial = ($route->trunk_prefix ?? '').(array_key_exists(1, $groups) ? $groups[1] : $destination);
            if (!$trunk || !preg_match('/\A\+?[1-9][0-9]{6,14}\z/D', (string) $trunk->caller_id_number)
                || !in_array($dial, [$destination, substr($destination, 1)], true)) {
                return null;
            }

            return ['route' => $route->id, 'trunk' => $trunk->id, 'caller' => $trunk->caller_id_number, 'dial' => $dial];
        }

        return null;
    }
}

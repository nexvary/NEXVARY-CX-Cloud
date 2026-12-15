<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;

final class CallerPrivacy
{
    public const KEY = 'outbound_identity_v1';

    /** Only administrator-attested gateway numbers may reach the switch. */
    public static function decision(Tenant $tenant, Trunk $gateway, OutboundRoute $route, Extension $line,
        string $destination, bool $private): array
    {
        $policy = $tenant->settings[self::KEY][$gateway->id] ?? null;
        if ($tenant->id !== $line->tenant_id || $gateway->tenant_id !== $tenant->id ||
            $route->tenant_id !== $tenant->id || $route->trunk_id !== $gateway->id ||
            !$gateway->enabled || !$route->enabled || !$line->enabled || !$route->allowsLineRole($line)) {
            return ['error' => 'line_denied'];
        }
        $revoked = \App\Services\Identity\Registry::read($tenant->id)['revoked'] ?? [];
        // A legacy path without an attested CLI cannot prove which number will leave.
        if ($revoked && (!$policy || in_array($gateway->caller_id_number, $revoked, true))) {
            return ['error'=>'identity_conflict'];
        }
        if (!$policy) {
            if (!\App\Services\Identity\Review::permitsGatewayDefault($tenant->id,$line,$private)) {
                return ['error'=>'privacy_denied'];
            }
            return $private ? ['error' => 'privacy_unsupported'] : [];
        }
        if (PbxMode::fusionPbx() || !isset($tenant->settings[OutboundAdmission::POLICY])
            || !OutboundAdmission::credential($tenant->id) || !OutboundAdmission::url()) {
            return ['error' => 'privacy_unsupported'];
        }
        $cid = $gateway->caller_id_number;
        if (!is_string($cid) || !preg_match('/^\+[1-9][0-9]{6,14}$/D', $cid)
            || ($policy['binding'] ?? '') !== self::binding($gateway)) {
            return ['error' => 'identity_conflict'];
        }
        if ($private) {
            // Positive scope only. No emergency, toll-free, short or unreviewed destinations.
            if (($policy['mode'] ?? '') !== 'telnyx' || !preg_match('/^\+?201[0125][0-9]{8}$/D', $destination)) {
                return ['error' => 'privacy_unsupported'];
            }
            if (!in_array($line->id, $policy['lines'] ?? [], true) ||
                !in_array($route->id, $policy['routes'] ?? [], true)) {
                return ['error' => 'privacy_denied'];
            }
        }

        return ['number' => $cid];
    }

    public static function binding(Trunk $gateway): string
    {
        return hash('sha256', json_encode($gateway->only(['id', 'tenant_id', 'provider', 'sip_host', 'sip_port',
            'proxy', 'realm', 'transport', 'username', 'caller_id_number', 'caller_id_in_from']), JSON_THROW_ON_ERROR));
    }
}

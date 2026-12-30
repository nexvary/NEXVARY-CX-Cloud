<?php

namespace App\Services\PBX;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * Consumes FreeSWITCH's reciprocal uuid_br notifications from authenticated
 * XML CDRs. Called only on first insert under the tenant and account locks.
 * Never use a SIP header, display number or caller-supplied billing role.
 */
final class SwitchBridgeTree
{
    /** Persist only after two-way signal_bond confirmation, never on a transfer request. */
    public function confirmed(string $tenantId, string $original, string $child): void
    {
        DB::transaction(function () use ($tenantId, $original, $child) {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $scope = DB::table('outbound_call_reservations')->where('tenant_id', $tenantId)
                ->whereIn('call_uuid', [$original, $child])->whereNotNull('billing_account_id')
                ->whereNotNull('rate')->whereNull('ended_at')->whereNull('hold_released_at');
            $rows = (clone $scope)->lockForUpdate()->get();
            if ($rows->count() !== 2 || $rows->pluck('extension_id')->unique()->count() !== 1
                || $rows->pluck('billing_account_id')->unique()->count() !== 1) {
                return;
            }
            $updates = [];
            foreach ($rows as $hold) {
                $data = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
                if (isset($data['serial_path']) || count($data['confirmed_peers'] ?? []) >= 31) {
                    return;
                }
                $peer = $hold->call_uuid === $original ? $child : $original;
                $data['confirmed_peers'][$peer] = $hold->call_uuid === $original ? 'child' : 'parent';
                $data['bridge_wait'] = true;
                $updates[$hold->call_uuid] = json_encode($data, JSON_THROW_ON_ERROR);
            }
            foreach ($updates as $id => $rate) {
                (clone $scope)->where('call_uuid', $id)->update(['rate' => $rate]);
            }
        });
    }

    public static function events(SimpleXMLElement $vars, string $uuid, int $start, int $end): ?array
    {
        $edges = [];
        foreach (['transfer_history', 'transfer_source'] as $field) {
            if (isset($vars->{$field}) && count($vars->{$field}) > 64) {
                return [];
            }
            foreach ($vars->{$field} as $raw) {
                $event = rawurldecode((string) $raw);
                if (! str_contains($event, ':uuid_br:')) {
                    continue;
                }
                $parts = explode(':', $event, 4);
                if (count($parts) !== 4 || $parts[2] !== 'uuid_br' || ! ctype_digit($parts[0])
                    || strtolower($parts[1]) !== $uuid || ! Str::isUuid($parts[3])) {
                    return [];
                }
                $peer = strtolower($parts[3]);
                $at = (int) $parts[0];
                if ($peer === $uuid || $at < $start || $at > $end || (isset($edges[$peer]) && $edges[$peer] !== $at)) {
                    return [];
                }
                $edges[$peer] = $at;
            }
        }
        // Some blind-transfer paths omit uuid_br but retain the established
        // bridge UUID in the authenticated CDR. It is identity evidence only;
        // capture() requires a reciprocal CDR and an in-scope reservation.
        $peer = strtolower(rawurldecode((string) ($vars->bridge_uuid ?? '')));
        if ($peer !== '') {
            if (! Str::isUuid($peer) || $peer === $uuid) {
                return [];
            }
            $edges[$peer] ??= 0;
        }
        ksort($edges);

        return $edges ?: null;
    }

    public static function eventsFingerprint(array $record, ?array $edges): string
    {
        return hash('sha256', json_encode([$edges, $record['trunk_id'], $record['extension_id'],
            $record['destination_number'], $record['started_at']->timestamp, $record['answered_at']?->timestamp],
            JSON_THROW_ON_ERROR));
    }

    /** Null = unrelated call, false = pending/review, true = ready for atomic settlement. */
    public function capture(object $held, array $record, ?array $edges): ?bool
    {
        $received = $edges;
        $rate = json_decode($held->rate, true, flags: JSON_THROW_ON_ERROR);
        if (isset($rate['serial_path']) || ($edges === null && ! isset($rate['bridge_wait']))) {
            return null;
        }

        $scope = DB::table('outbound_call_reservations')->where('tenant_id', $held->tenant_id)
            ->where('billing_account_id', $held->billing_account_id)->where('extension_id', $held->extension_id);
        $save = static function (string $id, array $data) use ($scope): void {
            (clone $scope)->where('call_uuid', $id)->update(['rate' => json_encode($data, JSON_THROW_ON_ERROR)]);
        };
        $id = $held->call_uuid;
        $gateway = $record['trunk_id'];
        $route = isset($rate['route_options']) ? ($rate['route_options'][$gateway] ?? null) : $rate;
        if ($gateway && in_array($gateway, $rate['admitted_gateways'] ?? [], true)) {
            $route['gateway_id'] = $rate['gateway_id'] = $gateway;
        }
        // The CDR's authenticated extension is part of the admission proof.
        // Keep ambiguous/mismatched identity in review instead of allowing the
        // reservation UUID alone to turn an unverified leg into a charge.
        if ($record['extension_id'] !== $held->extension_id
            || $record['destination_number'] !== $held->destination) {
            $rate['bridge_wait'] = true;
            $rate['bridge_conflict'] = true;
            $save($id, $rate);

            return false;
        }
        // Zero denotes independent ESL proof, never a fabricated event time.
        if (isset($rate['confirmed_peers'])) {
            $edges = ($edges ?? []) + array_fill_keys(array_keys($rate['confirmed_peers']), 0);
        }
        if (! $gateway || ! $route || ($route['gateway_id'] ?? null) !== $gateway
            || $record['billable_seconds'] < 1 || ! $record['answered_at']) {
            $edges = [];
        }
        // A gateway's ordinary B-leg may not have an admission hold. Ignore
        // that ordinary bridge, while retaining only same-tenant/account/line
        // admitted peers as possible transferred legs. Never bridge accounts.
        foreach ($edges ?? [] as $peer => $at) {
            if (! (clone $scope)->where('call_uuid', $peer)->whereNotNull('rate')->exists()) {
                unset($edges[$peer]);
            }
        }
        if (! $edges && ! isset($rate['bridge_wait'])) {
            return null;
        }
        $rate['bridge_uuid_peers'] = array_fill_keys(array_keys(array_filter($edges ?? [], static fn ($at) => $at === 0)), true);
        if (array_diff_key($rate['bridge_expected'] ?? [], $edges ?? [])) {
            $edges = [];
        }
        $rate['received_edges'] = self::eventsFingerprint($record, $received);
        $rate['bridge_wait'] = true;
        $rate['switch_edges'] = $edges ?? [];
        $save($id, $rate);

        // Never finalize a component until every listed neighbour corroborates
        // the same edge. A missing CDR must also stay out of periodic rerating.
        $pending = [[$id, null]];
        $graph = $rates = $times = [];
        while ($pending) {
            [$current, $source] = array_pop($pending);
            if (isset($graph[$current])) {
                continue;
            }
            if (count($graph) >= 32) {
                return false;
            }
            $hold = (clone $scope)->where('call_uuid', $current)->lockForUpdate()->first();
            if (! $hold || ! $hold->rate) {
                return false;
            }
            $data = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
            if (isset($data['serial_path']) || isset($data['bridge_conflict'])) {
                return false;
            }
            if (! isset($data['switch_edges'])) {
                if (! $hold->ended_at) {
                    $data['bridge_wait'] = true;
                    $data['bridge_expected'][$source] = true;
                    $save($current, $data);
                }
                $graph[$current] = [];

                continue;
            }
            $rates[$current] = $data;
            $graph[$current] = $data['switch_edges'];
            if (count($graph[$current]) > 31) {
                return false;
            }
            foreach ($graph[$current] as $peer => $at) {
                $pending[] = [$peer, $current];
            }
        }
        if (count($graph) < 2 || count($rates) !== count($graph)) {
            return false;
        }
        $calls = DB::table('call_records')->where('tenant_id', $held->tenant_id)
            ->where('billing_account_id', $held->billing_account_id)->where('extension_id', $held->extension_id)
            ->whereIn('uuid', array_keys($graph))->where('rated', false)->lockForUpdate()->get()->keyBy('uuid');
        if ($calls->count() !== count($graph)) {
            return false;
        }
        foreach ($calls as $uuid => $call) {
            $times[$uuid] = [$call->started_at, $uuid];
            foreach ($graph[$uuid] as $peer => $at) {
                $other = $graph[$peer][$uuid] ?? null;
                $reciprocalCdr = $at === 0 && $other === 0
                    && isset($rates[$uuid]['bridge_uuid_peers'][$peer], $rates[$peer]['bridge_uuid_peers'][$uuid]);
                if ($other === null || ($at && $other && abs($other - $at) > 1)
                    || ((! $at || ! $other) && ! $reciprocalCdr
                        && ! isset($rates[$uuid]['confirmed_peers'][$peer], $rates[$peer]['confirmed_peers'][$uuid]))) {
                    return false;
                }
            }
        }

        // Oldest root with a stable UUID tie-breaker, one earlier parent per transferred channel.
        // Cycles or ambiguous joins require review rather than a guessed fee.
        asort($times);
        $path = [];
        foreach ($times as $uuid => $_) {
            $parents = array_intersect_key($graph[$uuid], $path);
            if (count($parents) !== ($path ? 1 : 0)) {
                return false;
            }
            foreach ($rates[$uuid]['confirmed_peers'] ?? [] as $peer => $role) {
                if (($role === 'parent') !== isset($parents[$peer])) {
                    return false;
                }
            }
            $path[$uuid] = ['parent' => array_key_first($parents), 'kind' => $path ? 'transfer' : 'bridge'];
        }
        foreach ($rates as $uuid => $data) {
            unset($data['bridge_wait'], $data['bridge_expected'], $data['bridge_uuid_peers']);
            $data['serial_path'] = $path;
            $save($uuid, $data);
        }

        return true;
    }
}

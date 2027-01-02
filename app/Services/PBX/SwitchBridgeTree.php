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
    public const PENDING_BRIDGE = 'PENDING_BRIDGE';

    public const READY_FOR_SETTLEMENT = 'READY_FOR_SETTLEMENT';

    public const CONFLICT_REVIEW = 'CONFLICT_REVIEW';

    public const SETTLED = 'SETTLED';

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
                $data['bridge_state'] = self::PENDING_BRIDGE;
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
        $scope = DB::table('outbound_call_reservations')->where('tenant_id', $held->tenant_id)
            ->where('billing_account_id', $held->billing_account_id)->where('extension_id', $held->extension_id);
        $save = static function (string $id, array $data) use ($scope): void {
            (clone $scope)->where('call_uuid', $id)->update(['rate' => json_encode($data, JSON_THROW_ON_ERROR)]);
        };
        $id = $held->call_uuid;
        $gateway = $record['trunk_id'];
        $route = isset($rate['route_options']) ? ($gateway ? ($rate['route_options'][$gateway] ?? null) : null) : $rate;
        if (isset($rate['admitted_gateways']) && $gateway && in_array($gateway, $rate['admitted_gateways'], true)) {
            // Non-windowed managed failover snapshots bind a set of approved
            // trunks. Resolve the exact route only from the authenticated CDR.
            $route['gateway_id'] = $rate['gateway_id'] = $gateway;
        }
        // The CDR's authenticated extension is part of the admission proof.
        // Keep ambiguous/mismatched identity in review instead of allowing the
        // reservation UUID alone to turn an unverified leg into a charge.
        if (($record['tenant_id'] ?? null) !== $held->tenant_id
            || ($record['uuid'] ?? null) !== $held->call_uuid
            || ($record['billing_account_id'] ?? null) !== $held->billing_account_id
            || $record['extension_id'] !== $held->extension_id
            || $record['destination_number'] !== $held->destination) {
            return $this->review($id, $rate, $save, 'cdr_identity_mismatch');
        }
        // Historical/general tariffs have no gateway binding and can be rated
        // when the switch CDR omits its trunk. A snapshot that explicitly
        // names one or more gateways remains strict: missing, unapproved, or
        // contradictory gateway evidence is held for financial review.
        $gatewayMismatch = isset($rate['route_options'])
            ? (! $gateway || ! $route || ($route['gateway_id'] ?? null) !== $gateway)
            : (isset($rate['admitted_gateways'])
                ? (! $gateway || ! in_array($gateway, $rate['admitted_gateways'], true))
                // gateway_id alone records the selected route, not a gateway
                // tariff. Only a retail window makes this single route price
                // gateway-specific; general tariffs remain compatible with
                // historical CDRs and trusted failover outcomes.
                : (isset($rate['gateway_window_id']) && (! $gateway || $rate['gateway_id'] !== $gateway)));
        if ($gatewayMismatch) {
            return $this->review($id, $rate, $save, 'gateway_mismatch');
        }
        if (isset($rate['serial_path'])) {
            return null;
        }
        if ($edges === []) {
            return $this->review($id, $rate, $save, 'malformed_switch_bridge_evidence');
        }
        // Zero denotes independent ESL proof, never a fabricated event time.
        if (isset($rate['confirmed_peers'])) {
            $edges = ($edges ?? []) + array_fill_keys(array_keys($rate['confirmed_peers']), 0);
        }
        // A standard bridge_uuid to an unreserved channel is the expected
        // outbound gateway B-leg. uuid_br and ESL-confirmed peers are transfer
        // evidence and remain pending if the other admission record is absent.
        $transferEvidence = isset($rate['confirmed_peers']);
        $cdrBridgePeers = array_filter($received ?? [], static fn ($at) => $at === 0);
        foreach ($edges ?? [] as $peer => $at) {
            $peerHold = DB::table('outbound_call_reservations')->where('call_uuid', $peer)->first();
            if ($peerHold !== null) {
                if ($peerHold->tenant_id !== $held->tenant_id
                    || $peerHold->billing_account_id !== $held->billing_account_id
                    || $peerHold->extension_id !== $held->extension_id || ! $peerHold->rate) {
                    return $this->review($id, $rate, $save, 'bridge_peer_scope_mismatch');
                }
                $transferEvidence = true;

                continue;
            }
            if ($at === 0 && isset($cdrBridgePeers[$peer]) && ! isset($rate['confirmed_peers'][$peer])) {
                // This is the switch's ordinary, unreserved gateway B-leg.
                unset($edges[$peer]);

                continue;
            }
            if ($at !== 0 || isset($rate['confirmed_peers'][$peer])) {
                $transferEvidence = true;
                $rate['bridge_expected'][$peer] = true;

                continue;
            }
        }
        if (! $transferEvidence && ! isset($rate['bridge_wait'])) {
            $rate['bridge_state'] = self::READY_FOR_SETTLEMENT;
            $save($id, $rate);

            return null;
        }
        if ($record['billable_seconds'] < 1 || ! $record['answered_at']) {
            $edges = [];
        }
        $rate['bridge_uuid_peers'] = array_fill_keys(array_keys(array_filter($edges ?? [], static fn ($at) => $at === 0)), true);
        if (array_diff_key($rate['bridge_expected'] ?? [], $edges ?? [])) {
            $edges = [];
        }
        $rate['received_edges'] = self::eventsFingerprint($record, $received);
        $rate['bridge_wait'] = true;
        $rate['bridge_state'] = self::PENDING_BRIDGE;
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
                return $this->review($id, $rate, $save, 'bridge_tree_limit');
            }
            $hold = (clone $scope)->where('call_uuid', $current)->lockForUpdate()->first();
            if (! $hold || ! $hold->rate) {
                return false;
            }
            $data = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
            if (isset($data['serial_path']) || isset($data['bridge_conflict'])) {
                return $this->review($id, $rate, $save, 'bridge_peer_already_finalized');
            }
            if (! isset($data['switch_edges'])) {
                $data['bridge_wait'] = true;
                $data['bridge_state'] = self::PENDING_BRIDGE;
                $data['bridge_expected'][$source] = true;
                $save($current, $data);
                $graph[$current] = [];

                continue;
            }
            $rates[$current] = $data;
            $graph[$current] = $data['switch_edges'];
            if (count($graph[$current]) > 31) {
                return $this->review($id, $rate, $save, 'bridge_peer_limit');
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
            if (DB::table('call_records')->where('tenant_id', $held->tenant_id)
                ->where('billing_account_id', $held->billing_account_id)->whereIn('uuid', array_keys($graph))
                ->where('rated', true)->exists()) {
                return $this->review($id, $rate, $save, 'late_bridge_after_settlement');
            }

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
                    return $this->review($id, $rate, $save, 'non_reciprocal_bridge_evidence');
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
                return $this->review($id, $rate, $save, 'ambiguous_bridge_tree');
            }
            foreach ($rates[$uuid]['confirmed_peers'] ?? [] as $peer => $role) {
                if (($role === 'parent') !== isset($parents[$peer])) {
                    return $this->review($id, $rate, $save, 'confirmed_transfer_role_mismatch');
                }
            }
            $path[$uuid] = ['parent' => array_key_first($parents), 'kind' => $path ? 'transfer' : 'bridge'];
        }
        foreach ($rates as $uuid => $data) {
            unset($data['bridge_wait'], $data['bridge_expected'], $data['bridge_uuid_peers']);
            $data['serial_path'] = $path;
            $data['bridge_state'] = self::READY_FOR_SETTLEMENT;
            $save($uuid, $data);
        }

        return true;
    }

    /** Persist ambiguous switch evidence for an explicit review; never charge it independently. */
    private function review(string $id, array $rate, \Closure $save, string $reason): false
    {
        $rate['bridge_wait'] = true;
        $rate['bridge_state'] = self::CONFLICT_REVIEW;
        $rate['bridge_conflict'] = $reason;
        $save($id, $rate);

        return false;
    }
}

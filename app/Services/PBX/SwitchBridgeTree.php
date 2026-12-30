<?php

namespace App\Services\PBX;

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
    public static function events(SimpleXMLElement $vars, string $uuid, int $start, int $end): ?array
    {
        $edges = [];
        foreach (['transfer_history', 'transfer_source'] as $field) {
            if (count($vars->{$field}) > 64) {
                return [];
            }
            foreach ($vars->{$field} as $raw) {
                $event = rawurldecode((string) $raw);
                if (!str_contains($event, ':uuid_br:')) {
                    continue;
                }
                $parts = explode(':', $event, 4);
                if (count($parts) !== 4 || $parts[2] !== 'uuid_br' || !ctype_digit($parts[0])
                    || strtolower($parts[1]) !== $uuid || !Str::isUuid($parts[3])) {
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
        ksort($edges);

        return $edges ?: null;
    }

    /** Null = unrelated call, false = pending/review, true = ready for atomic settlement. */
    public function capture(object $held, array $record, ?array $edges): ?bool
    {
        $rate = json_decode($held->rate, true, flags: JSON_THROW_ON_ERROR);
        if (isset($rate['serial_path']) || ($edges === null && !isset($rate['bridge_wait']))) {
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
        if (!$gateway || !$route || ($route['gateway_id'] ?? null) !== $gateway
            || $record['extension_id'] !== $held->extension_id || $record['destination_number'] !== $held->destination
            || $record['billable_seconds'] < 1 || !$record['answered_at']) {
            $edges = [];
        }
        if (array_diff_key($rate['bridge_expected'] ?? [], $edges ?? [])) {
            $edges = [];
        }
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
            if (!$hold || !$hold->rate) {
                return false;
            }
            $data = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
            if (isset($data['serial_path'])) {
                return false;
            }
            if (!isset($data['switch_edges'])) {
                if (!$hold->ended_at) {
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
                if (!isset($graph[$peer][$uuid]) || abs($graph[$peer][$uuid] - $at) > 1) {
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
            $path[$uuid] = ['parent' => array_key_first($parents), 'kind' => $path ? 'transfer' : 'bridge'];
        }
        foreach ($rates as $uuid => $data) {
            unset($data['bridge_wait'], $data['bridge_expected']);
            $data['serial_path'] = $path;
            $save($uuid, $data);
        }

        return true;
    }
}

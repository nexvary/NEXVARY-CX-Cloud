<?php

namespace App\Services\Billing;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Reconcile a single serial call path without changing any wallet.
 * Inputs are completed bridge intervals in UTC seconds, plus immutable
 * per-gateway snapshots taken at admission. Overlap belongs to the existing
 * bridge. Conferences require a separate contract and are not accepted.
 */
final class BridgeReconciliation
{
    private static function ensure(bool $ok): void
    {
        if (!$ok) {
            throw new InvalidArgumentException('Inconsistent bridge or tariff evidence.');
        }
    }

    public function compare(string $original, string $currency, array $events, array $contracts,
        ?SupplierTariffs $supplierTariffs = null): array
    {
        self::ensure(Str::isUuid($original) && preg_match('/^[A-Z]{3}$/D', $currency) === 1);
        self::ensure(count($events) > 0 && count($events) <= 2048);
        $byId = [];
        foreach ($events as $leg) {
            self::ensure(is_array($leg) && ($leg['original'] ?? null) === $original);
            foreach (['id', 'parent', 'gateway', 'snapshot'] as $field) {
                self::ensure(is_string($leg[$field] ?? null) && Str::isUuid($leg[$field]));
            }
            self::ensure($leg['id'] !== $original && in_array($leg['kind'] ?? null, ['bridge', 'transfer', 'forward', 'consult', 'failure'], true));
            foreach (['start', 'answer', 'bridge', 'end', 'media_seconds'] as $field) {
                self::ensure(is_int($leg[$field] ?? null) && $leg[$field] >= 0 && $leg[$field] <= 9999999999);
            }
            self::ensure($leg['start'] > 0 && $leg['start'] <= $leg['end'] && $leg['end'] - $leg['start'] <= 86400);
            if ($leg['kind'] === 'failure') {
                self::ensure($leg['bridge'] === 0 && $leg['answer'] === 0 && $leg['media_seconds'] === 0);
                self::ensure(in_array($leg['cause'] ?? null, ['busy', 'rejected', 'no_answer', 'timeout', 'cancelled', 'network', 'gateway', 'authentication', 'early_media'], true));
            } else {
                self::ensure($leg['start'] <= $leg['answer'] && $leg['answer'] <= $leg['bridge'] && $leg['bridge'] <= $leg['end']);
                self::ensure(abs($leg['end'] - $leg['bridge'] - $leg['media_seconds']) <= 1);
            }
            ksort($leg);
            self::ensure(!isset($byId[$leg['id']]) || $byId[$leg['id']] === $leg);
            $byId[$leg['id']] = $leg;
        }

        $seen = [];
        foreach ($byId as $leg) {
            $chain = [];
            $id = $leg['id'];
            while ($id !== $original && !isset($seen[$id])) {
                self::ensure(isset($byId[$id]) && !isset($chain[$id]));
                $chain[$id] = true;
                $id = $byId[$id]['parent'];
            }
            $seen += $chain;
        }
        // If a transfer occurs within the same second, its parent owns the overlap.
        $depth = [$original => 0];
        foreach (array_keys($byId) as $id) {
            $path = [];
            while (!isset($depth[$id])) {
                $path[] = $id;
                $id = $byId[$id]['parent'];
            }
            foreach (array_reverse($path) as $child) {
                $depth[$child] = $depth[$id] + 1;
                $id = $child;
            }
        }
        uasort($byId, static fn ($a, $b) => [$a['bridge'], $depth[$a['id']], $a['id']]
            <=> [$b['bridge'], $depth[$b['id']], $b['id']]);
        $cursor = 0;
        $total = ['buy' => '0.000000', 'sell' => '0.000000'];
        $supplierPriced = true;
        $timeline = [];
        foreach ($byId as $leg) {
            $contract = $contracts[$leg['snapshot']] ?? null;
            self::ensure(is_array($contract) && ($contract['currency'] ?? null) === $currency
                && ($contract['gateway'] ?? null) === $leg['gateway']);
            $start = $leg['bridge'];
            $stop = $leg['end'];
            if ($leg['kind'] === 'failure' || $leg['kind'] === 'consult') {
                $start = $stop;
            } else {
                $start = min($stop, max($start, $cursor));
                $cursor = max($stop, $cursor);
            }
            $line = ['from' => $start, 'until' => $stop, 'seconds' => $stop - $start,
                'kind' => $leg['kind'], 'gateway' => $leg['gateway'], 'snapshot' => $leg['snapshot']];
            foreach (['buy', 'sell'] as $side) {
                $terms = $contract[$side] ?? null;
                if ($side === 'buy' && $terms === null && $supplierTariffs !== null) {
                    $terms = null;
                    $supplierAmount = $supplierTariffs->expected(
                        $leg['gateway'], $leg['destination'] ?? null, $leg['media_seconds'], gmdate('Y-m-d', $leg['start'])
                    );
                    if ($leg['kind'] === 'consult') {
                        $supplierAmount = '0.000000';
                    }
                    if ($supplierAmount === null) {
                        $supplierPriced = false;
                    } else {
                        $line['buy'] = $supplierAmount;
                        $total['buy'] = bcadd($total['buy'], $supplierAmount, 6);
                        self::ensure(CallPricing::fits($total['buy']));
                    }
                    continue;
                }
                if ($side === 'buy' && $terms === null) {
                    $supplierPriced = false;
                    $line['buy'] = null;
                    continue;
                }
                self::ensure(is_array($terms));
                foreach (['minute', 'setup'] as $price) {
                    self::money($terms[$price] ?? null);
                }
                foreach (['minimum', 'increment'] as $unit) {
                    self::ensure(is_int($terms[$unit] ?? null) && $terms[$unit] >= 0 && $terms[$unit] <= 86400);
                }
                // A consultation leg is an unbridged attempt. It must not
                // create setup or usage charges on either side of the route.
                $seconds = CallPricing::seconds($line['seconds'], $terms['increment'], $terms['minimum'], $terms['rounding'] ?? 'elapsed');
                $amount = $leg['kind'] === 'consult'
                    ? '0.000000'
                    : CallPricing::amount($seconds, $terms['minute'], $terms['setup']);
                if ($leg['kind'] === 'failure') {
                    // A purchase fee never implies permission for a retail charge.
                    $fee = $terms['failure'][$leg['cause']] ?? '0';
                    self::money($fee);
                    $amount = bcadd('0', $fee, 6);
                }
                $line[$side] = $amount;
                $total[$side] = bcadd($total[$side], $amount, 6);
                self::ensure(CallPricing::fits($total[$side]));
            }
            $timeline[$leg['id']] = $line;
        }

        return ['currency' => $currency, 'legs' => $timeline,
            'supplier_status' => $supplierPriced ? 'priced' : ($supplierTariffs ? 'missing_tariff' : 'not_configured'),
            'totals' => ProviderReconciliation::totals($supplierPriced ? $total['buy'] : null, $total['sell'])];
    }

    private static function money(mixed $value): void
    {
        self::ensure(is_string($value) && preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,6})?$/D', $value) === 1);
    }
}

<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ProviderReconciliation
{
    public static function totals(?string $buy, string $sell): array
    {
        // A missing supplier contract is unknown cost, never a zero-cost margin.
        $gross = $buy === null ? null : bcsub($sell, $buy, 6);

        return ['retail' => $sell, 'wholesale' => $buy, 'gross' => $gross,
            'margin' => $gross === null || bccomp($sell, '0', 6) === 0 ? null : bcdiv(bcmul($gross, '100', 6), $sell, 4)];
    }

    public static function scope(BillingAccount $owner): Builder
    {
        return DB::table('provider_reconciliations')->where('tenant_id', $owner->tenant_id)
            ->where('billing_account_id', $owner->id)->where('currency', $owner->currency);
    }

    // A changed destination, debit, gateway or charge invalidates the entire day.
    public static function calls(BillingAccount $owner, DateTimeImmutable $start, DateTimeImmutable $end): Builder
    {
        return DB::table('call_records as c')
            ->leftJoin('call_charges as p', function ($join) {
                $join->on('p.call_record_id', '=', 'c.id')->on('p.billing_account_id', '=', 'c.billing_account_id');
            })
            ->leftJoin('billing_ledger_entries as l', function ($join) {
                $join->on('l.call_charge_id', '=', 'p.id')->on('l.call_uuid', '=', 'c.uuid')
                    ->on('l.billing_account_id', '=', 'p.billing_account_id')->on('l.tenant_id', '=', 'c.tenant_id')
                    ->on('l.currency', '=', 'p.currency')->where('l.kind', 'call_debit')->whereRaw('l.amount = -p.amount');
            })
            ->leftJoin('outbound_call_reservations as h', function ($join) {
                $join->on('h.tenant_id', '=', 'c.tenant_id')
                    ->on('h.billing_account_id', '=', 'c.billing_account_id')
                    ->whereRaw('h.call_uuid::text = c.uuid');
            })
            ->where('c.tenant_id', $owner->tenant_id)->where('c.billing_account_id', $owner->id)
            ->where('c.direction', 'outbound')
            ->where(fn ($query) => $query->whereNotNull('p.id')->orWhere(fn ($pending) => $pending
                ->whereNotNull('c.ended_at')->where('c.billable', true)->where('c.billable_seconds', '>', 0)))
            ->where('c.started_at', '>=', $start)->where('c.started_at', '<', $end)
            ->orderBy('c.started_at')->orderBy('c.id')
            ->select(['c.id', 'c.uuid', 'c.started_at', 'c.destination_number', 'c.billable_seconds', 'c.trunk_id',
                'p.id as charge_id', 'p.currency', 'p.amount', DB::raw('CASE WHEN NOT EXISTS (
                    SELECT 1 FROM cdr_settlement_conflicts f
                    WHERE f.tenant_id = c.tenant_id AND f.call_record_id = c.id
                    AND NOT EXISTS (SELECT 1 FROM cdr_settlement_reviews r
                        WHERE r.tenant_id = f.tenant_id AND r.call_record_id = f.call_record_id
                        AND r.reported_seconds = f.reported_seconds AND r.reported_end = f.reported_end
                        AND r.accepted_seconds = c.billable_seconds AND r.accepted_end = c.ended_at
                        AND r.debit_id = l.id)
                ) THEN l.id END AS debit_id')]);
    }

    public function compare(BillingAccount $owner, DateTimeImmutable $day, array $rows, ?SupplierTariffs $tariffs,
        bool $publish, array $open, array $resolve): array
    {
        if (($publish && !$tariffs) || (!$publish && ($open || $resolve)) || array_intersect($open, $resolve)) {
            throw new InvalidArgumentException('Publishing requires --tariffs. Dispute changes require --publish and distinct calls.');
        }

        return DB::transaction(function () use ($owner, $day, $rows, $tariffs, $publish, $open, $resolve) {
            // Serialize revisions and rating on the same account. Readers see only committed snapshots.
            if ($publish) {
                BillingAccount::forTenant($owner->tenant_id)->where('currency', $owner->currency)
                    ->lockForUpdate()->findOrFail($owner->id);
            }
            $previous = self::scope($owner)->where('statement_day', $day)->orderByDesc('revision')
                ->first(['revision', 'statement_hash', 'tariff_hash', 'calls_hash', 'disputes']);
            $active = $previous ? json_decode($previous->disputes, true, flags: JSON_THROW_ON_ERROR) : [];
            $disputes = array_values(array_unique(array_diff(array_merge($active, $open), $resolve)));
            sort($disputes);
            $disputed = array_fill_keys($disputes, true);
            ksort($rows);
            $statement = $publish ? hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)) : null;
            $hash = hash_init('sha256');
            $groups = $details = $reasons = [];
            $count = $missing = $different = $unpriced = $tariffDifferences = $costMismatches = 0;
            $calls = self::calls($owner, $day, $day->modify('+1 day'));
            if (!$publish) {
                // Preserve the original command's posted-only scope.
                $calls->whereNotNull('p.id');
            }
            foreach ($calls->cursor() as $call) {
                hash_update($hash, json_encode($call, JSON_THROW_ON_ERROR));
                $uuid = strtolower($call->uuid);
                $gateway = $call->trunk_id ?? 'unassigned';
                $reason = $expectedCost = $cost = $seconds = null;
                if (!isset($rows[$uuid])) {
                    $missing++;
                    $reason = 'missing_provider';
                } else {
                    [$seconds, $cost, $expected] = $rows[$uuid];
                    unset($rows[$uuid]);
                    $expectedCost = $tariffs?->expected($call->trunk_id, $call->destination_number, $call->billable_seconds, $day->format('Y-m-d'));
                    if ($tariffs && $expectedCost === null) {
                        $unpriced++;
                        $reason = 'unpriced';
                    } else {
                        $tariffMismatch = $tariffs && bccomp($cost, $expectedCost, 6) !== 0;
                        $tariffDifferences += (int) $tariffMismatch;
                        if ($tariffMismatch || ($expected !== null && bccomp($cost, $expected, 6) !== 0)) {
                            $costMismatches++;
                            $reason = 'cost_mismatch';
                        } elseif (!$call->charge_id) {
                            $reason = 'unlinked';
                        } elseif ($seconds !== (int) $call->billable_seconds || $call->currency !== $owner->currency) {
                            $reason = 'mismatch';
                        } elseif (!$call->debit_id) {
                            $reason = 'unlinked';
                        }
                    }
                    if (isset($disputed[$uuid])) {
                        $reason = 'disputed';
                    }
                    $different += (int) ($reason !== null);
                }
                if ($publish) {
                    $details[$uuid] = ['record' => $call->id, 'charge' => $call->charge_id, 'debit' => $call->debit_id,
                        'gateway' => $gateway, 'retail' => $call->amount, 'cost' => $cost, 'expected' => $expectedCost,
                        'local_seconds' => $call->billable_seconds, 'provider_seconds' => $seconds, 'reason' => $reason];
                }
                if ($reason !== null) {
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    continue;
                }
                $count++;
                [$buy, $sell, $n] = $groups[$gateway] ?? ['0', '0', 0];
                $groups[$gateway] = [bcadd($buy, $cost, 6), bcadd($sell, $call->amount, 6), $n + 1];
            }
            if ($rows) {
                $reasons['missing_local'] = count($rows);
            }
            $complete = $count > 0 && !$reasons;
            if ($publish) {
                if (array_diff($open, array_keys($details)) || array_diff($resolve, $active)) {
                    throw new InvalidArgumentException('Unknown call or dispute for this scope.');
                }
                $fingerprint = hash_final($hash);
                $contract = $tariffs->fingerprint();
                if (!$previous || $previous->statement_hash !== $statement || $previous->calls_hash !== $fingerprint
                    || $previous->tariff_hash !== $contract || $disputes !== $active) {
                    DB::table('provider_reconciliations')->insert([
                        'tenant_id' => $owner->tenant_id, 'billing_account_id' => $owner->id, 'currency' => $owner->currency,
                        'statement_day' => $day, 'revision' => ($previous->revision ?? 0) + 1, 'complete' => $complete,
                        'statement_hash' => $statement, 'tariff_hash' => $contract, 'calls_hash' => $fingerprint,
                        'disputes' => json_encode($disputes, JSON_THROW_ON_ERROR),
                        'summary' => json_encode(compact('groups', 'reasons'), JSON_THROW_ON_ERROR),
                        'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
                    ]);
                }
            }

            return compact('groups', 'count', 'missing', 'different', 'unpriced', 'tariffDifferences', 'costMismatches', 'complete')
                + ['extra' => count($rows)];
        });
    }
}

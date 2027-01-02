<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class AccountStatement
{
    public function __construct(private readonly BillingLedger $ledger) {}

    public function read(BillingAccount $account, array $period, string $zone, int $page, ?string $snapshot): array
    {
        return DB::transaction(function () use ($account, $period, $zone, $page, $snapshot) {
            // Admission, release, rating and adjustments lock this same account for writing.
            $current = BillingAccount::forTenant($account->tenant_id)->sharedLock()->findOrFail($account->id);
            $storage = config('app.timezone', 'UTC');
            $from = CarbonImmutable::parse($period['from'], $zone)->startOfDay()->setTimezone($storage);
            $end = CarbonImmutable::parse($period['to'], $zone)->startOfDay()->addDay()->setTimezone($storage);
            $scope = ['tenant_id' => $current->tenant_id, 'billing_account_id' => $current->id, 'currency' => $current->currency];
            $ledger = DB::table('billing_ledger_entries')->where($scope);
            $holds = DB::table('billing_hold_history')->where($scope);
            $audit = $this->ledger->reconcile($current);
            $first = (clone $ledger)->where('kind', 'opening')->where('created_at', '<', $end)->first();
            $prior = (clone $ledger)->where('created_at', '<', $from)->orderByDesc('sequence')->value('balance_after');
            // An opening inside the period is the starting principal, never a credit.
            $balance = $prior ?? $first?->amount;
            $ledgerKnown = $first !== null && $balance !== null && $audit['status'] === 'balanced'
                && !$current->charges()->where('rated_at', '>=', $from)->where('rated_at', '<', $first->created_at)->exists();
            $since = DB::table('billing_hold_coverage')->value('since');
            $holdsKnown = $since && $from->gte(CarbonImmutable::parse($since, $storage))
                && !(clone $holds)->whereNull('reserved_at')
                    ->where(fn ($q) => $q->whereNull('released_at')->orWhere('released_at', '>=', $from))->exists();
            $reserved = (clone $holds)->where('reserved_at', '<', $from)
                ->where(fn ($q) => $q->whereNull('released_at')->orWhere('released_at', '>=', $from))
                ->selectRaw('COALESCE(SUM(amount), 0)::text AS held')->first()->held;
            $reserved = bcadd($reserved, '0', 6);
            $position = static function (?string $balance, string $reserved) use ($current, $ledgerKnown, $holdsKnown): array {
                $available = $ledgerKnown && $holdsKnown && $current->type === 'prepaid'
                    ? bcsub($balance, $reserved, 6) : null;

                return ['balance' => $ledgerKnown ? $balance : null, 'reserved' => $holdsKnown ? $reserved : null,
                    'available' => $available];
            };
            $opening = $position($balance, $reserved);
            $events = $ledger->where('kind', '<>', 'opening')->where('created_at', '>=', $from)->where('created_at', '<', $end)
                ->selectRaw('created_at AS posted, 2 AS priority, sequence, id, kind, amount, reason, reverses_id, call_uuid::text AS reference');
            foreach (['reserved_at' => 'hold', 'released_at' => 'release'] as $field => $kind) {
                $sign = $kind === 'hold' ? '' : '-';
                $priority = $kind === 'hold' ? 0 : 1;
                $events->unionAll((clone $holds)->where($field, '>=', $from)->where($field, '<', $end)
                    ->selectRaw("$field AS posted, $priority AS priority, NULL::bigint AS sequence, call_uuid AS id,
                        '$kind' AS kind, {$sign}amount AS amount, NULL AS reason, NULL::uuid AS reverses_id, call_uuid::text AS reference"));
            }
            $totals = array_fill_keys(['call_debit', 'adjustment', 'reversal', 'hold', 'release'], '0.000000');
            $hash = hash_init('sha256');
            hash_update($hash, json_encode([$scope, $period, $zone, $opening, $audit, $current->type, $current->credit_limit], JSON_THROW_ON_ERROR));
            $rows = [];
            $count = 0;
            $offset = ($page - 1) * 20;
            // Only keep the requested page. Totals and the snapshot always cover the full period.
            foreach ($events->orderBy('posted')->orderBy('priority')->orderBy('sequence')->orderBy('id')->cursor() as $event) {
                hash_update($hash, json_encode($event, JSON_THROW_ON_ERROR));
                if ($event->kind === 'subscription') {
                    $totals['subscription'] ??= '0.000000';
                }
                if (isset($totals[$event->kind])) {
                    $totals[$event->kind] = bcadd($totals[$event->kind], $event->amount, 6);
                }
                if ($event->priority < 2) {
                    $reserved = bcadd($reserved, $event->amount, 6);
                } elseif ($balance !== null) {
                    $balance = bcadd($balance, $event->amount, 6);
                }
                $count++;
                if ($count <= $offset || count($rows) >= 20) {
                    continue;
                }
                $event->posted = CarbonImmutable::parse($event->posted, $storage)->setTimezone($zone)->format('Y-m-d H:i:s P');
                $rows[] = (array) $event + $position($balance, $reserved);
            }
            $token = hash_final($hash);
            $identity = ['id' => $current->id, 'name' => $current->name, 'type' => $current->type,
                'currency' => $current->currency, 'timezone' => $zone, 'as_of' => CarbonImmutable::now($zone)->format('Y-m-d H:i:s P')];
            if ($snapshot !== null && !hash_equals($token, $snapshot)) {
                return $identity + ['changed' => true];
            }
            if (!$holdsKnown) {
                $totals['hold'] = $totals['release'] = null;
            }
            $movements = new LengthAwarePaginator($rows, $count, 20, $page,
                ['path' => route('billing.accounts.statement', $current)]);

            return $identity + ['changed' => false, 'complete' => $ledgerKnown && $holdsKnown,
                'status' => $audit['status'], 'ledger_known' => $ledgerKnown, 'holds_known' => $holdsKnown,
                'credit_limit' => $current->type === 'postpaid' ? $current->credit_limit : null,
                // Credit limits have no effective-date history. Never project today's limit onto a past statement.
                'current_credit_available' => $current->type === 'postpaid' && $current->credit_limit !== null
                    && $ledgerKnown && $holdsKnown && now()->gte($from) && now()->lt($end)
                    ? bcsub(bcadd($balance, $current->credit_limit, 6), $reserved, 6) : null,
                'opening' => $opening, 'closing' => $position($balance, $reserved), 'totals' => $totals,
                'movements' => $movements->appends($period + ['snapshot' => $token])->toArray()];
        });
    }
}

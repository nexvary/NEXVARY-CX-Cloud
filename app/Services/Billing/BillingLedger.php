<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingLedgerEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use DomainException;
use RuntimeException;

class BillingLedger
{
    public function alreadyPosted(BillingAccount $account, string $callUuid): bool
    {
        $entry = BillingLedgerEntry::query()->where('call_uuid', $callUuid)->first();
        if (!$entry) {
            return false;
        }
        if ($entry->tenant_id !== $account->tenant_id || $entry->billing_account_id !== $account->id
            || $entry->currency !== $account->currency) {
            throw new RuntimeException('The call belongs to a different ledger account.');
        }

        return true;
    }

    // The caller holds the account lock and commits the charge and debit together.
    public function postCallDebit(BillingAccount $account, string $chargeId, string $callUuid, string $amount): void
    {
        $this->post($account, 'call_debit', bcsub('0', $amount, 6), [
            'call_charge_id' => $chargeId,
            'call_uuid' => $callUuid,
        ]);
    }

    public function postAdjustment(BillingAccount $account, string $operation, string $actor, string $amount, string $reason): void
    {
        $delta = bcadd($amount, '0', 6);
        if (bccomp($delta, '0', 6) === 0) {
            throw new DomainException(__('billing_accounts.zero_adjustment'));
        }
        DB::transaction(function () use ($account, $operation, $actor, $delta, $reason): void {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            $existing = $current->ledgerEntries()->where('tenant_id', $current->tenant_id)->where('operation_id', $operation)->first();
            if ($existing) {
                if ($existing->kind !== 'adjustment' || $existing->amount !== $delta || $existing->reason !== $reason || $existing->recorded_by !== $actor) {
                    throw new DomainException(__('billing_accounts.adjustment_conflict'));
                }

                return;
            }

            $this->post($current, 'adjustment', $delta, [
                'operation_id' => $operation, 'recorded_by' => $actor, 'reason' => $reason,
            ]);
        });
    }

    public function reverseAdjustment(BillingAccount $account, string $entry, string $operation, string $actor, string $reason): void
    {
        DB::transaction(function () use ($account, $entry, $operation, $actor, $reason): void {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            $entries = $current->ledgerEntries()->where('tenant_id', $current->tenant_id);
            $original = (clone $entries)->where('kind', 'adjustment')->where('currency', $current->currency)
                ->whereNotNull('operation_id')->findOrFail($entry);
            $existing = (clone $entries)->where('operation_id', $operation)->first();
            if ($existing && $existing->kind === 'reversal' && $existing->reverses_id === $original->id
                && $existing->recorded_by === $actor && $existing->reason === $reason) {
                return;
            }
            if ($existing || (clone $entries)->where('reverses_id', $original->id)->exists()) {
                throw new DomainException(__('billing_accounts.adjustment_conflict'));
            }
            if ($this->reconcile($current)['status'] !== 'balanced') {
                throw new DomainException(__('billing_accounts.ledger_mismatch'));
            }
            $this->post($current, 'reversal', bcsub('0', $original->amount, 6), [
                'operation_id' => $operation, 'recorded_by' => $actor, 'reason' => $reason,
                'reverses_id' => $original->id,
            ]);
        });
    }

    public function reconcile(BillingAccount $account): array
    {
        $totals = $account->ledgerEntries()->where('tenant_id', $account->tenant_id)
            ->selectRaw('COUNT(*) AS entry_count, CAST(COALESCE(SUM(amount), 0) AS VARCHAR) AS ledger_total')
            ->selectRaw('SUM(CASE WHEN currency <> ? THEN 1 ELSE 0 END) AS currency_mismatches', [$account->currency])
            ->first();
        $balance = $account->balance ?? '0.000000';
        $total = bcadd((string) $totals->ledger_total, '0', 6);
        $status = (int) $totals->entry_count === 0 ? 'uninitialized' : 'balanced';
        if ($status === 'balanced' && ((int) $totals->currency_mismatches !== 0 || bccomp($balance, $total, 6) !== 0)) {
            $status = 'mismatch';
        }
        $legacy = $account->charges()->whereNotExists(fn ($query) => $query->selectRaw('1')
            ->from('billing_ledger_entries')->whereColumn('billing_ledger_entries.call_charge_id', 'call_charges.id'))->count();

        return ['status' => $status, 'ledger_total' => $total, 'legacy_charges' => $legacy];
    }

    private function post(BillingAccount $account, string $kind, string $delta, array $source): void
    {
        $entries = $account->ledgerEntries()->where('tenant_id', $account->tenant_id);
        $last = $entries->orderByDesc('sequence')->first();
        $balance = $account->balance ?? '0.000000';
        $sequence = $last?->sequence ?? 0;
        if (!$last) {
            $this->insert($account, ++$sequence, 'opening', $balance, $balance);
        } elseif ($last->currency !== $account->currency || bccomp($last->balance_after, $balance, 6) !== 0) {
            throw new DomainException(__('billing_accounts.ledger_mismatch'));
        }

        $after = bcadd($balance, $delta, 6);
        if (bccomp($after, '999999999.999999', 6) > 0 || bccomp($after, '-999999999.999999', 6) < 0) {
            throw new DomainException(__('billing_accounts.balance_range'));
        }
        $this->insert($account, $sequence + 1, $kind, $delta, $after, $source);
        $account->forceFill(['balance' => $after])->saveOrFail();
    }

    private function insert(BillingAccount $account, int $sequence, string $kind, string $amount, string $balance,
        array $source = []): void
    {
        DB::table('billing_ledger_entries')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $account->tenant_id,
            'billing_account_id' => $account->id,
            'sequence' => $sequence,
            'kind' => $kind,
            'currency' => $account->currency,
            'amount' => $amount,
            'balance_after' => $balance,
            'created_at' => now(),
        ] + $source);
    }
}

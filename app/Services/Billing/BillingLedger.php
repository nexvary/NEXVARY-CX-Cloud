<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingLedgerEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        $entries = $account->ledgerEntries()->where('tenant_id', $account->tenant_id);
        $last = $entries->orderByDesc('sequence')->first();
        $balance = $account->balance ?? '0.000000';
        $sequence = $last?->sequence ?? 0;
        if (!$last) {
            $this->insert($account, ++$sequence, 'opening', $balance, $balance);
        } elseif ($last->currency !== $account->currency || bccomp($last->balance_after, $balance, 6) !== 0) {
            throw new RuntimeException('The account balance differs from its ledger.');
        }

        $delta = bcsub('0', $amount, 6);
        $after = bcadd($balance, $delta, 6);
        $this->insert($account, $sequence + 1, 'call_debit', $delta, $after, $chargeId, $callUuid);
        $account->forceFill(['balance' => $after])->saveOrFail();
    }

    private function insert(BillingAccount $account, int $sequence, string $kind, string $amount, string $balance,
        ?string $chargeId = null, ?string $callUuid = null): void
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
            'call_charge_id' => $chargeId,
            'call_uuid' => $callUuid,
            'created_at' => now(),
        ]);
    }
}

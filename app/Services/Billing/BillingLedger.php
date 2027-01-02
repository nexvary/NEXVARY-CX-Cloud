<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingLedgerEntry;
use App\Models\Invoice;
use App\Models\Tenant;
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
                if ($existing->refund_of !== null || $existing->kind !== 'adjustment' || $existing->amount !== $delta || $existing->reason !== $reason || $existing->recorded_by !== $actor) {
                    throw new DomainException(__('billing_accounts.adjustment_conflict'));
                }

                return;
            }

            $this->post($current, 'adjustment', $delta, [
                'operation_id' => $operation, 'recorded_by' => $actor, 'reason' => $reason,
            ]);
        });
    }

    /** Airtime credit only. Never modify the original invoice, receipts or CDR. */
    public function refundUsage(BillingAccount $account, string $entry, string $operation, string $actor,
        string $amount, string $reason): void
    {
        if (!preg_match('/^[0-9]{1,9}(?:\\.[0-9]{1,6})?$/D', $amount) || bccomp($amount, '0', 6) <= 0
            || trim($reason) === '') {
            throw new DomainException(__('billing_accounts.usage_refund_conflict'));
        }
        DB::transaction(function () use ($account, $entry, $operation, $actor, $amount, $reason): void {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            $entries = $current->ledgerEntries()->where('tenant_id', $current->tenant_id);
            $debit = (clone $entries)->where('kind', 'call_debit')->where('currency', $current->currency)
                ->where('amount', '<', 0)->findOrFail($entry);
            $prior = (clone $entries)->where('operation_id', $operation)->first();
            if ($prior) {
                if ($prior->refund_of === $debit->id && $prior->recorded_by === $actor
                    && $prior->reason === $reason && bccomp($amount, $prior->amount, 6) === 0) {
                    return;
                }
                throw new DomainException(__('billing_accounts.usage_refund_conflict'));
            }
            if ($this->reconcile($current)['status'] !== 'balanced') {
                throw new DomainException(__('billing_accounts.ledger_mismatch'));
            }
            $used = (clone $entries)->where('refund_of', $debit->id)->sum('amount');
            if (bccomp(bcadd((string) $used, $amount, 6), bcsub('0', $debit->amount, 6), 6) > 0) {
                throw new DomainException(__('billing_accounts.usage_refund_conflict'));
            }
            $this->post($current, 'adjustment', bcadd($amount, '0', 6), [
                'refund_of' => $debit->id, 'recorded_by' => $actor, 'operation_id' => $operation, 'reason' => $reason,
            ]);
        });
    }

    public function reverseAdjustment(BillingAccount $account, string $entry, string $operation, string $actor, string $reason): void
    {
        DB::transaction(function () use ($account, $entry, $operation, $actor, $reason): void {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            $entries = $current->ledgerEntries()->where('tenant_id', $current->tenant_id);
            $original = (clone $entries)->where('kind', 'adjustment')->where('currency', $current->currency)
                ->whereNull('refund_of')->whereNotNull('operation_id')->findOrFail($entry);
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

    /** Explicit isolated enrollment only. Existing preview accounts never opt in implicitly. */
    public function closeLabSubscription(string $tenant, string $id, string $period): ?Invoice
    {
        abort_unless(app()->environment('testing', 'local')
            && config('nexvary.subscription_lab') === $tenant.'/'.$id, 403);

        return DB::transaction(function () use ($tenant, $id, $period) {
            $account = BillingAccount::forTenant($tenant)->where('enabled', true)->where('type', 'prepaid')
                ->lockForUpdate()->findOrFail($id);
            $owner = Tenant::findOrFail($tenant);
            $month = app(PlanPreview::class)->renew($tenant, $id, $period);
            $scale = app(CurrencyService::class)->minorUnits($month->currency);
            $amount = app(CurrencyService::class)->format($month->amount, $month->currency, $scale);
            $key = 'subscription/'.$period;
            $previous = $account->ledgerEntries()->where('kind', 'subscription')->where('reason', $key)->first();
            if ($previous) {
                $bill = Invoice::where('billing_account_id', $id)->findOrFail($previous->operation_id);
                abort_unless($this->reconcile($account)['status'] === 'balanced'
                    && bccomp($bill->total, $amount, 6) === 0, 409);

                return $bill;
            }
            if (bccomp($amount, '0', 6) === 0) {
                return null;
            }
            // No implicit exemption. Unsupported invoice terms must block the entire transaction.
            abort_if(isset($owner->settings[InvoiceDrafts::ADJUSTMENTS][$id])
                || bccomp($owner->settings[InvoiceDrafts::TAX_SETTING][$id] ?? '0', '0', 6) !== 0, 409);
            $available = bcsub($account->balance, app(BillingBudget::class)->reserved($account), 6);
            if (bccomp($amount, '0', 6) < 0 || bccomp($available, $amount, 6) < 0
                || !in_array($this->reconcile($account)['status'], ['balanced', 'uninitialized'], true)) {
                throw new DomainException('Subscription cannot be funded.');
            }
            $start = \Carbon\CarbonImmutable::parse($period.'-01', $month->timezone);
            $bill = Invoice::create([
                'billing_account_id' => $id, 'invoice_number' => 'INV-'.Str::uuid(), 'status' => 'issued',
                'currency' => $month->currency, 'minor_units' => $scale,
                'period_from' => $start->toDateString(), 'period_to' => $start->endOfMonth()->toDateString(),
                'subtotal' => $amount, 'total' => $amount, 'tax' => '0',
                'line_items' => [['kind' => 'subscription', 'month' => $period, 'amount' => $amount,
                    'seconds' => $month->active_seconds, 'timezone' => $month->timezone]],
            ]);
            $bill->forceFill(['due_date' => now($month->timezone)->toDateString()])->saveOrFail();
            $this->post($account, 'subscription', bcsub('0', $amount, 6), ['operation_id' => $bill->id, 'reason' => $key]);
            $entry = $account->ledgerEntries()->where('operation_id', $bill->id)->sole();
            DB::table('billing_invoice_entries')->insert(['invoice_id' => $bill->id, 'billing_ledger_entry_id' => $entry->id]);
            abort_unless($this->reconcile($account)['status'] === 'balanced', 409);

            return $bill;
        }, 3);
    }

    public function reconcile(BillingAccount $account): array
    {
        // The audit checks all rows for the account, including misattributed tenants.
        // Admission and rating still use the indexed tail under the account lock.
        $entries = DB::table('billing_ledger_entries as e')
            ->leftJoin('billing_ledger_entries as original', 'original.id', '=', 'e.reverses_id')
            ->leftJoin('billing_ledger_entries as debit', 'debit.id', '=', 'e.refund_of')
            ->leftJoin('call_charges as charge', 'charge.id', '=', 'e.call_charge_id')
            ->leftJoin('call_records as c', 'c.id', '=', 'charge.call_record_id')
            ->where('e.billing_account_id', $account->id)->orderBy('e.sequence')
            ->select(['e.*', 'debit.amount as debit_amount', 'debit.sequence as debit_sequence',
                'debit.kind as debit_kind', 'debit.billing_account_id as debit_account', 'original.refund_of as original_refund', 'original.kind as original_kind', 'original.sequence as original_sequence',
                'original.operation_id as original_operation', 'original.amount as original_amount',
                'original.billing_account_id as original_account', 'original.tenant_id as original_tenant',
                'original.currency as original_currency', 'charge.amount as charged', 'charge.currency as charge_currency',
                'charge.billing_account_id as charged_account', 'c.uuid as record_uuid', 'c.tenant_id as record_tenant',
                'c.billing_account_id as record_account']);
        $total = '0.000000';
        $sequence = 0;
        $opening = null;
        $valid = true;
        $refundTotals = [];
        foreach ($entries->cursor() as $entry) {
            $sequence++;
            if ($entry->tenant_id !== $account->tenant_id || $entry->currency !== $account->currency) {
                $valid = false;
                continue;
            }
            if ($entry->refund_of !== null) {
                $credited = bcadd($refundTotals[$entry->refund_of] ?? '0', $entry->amount, 6);
                $refundTotals[$entry->refund_of] = $credited;
                $valid = $valid && $entry->debit_account === $account->id && $entry->debit_kind === 'call_debit'
                    && $entry->debit_sequence < $sequence && bccomp(bcadd($credited, $entry->debit_amount, 6), '0', 6) <= 0;
            }
            $total = bcadd($total, $entry->amount, 6);
            if ($sequence === 1 && $entry->kind === 'opening') {
                $opening = $entry->created_at;
            }
            $valid = $valid && $entry->sequence === $sequence && ($sequence === 1) === ($entry->kind === 'opening')
                && bccomp($total, $entry->balance_after, 6) === 0
                && ($entry->kind === 'reversal') === ($entry->reverses_id !== null)
                && ($entry->kind === 'call_debit') === ($entry->call_charge_id !== null)
                && ($entry->kind === 'call_debit') === ($entry->call_uuid !== null)
                && match ($entry->kind) {
                    'opening' => true,
                    'subscription' => $entry->operation_id !== null && bccomp($entry->amount, '0', 6) < 0
                        && DB::table('billing_invoice_entries as l')->join('invoices as i', 'l.invoice_id', '=', 'i.id')
                            ->where('l.billing_ledger_entry_id', $entry->id)->where('i.id', $entry->operation_id)
                            ->where('i.billing_account_id', $account->id)->where('i.currency', $account->currency)
                            ->where('i.line_items->0->kind', 'subscription')
                            ->where('i.total', bcsub('0', $entry->amount, 6))->exists(),
                    'adjustment' => $entry->operation_id !== null && bccomp($entry->amount, '0', 6) !== 0,
                    // The unique reverses_id constraint also prevents a second reversal.
                    'reversal' => $entry->original_refund === null && $entry->original_kind === 'adjustment' && $entry->original_operation !== null
                        && $entry->operation_id !== null && $entry->original_sequence < $sequence
                        && $entry->original_account === $account->id && $entry->original_tenant === $account->tenant_id
                        && $entry->original_currency === $account->currency
                        && bccomp(bcadd($entry->amount, $entry->original_amount, 6), '0', 6) === 0,
                    'call_debit' => $entry->charged_account === $account->id && $entry->record_account === $account->id
                        && $entry->record_tenant === $account->tenant_id && $entry->charge_currency === $account->currency
                        && $entry->record_uuid === $entry->call_uuid && bccomp($entry->amount, '0', 6) <= 0
                        && bccomp(bcadd($entry->amount, $entry->charged, 6), '0', 6) === 0,
                    default => false,
                };
        }

        $unlinked = $account->charges()->whereNotExists(fn ($query) => $query->selectRaw('1')
            ->from('billing_ledger_entries as e')->whereColumn('e.call_charge_id', 'call_charges.id')
            ->whereColumn('e.billing_account_id', 'call_charges.billing_account_id'));
        $legacy = $opening === null ? $unlinked->count() : (clone $unlinked)->where('rated_at', '<', $opening)->count();
        $status = match (true) {
            !$sequence => 'uninitialized',
            !$valid || bccomp($account->balance ?? '0', $total, 6) !== 0 => 'mismatch',
            $unlinked->where('rated_at', '>=', $opening)->exists() => 'mismatch',
            default => 'balanced',
        };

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
        if (!CallPricing::fits($delta) || !CallPricing::fits($after)) {
            throw new DomainException(__('billing_accounts.balance_range'));
        }
        $this->insert($account, $sequence + 1, $kind, $delta, $after, $source);
        $account->forceFill(['balance' => $after])->saveOrFail();
        if ($account->alert_currency !== null) {
            app(BillingAlerts::class)->evaluate($account);
        }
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

<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Separate approval against an already posted usage refund. Never move cash or issue a second wallet credit. */
final class InvoiceCredits
{
    public static function notes(Invoice $invoice, string $tenant): Builder
    {
        return DB::table('invoice_credit_notes')->where('invoice_credit_notes.tenant_id', $tenant)
            ->where('invoice_id', $invoice->id)->where('invoice_credit_notes.currency', $invoice->currency);
    }

    private static function debits(Invoice $invoice, string $tenant): Builder
    {
        return DB::table('billing_invoice_entries as link')
            ->join('billing_ledger_entries as d', 'd.id', '=', 'link.billing_ledger_entry_id')
            ->where('link.invoice_id', $invoice->id)->where('d.tenant_id', $tenant)
            ->where('d.billing_account_id', $invoice->billing_account_id)->where('d.currency', $invoice->currency)
            ->where('d.kind', 'call_debit')->where('d.amount', '<', 0);
    }

    public static function refunds(Invoice $invoice, string $tenant): Builder
    {
        return self::debits($invoice, $tenant)
            ->join('billing_ledger_entries as r', 'r.refund_of', '=', 'd.id')
            ->where('r.tenant_id', $tenant)->where('r.billing_account_id', $invoice->billing_account_id)
            ->where('r.kind', 'adjustment')->where('r.currency', $invoice->currency)->where('r.amount', '>', 0);
    }

    public function approve(string $tenant, string $id, string $refund, string $actor): void
    {
        DB::transaction(function () use ($tenant, $id, $refund, $actor) {
            // Same lock order as issuance. Receipts serialize on this invoice as well.
            $invoice = Invoice::whereHas('account', fn ($q) => $q->forTenant($tenant))->lockForUpdate()->findOrFail($id);
            $approver = User::query()->find($actor);
            abort_unless($approver && $approver->tenantAccessGeneration() !== null
                && ($approver->isPlatformAdministrator() || ($approver->tenant_id === $tenant
                    && $approver->hasAnyRole(['admin', 'superadmin']))), 403);
            $account = BillingAccount::forTenant($tenant)->where('currency', $invoice->currency)
                ->lockForUpdate()->findOrFail($invoice->billing_account_id);
            $row = self::refunds($invoice, $tenant)->where('r.id', $refund)->first(['r.id', 'r.amount']);
            abort_unless($row, 404);
            $old = self::notes($invoice, $tenant)->where('refund_entry_id', $row->id)->first();
            if ($old) {
                abort_unless($old->approved_by === $actor, 409);
                return;
            }
            $open = app(InvoiceReceipts::class)->outstanding($invoice, $tenant);
            abort_unless($open !== null && $invoice->status === 'issued' && $invoice->due_date
                && app(BillingLedger::class)->reconcile($account)['status'] === 'balanced', 409);

            $gross = self::debits($invoice, $tenant)->selectRaw('SUM(ABS(d.amount)) AS gross, COUNT(*) AS n')->first();
            $line = $invoice->line_items[0] ?? [];
            $scale = $invoice->minor_units;
            $formatter = app(CurrencyService::class);
            abort_unless(count($invoice->line_items ?? []) === 1 && ($line['kind'] ?? '') === 'call_debits'
                && ($line['count'] ?? null) === (int) $gross->n && ($line['amount'] ?? '') === $invoice->subtotal
                && $formatter->format($gross->gross, $invoice->currency, $scale) === ($line['adjustments']['gross'] ?? $invoice->subtotal)
                && bcadd($invoice->subtotal, $invoice->tax, $scale) === $invoice->total, 409);

            $previous = self::notes($invoice, $tenant)->join('billing_ledger_entries as e', 'e.id', '=', 'refund_entry_id')
                ->selectRaw('COALESCE(SUM(e.amount),0) AS credited, COALESCE(SUM(subtotal),0) AS net, COALESCE(SUM(tax),0) AS vat')->first();
            $credited = bcadd($previous->credited, $row->amount, 6);
            abort_if(bccomp($credited, $gross->gross, 6) > 0, 409);

            // Allocate the frozen discounted subtotal and tax cumulatively so splitting
            // a refund cannot create rounding gains. The final credit clears every residual.
            $share = fn ($amount) => $formatter->format(
                bcdiv(bcmul($amount, $credited, 12), $gross->gross, $scale + 1), $invoice->currency, $scale
            );
            $net = bcsub($share($invoice->subtotal), $previous->net, $scale);
            $tax = bcsub($share($invoice->tax), $previous->vat, $scale);
            $total = bcadd($net, $tax, $scale);
            abort_if(bccomp($total, $open, $scale) > 0, 409);
            DB::table('invoice_credit_notes')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'invoice_id' => $id,
                'refund_entry_id' => $row->id, 'approved_by' => $actor, 'created_at' => now(),
                'currency' => $invoice->currency, 'subtotal' => $net, 'tax' => $tax, 'total' => $total,
            ]);
            if (bccomp($total, $open, $scale) === 0) {
                $invoice->status = 'paid';
                $invoice->paid_at = now();
                $invoice->save();
            }
        }, 3);
    }
}

<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Offline receivables only. This never moves money or tops up a call wallet.
final class InvoiceReceipts
{
    public function present(Invoice $invoice, string $today): Invoice
    {
        if ($invoice->status === 'issued' && $invoice->due_date && $invoice->due_date < $today) {
            $invoice->status = 'overdue';
        }

        return $invoice;
    }

    public function today(string $tenant): string
    {
        return now(InvoiceDrafts::timezone(Tenant::findOrFail($tenant)))->toDateString();
    }

    private function rows(Invoice $invoice, string $tenant): \Illuminate\Database\Query\Builder
    {
        return DB::table('invoice_receipts')->where('tenant_id', $tenant)
            ->where('invoice_id', $invoice->id)->where('currency', $invoice->currency);
    }

    public function outstanding(Invoice $invoice, string $tenant): ?string
    {
        if (!in_array($invoice->status, ['issued', 'overdue', 'paid'], true) || $invoice->minor_units === null) {
            return null;
        }
        $total = $this->rows($invoice, $tenant)->selectRaw('SUM(amount) AS net')->first()->net;
        $credit = InvoiceCredits::notes($invoice, $tenant)->selectRaw('SUM(total) AS amount')->first()->amount;
        if ($total === null && $credit === null && ($invoice->status === 'paid' || $invoice->paid_at !== null)) {
            return null; // Legacy payment without a verifiable receipt history.
        }

        return bcsub(bcsub($invoice->total, $credit ?? '0', $invoice->minor_units),
            $total ?? '0', $invoice->minor_units);
    }

    public function record(string $tenant, string $id, string $actor, array $data): void
    {
        DB::transaction(function () use ($tenant, $id, $actor, $data) {
            $invoice = Invoice::whereHas('account', fn ($q) => $q->forTenant($tenant))->lockForUpdate()->findOrFail($id);
            $open = $this->outstanding($invoice, $tenant);
            abort_if($open === null || $invoice->currency !== $data['currency'] || !$invoice->due_date, 409);
            $scale = $invoice->minor_units;
            $amount = $data['amount'];
            abort_unless(bccomp($amount, '0', 6) > 0 && bccomp(bcadd($amount, '0', $scale), $amount, 6) === 0, 422);
            $parent = $data['refund_of'] ?? null;
            $delta = $parent ? bcsub('0', $amount, 6) : $amount;
            $key = ['tenant_id' => $tenant, 'reference' => $data['reference']];
            $entry = $key + ['invoice_id' => $id, 'actor_id' => $actor, 'currency' => $invoice->currency,
                'amount' => $delta, 'refund_of' => $parent];
            if (DB::table('invoice_receipts')->where($key)->exists()) {
                abort_unless(DB::table('invoice_receipts')->where($entry)->exists(), 409);
                return;
            }
            if ($parent) {
                $payment = $this->rows($invoice, $tenant)->whereNull('refund_of')->where('id', $parent)->first();
                abort_unless($payment, 409);
                $refunded = $this->rows($invoice, $tenant)->where('refund_of', $parent)->sum('amount');
                abort_if(bccomp($amount, bcadd($payment->amount, (string) $refunded, 6), 6) > 0, 409);
            }
            $remaining = bcsub($open, $delta, $scale);
            abort_if(bccomp($remaining, '0', $scale) < 0 || bccomp($remaining, $invoice->total, $scale) > 0, 409);
            abort_unless(DB::table('invoice_receipts')->insertOrIgnore($entry + [
                'id' => (string) Str::uuid(), 'created_at' => now(),
            ]) === 1, 409);
            $paid = bccomp($remaining, '0', $scale) === 0;
            $invoice->status = $paid ? 'paid' : 'issued';
            $invoice->paid_at = $paid ? now() : null;
            $invoice->save();
        }, 3);
    }
}

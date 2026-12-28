<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\Billing\InvoiceCredits;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\InvoiceReceipts;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(Request $request, InvoiceReceipts $receipts): Response|JsonResponse
    {
        $tenant = $this->tenant($request);

        $today = $receipts->today($tenant);
        $details = [
            'invoices' => $this->scoped($tenant)->latest()->orderBy('id')->paginate(25)
                ->through(fn (Invoice $bill) => $receipts->present($bill, $today)),
            'accounts' => BillingAccount::forTenant($tenant)->where('enabled', true)
                ->orderBy('name')->get(['id', 'name', 'currency']),
        ];

        if (!$request->routeIs('mobile.billing.*')) {
            $settings = Tenant::findOrFail($tenant)->settings;
            $details['monthly'] = $settings[InvoiceDrafts::SETTING] ?? [];
            $details['adjustments'] = $settings[InvoiceDrafts::ADJUSTMENTS] ?? [];
            $details['taxRates'] = $settings[InvoiceDrafts::TAX_SETTING] ?? [];
        }

        return $request->routeIs('mobile.billing.*')
            ? response()->json($details)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Billing/Invoices', $details);
    }

    public function show(Request $request, string $invoice, InvoiceReceipts $receipts): Response|JsonResponse
    {
        $tenant = $this->tenant($request);
        $invoice = $this->scoped($tenant)->findOrFail($invoice);
        $receipts->present($invoice, $receipts->today($tenant));
        $invoice->outstanding = $receipts->outstanding($invoice, $tenant);

        return $request->routeIs('mobile.billing.*')
            ? response()->json($invoice)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Billing/Invoice', [
                'invoice' => $invoice,
                'notes' => InvoiceCredits::notes($invoice, $tenant)->orderBy('created_at')->orderBy('id')
                    ->get(['id', 'refund_entry_id', 'subtotal', 'tax', 'total', 'created_at']),
                'pending' => $invoice->status === 'issued' || $invoice->status === 'overdue'
                    ? InvoiceCredits::refunds($invoice, $tenant)->whereNotExists(fn ($q) => $q->selectRaw('1')
                        ->from('invoice_credit_notes')->whereColumn('refund_entry_id', 'r.id'))
                        ->orderBy('r.sequence')->get(['r.id', 'r.sequence', 'r.amount', 'r.reason']) : [],
                'receipts' => DB::table('invoice_receipts')->where('tenant_id', $tenant)
                    ->where('invoice_id', $invoice->id)->orderBy('created_at')->orderBy('id')
                    ->get(['id', 'reference', 'amount', 'refund_of']),
            ]);
    }

    public function draft(Request $request, InvoiceDrafts $drafts): RedirectResponse|JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'account_id' => ['required', 'uuid'],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
        ]);
        $invoice = $drafts->create($tenant, $data);

        return $request->routeIs('mobile.billing.*')
            ? response()->json($invoice)->header('Cache-Control', 'private, no-store')
            : redirect()->route('billing.invoices.show', $invoice);
    }

    public function issue(Request $request, string $invoice, InvoiceDrafts $drafts): RedirectResponse
    {
        $data = $request->validate(['due_date' => ['required', 'date_format:Y-m-d']]);
        $issued = $drafts->issue($this->tenant($request), $invoice, $data['due_date']);

        return redirect()->route('billing.invoices.show', $issued);
    }

    public function credit(Request $request, string $invoice, string $refund, InvoiceCredits $credits): RedirectResponse
    {
        $credits->approve($this->tenant($request), $invoice, $refund, $request->user()->id);

        return redirect()->route('billing.invoices.show', $invoice);
    }

    public function receipt(Request $request, string $invoice, InvoiceReceipts $receipts): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'reference' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'amount' => ['required', 'string', 'regex:/^[0-9]{1,13}(?:[.][0-9]{1,6})?$/D'],
            'refund_of' => ['nullable', 'uuid'],
        ]);
        try {
            $receipts->record($tenant, $invoice, $request->user()->id, $data);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            if (!$request->header('X-Inertia') || !in_array($error->getStatusCode(), [409, 422], true)) {
                throw $error;
            }

            return back()->withErrors(['amount' => __('billing_accounts.receipt_invalid')]);
        }

        return redirect()->route('billing.invoices.show', $invoice);
    }

    public function tax(Request $request, string $account): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'percent' => ['required', 'string', 'regex:/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D', 'numeric', 'between:0,100'],
        ]);
        $terms = null;
        if ($request->hasAny(['discount', 'surcharge'])) {
            $rule = ['required', 'string', 'regex:/^[0-9]{1,3}(?:[.][0-9]{1,2})?$/D', 'numeric', 'between:0,100'];
            $terms = array_map(fn ($value) => bcadd($value, '0', 2),
                $request->validate(['discount' => $rule, 'surcharge' => $rule]));
        }
        DB::transaction(function () use ($tenant, $account, $data, $terms, $request) {
            $owner = Tenant::lockForUpdate()->findOrFail($tenant);
            $target = BillingAccount::forTenant($tenant)->where('enabled', true)->lockForUpdate()->findOrFail($account);
            $settings = $owner->settings ?? [];
            $settings[InvoiceDrafts::TAX_SETTING][$target->id] = bcadd($data['percent'], '0', 2);
            if ($terms !== null) {
                $settings[InvoiceDrafts::ADJUSTMENTS][$target->id] = $terms + ['actor' => $request->user()->id];
            }
            $owner->update(['settings' => $settings]);
        });

        return back();
    }

    public function schedule(Request $request, string $account): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($tenant, $account, $request) {
            $owner = Tenant::lockForUpdate()->findOrFail($tenant);
            $target = BillingAccount::forTenant($tenant)->where('enabled', true)->findOrFail($account);
            $settings = $owner->settings ?? [];
            $ids = array_diff($settings[InvoiceDrafts::SETTING] ?? [], [$target->id]);
            if ($request->boolean('enabled')) {
                $ids[] = $target->id;
            }
            $settings[InvoiceDrafts::SETTING] = array_values($ids);
            $owner->update(['settings' => $settings]);
        });

        return back();
    }

    public function csv(Request $request, string $invoice): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $tenant = $this->tenant($request);
        $bill = $this->scoped($tenant)->findOrFail($invoice);
        $lines = DB::table('billing_invoice_entries as link')
            ->join('billing_ledger_entries as e', 'e.id', '=', 'link.billing_ledger_entry_id')
            ->where('link.invoice_id', $bill->id)->where('e.tenant_id', $tenant)
            ->where('e.billing_account_id', $bill->billing_account_id)->where('e.currency', $bill->currency)
            ->where('e.kind', 'call_debit')->orderBy('e.sequence')
            ->select(['e.sequence', 'e.created_at', 'e.amount']);
        abort_unless($lines->exists() && preg_match('/^[A-Z]{3}$/D', $bill->currency), 404);

        return response()->streamDownload(function () use ($bill, $lines) {
            $file = fopen('php://output', 'wb');
            fputcsv($file, ['invoice_id', 'sequence', 'posted_at', 'currency', 'charge'], ',', '"', '');
            foreach ($lines->cursor() as $line) {
                fputcsv($file, [$bill->id, $line->sequence, $line->created_at, $bill->currency,
                    bcsub('0', (string) $line->amount, 6)], ',', '"', '');
            }
            fclose($file);
        }, "invoice-{$bill->id}.csv", ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    private function scoped(string $tenant): Builder
    {
        return Invoice::query()->whereHas('account', fn ($query) => $query->forTenant($tenant))->with('account:id,name');
    }

    private function tenant(Request $request): string
    {
        return TenantContext::id($request, __('billing_accounts.tenant_required'), allowPlatform: !$request->routeIs('mobile.billing.*'));
    }
}

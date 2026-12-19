<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Services\Billing\CurrencyService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $tenant = $this->tenant($request);

        $details = [
            'invoices' => $this->scoped($tenant)->latest()->orderBy('id')->paginate(25),
            'accounts' => BillingAccount::forTenant($tenant)->where('enabled', true)
                ->orderBy('name')->get(['id', 'name', 'currency']),
        ];

        return $request->routeIs('mobile.billing.*')
            ? response()->json($details)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Billing/Invoices', $details);
    }

    public function show(Request $request, string $invoice): Response|JsonResponse
    {
        $invoice = $this->scoped($this->tenant($request))->findOrFail($invoice);

        return $request->routeIs('mobile.billing.*')
            ? response()->json($invoice)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Billing/Invoice', compact('invoice'));
    }

    public function draft(Request $request, CurrencyService $currency): RedirectResponse|JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'account_id' => ['required', 'uuid'],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
        ]);
        $invoice = DB::transaction(function () use ($tenant, $data, $currency): Invoice {
            $account = BillingAccount::forTenant($tenant)->where('enabled', true)->lockForUpdate()->findOrFail($data['account_id']);
            $existing = Invoice::query()->where('billing_account_id', $account->id)->where('status', 'draft')
                ->where('period_from', $data['period_from'])->where('period_to', $data['period_to'])->first();
            if ($existing) {
                return $existing;
            }

            $legacyOverlap = Invoice::query()->where('billing_account_id', $account->id)
                ->where('status', '!=', 'cancelled')->where('period_from', '<=', $data['period_to'])
                ->where('period_to', '>=', $data['period_from'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('billing_invoice_entries')
                    ->whereColumn('billing_invoice_entries.invoice_id', 'invoices.id'))->exists();
            if ($legacyOverlap) {
                throw ValidationException::withMessages(['period_to' => __('billing_accounts.invoice_legacy_overlap')]);
            }

            $from = CarbonImmutable::parse($data['period_from'])->startOfDay();
            $before = CarbonImmutable::parse($data['period_to'])->startOfDay()->addDay();
            $entries = DB::table('billing_ledger_entries')->where('tenant_id', $tenant)
                ->where('billing_account_id', $account->id)->where('currency', $account->currency)
                ->where('kind', 'call_debit')->where('amount', '<', 0)
                ->where('created_at', '>=', $from)->where('created_at', '<', $before)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('billing_invoice_entries')
                    ->whereColumn('billing_invoice_entries.billing_ledger_entry_id', 'billing_ledger_entries.id'));

            $summary = (clone $entries)->selectRaw('COUNT(*) AS entry_count, CAST(SUM(ABS(amount)) AS VARCHAR) AS amount')->first();
            if ((int) $summary->entry_count === 0) {
                throw ValidationException::withMessages(['period_to' => __('billing_accounts.no_invoice_debits')]);
            }
            $subtotal = $currency->format((string) $summary->amount, $account->currency, 2);
            if (bccomp($subtotal, '9999999999999.99', 2) > 0) {
                throw ValidationException::withMessages(['period_to' => __('billing_accounts.invoice_range')]);
            }
            $invoice = Invoice::create([
                'invoice_number' => 'DRAFT-'.Str::uuid(),
                'billing_account_id' => $account->id, 'status' => 'draft',
                'period_from' => $data['period_from'], 'period_to' => $data['period_to'],
                'subtotal' => $subtotal, 'tax' => '0.00', 'total' => $subtotal, 'currency' => $account->currency,
                'line_items' => [['kind' => 'call_debits', 'count' => (int) $summary->entry_count, 'amount' => $subtotal]],
            ]);
            DB::table('billing_invoice_entries')->insertUsing(['invoice_id', 'billing_ledger_entry_id'],
                $entries->selectRaw('?, billing_ledger_entries.id', [$invoice->id]));

            return $invoice;
        });

        return $request->routeIs('mobile.billing.*')
            ? response()->json($invoice)->header('Cache-Control', 'private, no-store')
            : redirect()->route('billing.invoices.show', $invoice);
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

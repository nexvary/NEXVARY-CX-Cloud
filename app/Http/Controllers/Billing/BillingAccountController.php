<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Contact;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\AccountStatement;
use App\Services\Billing\BillingAlerts;
use App\Services\Billing\BillingBudget;
use App\Services\Billing\BillingLedger;
use App\Services\Billing\InvoiceDrafts;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BillingAccountController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $accounts = BillingAccount::forTenant($this->tenantId($request))->latest()->orderBy('id')->paginate(25);

        return $request->routeIs('mobile.billing.*')
            ? response()->json($accounts)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Billing/Accounts/Index', compact('accounts'));
    }

    public function create(Request $request): Response
    {
        return $this->form($this->tenantId($request));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenantId($request);
        $data = $this->validated($request, $tenant);
        $this->verifyTariff($data, null);
        BillingAccount::create($data + ['tenant_id' => $tenant]);

        return redirect()->route('billing.accounts.index')->with('success', __('messages.account_created'));
    }

    public function show(Request $request, BillingAccount $account, BillingLedger $ledger, BillingBudget $budget): Response|JsonResponse
    {
        $this->authorizeAccount($request, $account);
        $details = DB::transaction(function () use ($account, $ledger, $budget): array {
            $current = BillingAccount::forTenant($account->tenant_id)->sharedLock()->findOrFail($account->id);
            $current->load([
                'rateTable:id,name,currency,enabled',
                'contact' => fn ($query) => $query->where('tenant_id', $current->tenant_id)->select(['id', 'name']),
            ]);

            return [
                'account' => $current,
                'alerts' => app(BillingAlerts::class)->forAccount($current)->whereNull('resolved_at')
                    ->where('currency', $current->currency)->orderBy('kind')->get(['kind', 'observed', 'threshold', 'created_at']),
                'reconciliation' => $ledger->reconcile($current),
                'budget' => $budget->assess($current, includePeriods: true),
                'extensions' => Extension::forTenant($current->tenant_id)->where('enabled', true)
                    ->orderBy('number')->get(['id', 'number']),
                'assigned_extensions' => $current->extensions()->where('tenant_id', $current->tenant_id)
                    ->orderBy('number')->get(['id', 'number']),
                'ledger' => $current->ledgerEntries()->where('tenant_id', $current->tenant_id)->orderByDesc('sequence')
                    ->limit(20)->get(['id', 'kind', 'currency', 'amount', 'balance_after', 'created_at', 'reason', 'reverses_id', 'refund_of']),
                'charges' => $current->charges()->latest('rated_at')->orderByDesc('id')->limit(20)
                    ->select(['id', 'rated_at', 'currency', 'amount', 'billable_seconds'])
                    ->addSelect([
                        // Only the final CDR identifies the gateway that carried this call.
                        'gateway_name' => DB::table('call_records as c')->join('trunks as t', 't.id', '=', 'c.trunk_id')
                            ->whereColumn('c.id', 'call_charges.call_record_id')
                            ->where('c.tenant_id', $current->tenant_id)->where('t.tenant_id', $current->tenant_id)
                            ->where('c.billing_account_id', $current->id)->whereNull('t.deleted_at')->select('t.name'),
                        'invoice_number' => DB::table('billing_ledger_entries as e')
                            ->join('billing_invoice_entries as link', 'link.billing_ledger_entry_id', '=', 'e.id')
                            ->join('invoices as i', 'i.id', '=', 'link.invoice_id')
                            ->whereColumn('e.call_charge_id', 'call_charges.id')->where('e.kind', 'call_debit')
                            ->where('e.tenant_id', $current->tenant_id)->where('e.billing_account_id', $current->id)
                            ->where('i.billing_account_id', $current->id)->whereColumn('i.currency', 'call_charges.currency')
                            ->whereIn('i.status', ['issued', 'paid', 'overdue'])->select('i.invoice_number'),
                    ])->get(),
            ];
        });

        return $request->routeIs('mobile.billing.*')
            ? response()->json($details)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Billing/Accounts/Show', $details);
    }

    public function statement(Request $request, BillingAccount $account, AccountStatement $statements): Response
    {
        $this->authorizeAccount($request, $account);
        $zone = InvoiceDrafts::timezone(Tenant::findOrFail($account->tenant_id));
        $today = CarbonImmutable::now($zone);
        $period = validator([
            'from' => $request->query('from', $today->startOfMonth()->toDateString()),
            'to' => $request->query('to', $today->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
        ])->validate();
        $options = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'snapshot' => ['nullable', 'string', 'size:64']]);
        $page = (int) ($options['page'] ?? 1);
        abort_if($page > 1 && empty($options['snapshot']), 409);

        return Inertia::render('Billing/Accounts/Statement', [
            'period' => $period,
            'accounts' => BillingAccount::forTenant($account->tenant_id)->orderBy('name')->orderBy('id')->get(['id', 'name', 'currency']),
            'statement' => $statements->read($account, $period, $zone, $page, $options['snapshot'] ?? null),
        ]);
    }

    public function refund(Request $request, BillingAccount $account, string $entry, BillingLedger $ledger): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $data = $request->validate([
            'operation_id' => ['required', 'uuid'],
            'amount' => ['required', 'string', 'regex:/^[0-9]{1,9}(?:\\.[0-9]{1,6})?$/D'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        try {
            $ledger->refundUsage($account, $entry, $data['operation_id'], $request->user()->id, $data['amount'], $data['reason']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['amount' => $error->getMessage()]);
        }

        return redirect()->route('billing.accounts.show', $account);
    }

    public function reverse(Request $request, BillingAccount $account, string $entry, BillingLedger $ledger): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $data = $request->validate([
            'operation_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'amount' => ['prohibited'],
        ]);
        try {
            $ledger->reverseAdjustment($account, $entry, $data['operation_id'], $request->user()->id, $data['reason']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['reason' => $error->getMessage()]);
        }

        return redirect()->route('billing.accounts.show', $account);
    }

    public function adjust(Request $request, BillingAccount $account, BillingLedger $ledger): RedirectResponse|JsonResponse
    {
        $this->authorizeAccount($request, $account);
        $data = $request->validate([
            'operation_id' => ['required', 'uuid'],
            'amount' => ['required', 'string', 'regex:/^[+-]?[0-9]{1,9}(?:\.[0-9]{1,6})?$/D'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        try {
            $ledger->postAdjustment($account, $data['operation_id'], $request->user()->id, $data['amount'], $data['reason']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['amount' => $error->getMessage()]);
        }

        return $request->routeIs('mobile.billing.*')
            ? response()->json(['saved' => true])->header('Cache-Control', 'private, no-store')
            : redirect()->route('billing.accounts.show', $account);
    }

    public function assignExtension(Request $request, BillingAccount $account): RedirectResponse|JsonResponse
    {
        $this->authorizeAccount($request, $account);
        $data = $request->validate([
            'extension_id' => ['required', 'uuid'],
            'assigned' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($account, $data): void {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            $extension = Extension::forTenant($current->tenant_id)->lockForUpdate()->find($data['extension_id']);
            if (!$extension || ($data['assigned'] && (!$current->enabled || !$extension->enabled))) {
                throw ValidationException::withMessages(['extension_id' => __('billing_accounts.extension_unavailable')]);
            }
            if ($data['assigned'] || $extension->billing_account_id === $current->id) {
                $extension->forceFill(['billing_account_id' => $data['assigned'] ? $current->id : null])->saveOrFail();
            }
        });

        return $request->routeIs('mobile.billing.*')
            ? response()->json(['saved' => true])->header('Cache-Control', 'private, no-store')
            : redirect()->route('billing.accounts.show', $account);
    }

    public function edit(Request $request, BillingAccount $account): Response
    {
        $this->authorizeAccount($request, $account);

        return $this->form($account->tenant_id, $account);
    }

    public function update(Request $request, BillingAccount $account): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $data = $this->validated($request, $account->tenant_id, true);
        DB::transaction(function () use ($account, $data) {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            if ($data['currency'] !== $current->currency
                && ($this->hasUsage($current) || bccomp($current->credit_limit ?? '0', '0', 6) !== 0
                    || bccomp($current->monthly_limit ?? '0', '0', 6) !== 0
                    || bccomp($current->daily_limit ?? '0', '0', 6) !== 0)) {
                throw ValidationException::withMessages(['currency' => __('billing_accounts.currency_in_use')]);
            }
            $this->verifyTariff($data, $current);
            $current->update($data);
        });

        return redirect()->route('billing.accounts.index')->with('success', __('messages.account_updated'));
    }

    public function updateLimits(Request $request, BillingAccount $account): JsonResponse
    {
        $this->authorizeAccount($request, $account);
        $data = $this->normalizeLimits($request->validate($this->limitRules()));
        DB::transaction(function () use ($account, $data): void {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            $current->update($data);
        });

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, BillingAccount $account): \Illuminate\Http\Response|RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        DB::transaction(function () use ($account) {
            $current = BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            if ($this->hasUsage($current)) {
                throw ValidationException::withMessages(['account' => __('billing_accounts.account_in_use')]);
            }
            $current->delete();
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('billing.accounts.index')->with('success', __('messages.account_deleted'));
    }

    private function form(string $tenant, ?BillingAccount $account = null): Response
    {
        $rates = RateTable::query()->where('enabled', true)->orderBy('name')->get(['id', 'name', 'currency']);
        $defaults = [];
        if (!$account) {
            $configured = Tenant::findOrFail($tenant)->settings['billing_default_tariffs'] ?? [];
            foreach ($rates as $rate) {
                if (($configured[$rate->currency] ?? null) === $rate->id) {
                    $defaults[$rate->currency] = $rate->id;
                }
            }
        }

        return Inertia::render('Billing/Accounts/Form', [
            'account' => $account,
            'rates' => $rates,
            'defaultTariffs' => $defaults,
            'contacts' => Contact::forTenant($tenant)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request, string $tenant, bool $updating = false): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/D'],
            ...$this->limitRules(),
            'rate_table_id' => ['nullable', 'uuid'],
            'contact_id' => ['nullable', 'uuid', Rule::exists('contacts', 'id')->where('tenant_id', $tenant)],
            'type' => $updating ? ['exclude'] : ['nullable', Rule::in(['prepaid', 'postpaid'])],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        if (!$updating && empty($data['type'])) {
            $data['type'] = 'postpaid';
        }

        return $this->normalizeLimits($data);
    }

    private function limitRules(): array
    {
        $amount = ['nullable', 'numeric', 'decimal:0,6', 'min:0', 'max:9999999999999.99'];

        return ['credit_limit' => $amount, 'daily_limit' => $amount, 'monthly_limit' => $amount];
    }

    private function normalizeLimits(array $data): array
    {
        foreach (['credit_limit', 'daily_limit', 'monthly_limit'] as $limit) {
            if (!isset($data[$limit])) {
                continue;
            }
            $amount = (string) $data[$limit];
            $stored = bcadd($amount, '0', 2);
            if (bccomp($amount, $stored, 6) !== 0) {
                throw ValidationException::withMessages([$limit => __('billing_accounts.' . str_replace('_limit', '_precision', $limit))]);
            }
            $data[$limit] = $stored;
        }
        return $data;
    }

    private function verifyTariff(array $data, ?BillingAccount $account): void
    {
        $rateId = array_key_exists('rate_table_id', $data) ? $data['rate_table_id'] : $account?->rate_table_id;
        if ($rateId === null || ($account && $rateId === $account->rate_table_id && $data['currency'] === $account->currency)) {
            return;
        }
        if (!RateTable::query()->whereKey($rateId)->where('enabled', true)->where('currency', $data['currency'])->exists()) {
            throw ValidationException::withMessages(['rate_table_id' => __('billing_accounts.rate_unavailable')]);
        }
    }

    private function hasUsage(BillingAccount $account): bool
    {
        return bccomp($account->balance ?? '0', '0', 6) !== 0 || $account->charges()->exists() || $account->ledgerEntries()->exists()
            || $account->extensions()->where('tenant_id', $account->tenant_id)->exists()
            || CallRecord::forTenant($account->tenant_id)->where('billing_account_id', $account->id)->exists()
            || DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
                ->where('billing_account_id', $account->id)->where(fn ($q) => $q->whereNull('hold_released_at')->orWhereNull('ended_at'))->exists();
    }

    private function tenantId(Request $request): string
    {
        return TenantContext::id($request, __('billing_accounts.tenant_required'), allowPlatform: !$request->routeIs('mobile.billing.*'));
    }

    private function authorizeAccount(Request $request, BillingAccount $account): void
    {
        abort_unless($account->tenant_id === $this->tenantId($request), 404);
    }
}

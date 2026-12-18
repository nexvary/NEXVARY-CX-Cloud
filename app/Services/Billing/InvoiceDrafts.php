<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InvoiceDrafts
{
    public const SETTING = 'monthly_draft_accounts';

    public const TAX_SETTING = 'invoice_tax_percent';

    public function __construct(private readonly CurrencyService $currency) {}

    public static function timezone(Tenant $tenant): string
    {
        return in_array($tenant->timezone, \DateTimeZone::listIdentifiers(), true)
            ? $tenant->timezone : config('app.timezone', 'UTC');
    }

    public static function enabled(string $tenant, string $account): bool
    {
        return in_array($account, Tenant::findOrFail($tenant)->settings[self::SETTING] ?? [], true);
    }

    public function create(string $tenant, array $data, bool $scheduled = false): ?Invoice
    {
        return DB::transaction(function () use ($tenant, $data, $scheduled): ?Invoice {
            $account = BillingAccount::forTenant($tenant)->where('enabled', true)->lockForUpdate()->findOrFail($data['account_id']);
            if ($scheduled && !self::enabled($tenant, $account->id)) {
                return null;
            }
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

            $organization = Tenant::findOrFail($tenant);
            $zone = self::timezone($organization);
            $storage = config('app.timezone', 'UTC');
            $from = CarbonImmutable::parse($data['period_from'], $zone)->startOfDay()->setTimezone($storage);
            $before = CarbonImmutable::parse($data['period_to'], $zone)->addDay()->startOfDay()->setTimezone($storage);
            $entries = DB::table('billing_ledger_entries')->where('tenant_id', $tenant)
                ->where('billing_account_id', $account->id)->where('currency', $account->currency)
                ->where('kind', 'call_debit')->where('amount', '<', 0)
                ->where('created_at', '>=', $from)->where('created_at', '<', $before)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('billing_invoice_entries')
                    ->whereColumn('billing_invoice_entries.billing_ledger_entry_id', 'billing_ledger_entries.id'));

            $summary = (clone $entries)->selectRaw('COUNT(*) AS entry_count, CAST(SUM(ABS(amount)) AS VARCHAR) AS amount')->first();
            if ((int) $summary->entry_count === 0) {
                if ($scheduled) {
                    return null;
                }
                throw ValidationException::withMessages(['period_to' => __('billing_accounts.no_invoice_debits')]);
            }
            $subtotal = $this->currency->format((string) $summary->amount, $account->currency, 2);
            $percent = $organization->settings[self::TAX_SETTING][$account->id] ?? '0.00';
            // Apply the account rate once to the rounded invoice subtotal, without altering the ledger.
            $tax = $this->currency->format(bcdiv(bcmul($subtotal, $percent, 4), '100', 6), $account->currency, 2);
            $total = bcadd($subtotal, $tax, 2);
            if (bccomp($total, '9999999999999.99', 2) > 0) {
                throw ValidationException::withMessages(['period_to' => __('billing_accounts.invoice_range')]);
            }
            $invoice = Invoice::create([
                'invoice_number' => 'DRAFT-'.Str::uuid(),
                'billing_account_id' => $account->id, 'status' => 'draft',
                'period_from' => $data['period_from'], 'period_to' => $data['period_to'],
                'subtotal' => $subtotal, 'tax' => $tax, 'total' => $total, 'currency' => $account->currency,
                'line_items' => [['kind' => 'call_debits', 'count' => (int) $summary->entry_count, 'amount' => $subtotal,
                    'tax_percent' => $percent]],
            ]);
            DB::table('billing_invoice_entries')->insertUsing(['invoice_id', 'billing_ledger_entry_id'],
                $entries->selectRaw('?, billing_ledger_entries.id', [$invoice->id]));

            return $invoice;
        });
    }
}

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
    public const ADJUSTMENTS = 'invoice_adjustments';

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

    public function issue(string $tenant, string $id, string $dueDate): Invoice
    {
        return DB::transaction(function () use ($tenant, $id, $dueDate) {
            $invoice = Invoice::whereHas('account', fn ($query) => $query->forTenant($tenant))
                ->lockForUpdate()->findOrFail($id);
            if ($invoice->status === 'issued' && $invoice->due_date === $dueDate) {
                return $invoice;
            }

            abort_unless($invoice->status === 'draft' && str_starts_with($invoice->invoice_number, 'DRAFT-'), 409);
            $account = BillingAccount::forTenant($tenant)->where('enabled', true)
                ->where('currency', $invoice->currency)->lockForUpdate()->findOrFail($invoice->billing_account_id);
            $today = now(self::timezone(Tenant::findOrFail($tenant)))->toDateString();
            if ($dueDate < max($today, $invoice->period_to->toDateString())) {
                throw ValidationException::withMessages(['due_date' => __('billing_accounts.invalid_due_date')]);
            }

            $entries = DB::table('billing_invoice_entries as links')
                ->join('billing_ledger_entries as entries', 'entries.id', '=', 'links.billing_ledger_entry_id')
                ->where('links.invoice_id', $id)->where('entries.tenant_id', $tenant)
                ->where('entries.billing_account_id', $account->id)->where('entries.currency', $invoice->currency)
                ->where('entries.kind', 'call_debit')->where('entries.amount', '<', 0)
                ->selectRaw('COUNT(*) AS n, CAST(SUM(ABS(entries.amount)) AS VARCHAR) AS amount')->first();
            $scale = $invoice->minor_units ?? 2;
            $item = $invoice->line_items[0] ?? [];
            $percent = $item['tax_percent'] ?? '';
            $gross = $this->currency->format((string) ($entries->amount ?? '0'), $invoice->currency, $scale);
            $terms = $item['adjustments'] ?? null;
            [$net, $snapshot] = $this->adjust($gross, $terms, $invoice->currency, $scale);
            abort_unless(($terms === null || (count($snapshot) === count($terms)
                && collect($snapshot)->every(fn ($value, $key) => ($terms[$key] ?? null) === $value))) && $net === $invoice->subtotal, 409);
            abort_unless(count($invoice->line_items ?? []) === 1 && ($item['kind'] ?? null) === 'call_debits'
                && ($item['amount'] ?? null) === $invoice->subtotal && is_string($percent)
                && preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D', $percent) && bccomp($percent, '100', 2) <= 0
                && $this->tax($invoice->subtotal, $percent, $invoice->currency, $scale) === $invoice->tax
                && DB::table('billing_invoice_entries')->where('invoice_id', $id)->count() === (int) $entries->n
                && $entries->n > 0 && (int) $entries->n === ($item['count'] ?? null)
                && bcadd($invoice->subtotal, $invoice->tax, $scale) === $invoice->total, 409);

            // The immutable primary key keeps retries stable across transaction rollbacks.
            $invoice->invoice_number = 'INV-'.$invoice->id;
            $invoice->due_date = $dueDate;
            $invoice->status = 'issued';
            $invoice->save();

            return $invoice;
        }, 3);
    }

    public function create(string $tenant, array $data, bool $scheduled = false): ?Invoice
    {
        return DB::transaction(function () use ($tenant, $data, $scheduled): ?Invoice {
            $account = BillingAccount::forTenant($tenant)->where('enabled', true)->lockForUpdate()->findOrFail($data['account_id']);
            if ($scheduled && ! self::enabled($tenant, $account->id)) {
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
            $scale = $this->currency->minorUnits($account->currency);
            $subtotal = $this->currency->format((string) $summary->amount, $account->currency, $scale);
            [$subtotal, $snapshot] = $this->adjust($subtotal, $organization->settings[self::ADJUSTMENTS][$account->id] ?? null,
                $account->currency, $scale);
            $percent = $organization->settings[self::TAX_SETTING][$account->id] ?? '0.00';
            // Apply the account rate once to the rounded invoice subtotal, without altering the ledger.
            $tax = $this->tax($subtotal, $percent, $account->currency, $scale);
            $total = bcadd($subtotal, $tax, $scale);
            if (bccomp($total, '9999999999999.9999', 4) > 0) {
                throw ValidationException::withMessages(['period_to' => __('billing_accounts.invoice_range')]);
            }
            $invoice = Invoice::create([
                'invoice_number' => 'DRAFT-'.Str::uuid(),
                'billing_account_id' => $account->id, 'status' => 'draft',
                'period_from' => $data['period_from'], 'period_to' => $data['period_to'],
                'minor_units' => $scale, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $total, 'currency' => $account->currency,
                'line_items' => [['kind' => 'call_debits', 'count' => (int) $summary->entry_count, 'amount' => $subtotal,
                    'tax_percent' => $percent] + ($snapshot ? ['adjustments' => $snapshot] : [])],
            ]);
            DB::table('billing_invoice_entries')->insertUsing(['invoice_id', 'billing_ledger_entry_id'],
                $entries->selectRaw('?, billing_ledger_entries.id', [$invoice->id]));

            return $invoice;
        });
    }

    // Both percentages use the rounded gross. Round each component once before computing tax.
    private function adjust(string $gross, mixed $terms, string $currency, int $scale): array
    {
        if ($terms === null) {
            return [$gross, null];
        }
        abort_unless(is_array($terms) && is_string($terms['actor'] ?? null) && $terms['actor'] !== '', 409);
        $snapshot = ['gross' => $gross, 'actor' => $terms['actor']];
        foreach (['discount', 'surcharge'] as $key) {
            $rate = $terms[$key] ?? null;
            abort_unless(is_string($rate) && preg_match('/^[0-9]{1,3}[.][0-9]{2}$/D', $rate)
                && bccomp($rate, '100', 2) <= 0, 409);
            $snapshot[$key] = $rate;
            $snapshot[$key.'_amount'] = $this->tax($gross, $rate, $currency, $scale);
        }
        $net = bcadd(bcsub($gross, $snapshot['discount_amount'], $scale), $snapshot['surcharge_amount'], $scale);

        return [$net, $snapshot];
    }

    private function tax(string $subtotal, string $percent, string $currency, int $scale): string
    {
        return $this->currency->format(bcdiv(bcmul($subtotal, $percent, 6), '100', 8), $currency, $scale);
    }
}

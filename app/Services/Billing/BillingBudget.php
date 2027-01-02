<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

class BillingBudget
{
    public function reserved(BillingAccount $account): string
    {
        // Keep the decimal aggregate in the database's exact representation.
        $held = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->whereNull('hold_released_at')
            ->selectRaw('CAST(COALESCE(SUM(reserved_amount), 0) AS VARCHAR) AS total')->first()->total;

        return bcadd((string) $held, '0', 6);
    }

    public function assess(BillingAccount $account, bool $includePeriods = false): array
    {
        $storage = config('app.timezone', 'UTC');
        $timezone = Tenant::query()->whereKey($account->tenant_id)->value('timezone');
        if (!is_string($timezone) || !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $timezone = $storage;
        }
        $start = CarbonImmutable::now($timezone)->startOfDay();
        $debits = $account->ledgerEntries()->where('tenant_id', $account->tenant_id)
            ->where('currency', $account->currency)->where('kind', 'call_debit')->where('amount', '<', 0)
            ->where('created_at', '<', $start->addDay()->setTimezone($storage));
        $sum = static function (CarbonImmutable $from) use ($debits, $storage): string {
            $total = (clone $debits)->where('created_at', '>=', $from->setTimezone($storage))
                ->selectRaw('CAST(COALESCE(SUM(ABS(amount)), 0) AS VARCHAR) AS spend')->first();

            return bcadd((string) $total->spend, '0', 6);
        };
        $spend = $sum($start);
        $periods = [];
        if ($includePeriods || $account->monthly_limit !== null) {
            $periods['monthly_spend'] = $sum($start->startOfMonth());
        }
        if ($includePeriods) {
            $periods['weekly_spend'] = $sum($start->startOfWeek(CarbonImmutable::MONDAY));
            $periods['reserved'] = $this->reserved($account);
            $periods['depletion_days'] = null;
            $from = $start->subDays(7);
            $funds = match (true) {
                $account->type === 'prepaid' => $account->balance,
                $account->credit_limit !== null => bcadd($account->balance, $account->credit_limit, 6),
                default => null,
            };
            if ($account->enabled && $funds !== null) {
                $available = bcsub($funds, $periods['reserved'], 6);
                if (bccomp($available, '0', 6) <= 0) {
                    $periods['depletion_days'] = '0.00';
                } elseif ($account->created_at && $account->created_at->lte($from)) {
                    // Exclude today's incomplete local day, including across DST changes.
                    $week = bcsub($sum($from), $spend, 6);
                    if (bccomp($week, '0', 6) > 0) {
                        $periods['depletion_days'] = bcdiv(bcmul($available, '7', 6), $week, 2);
                    }
                }
            }
        }
        $balance = $account->balance ?? '0.000000';

        $status = match (true) {
            !$account->enabled => 'disabled',
            $account->type === 'prepaid' && bccomp($balance, '0', 6) <= 0 => 'prepaid',
            $account->type === 'postpaid' && $account->credit_limit !== null
                && bccomp($balance, bcsub('0', $account->credit_limit, 6), 6) <= 0 => 'credit',
            $account->daily_limit !== null && bccomp($spend, $account->daily_limit, 6) >= 0 => 'daily',
            $account->monthly_limit !== null && bccomp($periods['monthly_spend'], $account->monthly_limit, 6) >= 0 => 'monthly',
            default => 'within',
        };

        return ['status' => $status, 'daily_spend' => $spend, 'timezone' => $timezone] + $periods;
    }

    private function lineFunded(BillingAccount $account, Extension $line, string $amount, string $timezone,
        ?string $excludeCallUuid = null): bool
    {
        if ($line->tenant_id !== $account->tenant_id || $line->limit_account_id !== $account->id
            || $line->limit_currency !== $account->currency) {
            return false;
        }
        $start = CarbonImmutable::now($timezone)->startOfDay();
        $storage = config('app.timezone', 'UTC');
        $spent = DB::table('billing_ledger_entries as e')
            ->join('call_charges as ch', 'ch.id', '=', 'e.call_charge_id')
            ->join('call_records as c', 'c.id', '=', 'ch.call_record_id')
            ->where('e.tenant_id', $account->tenant_id)->where('c.tenant_id', $account->tenant_id)
            ->where('e.billing_account_id', $account->id)->where('ch.billing_account_id', $account->id)
            ->where('c.extension_id', $line->id)->where('e.currency', $account->currency)
            ->where('e.kind', 'call_debit')->where('e.amount', '<', 0)
            ->where('e.created_at', '>=', $start->setTimezone($storage))
            ->where('e.created_at', '<', $start->addDay()->setTimezone($storage))
            ->selectRaw('CAST(COALESCE(SUM(ABS(e.amount)), 0) AS VARCHAR) AS total')->first()->total;
        $held = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->where('extension_id', $line->id)->whereNull('hold_released_at')
            ->when($excludeCallUuid !== null, fn ($query) => $query->where('call_uuid', '!=', $excludeCallUuid))
            ->selectRaw('CAST(COALESCE(SUM(reserved_amount), 0) AS VARCHAR) AS total')->first()->total;

        return bccomp(bcadd(bcadd($spent, $held, 6), $amount, 6), $line->daily_spending_limit, 6) <= 0;
    }

    public function funded(BillingAccount $account, string $amount, ?Extension $line = null,
        ?string $excludeCallUuid = null): bool
    {
        $heldQuery = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->whereNull('hold_released_at')
            ->when($excludeCallUuid !== null, fn ($query) => $query->where('call_uuid', '!=', $excludeCallUuid));
        $held = (string) $heldQuery->selectRaw('CAST(COALESCE(SUM(reserved_amount), 0) AS VARCHAR) AS total')->first()->total;
        $required = bcadd((string) $held, $amount, 6);
        $available = match (true) {
            $account->type === 'prepaid' => $account->balance,
            $account->credit_limit !== null => bcadd($account->balance, $account->credit_limit, 6),
            default => null,
        };
        if (!$account->enabled || bccomp($amount, '0', 6) < 0 || !CallPricing::fits($amount)
            || !CallPricing::fits(bcsub($account->balance, $required, 6))) {
            return false;
        }
        $usage = $this->assess($account);

        return ($line?->daily_spending_limit === null || $this->lineFunded(
            $account, $line, $amount, $usage['timezone'], $excludeCallUuid
        ))
            && ($available === null || bccomp($available, $required, 6) >= 0)
            && ($account->daily_limit === null || bccomp(bcadd($usage['daily_spend'], $required, 6), $account->daily_limit, 6) <= 0)
            && ($account->monthly_limit === null || bccomp(bcadd($usage['monthly_spend'], $required, 6), $account->monthly_limit, 6) <= 0);
    }
}

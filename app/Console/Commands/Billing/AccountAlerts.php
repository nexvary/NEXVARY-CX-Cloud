<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Services\Billing\BillingAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AccountAlerts extends Command
{
    protected $signature = 'nexvary:billing:alerts {tenant?} {account?} {currency?} {low?} {hourly?}';
    protected $description = 'Refresh in-app billing alerts or configure both thresholds (amount or off)';

    public function handle(BillingAlerts $alerts): int
    {
        if ($this->argument('tenant') === null) {
            BillingAccount::whereNotNull('alert_currency')->select(['id', 'tenant_id'])->eachById(function ($row) use ($alerts) {
                DB::transaction(function () use ($alerts, $row) {
                    $current = BillingAccount::forTenant($row->tenant_id)->lockForUpdate()->find($row->id);
                    if ($current) {
                        $alerts->evaluate($current);
                    }
                });
            });

            return self::SUCCESS;
        }
        $tenant = $this->argument('tenant');
        $id = $this->argument('account');
        $currency = $this->argument('currency');
        $low = $this->argument('low');
        $hourly = $this->argument('hourly');
        $valid = static fn ($value) => is_string($value) && ($value === 'off' || preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,6})?$/D', $value));
        if (!Str::isUuid($tenant) || !Str::isUuid($id) || !$valid($low) || !$valid($hourly)
            || ($hourly !== 'off' && bccomp($hourly, '0', 6) <= 0)) {
            return self::INVALID;
        }

        return DB::transaction(function () use ($alerts, $tenant, $currency, $id, $low, $hourly) {
            $account = BillingAccount::forTenant($tenant)->where('currency', $currency)->lockForUpdate()->find($id);
            if (!$account) {
                return self::FAILURE;
            }
            $account->forceFill([
                'alert_currency' => $hourly === 'off' && $low === 'off' ? null : $currency,
                'low_threshold' => $low === 'off' ? null : $low,
                'hourly_threshold' => $hourly === 'off' ? null : $hourly,
            ])->saveOrFail();
            $alerts->evaluate($account);

            return self::SUCCESS;
        });
    }
}

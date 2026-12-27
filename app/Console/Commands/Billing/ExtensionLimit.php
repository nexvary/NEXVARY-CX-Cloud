<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ExtensionLimit extends Command
{
    protected $signature = 'nexvary:billing:extension-limit {tenant} {extension} {account} {currency} {amount : Daily cap or clear}';
    protected $description = 'Set an account-bound daily call spending limit on an extension';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        $extension = $this->argument('extension');
        $account = $this->argument('account');
        $amount = $this->argument('amount');
        $currency = strtoupper($this->argument('currency'));
        if (!Str::isUuid($tenant) || !Str::isUuid($extension) || !Str::isUuid($account)
            || !preg_match('/^[A-Z]{3}$/D', $currency)
            || ($amount !== 'clear' && !preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,6})?$/D', $amount))) {
            return self::INVALID;
        }

        return DB::transaction(function () use ($tenant, $extension, $account, $amount, $currency) {
            $org = Tenant::query()->lockForUpdate()->find($tenant);
            $owner = BillingAccount::forTenant($tenant)->where('currency', $currency)->lockForUpdate()->find($account);
            $line = Extension::forTenant($tenant)->where('billing_account_id', $account)->lockForUpdate()->find($extension);
            if (!$org || !$owner || !$line || ($amount !== 'clear' && !($org->settings['outbound_policy']['reserve_spending'] ?? false))) {
                $this->error('Verify tenant, assigned account, currency and spending reservations.');

                return self::FAILURE;
            }
            $line->forceFill([
                'daily_spending_limit' => $amount === 'clear' ? null : $amount,
                'limit_currency' => $amount === 'clear' ? null : $currency,
                'limit_account_id' => $amount === 'clear' ? null : $owner->id,
            ])->saveOrFail();

            return self::SUCCESS;
        });
    }
}

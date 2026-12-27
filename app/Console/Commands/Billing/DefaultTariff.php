<?php

namespace App\Console\Commands\Billing;

use App\Models\RateTable;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DefaultTariff extends Command
{
    protected $signature = 'nexvary:billing:default-tariff {tenant} {currency} {table : Enabled rate table UUID or clear}';
    protected $description = 'Select the suggested tariff for new billing accounts without repricing existing accounts';

    public function handle(): int
    {
        $tenantId = $this->argument('tenant');
        $currency = strtoupper($this->argument('currency'));
        $table = $this->argument('table');
        if (!Str::isUuid($tenantId) || !preg_match('/^[A-Z]{3}$/D', $currency)
            || ($table !== 'clear' && !Str::isUuid($table))) {
            return self::INVALID;
        }

        return DB::transaction(function () use ($tenantId, $currency, $table) {
            $tenant = Tenant::query()->lockForUpdate()->find($tenantId);
            if (!$tenant) {
                $this->error('Unknown tenant.');

                return self::FAILURE;
            }
            $settings = $tenant->settings ?? [];
            if ($table === 'clear') {
                unset($settings['billing_default_tariffs'][$currency]);
            } else {
                $rate = RateTable::where('enabled', true)->where('currency', $currency)->find($table);
                if (!$rate) {
                    $this->error('An enabled tariff in this currency is required.');

                    return self::FAILURE;
                }
                $settings['billing_default_tariffs'][$currency] = $rate->id;
            }
            $tenant->settings = $settings;
            $tenant->saveOrFail();

            return self::SUCCESS;
        });
    }
}

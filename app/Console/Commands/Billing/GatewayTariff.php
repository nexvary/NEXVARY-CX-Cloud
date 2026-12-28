<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Models\RateTable;
use App\Models\Trunk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GatewayTariff extends Command
{
    protected $signature = 'nexvary:billing:gateway-tariff {tenant} {account} {source} {gateway} {table} {start} {end} {--fit-balance}';

    protected $description = 'Schedule one retail table for a gateway and effective line tariff, UTC YYYY-MM-DDTHH:MM';

    public function handle(): int
    {
        foreach (['tenant', 'account', 'source', 'gateway', 'table'] as $key) {
            if (!Str::isUuid($this->argument($key))) {
                return self::INVALID;
            }
        }
        foreach (['start', 'end'] as $key) {
            $raw = $this->argument($key);
            $at = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, new \DateTimeZone('UTC'));
            if (!$at || $at->format('Y-m-d\TH:i') !== $raw) {
                return self::INVALID;
            }
            $times[$key] = $at;
        }
        if ($times['start'] >= $times['end']) {
            return self::INVALID;
        }

        return DB::transaction(function () use ($times) {
            $tenant = $this->argument('tenant');
            $account = BillingAccount::forTenant($tenant)->where('enabled', true)
                ->lockForUpdate()->find($this->argument('account'));
            if (!$account || !$account->rateTable?->enabled || $account->rateTable->currency !== $account->currency
                || !Trunk::forTenant($tenant)->where('enabled', true)->whereNull('deleted_at')->whereKey($this->argument('gateway'))->exists()
                || $times['start'] <= now('UTC')) {
                return self::FAILURE;
            }
            foreach (['source', 'table'] as $key) {
                if (!RateTable::where('enabled', true)->where('currency', $account->currency)
                    ->whereKey($this->argument($key))->exists()) {
                    return self::FAILURE;
                }
            }
            $scope = [
                'tenant_id' => $tenant, 'billing_account_id' => $account->id,
                'source_table_id' => $this->argument('source'), 'trunk_id' => $this->argument('gateway'),
            ];
            if (DB::table('gateway_retail_windows')->where($scope)->where('starts_at', '<', $times['end'])
                ->where('ends_at', '>', $times['start'])->exists()) {
                return self::FAILURE;
            }
            DB::table('gateway_retail_windows')->insert($scope + [
                'id' => (string) Str::uuid(), 'rate_table_id' => $this->argument('table'),
                'fit_balance' => $this->option('fit-balance'), 'created_at' => now('UTC'),
                'starts_at' => $times['start'], 'ends_at' => $times['end'],
            ]);

            return self::SUCCESS;
        }, 3);
    }
}

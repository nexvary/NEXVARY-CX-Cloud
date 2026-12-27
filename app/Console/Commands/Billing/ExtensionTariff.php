<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\RateTable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ExtensionTariff extends Command
{
    protected $signature = 'nexvary:billing:extension-tariff {tenant} {extension} {account} {table : UUID or clear}';
    protected $description = 'Override a line tariff on its existing account from the next UTC second';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        $extension = $this->argument('extension');
        $account = $this->argument('account');
        $table = $this->argument('table');
        if (!Str::isUuid($tenant) || !Str::isUuid($extension) || !Str::isUuid($account)
            || ($table !== 'clear' && !Str::isUuid($table))) {
            return self::INVALID;
        }

        return DB::transaction(function () use ($tenant, $extension, $account, $table) {
            $owner = BillingAccount::forTenant($tenant)->lockForUpdate()->find($account);
            if (!$owner || !Extension::forTenant($tenant)->where('billing_account_id', $account)
                ->whereKey($extension)->lockForUpdate()->first()) {
                $this->error('Line and account do not match.');

                return self::FAILURE;
            }
            if ($table !== 'clear' && (!$owner->enabled || !$owner->rateTable?->enabled
                || $owner->rateTable->currency !== $owner->currency
                || !RateTable::where('enabled', true)->where('currency', $owner->currency)->whereKey($table)->exists())) {
                $this->error('An active account and compatible tariffs are required.');

                return self::FAILURE;
            }
            $scope = ['tenant_id' => $tenant, 'billing_account_id' => $account, 'extension_id' => $extension];
            $at = now('UTC')->addSecond()->startOfSecond();
            $last = DB::table('extension_tariff_events')->where($scope)->latest('effective_at')->first();
            $target = $table === 'clear' ? null : $table;
            if ($last?->rate_table_id === $target) {
                return self::SUCCESS;
            }
            if ($last && $last->effective_at >= $at->toDateTimeString()) {
                $this->error('An earlier change is still pending.');

                return self::FAILURE;
            }
            DB::table('extension_tariff_events')->insert($scope + [
                'id' => (string) Str::uuid(), 'rate_table_id' => $target, 'effective_at' => $at,
            ]);
            $this->info('Effective '.$at->toIso8601String());

            return self::SUCCESS;
        });
    }
}

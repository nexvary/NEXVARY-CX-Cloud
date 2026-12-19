<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Models\Tenant;
use App\Services\Billing\InvoiceDrafts;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class MonthlyDrafts extends Command
{
    protected $signature = 'nexvary:billing:monthly-drafts';
    protected $description = 'Draft last month from posted debits for opted-in accounts only';

    public function handle(InvoiceDrafts $drafts): int
    {
        $instant = now()->toImmutable();
        $failed = 0;
        foreach (Tenant::where('status', 'active')->lazyById(100) as $tenant) {
            $from = $instant->setTimezone(InvoiceDrafts::timezone($tenant))->startOfMonth()->subMonth();
            $ids = $tenant->settings[InvoiceDrafts::SETTING] ?? [];
            if (!$ids) {
                continue;
            }
            foreach (BillingAccount::forTenant($tenant->id)->where('enabled', true)->whereIn('id', $ids)->lazyById() as $account) {
                try {
                    $drafts->create($tenant->id, [
                        'account_id' => $account->id, 'period_from' => $from->toDateString(),
                        'period_to' => $from->copy()->endOfMonth()->toDateString(),
                    ], true);
                } catch (ValidationException) {
                    $failed++;
                }
            }
        }
        if ($failed) {
            $this->error("Accounts requiring invoice review: {$failed}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

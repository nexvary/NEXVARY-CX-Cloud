<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Models\Scopes\TenantScope;
use App\Services\Billing\RatingEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RateAccount extends Command
{
    protected $signature = 'nexvary:billing:rate-account {account : UUID of the billing account}';

    protected $description = 'Post rating ledger entries for finalized calls already linked to a billing account';

    public function handle(RatingEngine $rating): int
    {
        $id = $this->argument('account');
        $account = Str::isUuid($id)
            ? BillingAccount::withoutGlobalScope(TenantScope::class)->find($id)
            : null;
        if (!$account?->tenant_id || !$account->enabled) {
            $this->error('An enabled, tenant-owned billing account is required.');

            return self::FAILURE;
        }

        $count = $rating->rateUnratedCalls($account);
        $this->info("Posted {$count} new rating ledger entries.");

        return self::SUCCESS;
    }
}

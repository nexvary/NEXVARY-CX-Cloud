<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\RatingEngine;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (gethostname() !== 'cx-managed-lab' || DB::connection()->getDatabaseName() !== 'nexvary_cx_clean_rehearsal' || ! app()->environment('testing')) {
    exit(2);
}
$tenant = Tenant::factory()->create();
$table = RateTable::create(['name' => 'Concurrency', 'currency' => 'GBP', 'enabled' => true]);
$table->rates()->create(['prefix' => '44', 'rate_per_minute' => '1.2', 'billing_increment' => 1, 'minimum_duration' => 1]);
$account = BillingAccount::create(['name' => 'Concurrency', 'currency' => 'GBP', 'enabled' => true, 'balance' => '100', 'tenant_id' => $tenant->id, 'rate_table_id' => $table->id]);
$uuid = (string) Str::uuid();
CallRecord::create(['tenant_id' => $tenant->id, 'billing_account_id' => $account->id, 'uuid' => $uuid, 'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+44222', 'started_at' => '2026-12-03 09:00:00', 'ended_at' => '2026-12-03 09:01:00', 'duration_seconds' => 60, 'billable_seconds' => 60]);
app(RatingEngine::class)->rateUnratedCalls($account);
$day = now()->toDateString();
app(InvoiceDrafts::class)->create($tenant->id, ['account_id' => $account->id, 'period_from' => $day, 'period_to' => $day]);

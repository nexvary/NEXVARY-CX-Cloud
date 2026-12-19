<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci') || count($argv) !== 3 || !Str::isUuid($argv[1]) || !Str::isUuid($argv[2])) {
    throw new RuntimeException('The tariff fixture requires two SIP call UUIDs on an isolated test application.');
}

foreach ([
    ['a', $argv[1], 'GBP', '0.012345', '0.000001', 0, 12, '0.002470'],
    ['b', $argv[2], 'USD', '0.010001', '0.000002', 25, 25, '0.004169'],
] as [$suffix, $uuid, $currency, $price, $fee, $minimum, $expectedSeconds, $expectedAmount]) {
    $tenant = Tenant::where('slug', "ci-tenant-{$suffix}")->firstOrFail();
    $call = null;
    for ($attempt = 0; $attempt < 30 && !$call; $attempt++) {
        $call = CallRecord::forTenant($tenant->id)->where('uuid', $uuid)->first();
        if (!$call) {
            usleep(200_000);
        }
    }

    if (!$call || !$call->ended_at || $call->billing_account_id || $call->rated ||
        $call->billable_seconds < 7 || $call->billable_seconds > 12) {
        throw new RuntimeException("No eligible FreeSWITCH CDR matched tenant {$suffix} and its SIP call UUID.");
    }

    DB::beginTransaction();
    try {
        $tariff = RateTable::create(['name' => "Synthetic live {$currency} tariff", 'currency' => $currency, 'enabled' => true]);
        foreach ([['1', '0.100000', true], ['100', $price, true], ['1001', '0.900000', false]] as [$prefix, $amount, $enabled]) {
            DB::table('rates')->insert([
                'id' => (string) Str::uuid(), 'rate_table_id' => $tariff->id, 'prefix' => $prefix,
                'rate_per_minute' => $amount, 'connection_fee' => $fee, 'enabled' => $enabled,
                'billing_increment' => 6, 'minimum_duration' => $minimum,
            ]);
        }
        $account = BillingAccount::create([
            'tenant_id' => $tenant->id, 'rate_table_id' => $tariff->id, 'name' => "Synthetic {$currency} account",
            'currency' => $currency, 'enabled' => true,
        ]);
        $call->update(['billing_account_id' => $account->id]);
        $engine = $app->make(RatingEngine::class);

        if ($engine->rateUnratedCalls($account) !== 1 || $engine->rateUnratedCalls($account) !== 0) {
            throw new RuntimeException('The billing command path did not post exactly one charge.');
        }

        $charge = DB::table('call_charges')->where('call_record_id', $call->id)->sole();
        if ($charge->prefix_matched !== '100' || $charge->currency !== $currency ||
            (int) $charge->billable_seconds !== $expectedSeconds || (string) $charge->amount !== $expectedAmount) {
            throw new RuntimeException("The live charge did not match the configured {$currency} tariff and rounding policy.");
        }

        printf("Tenant %s: live CDR %d s, prefix %s, billed %d s, %s %s.\n", $suffix,
            $call->billable_seconds, $charge->prefix_matched, $charge->billable_seconds, $currency, $charge->amount);
    } finally {
        DB::rollBack();
    }
}

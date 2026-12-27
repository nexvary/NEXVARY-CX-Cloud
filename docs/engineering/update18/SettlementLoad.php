<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

it('replays ten thousand synthetic settlements exactly once', function () {
    if (!app()->environment("testing") || DB::connection()->getDatabaseName() !== "cx18load_test" || DB::table("call_records")->exists()) {
        throw new RuntimeException("Requires a fresh cx18load_test laboratory database");
    }
    $tenant = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Synthetic GBP tariff', 'currency' => 'GBP', 'enabled' => true]);
    $account = BillingAccount::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic account', 'currency' => 'GBP', 'balance' => '100.000000',
        'rate_table_id' => $table->id, 'enabled' => true,
    ]);
    foreach (['1' => '0.060000', '1202' => '0.012345'] as $prefix => $amount) {
        DB::table('rates')->insert([
            'id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => $prefix,
            'rate_per_minute' => $amount, 'connection_fee' => '0.000001', 'billing_increment' => 6,
        ]);
    }
    DB::disableQueryLog();
    $ids = [];
    for ($block = 0; $block < 100; $block++) {
        $batch = [];
        for ($i = 0; $i < 1000; $i++) {
            $uuid = (string) Str::uuid();
            if ($block < 10) {
                $ids[] = $uuid;
            }
            $batch[] = [
                'id' => (string) Str::uuid(), 'uuid' => $uuid, 'tenant_id' => $tenant->id,
                'billing_account_id' => $account->id, 'direction' => 'outbound',
                'caller_id_number' => '1001', 'destination_number' => '+12025550100',
                'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable' => $block < 10,
                'duration_seconds' => 60, 'billable_seconds' => $block < 10 ? 7 : 0,
            ];
        }
        CallRecord::insert($batch);
    }
    DB::statement("ANALYZE call_records");
    expect(CallRecord::forTenant($tenant->id)->count())->toBe(100000);
    $engine = app(RatingEngine::class);
    for ($pass = 0; $pass < 2; $pass++) {
        foreach ($ids as $id) {
            $engine->settleReservation($tenant->id, $account->id, $id);
        }
        expect($account->refresh()->balance)->toBe('75.300000')
            ->and($account->ledgerEntries()->where('kind', 'call_debit')->count())->toBe(10000)
            ->and(DB::table('call_charges')->count())->toBe(10000);
    }
});

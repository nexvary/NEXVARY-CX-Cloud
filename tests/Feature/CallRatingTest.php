<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('posts a single precise charge for a finalized answered tenant call', function () {
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Synthetic GBP tariff', 'currency' => 'GBP', 'enabled' => true]);
    $account = BillingAccount::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic account', 'currency' => 'GBP',
        'rate_table_id' => $table->id, 'enabled' => true,
    ]);
    foreach (['1' => '0.060000', '1202' => '0.012345'] as $prefix => $amount) {
        DB::table('rates')->insert([
            'id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => $prefix,
            'rate_per_minute' => $amount, 'connection_fee' => '0.000001', 'billing_increment' => 6,
        ]);
    }
    $makeCall = fn ($tenantId, $ended, $answeredSeconds) => CallRecord::create([
        'uuid' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+12025550100',
        'started_at' => now()->subMinute(), 'ended_at' => $ended,
        'duration_seconds' => 60, 'billable_seconds' => $answeredSeconds,
    ]);
    $call = $makeCall($tenant->id, now(), 7);
    $makeCall($tenant->id, null, 7);
    $makeCall($tenant->id, now(), 0);
    $makeCall($foreign->id, now(), 7);

    $engine = app(RatingEngine::class);
    $this->artisan('nexvary:billing:rate-account', ['account' => $account->id])
        ->expectsOutput('Posted 1 new rating ledger entries.')->assertSuccessful();
    expect($engine->rateUnratedCalls($account))->toBe(0);
    $charge = DB::table('call_charges')->sole();
    expect($charge->call_record_id)->toBe($call->id)->and($charge->prefix_matched)->toBe('1202')
        ->and((int) $charge->billable_seconds)->toBe(12)
        ->and((string) $charge->amount)->toBe('0.002470')->and($charge->currency)->toBe('GBP');
    expect((bool) $call->fresh()->rated)->toBeTrue();
});

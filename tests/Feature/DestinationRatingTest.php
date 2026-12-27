<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\OutboundDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('settles equivalent national, international and plus forms and applies explicit portability overrides', function () {
    $owner = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Lab destinations', 'currency' => 'GBP', 'enabled' => true]);
    $account = BillingAccount::create([
        'tenant_id' => $owner->id, 'name' => 'Lab', 'currency' => 'GBP', 'balance' => '10.000000',
        'rate_table_id' => $table->id, 'enabled' => true,
    ]);
    // Explicit routing catalog. The exact number is a synthetic port from mobile to fixed.
    $catalog = [
        ['1', 'NANP default', '0.19'], ['1242', 'Bahamas', '0.21'],
        ['44', 'UK default', '0.30'], ['4420', 'UK fixed', '0.10'],
        ['447', 'UK mobile', '0.20'], ['447700900002', 'UK ported fixed', '0.10'],
    ];
    foreach ($catalog as [$prefix, $name, $price]) {
        $rate = $table->rates()->create(['prefix' => $prefix, 'destination_name' => $name, 'rate_per_minute' => $price,
            'billing_increment' => 60, 'minimum_duration' => 30, 'enabled' => true]);
        expect($rate->fresh()->description)->toBe($name)->and($rate->fresh()->destination_name)->toBe($name);
    }
    $engine = app(RatingEngine::class);
    expect($engine->quote($account, '+12425550100', 31)['amount'])->toBe('0.210000')
        ->and($engine->quote($account, '+12025550100', 31)['amount'])->toBe('0.190000')
        ->and($engine->quote($account, '+9995550100', 31))->toBeNull();
    $rules = [
        (object) ['pattern' => '00([1-9][0-9]+)', 'replace' => '+$1'],
        (object) ['pattern' => '0([1-9][0-9]+)', 'replace' => '+44$1'],
    ];
    foreach ([
        ['02079460000', '+442079460000', '4420', '0.100000'],
        ['00442079460000', '+442079460000', '4420', '0.100000'],
        ['+442079460000', '+442079460000', '4420', '0.100000'],
        ['07700900001', '+447700900001', '447', '0.200000'],
        ['07700900002', '+447700900002', '447700900002', '0.100000'],
        ['+447700900003', '+447700900003', '447', '0.200000'],
    ] as [$dial, $expected, $prefix, $amount]) {
        $destination = OutboundDestination::translate($dial, $rules);
        expect($destination)->toBe($expected);
        $call = CallRecord::create([
            'uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
            'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => $destination,
            'started_at' => now()->subSeconds(31), 'ended_at' => now(),
            'duration_seconds' => 31, 'billable_seconds' => 31,
        ]);
        $engine->settleReservation($owner->id, $account->id, $call->uuid);
        $charge = DB::table('call_charges')->where('call_record_id', $call->id)->sole();
        expect($charge->prefix_matched)->toBe($prefix)->and($charge->amount)->toBe($amount);
    }
    expect($account->fresh()->balance)->toBe('9.200000');
});

<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\OutboundAdmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('selects gateway windows after line policy and freezes a one-second affordable hold', function () {
    $this->freezeSecond();
    $tenant = Tenant::factory()->create(['settings' => ['outbound_policy' => [
        'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    foreach (['0.15', '0.60', '1.20'] as $price) {
        $table = RateTable::create(['name' => 'Retail '.$price, 'currency' => 'GBP', 'enabled' => true]);
        $table->rates()->create(['prefix' => '4', 'rate_per_minute' => '4.00']);
        $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $price, 'minimum_duration' => 1, 'billing_increment' => 1]);
        $tables[] = $table;
    }
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Prepaid', 'type' => 'prepaid',
        'currency' => 'GBP', 'balance' => '0.01', 'rate_table_id' => $tables[0]->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '101',
        'billing_account_id' => $account->id, 'enabled' => true]);
    $scope = ['tenant' => $tenant->id, 'account' => $account->id, 'source' => $tables[0]->id,
        'start' => now('UTC')->addMinute()->format('Y-m-d\TH:i'),
        'end' => now('UTC')->addMinutes(5)->format('Y-m-d\TH:i'), '--fit-balance' => true];
    foreach ([1, 2] as $i) {
        $gw[$i] = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Transit '.$i, 'sip_host' => 'example.test',
            'auth_mode' => 'ip', 'enabled' => true])->id;
        $args = $scope + ['gateway' => $gw[$i], 'table' => $tables[$i]->id];
        $this->artisan('nexvary:billing:gateway-tariff', $args)->assertSuccessful();
        $this->artisan('nexvary:billing:gateway-tariff', $args)->assertFailed();
    }
    $rating = app(RatingEngine::class);
    $review = fn ($id) => $rating->retailReview($line, '+44222', null, $id);
    expect($review($gw[1])['estimate'])->toBe('0.150000 GBP');
    $this->travel(2)->minutes();
    expect($review($gw[1])['estimate'])->toBe('0.600000 GBP')
        ->and($review($gw[2])['estimate'])->toBe('1.200000 GBP')
        ->and($review(null))->toBeNull()
        ->and($rating->affordableSeconds($line, '+44222', 60, $gw[1]))->toBe(1)
        ->and($rating->affordableSeconds($line, '+44222', 60, $gw[2]))->toBe(0)
        ->and($rating->retailReview($line, '+44222', 60, $gw[1])['affordableSeconds'])->toBe(1)
        ->and($rating->retailReview($line, '+44222', 60, $gw[2]))->toBe(['error' => 'spending_unavailable']);
    $uuid = (string) Str::uuid();
    $admit = fn ($id, $gateway) => app(OutboundAdmission::class)->admit($tenant->id, $id, $tenant->sipDomain(),
        $line->number, '+44222', intent: ['voice', $gateway]);
    expect($admit($uuid, $gw[1]))->toBe(1)
        ->and($admit($uuid, $gw[2]))->toBe('duplicate')
        ->and($admit((string) Str::uuid(), $gw[1]))->toBe('spending');
    $hold = DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->sole();
    expect(json_decode($hold->rate, true)['maximum_seconds'])->toBe(1);
    $call = new CallRecord(['tenant_id' => $tenant->id, 'uuid' => $uuid, 'extension_id' => $line->id,
        'trunk_id' => $gw[2], 'billing_account_id' => $account->id, 'destination_number' => '+44222',
        'duration_seconds' => 5, 'billable_seconds' => 5]);
    $call->billable = true;
    expect($rating->rateCall($call, $account)['reason'])->toBe('gateway_mismatch');
    $call->trunk_id = $gw[1];
    $this->travel(6)->minutes();
    expect($review($gw[1])['estimate'])->toBe('0.150000 GBP')
        ->and($rating->rateCall($call, $account)['amount'])->toBe('0.010000');
    $call->forceFill(['direction' => 'outbound', 'caller_id_number' => $line->number,
        'started_at' => now()->subSeconds(5), 'answered_at' => now()->subSeconds(5), 'ended_at' => now()])->saveOrFail();
    DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->update(['ended_at' => now()]);
    foreach ([1, 2] as $pass) {
        $rating->settleReservation($tenant->id, $account->id, $uuid);
    }
    expect($rating->rateUnratedCalls($account))->toBe(0)
        ->and($account->fresh()->balance)->toBe('0.000000')
        ->and(DB::table('call_charges')->where('call_record_id', $call->id)->sole()->billable_seconds)->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->where('kind', 'call_debit')->count())->toBe(1)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('hold_released_at'))->not->toBeNull();
});

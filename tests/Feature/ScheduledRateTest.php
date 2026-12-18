<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('prices delayed calls at the winning UTC tariff version and preserves the charge terms', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00 UTC'));
    $tenant = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Peak rates', 'currency' => 'GBP', 'enabled' => true]);
    $rate = $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.20']);
    $table->rates()->create(['prefix' => '441', 'rate_per_minute' => '0.12']);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Test',
        'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true, 'balance' => '1']);
    $command = 'nexvary:billing:schedule-rate';
    $terms = ['rate' => $rate->id, 'currency' => 'GBP', 'start' => '2026-12-07T09:00',
        'minute' => '0.60', 'setup' => '0.01', 'increment' => '6', 'minimum' => '12',
        '--weekday' => '1', '--from' => '09:00', '--until' => '17:00', '--end' => '2026-12-21T12:00'];
    $this->artisan($command, ['--preview' => true, 'start' => '2026-12-06T23:59'] + $terms)
        ->expectsOutputToContain('2026-12-07T09:00:00+00:00')
        ->expectsOutputToContain('-0.070000')->assertSuccessful();
    $this->artisan($command, ['--preview' => true, 'start' => '2026-12-06T23:59',
        '--end' => '2026-12-07T09:00'] + $terms)->assertFailed();
    $this->assertDatabaseCount('billing_rate_versions', 0);
    $this->artisan($command, $terms)->assertSuccessful();
    $id = DB::table('billing_rate_versions')->sole()->id;
    $this->artisan($command, ['--from' => '16:59'] + $terms)->assertFailed();
    $this->artisan($command, ['currency' => 'USD'] + $terms)->assertFailed();
    $this->artisan($command, ['start' => '2026-11-01T09:00'] + $terms)->assertFailed();
    foreach ([['--weekday' => '0'], ['--until' => '09:00'], ['minute' => '0.0000001'],
        ['--end' => '2026-12-07T09:00'], ['--from' => '25:00'], ['increment' => '0']] as $invalid) {
        $this->artisan($command, $invalid + $terms)->assertExitCode(2);
    }
    $this->artisan($command, ['start' => '2026-12-14T10:00', '--end' => '2026-12-14T11:00',
        'minute' => '1.20'] + $terms)->assertSuccessful();
    $this->assertDatabaseCount('billing_rate_versions', 2);
    $engine = app(RatingEngine::class);
    $price = fn ($when, $number = '+44222') => $engine->quote($account, $number, 7, CarbonImmutable::parse($when, 'UTC'))['amount'];
    expect($price('2026-12-07 08:59:59'))->toBe('0.200000')
        ->and($price('2026-12-07 09:00'))->toBe('0.130000')
        ->and($price('2026-12-07 17:00'))->toBe('0.200000')
        ->and($price('2026-12-08 09:00'))->toBe('0.200000')
        ->and($price('2026-12-14 12:00 +02:00'))->toBe('0.250000')
        ->and($price('2026-12-14 11:00'))->toBe('0.130000')
        ->and($price('2026-12-14 11:00', '+44111'))->toBe('0.120000')
        ->and($price('2026-12-21 11:59'))->toBe('0.130000')
        ->and($price('2026-12-21 12:00'))->toBe('0.200000');
    config(['nexvary.installed' => true]);
    $owner = \App\Models\User::factory()->withAuthenticator()->create(['tenant_id' => null]);
    $owner->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin', 'web'));
    $this->actingAs($owner)->patch(route('billing.rates.update', $table), ['name' => 'Rates', 'currency' => 'USD'])
        ->assertSessionHasErrors('currency');
    $this->delete(route('billing.rates.destroy', $table))->assertSessionHasErrors('currency');
    expect($table->refresh()->currency)->toBe('GBP');
    $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00 UTC'));
    expect($engine->quote($account, '+44222', 7)['amount'])->toBe('0.200000');
    CallRecord::create(['tenant_id' => $tenant->id, 'billing_account_id' => $account->id, 'uuid' => (string) Str::uuid(),
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+44222',
        'started_at' => '2026-12-07 16:59:58', 'ended_at' => '2026-12-07 17:00:05',
        'duration_seconds' => 7, 'billable_seconds' => 7]);
    expect($engine->rateUnratedCalls($account))->toBe(1)->and($engine->rateUnratedCalls($account))->toBe(0);
    $charge = DB::table('call_charges')->sole();
    expect($charge->rate_version_id)->toBe($id)->and($charge->minimum_duration)->toBe(12)
        ->and($charge->billing_increment)->toBe(6)->and($charge->amount)->toBe('0.130000')
        ->and($account->refresh()->balance)->toBe('0.870000');
});

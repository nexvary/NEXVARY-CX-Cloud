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
    $audit = DB::table('audit_logs')->where('action', 'billing.rates.schedule');
    expect($audit->count())->toBe(0);
    $this->artisan($command, ['--reason' => 'Window revision'] + $terms)->assertSuccessful();
    $id = DB::table('billing_rate_versions')->sole()->id;
    $receipt = json_decode($audit->sole()->new_values, true, flags: JSON_THROW_ON_ERROR);
    expect($receipt['reason'])->toBe('Window revision')
        ->and(hash('sha256', $receipt['snapshot']))->toBe($receipt['sha256'])
        ->and(json_decode($receipt['snapshot'], true)['id'])->toBe($id)
        ->and($receipt['comparison'])->not->toBeEmpty();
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

it('matches preview deltas to delayed postings across tariff boundaries', function (int $minimum, int $step, array $units, int $fee) {
    $start = CarbonImmutable::parse('2026-12-07 09:00 UTC');
    $this->travelTo($start->subDay());
    $table = RateTable::create(['name' => 'Preview', 'currency' => 'GBP', 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => Tenant::factory()->create()->id, 'name' => 'Preview',
        'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true, 'balance' => '100']);
    $rate = $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '1.20',
        'billing_increment' => 1, 'minimum_duration' => 1]);
    $money = fn (int $cents) => ($cents < 0 ? '-' : '').sprintf('%d.%02d0000', intdiv(abs($cents), 100), abs($cents) % 100);
    $engine = app(RatingEngine::class);
    $rows = $engine->previewChange(DB::table('rates')->sole(), 'GBP', $start, [
        'rate_per_minute' => '0.60', 'connection_fee' => $money($fee),
        'minimum_duration' => $minimum, 'billing_increment' => $step,
    ]);
    expect($rows)->toHaveCount(13)->and($account->refresh()->balance)->toBe('100.000000');
    foreach (['billing_rate_versions', 'call_charges', 'billing_ledger_entries', 'invoices'] as $name) {
        $this->assertDatabaseCount($name, 0);
    }
    $this->artisan('nexvary:billing:schedule-rate', ['rate' => $rate->id, 'currency' => 'GBP',
        'start' => '2026-12-07T09:00', '--end' => '2026-12-07T10:00', 'minute' => '0.60',
        'setup' => $money($fee), 'increment' => (string) $step, 'minimum' => (string) $minimum])->assertSuccessful();
    $version = DB::table('billing_rate_versions')->sole()->id;
    $this->travelTo($start->addDay());
    $callAt = fn ($at, $seconds) => CallRecord::create([
        'tenant_id' => $account->tenant_id, 'billing_account_id' => $account->id, 'uuid' => (string) Str::uuid(),
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+44222',
        'started_at' => $at, 'ended_at' => $at->addSeconds($seconds),
        'duration_seconds' => $seconds, 'billable_seconds' => $seconds,
    ]);
    // Current rate is two cents per second, proposal one cent per reference unit plus setup.
    foreach ([0, 1, 29, 30, 31, 35, 36, 59, 60, 61, 119, 120, 121] as $i => $seconds) {
        $new = $seconds ? $units[$i] + $fee : 0;
        expect($rows[$i])->toBe([$seconds, $money(2 * $seconds), $money($new), $money($new - 2 * $seconds)]);
        $call = $callAt($start, $seconds);
        expect($engine->rateUnratedCalls($account))->toBe((int) ($seconds > 0));
        if (!$seconds) {
            expect($account->refresh()->balance)->toBe('100.000000');
            $this->assertDatabaseCount('billing_ledger_entries', 0);
            $this->assertDatabaseCount('call_charges', 0);
            continue;
        }
        $charge = DB::table('call_charges')->where('call_record_id', $call->id)->sole();
        expect($charge->rate_version_id)->toBe($version)->and($charge->billable_seconds)->toBe($units[$i])
            ->and($charge->amount)->toBe($rows[$i][2])
            ->and($account->ledgerEntries()->where('call_charge_id', $charge->id)->sole()->amount)->toBe('-'.$rows[$i][2]);
    }
    foreach ([-1 => null, 3599 => $version, 3600 => null] as $offset => $expected) {
        $call = $callAt($start->addSeconds($offset), 1);
        expect($engine->rateUnratedCalls($account))->toBe(1);
        $charge = DB::table('call_charges')->where('call_record_id', $call->id)->sole();
        expect($charge->rate_version_id)->toBe($expected)->and($charge->amount)->toBe($rows[1][$expected ? 2 : 1]);
    }
})->with([
    '1/1' => [1, 1, [0, 1, 29, 30, 31, 35, 36, 59, 60, 61, 119, 120, 121]],
    '30/6' => [30, 6, [0, 30, 30, 30, 36, 36, 36, 60, 60, 66, 120, 120, 126]],
    '60/60' => [60, 60, [0, 60, 60, 60, 60, 60, 60, 60, 60, 120, 120, 120, 180]],
])->with([0, 7]);

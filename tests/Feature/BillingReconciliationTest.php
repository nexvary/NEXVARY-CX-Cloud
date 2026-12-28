<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\Invoice;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\RatingEngine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.timezone' => 'UTC']);
    $this->tenant = Tenant::factory()->create(['timezone' => 'UTC']);
    $this->other = Tenant::factory()->create(['timezone' => 'UTC']);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])
        ->assignRole(Role::findOrCreate('admin', 'web'));
    $this->engine = app(RatingEngine::class);
});

function mobileBillingSnapshot(BillingAccount $account, User $admin): array
{
    $admin->forceFill(['mfa_enabled' => true])->saveOrFail();
    $grant = $admin->createToken('Synthetic billing review', ['mobile', 'mobile.billing.manage'], now()->addHour());
    auth('web')->logout();
    auth()->forgetGuards();
    try {
        return test()->withToken($grant->plainTextToken)->getJson('/api/mobile/v1/billing/accounts/'.$account->id)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    } finally {
        $grant->accessToken->delete();
        test()->withoutToken();
        auth()->forgetGuards();
    }
}

function usageAccount(Tenant $tenant, string $name, string $currency, string $minute): BillingAccount
{
    $table = RateTable::create(['name' => $name, 'currency' => $currency, 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $minute,
        'billing_increment' => 1, 'minimum_duration' => 1]);

    return BillingAccount::create(['tenant_id' => $tenant->id, 'name' => $name, 'currency' => $currency,
        'balance' => '100', 'rate_table_id' => $table->id, 'enabled' => true]);
}

function usageCall(BillingAccount $account, Extension $line, int $seconds): CallRecord
{
    return CallRecord::create(['tenant_id' => $account->tenant_id, 'extension_id' => $line->id,
        'billing_account_id' => $account->id, 'uuid' => (string) Str::uuid(),
        'direction' => 'outbound', 'caller_id_number' => $line->number, 'destination_number' => '+44222',
        'started_at' => now()->subSeconds($seconds), 'ended_at' => now(),
        'duration_seconds' => $seconds, 'billable_seconds' => $seconds]);
}

it('traces delayed versioned calls through unique debits to a posting-day draft', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00 UTC'));
    $account = usageAccount($this->tenant, 'Local', 'GBP', '0.90');
    $outside = usageAccount($this->other, 'Foreign', 'GBP', '1.20');
    $rate = $account->rateTable->rates()->sole();
    $terms = ['rate' => $rate->id, 'currency' => 'GBP', 'start' => '2026-12-02T00:00',
        'minute' => '0.04', 'setup' => '0', 'minimum' => '1', 'increment' => '1'];
    $this->artisan('nexvary:billing:schedule-rate', $terms)->assertSuccessful();
    $version = DB::table('billing_rate_versions')->sole()->id;
    $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00 UTC'));
    $calls = [];
    foreach (['1001', '1002'] as $number) {
        $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => $number]);
        $calls[$number] = usageCall($account, $line, 6);
    }
    $free = usageCall($account, $line, 6);
    $free->forceFill(['billable' => false])->save();
    $foreign = usageCall($outside, Extension::factory()->create(['tenant_id' => $this->other->id, 'number' => '1001']), 6);
    $this->assertDatabaseCount('call_charges', 0);
    $this->artisan('nexvary:billing:schedule-rate', ['start' => '2026-12-03T00:00', 'minute' => '0.80'] + $terms)
        ->assertSuccessful();
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    expect($this->engine->quote($account, '+44222', 6)['amount'])->toBe('0.080000')
        ->and($this->engine->rateUnratedCalls($outside))->toBe(1)
        ->and($this->engine->rateUnratedCalls($account))->toBe(2);
    foreach (range(1, 3) as $_) {
        expect($this->engine->rateUnratedCalls($account))->toBe(0);
    }
    expect($account->refresh()->balance)->toBe('99.992000');
    $this->assertDatabaseMissing('call_charges', ['call_record_id' => $free->id]);
    $this->assertDatabaseMissing('billing_ledger_entries', ['call_uuid' => $free->uuid]);
    $this->assertDatabaseHas('call_charges', ['call_record_id' => $foreign->id, 'amount' => '0.120000']);
    $draft = ['account_id' => $account->id, 'period_from' => '2026-12-04', 'period_to' => '2026-12-04'];
    $this->actingAs($this->admin)->post(route('billing.invoices.draft'), $draft)->assertRedirect();
    $invoice = Invoice::query()->sole();
    $this->post(route('billing.invoices.draft'), $draft)->assertRedirect(route('billing.invoices.show', $invoice));
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseCount('billing_invoice_entries', 2);
    expect($invoice->billing_account_id)->toBe($account->id)->and($invoice->total)->toBe('0.01');
    $report = $this->get('/billing/reports?group=extension&from=2026-12-04&to=2026-12-04')
        ->assertOk()->inertiaProps('usage.data');
    expect($report)->toHaveCount(2);
    foreach ($calls as $number => $call) {
        $record = DB::table('call_records')->where('uuid', $call->uuid)->sole();
        expect($record->id)->toBe($call->id)->and($record->extension_id)->toBe($call->extension_id)
            ->and($record->tenant_id)->toBe($this->tenant->id)->and($record->billing_account_id)->toBe($account->id);
        $charge = DB::table('call_charges')->where('call_record_id', $record->id)->sole();
        expect($charge->billing_account_id)->toBe($account->id)->and($charge->rate_table_id)->toBe($account->rate_table_id)
            ->and($charge->rate_id)->toBe($rate->id)->and($charge->rate_version_id)->toBe($version)
            ->and($charge->amount)->toBe('0.004000');
        $entry = DB::table('billing_ledger_entries')->where('call_uuid', $record->uuid)->sole();
        expect($entry->call_charge_id)->toBe($charge->id)->and($entry->tenant_id)->toBe($record->tenant_id)
            ->and($entry->billing_account_id)->toBe($account->id)->and($entry->kind)->toBe('call_debit')
            ->and($entry->amount)->toBe('-0.004000');
        // The ledger FK is also the invoice entry primary key.
        $this->assertDatabaseHas('billing_invoice_entries', ['billing_ledger_entry_id' => $entry->id, 'invoice_id' => $invoice->id]);
        expect(collect($report)->sole('destination', (string) $number)['amount'])->toBe($charge->amount);
    }
});

it('ranks transferred and disabled extensions by currency across stable pages', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    $first = usageAccount($this->tenant, 'First', 'GBP', '0.60');
    $second = usageAccount($this->tenant, 'Second', 'GBP', '1.20');
    $usd = usageAccount($this->tenant, 'Dollar', 'USD', '0.60');
    $outside = usageAccount($this->other, 'Outside', 'GBP', '0.60');
    $line = fn ($number) => Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => (string) $number]);
    $moved = $line(1001);
    $disabled = $line(1002);
    $line(1003);
    $opening = usageCall($first, $moved, 10);
    $closing = usageCall($second, $moved, 6);
    usageCall($first, $disabled, 20);
    usageCall($usd, $moved, 60);
    usageCall($usd, $disabled, 30);
    usageCall($outside, Extension::factory()->create(['tenant_id' => $this->other->id, 'number' => '1001']), 90);
    $before = usageCall($first, $moved, 50);
    $after = usageCall($second, $moved, 50);
    $ties = [];
    foreach (range(1100, 1124) as $number) {
        $extension = $line($number);
        $ties[$extension->id] = (string) $number;
        usageCall($first, $extension, 5);
    }
    ksort($ties);
    foreach ([$first, $second, $usd, $outside] as $account) {
        $this->engine->rateUnratedCalls($account);
    }
    $disabled->update(['enabled' => false]);
    foreach ([$before->id => '2026-12-03 23:59:59', $opening->id => '2026-12-04 00:00:00',
        $closing->id => '2026-12-04 23:59:59', $after->id => '2026-12-05 00:00:00'] as $id => $time) {
        DB::table('call_charges')->where('call_record_id', $id)->update(['rated_at' => $time]);
    }
    $url = '/billing/reports?from=2026-12-04&to=2026-12-04&group=extension';
    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]))->get($url)->assertForbidden();
    $this->actingAs($this->admin);
    $result = $this->get($url)->assertOk();
    $page = $result->inertiaProps('usage');
    $next = $this->get($page['next_page_url'])->assertOk()->inertiaProps('usage');
    expect($page['total'])->toBe(29)->and($page['data'])->toHaveCount(25)
        ->and($next['data'])->toHaveCount(4)->and($next['next_page_url'])->toBeNull()
        ->and($this->get($next['prev_page_url'])->inertiaProps('usage.data'))->toBe($page['data'])
        ->and($this->get($page['next_page_url'])->inertiaProps('usage.data'))->toBe($next['data']);
    $rows = array_merge($page['data'], $next['data']);
    $expected = [['1001', 'GBP', 2, 16, '0.220000'], ['1002', 'GBP', 1, 20, '0.200000']];
    foreach ($ties as $number) {
        $expected[] = [$number, 'GBP', 1, 5, '0.050000'];
    }
    $expected[] = ['1001', 'USD', 1, 60, '0.600000'];
    $expected[] = ['1002', 'USD', 1, 30, '0.300000'];
    expect(array_map(fn ($row) => [$row['destination'], $row['currency'], $row['calls'],
        $row['billable_seconds'], $row['amount']], $rows))->toBe($expected);
    $parts = collect($rows[0]['accounts'])->pluck('amount', 'id');
    expect($parts)->toHaveCount(2)->and($parts[$first->id])->toBe('0.100000')
        ->and($parts[$second->id])->toBe('0.120000')->and($rows[0]['account_id'])->toBeNull()
        ->and($rows[1]['account_id'])->toBe($first->id)->and($rows[27]['account_id'])->toBe($usd->id);
    $summary = $result->inertiaProps('summary');
    expect(array_column($summary, 'amount', 'currency'))->toBe(['GBP' => '1.670000', 'USD' => '0.900000'])
        ->and($summary[0]['previous'])->toBe('0.500000');
});

it('counts completed traffic independently of posted charges and excludes other tenants and dates', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    $account = usageAccount($this->tenant, 'Local', 'GBP', '0.60');
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    usageCall($account, $line, 10);
    expect($this->engine->rateUnratedCalls($account))->toBe(1);
    usageCall($account, $line, 12);
    usageCall($account, $line, 8)->update(['direction' => 'internal']);
    usageCall($account, $line, 9)->update(['direction' => 'inbound']);
    usageCall($account, $line, 13)->update(['ended_at' => null]);
    usageCall(usageAccount($this->other, 'Foreign', 'GBP', '1.20'),
        Extension::factory()->create(['tenant_id' => $this->other->id, 'number' => '1001']), 70);
    $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00 UTC'));
    usageCall($account, $line, 11);
    $response = $this->actingAs($this->admin)->get('/billing/reports?group=direction&from=2026-12-04&to=2026-12-04')->assertOk();
    expect($response->inertiaProps('traffic'))->toBe([
        ['direction' => 'inbound', 'calls' => 1, 'seconds' => 9, 'unrated' => 1],
        ['direction' => 'internal', 'calls' => 1, 'seconds' => 8, 'unrated' => 1],
        ['direction' => 'outbound', 'calls' => 2, 'seconds' => 22, 'unrated' => 1],
    ])->and($response->inertiaProps('summary.0.amount'))->toBe('0.100000');
});

it('imports explicit country zones and ranks posted countries across accounts in one tenant', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    $table = RateTable::create(['name' => 'Countries', 'currency' => 'GBP', 'enabled' => false]);
    $csv = app(App\Services\Billing\RateCsv::class);
    $import = fn ($body) => $csv->import($table, Illuminate\Http\UploadedFile::fake()->createWithContent(
        'zones.csv', App\Services\Billing\RateCsv::HEADER."\n".$body
    ), $this->admin->id);
    expect(fn () => $import('GBP,country:ZZ,Unknown,1,0,1,1,1'))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(fn () => $import("GBP,country:BS,Islands,1,0,1,1,1\nGBP,1242,Duplicate,2,0,1,1,1"))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect($table->rates()->count())->toBe(0);
    $import("GBP,1,Shared,0.10,0,1,1,1\nGBP,country:BS,Bahamas,0.70,0,1,1,1\nGBP,country:KW,Kuwait,0.40,0,1,1,1");
    $table->update(['enabled' => true]);
    foreach ([$this->tenant, $this->tenant, $this->other] as $i => $owner) {
        $account = usageAccount($owner, "Plan $i", 'GBP', '0.30');
        $account->update(['rate_table_id' => $table->id]);
        $line = Extension::factory()->create(['tenant_id' => $owner->id, 'number' => (string) (110 + $i)]);
        expect($this->engine->quote($account, '+9995550100', 60))->toBeNull()
            ->and($this->engine->quote($account, '+12425550100', 60)['prefix'])->toBe('1242');
        $numbers = match ($i) {
            0 => ['+12425550100', '+96555550100', '+12025550100'],
            1 => ['+96555550100'],
            2 => ['+12425550111', '+12425550112'],
        };
        foreach ($numbers as $destination) {
            usageCall($account, $line, 60)->update(['destination_number' => $destination]);
        }
        expect($this->engine->rateUnratedCalls($account))->toBe(count($numbers));
    }
    $top = $this->actingAs($this->admin)->get('/billing/reports?group=top_destination&from=2026-12-04&to=2026-12-04')
        ->assertOk()->inertiaProps('usage.data');
    expect(array_column($top, 'destination'))->toBe(['+96555550100', '+12425550100', '+12025550100'])
        ->and($top[0]['amount'])->toBe('0.800000')->and($top[0]['accounts'])->toHaveCount(2);
    $response = $this->actingAs($this->admin)->get('/billing/reports?group=country&from=2026-12-04&to=2026-12-04')->assertOk();
    $rows = $response->inertiaProps('usage.data');
    expect(array_column($rows, 'destination'))->toBe(['KW', 'BS', null])
        ->and(array_column($rows, 'amount'))->toBe(['0.800000', '0.700000', '0.100000'])
        ->and(array_column($rows, 'calls'))->toBe([2, 1, 1])
        ->and($response->inertiaProps('summary.0.amount'))->toBe('1.600000');
});

it('forecasts depletion from seven complete local days and never divides by zero', function () {
    $this->tenant->update(['timezone' => 'America/New_York']);
    $start = CarbonImmutable::parse('2026-10-29 12:00', 'America/New_York')->utc();
    $this->travelTo($start->subDays(2));
    $account = usageAccount($this->tenant, 'Forecast', 'GBP', '1.00');
    $idle = usageAccount($this->tenant, 'Idle', 'GBP', '1.00');
    foreach ([$account, $idle] as $item) {
        $item->update(['type' => 'prepaid']);
    }
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    $forecast = fn ($item) => $this->actingAs($this->admin)->get('/billing/accounts/'.$item->id)
        ->assertOk()->inertiaProps('budget.depletion_days');
    foreach ([1, 2, 3, 4, 5, 6, 7, 2] as $offset => $minutes) {
        $this->travelTo($start->addDays($offset));
        usageCall($account, $line, $minutes * 60);
        expect($this->engine->rateUnratedCalls($account))->toBe(1);
        if ($offset === 0) {
            expect($forecast($account))->toBeNull();
        }
    }
    expect($forecast($idle))->toBeNull()
        ->and($account->fresh()->balance)->toBe('70.000000')
        ->and($forecast($account))->toBe('17.50');
    $idle->update(['balance' => '0.00']);
    expect($forecast($idle))->toBe('0.00');
});

it('delivers one scoped balance warning until recovery and suppresses repeated hourly spikes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00 UTC'));
    $account = usageAccount($this->tenant, 'Watched', 'GBP', '1.00');
    $other = usageAccount($this->other, 'Other', 'GBP', '1.00');
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    $params = ['tenant' => $this->tenant->id, 'account' => $account->id, 'currency' => 'GBP', 'low' => '98', 'hourly' => '2'];
    $this->artisan('nexvary:billing:alerts', ['account' => $other->id] + $params)->assertFailed();
    $this->artisan('nexvary:billing:alerts', $params)->assertSuccessful();
    $notices = fn () => $this->actingAs($this->admin)->get('/billing/accounts/'.$account->id)
        ->assertOk()->inertiaProps('alerts');
    $post = function ($seconds) use ($account, $line) {
        usageCall($account, $line, $seconds);
        expect($this->engine->rateUnratedCalls($account))->toBe(1);
    };
    $post(60);
    expect($notices())->toBe([]);
    $post(60);
    $post(60);
    $this->artisan('nexvary:billing:alerts')->assertSuccessful();
    expect(array_column($notices(), 'kind'))->toBe(['low', 'spike']);
    $this->assertDatabaseCount('billing_alerts', 2);
    $this->get('/billing/accounts/'.$other->id)->assertNotFound();
    app(App\Services\Billing\BillingLedger::class)->postAdjustment($account, (string) Str::uuid(), $this->admin->id, '3', 'Synthetic recovery');
    expect(array_column($notices(), 'kind'))->toBe(['spike']);
    $this->travel(61)->minutes();
    $this->artisan('nexvary:billing:alerts')->assertSuccessful();
    expect($notices())->toBe([]);
    $post(120);
    expect(array_column($notices(), 'kind'))->toBe(['low']);
    $this->travel(58)->minutes();
    $post(60);
    $this->artisan('nexvary:billing:alerts')->assertSuccessful();
    $this->assertDatabaseCount('billing_alerts', 3);
    $this->travel(2)->minutes();
    $post(60);
    expect(array_column($notices(), 'kind'))->toBe(['low', 'spike']);
    $this->assertDatabaseCount('billing_alerts', 4);
    $this->artisan('nexvary:billing:alerts', ['low' => 'off', 'hourly' => 'off'] + $params)->assertSuccessful();
    expect($notices())->toBe([]);
});

it('matches scoped Android period fixtures with posted web and mobile account spend', function (string $zone) {
    $cases = json_decode(file_get_contents(base_path('android/app/src/androidTest/assets/billing-periods.json')),
        true, flags: JSON_THROW_ON_ERROR)[$zone];
    $this->tenant->update(['timezone' => $zone]);
    $this->travelTo(CarbonImmutable::parse($cases[0][0])->subDay());
    $account = usageAccount($this->tenant, 'Fixture account', 'EUR', '1.00');
    $account->update(['type' => 'prepaid']);
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    foreach ($cases as $index => [$utc, $day, $week, $month]) {
        $this->travelTo(CarbonImmutable::parse($utc)->utc());
        usageCall($account, $line, 60);
        expect($this->engine->rateUnratedCalls($account))->toBe(1);
        $web = $this->actingAs($this->admin)->get('/billing/accounts/'.$account->id)->assertOk();
        $mobile = mobileBillingSnapshot($account, $this->admin);
        $budget = $web->inertiaProps('budget');
        expect($budget['timezone'])->toBe($zone)
            ->and($budget['daily_spend'])->toBe("$day.000000")
            ->and($budget['weekly_spend'])->toBe("$week.000000")
            ->and($budget['monthly_spend'])->toBe("$month.000000")
            ->and($mobile['budget'])->toBe($budget)
            ->and($mobile['account']['balance'])->toBe((99 - $index).'.000000');
    }
})->with(['America/New_York', 'Europe/Berlin', 'Asia/Kuwait']);

it('shows only the final scoped gateway and the issued invoice for a delayed posting', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    $account = usageAccount($this->tenant, 'Fixture account', 'EUR', '0.60');
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    $gateway = fn ($owner, $name) => App\Models\Trunk::create(['tenant_id' => $owner->id,
        'name' => $name, 'sip_host' => 'test.invalid', 'auth_mode' => 'ip', 'enabled' => true]);
    $gateway($this->tenant, 'Primary');
    $backup = $gateway($this->tenant, 'Backup');
    $foreign = $gateway($this->other, 'Foreign');
    $call = usageCall($account, $line, 60);
    $call->update(['trunk_id' => $backup->id]);
    $this->actingAs($this->admin);
    $charges = fn () => $this->get('/billing/accounts/'.$account->id)->assertOk()->inertiaProps('charges');
    expect($charges())->toBe([]);
    $this->travel(1)->days();
    foreach ([1, 2] as $_) {
        $this->engine->settleReservation($this->tenant->id, $account->id, $call->uuid);
    }
    $this->post(route('billing.invoices.draft'), ['account_id' => $account->id,
        'period_from' => '2026-12-05', 'period_to' => '2026-12-05'])->assertRedirect();
    expect($charges())->toHaveCount(1)->and($charges()[0]['invoice_number'])->toBeNull();
    $invoice = app(App\Services\Billing\InvoiceDrafts::class)->issue($this->tenant->id, Invoice::sole()->id, '2026-12-10');
    $row = $charges()[0];
    expect($row['amount'])->toBe('0.600000')->and($row['gateway_name'])->toBe('Backup')
        ->and($row['invoice_number'])->toBe($invoice->invoice_number)
        ->and(bccomp($row['amount'], $invoice->total, 6))->toBe(0);
    $call->update(['trunk_id' => $foreign->id]);
    expect($charges()[0]['gateway_name'])->toBeNull();
});

it('replays the isolated SIPp failover receipt into one mobile charge for the answering gateway', function () {
    $rows = file(getenv('CX_FAILOVER_CDR') ?: base_path('tests/Fixtures/backup-gateway.csv'), FILE_IGNORE_NEW_LINES);
    expect($rows)->toHaveCount(1);
    [$uuid, $gateway, $seconds, $cause] = explode(',', $rows[0]);
    expect(Str::isUuid($uuid))->toBeTrue()->and($gateway)->toBe('22222222-2222-4222-8222-222222222222')
        ->and((int) $seconds)->toBeBetween(1, 10)->and($cause)->toBe('NORMAL_CLEARING');
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    foreach (['11111111-1111-4111-8111-111111111111' => 'Primary', $gateway => 'Backup'] as $id => $name) {
        (new App\Models\Trunk())->forceFill(['id' => $id, 'tenant_id' => $this->tenant->id, 'name' => $name,
            'sip_host' => 'test.invalid', 'auth_mode' => 'ip', 'enabled' => true])->saveOrFail();
    }
    $account = usageAccount($this->tenant, 'Fixture account', 'EUR', '0.60');
    $account->rateTable->rates()->update(['prefix' => '20', 'minimum_duration' => 60]);
    Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001',
        'billing_account_id' => $account->id, 'enabled' => true]);
    App\Models\Domain::create(['tenant_id' => $this->tenant->id, 'name' => 'lab.invalid', 'type' => 'sip', 'enabled' => true]);
    $secret = Str::random(48);
    config(['nexvary.freeswitch.cdr_secret' => $secret]);
    $end = now()->timestamp;
    $start = $end - (int) $seconds;
    $body = <<<XML
    <cdr><variables>
      <uuid>{$uuid}</uuid><domain_name>lab.invalid</domain_name><nexvary_tenant_id>{$this->tenant->id}</nexvary_tenant_id>
      <nexvary_managed_outbound>true</nexvary_managed_outbound><nexvary_gateway_id>{$gateway}</nexvary_gateway_id>
      <sip_auth_username>1001</sip_auth_username><sip_auth_realm>lab.invalid</sip_auth_realm>
      <destination_number>+201000000000</destination_number><start_epoch>{$start}</start_epoch>
      <answer_epoch>{$start}</answer_epoch><end_epoch>{$end}</end_epoch><duration>{$seconds}</duration>
      <billsec>{$seconds}</billsec><hangup_cause>{$cause}</hangup_cause>
    </variables></cdr>
    XML;
    foreach ([1, 2] as $_) {
        $this->call('POST', '/webhooks/freeswitch/cdr', server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
        ], content: $body)->assertSuccessful();
    }
    expect($this->engine->rateUnratedCalls($account))->toBe(1)
        ->and($this->engine->rateUnratedCalls($account))->toBe(0);
    $mobile = mobileBillingSnapshot($account, $this->admin);
    expect($mobile['charges'])->toHaveCount(1)->and($mobile['charges'][0]['gateway_name'])->toBe('Backup')
        ->and($mobile['charges'][0]['amount'])->toBe('0.600000')
        ->and($mobile['charges'][0]['billable_seconds'])->toBe(60);
});

it('credits billed airtime in parts once without rewriting invoices or original debits', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    $account = usageAccount($this->tenant, 'Refund', 'EUR', '0.60');
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    $call = usageCall($account, $line, 60);
    $this->engine->settleReservation($this->tenant->id, $account->id, $call->uuid);
    $this->actingAs($this->admin)->post(route('billing.invoices.draft'), ['account_id' => $account->id,
        'period_from' => '2026-12-04', 'period_to' => '2026-12-04'])->assertRedirect();
    $invoice = app(App\Services\Billing\InvoiceDrafts::class)->issue($this->tenant->id, Invoice::sole()->id, '2026-12-10');
    $debit = $account->ledgerEntries()->where('kind', 'call_debit')->sole();
    $url = route('billing.accounts.refund', [$account, $debit->id]);
    $post = fn ($id, $amount) => $this->post($url, ['operation_id' => $id, 'amount' => $amount, 'reason' => 'Test usage credit']);
    $id = (string) Str::uuid();
    $post($id, '0.20')->assertSessionHasNoErrors()->assertRedirect();
    $post($id, '0.200000')->assertSessionHasNoErrors()->assertRedirect();
    expect($account->refresh()->balance)->toBe('99.600000');
    $post($id, '0.21')->assertSessionHasErrors('amount');
    $post((string) Str::uuid(), '0.400001')->assertSessionHasErrors('amount');
    $post((string) Str::uuid(), '0.40')->assertSessionHasNoErrors();
    $post((string) Str::uuid(), '0.000001')->assertSessionHasErrors('amount');
    $this->engine->settleReservation($this->tenant->id, $account->id, $call->uuid);
    expect($account->refresh()->balance)->toBe('100.000000')
        ->and($account->ledgerEntries()->where('refund_of', $debit->id)->count())->toBe(2)
        ->and($debit->refresh()->amount)->toBe('-0.600000')
        ->and(bccomp($invoice->refresh()->total, '0.60', 6))->toBe(0)
        ->and(app(App\Services\Billing\BillingLedger::class)->reconcile($account)['status'])->toBe('balanced');
    $this->actingAs(User::factory()->create(['tenant_id' => $this->other->id])->assignRole('admin'));
    $post((string) Str::uuid(), '0.1')->assertNotFound();
});

it('allocates frozen tax to approved refund credits with rollback, tenant isolation and replay', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00 UTC'));
    $account = usageAccount($this->tenant, 'Credit', 'EUR', '0.60');
    $line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001']);
    $call = usageCall($account, $line, 60);
    $this->engine->settleReservation($this->tenant->id, $account->id, $call->uuid);
    $this->actingAs($this->admin)->patch(route('billing.invoices.tax', $account), ['percent' => '12.50'])->assertRedirect();
    $this->post(route('billing.invoices.draft'), ['account_id' => $account->id,
        'period_from' => '2026-12-04', 'period_to' => '2026-12-04'])->assertRedirect();
    $invoice = app(App\Services\Billing\InvoiceDrafts::class)->issue($this->tenant->id, Invoice::sole()->id, '2026-12-10');
    $this->patch(route('billing.invoices.tax', $account), ['percent' => '0'])->assertRedirect();
    $debit = $account->ledgerEntries()->where('kind', 'call_debit')->sole();
    $ledger = app(App\Services\Billing\BillingLedger::class);
    $credits = app(App\Services\Billing\InvoiceCredits::class);
    $foreign = User::factory()->create(['tenant_id' => $this->other->id])->assignRole('admin');
    foreach (['0.45', '0.23', '0.00'] as $index => $outstanding) {
        $ledger->refundUsage($account, $debit->id, (string) Str::uuid(), $this->admin->id, '0.20', 'Synthetic correction');
        $refund = $account->ledgerEntries()->where('refund_of', $debit->id)->orderByDesc('sequence')->firstOrFail();
        $path = route('billing.invoices.credit', [$invoice, $refund->id]);
        $this->actingAs($foreign)->post($path)->assertNotFound();
        $this->actingAs($this->admin);
        if ($index === 0) {
            DB::beginTransaction();
            $credits->approve($this->tenant->id, $invoice->id, $refund->id, $this->admin->id);
            DB::rollBack();
            $this->assertDatabaseCount('invoice_credit_notes', 0);
        }
        $this->post($path)->assertRedirect();
        $this->post($path)->assertRedirect();
        $this->get(route('billing.invoices.show', $invoice))->assertInertia(
            fn ($page) => $page->where('invoice.outstanding', $outstanding)->has('notes', $index + 1)
        );
    }
    expect($invoice->refresh()->total)->toBe('0.68')->and($invoice->status)->toBe('paid')
        ->and($account->refresh()->balance)->toBe('100.000000')
        ->and($ledger->reconcile($account)['status'])->toBe('balanced')
        ->and(DB::table('invoice_credit_notes')->sum('tax'))->toBe('0.080000')
        ->and(DB::table('invoice_credit_notes')->sum('total'))->toBe('0.680000');
    $this->assertDatabaseCount('invoice_receipts', 0);
    $this->post(route('billing.invoices.receipt', $invoice), [
        'reference' => 'AFTER-CREDIT', 'amount' => '0.01', 'currency' => 'EUR',
    ])->assertConflict();
});

<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Billing\RatingEngine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.timezone' => 'UTC']);
    $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00 UTC'));
    $this->tenant = Tenant::factory()->create();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])
        ->assignRole(Role::findOrCreate('admin', 'web'));
    $this->admin->givePermissionTo(Permission::findOrCreate('billing.view-costs', 'web'));
    $this->line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1010']);
    $this->account = profitAccount($this->tenant);
    $this->csv = tempnam(sys_get_temp_dir(), 'synthetic');
    $this->rates = tempnam(sys_get_temp_dir(), 'contract');
    $this->params = ['tenant' => $this->tenant->id, 'account' => $this->account->id,
        'day' => '2026-12-03', 'csv' => $this->csv, '--tariffs' => $this->rates];
    $this->url = '/billing/reports?view=profit&from=2026-12-03&to=2026-12-03&account_id='.$this->account->id;
    $this->command = 'nexvary:billing:reconcile';
});

afterEach(function () {
    unlink($this->csv);
    unlink($this->rates);
});

function profitAccount(Tenant $tenant, string $currency = 'GBP', string $price = '1.20'): BillingAccount
{
    $table = RateTable::create(['name' => Str::uuid()->toString(), 'currency' => $currency, 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $price, 'minimum_duration' => 1, 'billing_increment' => 1]);

    return BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Retail', 'currency' => $currency,
        'balance' => '100', 'rate_table_id' => $table->id, 'enabled' => true]);
}

function profitGateway(Tenant $tenant): string
{
    return Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Transit', 'sip_host' => 'example.test',
        'auth_mode' => 'ip', 'enabled' => true])->id;
}

function profitCall(BillingAccount $account, Extension $line, ?string $gateway, int $seconds, string $at = '2026-12-03 23:59:59'): string
{
    $start = CarbonImmutable::parse($at, 'UTC');
    $call = CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $account->tenant_id,
        'extension_id' => $line->id, 'billing_account_id' => $account->id, 'trunk_id' => $gateway,
        'direction' => 'outbound', 'destination_number' => '+44222', 'caller_id_number' => $line->number,
        'started_at' => $start, 'ended_at' => $start->addSeconds($seconds), 'duration_seconds' => $seconds,
        'billable_seconds' => $seconds]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);

    return $call->uuid;
}

function profitFiles(object $test, array $rows, array $rates): void
{
    file_put_contents($test->csv, "uuid,answered_seconds,currency,wholesale\n".implode("\n", $rows)."\n");
    file_put_contents($test->rates, "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n".implode("\n", $rates)."\n");
}

function financialState(): array
{
    return [DB::table('billing_accounts')->orderBy('id')->pluck('balance')->all(),
        ...array_map(fn ($table) => DB::table($table)->count(), ['call_charges', 'billing_ledger_entries',
            'outbound_call_reservations', 'invoices', 'billing_invoice_entries'])];
}

it('ties independent gateway costs to original debits and UTC starts across a line transfer', function () {
    $a = profitGateway($this->tenant);
    $b = profitGateway($this->tenant);
    $first = profitCall($this->account, $this->line, $a, 60);
    $second = profitCall($this->account, $this->line, $b, 15);
    profitCall($this->account, $this->line, $a, 60, '2026-12-04 00:00:00');
    $usd = profitAccount($this->tenant, 'USD', '0.20');
    $this->line->forceFill(['billing_account_id' => $usd->id])->save();
    $third = profitCall($usd, $this->line, null, 60);
    $state = financialState();
    $rows = ["$first,60,GBP,0.75", "$second,15,GBP,0.36"];
    $rates = ["$a,44,GBP,0.75,0,1,1", "$b,44,GBP,1.44,0,1,1"];
    profitFiles($this, $rows, $rates);
    $this->artisan($this->command, $this->params)->assertSuccessful();
    $this->assertDatabaseCount('provider_reconciliations', 0);
    $publish = $this->params + ['--publish' => true];
    $this->artisan($this->command, $publish)
        ->expectsOutput('account GBP wholesale=1.110000 retail=1.500000 gross=0.390000 margin_percent=26.0000')->assertSuccessful();
    profitFiles($this, array_reverse($rows), array_reverse($rates));
    $this->artisan($this->command, $publish)->assertSuccessful();
    $this->assertDatabaseCount('provider_reconciliations', 1);
    profitFiles($this, ["$second,15,GBP,0.360000", "$first,60,GBP,00.750"], $rates);
    $this->artisan($this->command, $publish)->assertSuccessful();
    $this->assertDatabaseCount('provider_reconciliations', 1);
    profitFiles($this, ["$third,60,USD,0.10"], ['unassigned,44,USD,0.10,0,1,1']);
    $this->artisan($this->command, ['account' => $usd->id] + $publish)->assertSuccessful();
    $data = $this->actingAs($this->admin)->getJson($this->url)->assertOk()->json();
    expect($this->get($this->url)->inertiaProps('profit'))->toEqual($data);
    $gateways = collect($data['gateways']['data'])->keyBy('gateway');
    expect($data['complete'])->toBeTrue()->and($data['matched'])->toBe(2)
        ->and($data['totals'])->toBe(['retail' => '1.500000', 'wholesale' => '1.110000', 'gross' => '0.390000', 'margin' => '26.0000'])
        ->and($gateways[$a]['totals'])->toBe(['retail' => '1.200000', 'wholesale' => '0.750000', 'gross' => '0.450000', 'margin' => '37.5000'])
        ->and($gateways[$b]['totals'])->toBe(['retail' => '0.300000', 'wholesale' => '0.360000', 'gross' => '-0.060000', 'margin' => '-20.0000']);
    $this->getJson(str_replace($this->account->id, $usd->id, $this->url))->assertJsonPath('currency', 'USD')
        ->assertJsonPath('gateways.data.0.gateway', 'unassigned')->assertJsonPath('totals.margin', '50.0000')
        ->assertJsonPath('totals.gross', '0.100000');
    $this->get('/billing/reports?from=2026-12-03&to=2026-12-03')->assertInertia(fn ($page) => $page->has('usage.data', 0));
    $this->get('/billing/reports?from=2026-12-05&to=2026-12-05')->assertInertia(fn ($page) => $page->has('usage.data', 2));
    if (getenv('CX_PROFIT_BROWSER') === '1') {
        $complete = $this->get($this->url)->inertiaProps();
        $empty = $this->get(str_replace('2026-12-03', '2026-12-01', $this->url))->inertiaProps();
        profitFiles($this, [$rows[0]], $rates);
        $this->artisan($this->command, $publish)->assertFailed();
        $partial = $this->get($this->url)->inertiaProps();
        $browser = new \Symfony\Component\Process\Process(['node', 'scripts/qa-provider-profit.mjs'], base_path());
        $browser->setInput(json_encode(compact('complete', 'partial', 'empty'), JSON_THROW_ON_ERROR));
        $browser->mustRun();
        expect(substr_count($browser->getOutput(), 'passed'))->toBe(6);
    }
    expect(financialState())->toBe($state);
});

it('preserves matched subtotals through disputes, missing costs and immutable corrections', function () {
    $call = profitCall($this->account, $this->line, null, 60);
    $params = $this->params + ['--publish' => true];
    $contract = ['unassigned,44,GBP,0.75,0,1,1'];
    profitFiles($this, ["$call,60,GBP,0.75"], $contract);
    $this->artisan($this->command, $params)->assertSuccessful();
    $baseline = $this->actingAs($this->admin)->getJson($this->url)->assertJsonPath('excluded', 0)->json('totals');
    $extra = profitCall($this->account, $this->line, null, 60);
    $missing = profitCall($this->account, $this->line, null, 60);
    $rows = ["$call,60,GBP,0.75", "$extra,60,GBP,0.75"];
    $state = financialState();
    profitFiles($this, $rows, $contract);
    $this->artisan($this->command, $params + ['--dispute' => [$extra]])->doesntExpectOutputToContain('margin_percent=')->assertFailed();
    $this->artisan($this->command, $params)->assertFailed();
    $this->assertDatabaseCount('provider_reconciliations', 2);
    $audit = DB::table('provider_reconciliations')->where('revision', 2)->sole();
    expect($this->getJson($this->url)->json('totals'))->toEqual(['margin' => null] + $baseline);
    $details = json_decode($audit->details, true);
    expect($details[$missing]['cost'])->toBeNull()->and($details[$extra]['reason'])->toBe('disputed');
    $this->assertDatabaseHas('billing_ledger_entries', ['call_uuid' => $call, 'id' => $details[$call]['debit'],
        'call_charge_id' => $details[$call]['charge'], 'tenant_id' => $this->tenant->id, 'billing_account_id' => $this->account->id]);
    $this->actingAs($this->admin)->getJson($this->url)->assertJsonPath('matched', 1)->assertJsonPath('excluded', 2)
        ->assertJsonPath('reasons.disputed', 1)->assertJsonPath('reasons.missing_provider', 1)
        ->assertJsonPath('complete', false)->assertJsonPath('totals.margin', null)
        ->assertJsonPath('gateways.data.0.totals.margin', null)
        ->assertJsonPath('totals.retail', '1.200000')->assertJsonPath('totals.wholesale', '0.750000')
        ->assertJsonPath('totals.gross', '0.450000');
    $rows[] = "$missing,60,GBP,0.75";
    profitFiles($this, $rows, $contract);
    $this->artisan($this->command, $params)->assertFailed();
    $this->getJson($this->url)->assertJsonPath('matched', 2)->assertJsonPath('excluded', 1)->assertJsonPath('reasons.disputed', 1);
    $this->artisan($this->command, $params + ['--resolve' => [$extra]])->assertSuccessful();
    $this->getJson($this->url)->assertJsonPath('complete', true)->assertJsonPath('totals.gross', '1.350000');
    expect(DB::table('provider_reconciliations')->where('id', $audit->id)->sole())->toEqual($audit)
        ->and(financialState())->toBe($state);
    $late = (string) Str::uuid();
    $pending = CallRecord::forTenant($this->tenant->id)->where('uuid', $call)->sole()->replicate();
    $pending->forceFill(['uuid' => $late, 'rated' => false, 'rated_at' => null])->save();
    $this->getJson($this->url)->assertJsonPath('reasons.stale', 4)->assertJsonPath('totals', null);
    expect(app(RatingEngine::class)->rateUnratedCalls($this->account))->toBe(1);
    $this->getJson($this->url)->assertJsonPath('reasons.stale', 4)->assertJsonPath('totals', null)->assertJsonPath('complete', false);
    profitFiles($this, [...$rows, "$late,60,GBP,0.75"], $contract);
    $this->artisan($this->command, $params)->assertSuccessful();
    $this->getJson($this->url)->assertJsonPath('matched', 4)->assertJsonPath('totals.retail', '4.800000');
    $this->assertDatabaseCount('provider_reconciliations', 5);
});

it('keeps provider exceptions distinct and never publishes invalid input', function () {
    $call = profitCall($this->account, $this->line, null, 60);
    $row = "$call,60,GBP,0.75";
    $rates = ['unassigned,44,GBP,0.75,0,1,1'];
    $params = $this->params + ['--publish' => true];
    $this->actingAs($this->admin);
    foreach ([[$row, $row], ["$call,60,USD,0.75"]] as $invalid) {
        profitFiles($this, $invalid, $rates);
        $this->artisan($this->command, $params)->assertExitCode(2);
    }
    profitFiles($this, [$row], $rates);
    $this->artisan($this->command, array_diff_key($params, ['--tariffs' => true]))->assertExitCode(2);
    $this->artisan($this->command, $params + ['--dispute' => [(string) Str::uuid()]])->assertExitCode(2);
    $this->assertDatabaseCount('provider_reconciliations', 0);
    $this->getJson($this->url)->assertJsonPath('reasons.unpublished', 1)->assertJsonPath('totals', null);
    foreach ([
        'mismatch' => [["$call,59,GBP,0.75"], $rates],
        'cost_mismatch' => [["$call,60,GBP,0.76"], $rates],
        'unpriced' => [[$row], ['unassigned,33,GBP,0.75,0,1,1']],
        'missing_local' => [[$row, Str::uuid().',60,GBP,0.75'], $rates],
    ] as $reason => [$rows, $contract]) {
        profitFiles($this, $rows, $contract);
        $this->artisan($this->command, $params)->doesntExpectOutputToContain('margin_percent=')->assertFailed();
        $result = $this->getJson($this->url)->assertJsonPath('complete', false)->assertJsonPath('reasons', [$reason => 1]);
        if ($reason !== 'missing_local') {
            $result->assertJsonPath('totals', null);
        }
    }
    // A transaction-local copy simulates a corrupt historical import. The real ledger stays protected.
    DB::statement('CREATE TEMP TABLE billing_ledger_entries ON COMMIT DROP AS SELECT * FROM public.billing_ledger_entries');
    DB::table('pg_temp.billing_ledger_entries')->where('call_uuid', $call)->update(['amount' => '-9.000000']);
    profitFiles($this, [$row], $rates);
    $this->artisan($this->command, $params)->assertFailed();
    $this->getJson($this->url)->assertJsonPath('reasons.unlinked', 1)->assertJsonPath('totals', null);
});

it('denies cost data to sales admins and hides foreign accounts even with the grant', function () {
    $foreign = Tenant::factory()->create();
    $outside = profitAccount($foreign);
    $outside->update(['name' => 'Private customer']);
    $outsideLine = Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '1010']);
    $id = profitCall($outside, $outsideLine, null, 60);
    profitFiles($this, ["$id,60,GBP,0.777777"], ['unassigned,44,GBP,0.777777,0,1,1']);
    $this->artisan($this->command, ['tenant' => $foreign->id, 'account' => $outside->id, '--publish' => true] + $this->params)
        ->assertSuccessful();
    $foreignUrl = str_replace($this->account->id, $outside->id, $this->url);
    $reader = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole('admin');
    $this->actingAs($reader)->get('/billing/reports')->assertInertia(fn ($page) => $page
        ->where('canViewCosts', false)->missing('profit')->missing('accounts'));
    $this->getJson($this->url)->assertForbidden()->assertDontSee('wholesale');
    $this->get($foreignUrl)->assertForbidden()->assertDontSee('Private customer');
    $this->actingAs($this->admin)->getJson($foreignUrl)->assertNotFound()->assertDontSee('Private customer')->assertDontSee('0.777777');
    $this->get($this->url)->assertInertia(fn ($page) => $page->has('accounts', 1)->where('profit.has_data', false)
        ->where('profit.totals', null))->assertDontSee('Private customer');
    $this->artisan($this->command, ['account' => $outside->id] + $this->params)->assertFailed();
});

it('combines full period amounts before stable gateway pagination', function () {
    $rows = $rates = $ids = [];
    foreach (range(1, 27) as $n) {
        $id = profitGateway($this->tenant);
        $ids[] = $id;
        $rows[] = profitCall($this->account, $this->line, $id, 60).',60,GBP,0.75';
        $rates[] = "$id,44,GBP,0.75,0,1,1";
    }
    profitFiles($this, $rows, $rates);
    $params = $this->params + ['--publish' => true];
    $this->artisan($this->command, $params)->assertSuccessful();
    $url = str_replace('to=2026-12-03', 'to=2026-12-04', $this->url);
    $this->actingAs($this->admin)->getJson($url)->assertJsonPath('complete', false)->assertJsonPath('totals.margin', null);
    $next = profitCall($this->account, $this->line, $ids[0], 60, '2026-12-04 00:00:00');
    profitFiles($this, ["$next,60,GBP,0.75"], $rates);
    $this->artisan($this->command, ['day' => '2026-12-04'] + $params)->assertSuccessful();
    $first = $this->getJson($url)->assertJsonPath('totals.gross', '12.600000')->assertJsonPath('totals.margin', '37.5000')
        ->assertJsonPath('matched', 28)->assertJsonCount(25, 'gateways.data')->json();
    $second = $this->getJson($first['gateways']['next_page_url'])->assertJsonCount(2, 'gateways.data')->json();
    sort($ids);
    $all = array_merge($first['gateways']['data'], $second['gateways']['data']);
    expect($second['totals'])->toBe($first['totals'])->and(array_column($all, 'gateway'))->toBe($ids)
        ->and($this->getJson($second['gateways']['prev_page_url'])->json('gateways.data'))->toBe($first['gateways']['data']);
});

it('retains zero revenue losses and truncates ratios', function (string $sell, string $buy, string $gross, ?string $margin) {
    $account = profitAccount($this->tenant, 'GBP', $sell);
    $uuid = profitCall($account, $this->line, null, 60);
    profitFiles($this, ["$uuid,60,GBP,$buy"], ["unassigned,44,GBP,$buy,0,1,1"]);
    $this->artisan($this->command, ['account' => $account->id, '--publish' => true] + $this->params)
        ->expectsOutput("account GBP wholesale=$buy retail=$sell gross=$gross margin_percent=".($margin ?? 'n/a'))->assertSuccessful();
    $this->actingAs($this->admin)->getJson(str_replace($this->account->id, $account->id, $this->url))
        ->assertJsonPath('totals.gross', $gross)->assertJsonPath('totals.margin', $margin)->assertJsonPath('complete', true);
})->with([
    ['0.000000', '0.020000', '-0.020000', null],
    ['0.002470', '0.001000', '0.001470', '59.5141'],
]);

it('prices the same minute on two gateways at the UTC revision boundary without changing retail', function () {
    $a = profitGateway($this->tenant);
    $b = profitGateway($this->tenant);
    $one = profitCall($this->account, $this->line, $a, 60);
    $two = profitCall($this->account, $this->line, $b, 60);
    $state = financialState();
    profitFiles($this, ["$one,60,GBP,0.30", "$two,60,GBP,0.90"], []);
    $header = 'gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds,rounding_policy,from_utc,until_utc';
    $rates = [
        "$a,442,GBP,0.30,0,1,1,elapsed,2026-12-03,2026-12-04",
        "$a,442,GBP,0.70,0,1,1,elapsed,2026-12-01,2026-12-03",
        "$a,44,GBP,0.80,0,1,1,elapsed,2026-12-01,2027-01-01",
        "$b,44,GBP,0.90,0,1,1,elapsed,2026-12-01,2027-01-01",
    ];
    file_put_contents($this->rates, "$header\n".implode("\n", $rates)."\n");
    $this->artisan($this->command, $this->params + ['--publish' => true])
        ->expectsOutput('account GBP wholesale=1.200000 retail=2.400000 gross=1.200000 margin_percent=50.0000')
        ->assertSuccessful();
    expect(financialState())->toBe($state);
    $contract = new \App\Services\Billing\SupplierTariffs($this->rates, 'GBP');
    expect($contract->expected($a, '+44222', 60, '2026-12-02'))->toBe('0.700000')
        ->and($contract->expected($a, '+44222', 60, '2026-12-04'))->toBe('0.800000')
        ->and($contract->expected($b, '+44222', 60, '2027-01-01'))->toBeNull()
        ->and($contract->expected((string) Str::uuid(), '+44222', 60, '2026-12-03'))->toBeNull();
    foreach (['2026-12-02', '2026-02-30'] as $start) {
        file_put_contents($this->rates, "$header\n".$rates[0]."\n$a,442,GBP,1,0,1,1,elapsed,$start,2026-12-05\n");
        expect(fn () => new \App\Services\Billing\SupplierTariffs($this->rates, 'GBP'))
            ->toThrow(InvalidArgumentException::class);
    }
});

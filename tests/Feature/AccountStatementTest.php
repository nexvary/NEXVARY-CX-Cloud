<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingLedger;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\OutboundAdmission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.timezone' => 'UTC']);
    $this->start = CarbonImmutable::parse('2030-03-10 05:00 UTC'); // Midnight in New York, 23-hour day.
    $this->travelTo($this->start->subHour());
    $this->tenant = Tenant::factory()->create(['timezone' => 'America/New_York', 'settings' => ['outbound_policy' => [
        'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $table = RateTable::create(['name' => 'Statement', 'enabled' => true, 'currency' => 'GBP']);
    foreach (['44' => '2.00', '33' => '3.00'] as $prefix => $price) {
        $table->rates()->create(['prefix' => $prefix, 'rate_per_minute' => $price, 'minimum_duration' => 1, 'billing_increment' => 1]);
    }
    $this->account = BillingAccount::create(['tenant_id' => $this->tenant->id, 'currency' => 'GBP', 'type' => 'prepaid',
        'name' => 'Synthetic', 'rate_table_id' => $table->id, 'enabled' => true, 'balance' => '10.00']);
    $this->line = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '4101', 'enabled' => true]);
    $this->line->forceFill(['billing_account_id' => $this->account->id])->save();
    $this->ledger = app(BillingLedger::class);
    $this->url = "/billing/accounts/{$this->account->id}/statement?from=2030-03-10&to=2030-03-10";
});

function statementHold(object $test, string $number): string
{
    $id = (string) Str::uuid();
    expect(app(OutboundAdmission::class)->admit($test->tenant->id, $id, $test->tenant->sipDomain(), '4101', $number))->toBe(60);

    return $id;
}

function statementState(): array
{
    return array_map(fn ($table) => DB::table($table)->orderByRaw('1')->get()->toJson(),
        ['billing_accounts', 'billing_ledger_entries', 'billing_invoice_entries', 'invoices', 'outbound_call_reservations', 'call_charges']);
}

it('reconstructs a prepaid day from posted entries and actual hold events', function () {
    $id = statementHold($this, '+44222');
    $this->travelTo($this->start);
    statementHold($this, '+33222');
    $this->travelTo($this->start->addHour());
    CallRecord::create(['tenant_id' => $this->tenant->id, 'billing_account_id' => $this->account->id, 'uuid' => $id,
        'direction' => 'outbound', 'caller_id_number' => '4101', 'destination_number' => '+44222',
        'started_at' => $this->start->subHour(), 'ended_at' => $this->start->subHour()->addSeconds(36),
        'duration_seconds' => 36, 'billable_seconds' => 36]);
    DB::table('outbound_call_reservations')->where('call_uuid', $id)->update(['ended_at' => $this->start->subMinutes(59)]);
    expect(app(RatingEngine::class)->rateUnratedCalls($this->account))->toBe(1)
        ->and(app(RatingEngine::class)->rateUnratedCalls($this->account))->toBe(0);
    DB::table('outbound_call_reservations')->where('call_uuid', $id)->delete();
    $this->travelTo($this->start->addHours(2));
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '0.5', 'Test credit');
    $source = $this->account->ledgerEntries()->where('kind', 'adjustment')->sole();
    $this->ledger->reverseAdjustment($this->account, $source->id, Str::uuid(), $this->admin->id, 'Undo credit');
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '1', 'Final credit');
    $this->travelTo($this->start->addHours(23));
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '5', 'Next midnight');
    $before = statementState();
    $page = $this->actingAs($this->admin)->get($this->url)->assertOk()->inertiaProps();
    $report = $page['statement'];
    if (getenv('CX_STATEMENT_BROWSER') === '1') {
        $empty = $this->get(str_replace('2030-03-10', '2030-03-09', $this->url))->inertiaProps();
        $browser = new \Symfony\Component\Process\Process(['node', 'scripts/qa-account-statement.mjs'], base_path());
        $browser->setInput(json_encode(['day' => $page, 'unknown' => $empty], JSON_THROW_ON_ERROR));
        $browser->mustRun();
        expect(substr_count($browser->getOutput(), 'passed'))->toBe(4);
    }
    expect($report['complete'])->toBeTrue()->and($report['timezone'])->toBe('America/New_York')
        ->and($report['opening'])->toBe(['balance' => '10.000000', 'reserved' => '2.000000', 'available' => '8.000000'])
        ->and($report['closing'])->toBe(['balance' => '9.800000', 'reserved' => '3.000000', 'available' => '6.800000'])
        ->and($report['totals'])->toBe(['call_debit' => '-1.200000', 'adjustment' => '1.500000',
            'reversal' => '-0.500000', 'hold' => '3.000000', 'release' => '-2.000000']);
    $rows = collect($report['movements']['data']);
    expect($rows->pluck('kind')->all())->toBe(['hold', 'release', 'call_debit', 'adjustment', 'reversal', 'adjustment'])
        ->and($rows->pluck('available')->all())->toBe(['5.000000', '7.000000', '5.800000', '6.300000', '5.800000', '6.800000'])
        ->and($rows[4]['reverses_id'])->toBe($source->id)
        ->and(statementState())->toBe($before);
});

it('keeps period totals stable across tied pages and requires reload after a late posting', function () {
    $this->travelTo($this->start->subMinute());
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '1', 'Prior posting');
    $this->travelTo($this->start->addHour());
    foreach (range(1, 43) as $i) {
        $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '0.000001', "Credit $i");
    }
    $before = statementState();
    $this->actingAs($this->admin);
    $url = $this->url;
    $sequences = [];
    foreach ([20, 20, 3] as $size) {
        $r = $this->get($url)->assertOk()->inertiaProps('statement');
        expect($r['opening']['balance'])->toBe('11.000000')->and($r['closing']['balance'])->toBe('11.000043')
            ->and($r['totals']['adjustment'])->toBe('0.000043')->and($r['movements']['data'])->toHaveCount($size);
        array_push($sequences, ...array_column($r['movements']['data'], 'sequence'));
        $url = $r['movements']['next_page_url'];
    }
    expect($sequences)->toBe(range(3, 45))->and($url)->toBeNull()->and(statementState())->toBe($before);
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '-0.100000', 'Concurrent posting');
    $this->get($r['movements']['prev_page_url'])->assertInertia(fn ($page) => $page
        ->where('statement.changed', true)->missing('statement.movements')->missing('statement.totals'));
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('statement.closing.balance', '10.900043'));
    $this->get($this->url.'&page=2')->assertStatus(409);
});

it('retains spanning holds and releases without debits after cleanup', function () {
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '1', 'Prior balance');
    $spanning = statementHold($this, '+44222');
    $this->travelTo($this->start);
    $released = statementHold($this, '+33222');
    $this->travelTo($this->start->addHour());
    DB::table('outbound_call_reservations')->where('call_uuid', $released)->update(['hold_released_at' => now()]);
    $this->travelTo($this->start->addHours(24));
    DB::table('outbound_call_reservations')->where('call_uuid', $spanning)->update(['hold_released_at' => now()]);
    DB::table('outbound_call_reservations')->whereIn('call_uuid', [$spanning, $released])->delete();
    $r = $this->actingAs($this->admin)->get($this->url)->inertiaProps('statement');
    expect($r['opening'])->toBe($r['closing'])->and($r['closing']['reserved'])->toBe('2.000000')
        ->and($r['closing']['available'])->toBe('9.000000')->and($r['totals']['call_debit'])->toBe('0.000000')
        ->and($r['totals']['hold'])->toBe('3.000000')->and($r['totals']['release'])->toBe('-3.000000');
});

it('marks unknown legacy hold history and absent ledger coverage explicitly', function () {
    $this->travelTo($this->start->addDay());
    DB::table('outbound_call_reservations')->insert(['tenant_id' => $this->tenant->id, 'billing_account_id' => $this->account->id,
        'call_uuid' => Str::uuid(), 'extension_id' => $this->line->id, 'destination' => '+44222',
        'reserved_amount' => '1.00', 'expires_at' => $this->start->subDay()]);
    $this->actingAs($this->admin)->get($this->url)->assertInertia(fn ($page) => $page
        ->where('statement.complete', false)->where('statement.status', 'uninitialized')
        ->where('statement.holds_known', false)->where('statement.closing.reserved', null)
        ->where('statement.opening.available', null)->where('statement.totals.hold', null));
    $this->get(str_replace('2030-03-10', '2020-01-01', $this->url))->assertInertia(fn ($page) => $page
        ->where('statement.holds_known', false));
});

it('isolates tenant accounts, currencies and postpaid credit on a quiet day', function () {
    $usd = BillingAccount::create(['tenant_id' => $this->tenant->id, 'currency' => 'USD', 'name' => 'Second',
        'type' => 'postpaid', 'credit_limit' => '20', 'balance' => '0', 'enabled' => true]);
    $foreign = BillingAccount::create(['tenant_id' => Tenant::factory()->create()->id, 'currency' => 'USD',
        'name' => 'Foreign account', 'balance' => '1234.567890', 'enabled' => true]);
    $this->ledger->postAdjustment($usd, Str::uuid(), $this->admin->id, '-0.75', 'Postpaid balance');
    $this->travelTo($this->start->addDay());
    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]))->get($this->url)->assertForbidden();
    $this->actingAs($this->admin)->get(str_replace($this->account->id, $foreign->id, $this->url))
        ->assertNotFound()->assertDontSee('Foreign account')->assertDontSee('1234.567890');
    $response = $this->get(str_replace($this->account->id, $usd->id, $this->url))->assertOk()
        ->assertDontSee('Foreign account')->assertDontSee('wholesale')->assertDontSee('margin_percent');
    $r = $response->inertiaProps('statement');
    expect($response->inertiaProps('accounts'))->toHaveCount(2)->and($r['currency'])->toBe('USD')
        ->and($r['complete'])->toBeTrue()->and($r['movements']['total'])->toBe(0)
        ->and($r['opening'])->toBe($r['closing'])->and($r['closing']['balance'])->toBe('-0.750000')
        ->and($r['closing']['available'])->toBeNull()->and($r['credit_limit'])->toBe('20.000000');
});

it('separates the two occurrences of the repeated hour on a 25-hour day', function () {
    $this->travelTo(CarbonImmutable::parse('2030-11-03 05:30 UTC'));
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '1', 'First hour');
    $this->travelTo(CarbonImmutable::parse('2030-11-03 06:30 UTC'));
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '2', 'Second hour');
    $this->travelTo(CarbonImmutable::parse('2030-11-04 04:59:59 UTC'));
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '3', 'Last second');
    $this->travelTo(CarbonImmutable::parse('2030-11-04 05:00 UTC'));
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '4', 'Next day');
    $report = $this->actingAs($this->admin)->get(str_replace('2030-03-10', '2030-11-03', $this->url))->inertiaProps('statement');
    expect($report['opening']['balance'])->toBe('10.000000')->and($report['closing']['balance'])->toBe('16.000000')
        ->and(array_column($report['movements']['data'], 'posted'))->toBe([
            '2030-11-03 01:30:00 -04:00', '2030-11-03 01:30:00 -05:00', '2030-11-03 23:59:59 -05:00',
        ]);
});

it('subtracts open holds from postpaid credit and rejects out-of-range debits before reservation', function () {
    $this->account->update(['type' => 'postpaid', 'credit_limit' => '15.00']);
    $this->travelTo($this->start);
    $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '-11.5', 'Synthetic correction');
    statementHold($this, '+44222');
    $report = $this->actingAs($this->admin)->get($this->url)->assertOk()->inertiaProps('statement');
    expect($report['closing'])->toBe(['balance' => '-1.500000', 'reserved' => '2.000000', 'available' => null])
        ->and($report['current_credit_available'])->toBe('11.500000');
    $this->account->update(['credit_limit' => null]);
    $budget = app(\App\Services\Billing\BillingBudget::class);
    expect($budget->funded($this->account->refresh(), '999999996.499999'))->toBeTrue()
        ->and($budget->funded($this->account, '999999996.500000'))->toBeFalse()
        ->and($budget->funded($this->account, '1000000000.000000'))->toBeFalse();
    expect(fn () => $this->ledger->postAdjustment($this->account, Str::uuid(), $this->admin->id, '1000000000', 'Overflow'))
        ->toThrow(DomainException::class);
    expect($this->account->refresh()->balance)->toBe('-1.500000');
});

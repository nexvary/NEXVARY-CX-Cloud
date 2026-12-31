<?php

use App\Models\BillingAccount;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\BundlePreview;
use App\Services\Billing\PlanPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->company = Tenant::factory()->create(['timezone' => 'America/New_York']);
    $this->pricing = RateTable::create(['name' => 'Preview GBP', 'currency' => 'GBP', 'enabled' => true]);
    $this->pricing->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.60', 'billing_increment' => 6, 'minimum_duration' => 6]);
    $this->ownerAccount = BillingAccount::create(['tenant_id' => $this->company->id, 'name' => 'Preview',
        'type' => 'prepaid', 'balance' => '2.00', 'currency' => 'GBP', 'rate_table_id' => $this->pricing->id, 'enabled' => true]);
    $this->scope = [$this->company->id, $this->ownerAccount->id];
});

it('closes local periods in arrears once and preserves state through pause, change, cancellation and rollback', function () {
    [$tenant, $account] = $this->scope;
    $service = app(PlanPreview::class);
    $move = fn ($date) => $this->travelTo(Carbon::parse($date, 'America/New_York'));
    $change = fn ($action, $plan = null, $price = null) =>
        $service->transition($tenant, $account, (string) Str::uuid(), $action, $plan, $price);
    $renew = fn ($period) => $service->renew($tenant, $account, $period);
    $move('2023-12-16 12:00');
    $id = (string) Str::uuid();
    $args = compact('tenant', 'account') + ['action' => 'create', 'reference' => $id, '--plan' => 'a', '--monthly' => '31'];
    $this->artisan('nexvary:billing:plan-preview', $args)->assertSuccessful();
    $this->artisan('nexvary:billing:plan-preview', $args)->assertSuccessful();
    $this->artisan('nexvary:billing:plan-preview', ['--monthly' => '310'] + $args)->assertFailed();
    $change('activate');
    expect(fn () => $renew('2023-12'))->toThrow(DomainException::class);
    $move('2024-01-01');
    expect(fn () => DB::transaction(function () use ($renew) {
        $renew('2023-12');
        throw new RuntimeException('Interrupted before commit');
    }))->toThrow(RuntimeException::class, 'Interrupted before commit');
    $this->assertDatabaseCount('plan_preview_months', 0);
    foreach (range(1, 3) as $i) {
        expect($renew('2023-12')->amount)->toBe('15.500000');
    }
    $this->assertDatabaseCount('plan_preview_months', 1);
    $move('2024-01-10');
    $change('suspend');
    $move('2024-01-20');
    $change('resume');
    $move('2024-01-25');
    $change('change', 'b', '62');
    $move('2024-02-01');
    expect($renew('2024-01')->amount)->toBe('28.000000');
    $move('2024-04-01');
    expect((int) $renew('2024-02')->period_seconds)->toBe(29 * 86400)
        ->and((int) $renew('2024-03')->period_seconds)->toBe(31 * 86400 - 3600)
        ->and($renew('2024-03')->amount)->toBe('62.000000');
    $move('2024-04-16');
    $change('cancel');
    $move('2024-06-01');
    expect($renew('2024-04')->amount)->toBe('31.000000')
        ->and(fn () => $renew('2024-05'))->toThrow(DomainException::class)
        ->and(fn () => $change('resume'))->toThrow(DomainException::class);
    $this->assertDatabaseCount('plan_preview_events', 6);
    $this->assertDatabaseCount('billing_ledger_entries', 0);
});

it('pins allowances at admission, returns failed holds once and rates only excess against frozen terms', function () {
    $this->freezeSecond();
    [$tenant, $account] = $this->scope;
    $service = app(BundlePreview::class);
    $now = now()->timestamp;
    $grant = fn ($id, $prefix, $priority) => $service->grant($tenant, $account, $id, $prefix, 1, $now, $now + 60, $priority);
    $reserve = fn ($id, $cap) => $service->reserve($tenant, $account, $id, '44123', $cap);
    $close = fn ($id, $seconds) => $service->settle($tenant, $account, $id, $seconds);
    [$a, $b, $c, $x, $y, $z] = array_map(fn () => (string) Str::uuid(), range(1, 6));
    $grant($a, '44', 20);
    $grant($b, '441', 10);
    $grant($c, '442', 1);
    $reserve($x, 75);
    expect((int) $grant($a, '44', 20)->available_seconds)->toBe(45)
        ->and((int) $grant($b, '441', 10)->available_seconds)->toBe(0);
    $close($x, 0);
    $close($x, 0);
    expect((int) $grant($a, '44', 20)->available_seconds)->toBe(60)
        ->and(fn () => $close($x, 10))->toThrow(DomainException::class)
        ->and(fn () => $reserve($x, 75))->toThrow(DomainException::class);
    $reserve($y, 180);
    expect((int) $reserve($y, 180)->held_seconds)->toBe(120)
        ->and(fn () => $reserve($y, 170))->toThrow(DomainException::class)
        ->and((int) $grant($c, '442', 1)->available_seconds)->toBe(60);
    $this->pricing->rates()->update(['rate_per_minute' => '1.20']);
    $this->travel(135)->seconds();
    expect((int) $close($y, 133)->used_seconds)->toBe(120)
        ->and($close($y, 133)->overage)->toBe('0.180000')
        ->and((int) $reserve($z, 60)->held_seconds)->toBe(0)
        ->and($close($z, 60)->overage)->toBe('1.200000')
        ->and($this->ownerAccount->fresh()->balance)->toBe('2.000000');
    $this->assertDatabaseCount('billing_ledger_entries', 0);
});
it('allocates a subscription across local midnight and refuses a conflicting timezone replay', function () {
    [$tenant, $account] = $this->scope;
    $plan = app(PlanPreview::class);
    $this->travelTo(Carbon::parse('2024-01-31 12:00', 'America/New_York'));
    $plan->transition($tenant, $account, (string) Str::uuid(), 'create', 'monthly', '31');
    $plan->transition($tenant, $account, (string) Str::uuid(), 'activate');
    $this->travelTo(Carbon::parse('2024-02-01 12:00', 'America/New_York'));
    $plan->transition($tenant, $account, (string) Str::uuid(), 'cancel');
    $this->travelTo(Carbon::parse('2024-03-01 12:00', 'America/New_York'));
    expect((int) $plan->renew($tenant, $account, '2024-01')->active_seconds)->toBe(43200)
        ->and((int) $plan->renew($tenant, $account, '2024-02')->active_seconds)->toBe(43200);
    config(['nexvary.subscription_lab' => "$tenant/$account"]);
    $ledger = app(\App\Services\Billing\BillingLedger::class);
    $january = $ledger->closeLabSubscription($tenant, $account, '2024-01');
    $february = $ledger->closeLabSubscription($tenant, $account, '2024-02');
    expect($january->total)->toBe('0.50')
        ->and($february->total)->toBe('0.53')
        ->and($this->ownerAccount->refresh()->balance)->toBe('0.970000');
    $this->company->forceFill(['timezone' => 'UTC'])->saveOrFail();
    expect(fn () => $plan->renew($tenant, $account, '2024-02'))->toThrow(DomainException::class);
});

it('posts a closed leap month exactly once only for the enrolled lab wallet', function () {
    [$tenant, $account] = $this->scope;
    $plans = app(PlanPreview::class);
    $ledger = app(\App\Services\Billing\BillingLedger::class);
    $run = fn () => $ledger->closeLabSubscription($tenant, $account, '2024-02');
    $this->travelTo(Carbon::parse('2024-02-01', 'America/New_York'));
    $plans->transition($tenant, $account, (string) Str::uuid(), 'create', 'test', '1.45');
    $plans->transition($tenant, $account, (string) Str::uuid(), 'activate');
    $this->travelTo(Carbon::parse('2024-03-01', 'America/New_York'));
    expect($run)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    config(['nexvary.subscription_lab' => "$tenant/$account"]);
    $bill = $run();
    expect($run()->id)->toBe($bill->id)
        ->and($bill->period_to->toDateString())->toBe('2024-02-29')
        ->and($bill->total)->toBe('1.45')
        ->and($this->ownerAccount->refresh()->balance)->toBe('0.550000')
        ->and($this->ownerAccount->ledgerEntries()->where('kind', 'subscription')->count())->toBe(1)
        ->and($ledger->reconcile($this->ownerAccount)['status'])->toBe('balanced');
    $this->assertDatabaseCount('billing_invoice_entries', 1);
    $this->travelTo(Carbon::parse('2024-04-01', 'America/New_York'));
    expect(fn () => $ledger->closeLabSubscription($tenant, $account, '2024-03'))->toThrow(DomainException::class);
    $this->assertDatabaseCount('invoices', 1);
});

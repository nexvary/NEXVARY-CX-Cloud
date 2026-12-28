<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Invoice;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\RatingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('locks invoice tax to the draft, rounds a half-cent once and isolates account settings', function () {
    config(['nexvary.installed' => true]);
    $owner = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $owner->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $table = RateTable::create(['name' => 'Tax fixture', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.36']);
    $make = fn ($tenant) => BillingAccount::create(['tenant_id' => $tenant, 'name' => 'Tax account',
        'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true]);
    $account = $make($owner->id);
    $outside = $make(Tenant::factory()->create()->id);
    $route = route('billing.invoices.tax', $account);
    $this->actingAs($admin)->patch(route('billing.invoices.tax', $outside), ['percent' => '10'])->assertNotFound();
    foreach (['-1', '100.01', '1.123', '1e1', ''] as $bad) {
        $this->patch($route, ['percent' => $bad])->assertSessionHasErrors('percent');
    }
    $this->patch($route, ['percent' => '12.5'])->assertRedirect();
    $this->get(route('billing.invoices'))->assertInertia(fn ($page) => $page
        ->where('taxRates.'.$account->id, '12.50')->missing('taxRates.'.$outside->id));
    $data = ['account_id' => $account->id, 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString()];
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $balance = $account->refresh()->balance;
    $this->patch(route('billing.invoices.schedule', $account), ['enabled' => true])->assertRedirect();
    $invoice = app(InvoiceDrafts::class)->create($owner->id, $data, true);
    expect($invoice->subtotal)->toBe('0.36')->and($invoice->tax)->toBe('0.05')->and($invoice->total)->toBe('0.41')
        ->and($invoice->line_items[0]['tax_percent'])->toBe('12.50');
    $this->patch($route, ['percent' => '0'])->assertRedirect();
    $this->post(route('billing.invoices.draft'), $data)->assertRedirect(route('billing.invoices.show', $invoice));
    expect(Invoice::query()->sole()->total)->toBe('0.41')->and($account->refresh()->balance)->toBe($balance);

    $issue = route('billing.invoices.issue', $invoice);
    $due = ['due_date' => now()->addDays(14)->toDateString()];
    $other = User::factory()->create(['tenant_id' => $outside->tenant_id])->assignRole('admin');
    $this->actingAs($other)->post($issue, $due)->assertNotFound();
    $this->actingAs($admin)->post($issue, ['due_date' => '2001-01-01'])->assertSessionHasErrors('due_date');
    $draftNumber = $invoice->invoice_number;
    DB::beginTransaction();
    $number = app(InvoiceDrafts::class)->issue($owner->id, $invoice->id, $due['due_date'])->invoice_number;
    DB::rollBack();
    expect($invoice->refresh()->invoice_number)->toBe($draftNumber)->and($invoice->status)->toBe('draft');
    foreach ([1, 2] as $attempt) {
        $this->post($issue, $due)->assertRedirect(route('billing.invoices.show', $invoice));
        expect($invoice->refresh()->invoice_number)->toBe($number)->toBe('INV-'.$invoice->id)
            ->and($invoice->status)->toBe('issued')->and($invoice->due_date)->toBe($due['due_date'])
            ->and($invoice->total)->toBe('0.41')->and($account->refresh()->balance)->toBe($balance);
    }
    $this->post($issue, ['due_date' => now()->addDays(15)->toDateString()])->assertConflict();
    expect($invoice->refresh()->due_date)->toBe($due['due_date']);
});

it('freezes currency precision at draft time and uses it for tax and issue', function ($currency, $rate, $subtotal, $tax, $total) {
    $owner = Tenant::factory()->create(['timezone' => 'UTC']);
    $table = RateTable::create(['name' => 'Precision', 'currency' => $currency, 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $rate]);
    $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Precision',
        'currency' => $currency, 'rate_table_id' => $table->id, 'enabled' => true]);
    $owner->update(['settings' => [InvoiceDrafts::TAX_SETTING => [$account->id => '12.50']]]);
    $data = ['account_id' => $account->id, 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString()];
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $service = app(InvoiceDrafts::class);
    $draft = $service->create($owner->id, $data);
    $issued = $service->issue($owner->id, $draft->id, now()->addWeek()->toDateString())->refresh();
    expect($issued->subtotal)->toBe($subtotal)->and($issued->tax)->toBe($tax)->and($issued->total)->toBe($total);
})->with([
    ['JPY', '3.500000', '4', '1', '5'],
    ['KWD', '1.235500', '1.236', '0.155', '1.391'],
    ['CLF', '1.234550', '1.2346', '0.1543', '1.3889'],
]);

it('preserves historical two-place amounts across migration and refuses lossy rollback', function () {
    $migration = require database_path('migrations/2026_12_27_000001_invoice_minor_units.php');
    $migration->down();
    $owner = Tenant::factory()->create();
    $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Historical', 'currency' => 'KWD']);
    $invoice = Invoice::create(['billing_account_id' => $account->id, 'invoice_number' => 'HISTORICAL',
        'period_from' => '2020-01-01', 'period_to' => '2020-01-31', 'subtotal' => '9999999999999.99',
        'tax' => '0.00', 'total' => '9999999999999.99', 'currency' => 'KWD']);
    $migration->up();
    expect($invoice->refresh()->total)->toBe('9999999999999.99')->and($invoice->minor_units)->toBe(2);
    $migration->down();
    expect($invoice->refresh()->total)->toBe('9999999999999.99');
    $migration->up();
    $invoice->update(['minor_units' => 3, 'subtotal' => '1.001', 'total' => '1.001']);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Rollback would discard invoice precision.');
    expect($invoice->refresh()->total)->toBe('1.001');
});

it('freezes adjustments before tax and rejects a modified component on issue', function () {
    config(['nexvary.installed' => true]);
    $owner = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $owner->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $table = RateTable::create(['name' => 'Tax fixture', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.36']);
    $make = fn ($tenant) => BillingAccount::create(['tenant_id' => $tenant, 'name' => 'Tax account',
        'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true]);
    $account = $make($owner->id);
    $outside = $make(Tenant::factory()->create()->id);
    $route = route('billing.invoices.tax', $account);
    $this->actingAs($admin)->patch(route('billing.invoices.tax', $outside), ['percent' => '10'])->assertNotFound();
    $rates = ['percent' => '12.5', 'discount' => '12.5', 'surcharge' => '5'];
    $this->patch(route('billing.invoices.tax', $outside), $rates)->assertNotFound();
    $this->patch($route, ['discount' => '100.01'] + $rates)->assertSessionHasErrors('discount');
    $this->patch($route, ['surcharge' => '-1'] + $rates)->assertSessionHasErrors('surcharge');
    $this->patch($route, $rates)->assertRedirect();
    $data = ['account_id' => $account->id, 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString()];
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $balance = $account->refresh()->balance;
    $drafts = app(InvoiceDrafts::class);
    $invoice = $drafts->create($owner->id, $data);
    $items = $invoice->line_items;
    expect($items[0]['adjustments']['actor'])->toBe($admin->id)
        ->and($items[0]['adjustments']['discount_amount'])->toBe('0.05')
        ->and($items[0]['adjustments']['surcharge_amount'])->toBe('0.02')
        ->and($invoice->subtotal)->toBe('0.33')->and($invoice->tax)->toBe('0.04')->and($invoice->total)->toBe('0.37');
    $this->patch($route, ['percent' => '0', 'discount' => '0', 'surcharge' => '0'])->assertRedirect();
    expect($drafts->create($owner->id, $data)->id)->toBe($invoice->id);
    $issue = route('billing.invoices.issue', $invoice);
    $due = ['due_date' => now()->addDays(14)->toDateString()];
    $bad = $items;
    $bad[0]['adjustments']['discount_amount'] = '0.00';
    $invoice->update(['line_items' => $bad]);
    $this->post($issue, $due)->assertStatus(409);
    $invoice->update(['line_items' => $items]);
    $this->post($issue, $due)->assertRedirect();
    $this->post($issue, $due)->assertRedirect();
    expect($invoice->refresh()->total)->toBe('0.37')->and($account->refresh()->balance)->toBe($balance);
});

it('applies rounded adjustments before tax at each supported precision', function ($currency, $rate, $subtotal, $tax, $total) {
    $owner = Tenant::factory()->create(['timezone' => 'UTC']);
    $table = RateTable::create(['name' => 'Precision', 'currency' => $currency, 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $rate]);
    $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Precision',
        'currency' => $currency, 'rate_table_id' => $table->id, 'enabled' => true]);
    $owner->update(['settings' => [InvoiceDrafts::ADJUSTMENTS => [$account->id => [
        'actor' => (string) Str::uuid(), 'discount' => '12.50', 'surcharge' => '5.00']],
        InvoiceDrafts::TAX_SETTING => [$account->id => '12.50']]]);
    $data = ['account_id' => $account->id, 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString()];
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $service = app(InvoiceDrafts::class);
    $draft = $service->create($owner->id, $data);
    $issued = $service->issue($owner->id, $draft->id, now()->addWeek()->toDateString())->refresh();
    expect($issued->subtotal)->toBe($subtotal)->and($issued->tax)->toBe($tax)->and($issued->total)->toBe($total);
})->with([
    ['JPY', '4.000000', '3', '0', '3'],
    ['GBP', '0.360000', '0.33', '0.04', '0.37'],
    ['KWD', '1.236000', '1.143', '0.143', '1.286'],
    ['CLF', '1.000000', '0.9250', '0.1156', '1.0406'],
]);

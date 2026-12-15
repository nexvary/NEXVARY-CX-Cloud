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
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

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
});

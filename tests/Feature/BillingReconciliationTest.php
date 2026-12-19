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

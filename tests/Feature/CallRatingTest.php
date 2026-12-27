<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('posts a single precise charge for a finalized answered tenant call', function () {
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Synthetic GBP tariff', 'currency' => 'GBP', 'enabled' => true]);
    $account = BillingAccount::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic account', 'currency' => 'GBP', 'balance' => '12.345678',
        'rate_table_id' => $table->id, 'enabled' => true,
    ]);
    foreach (['1' => '0.060000', '1202' => '0.012345'] as $prefix => $amount) {
        DB::table('rates')->insert([
            'id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => $prefix,
            'rate_per_minute' => $amount, 'connection_fee' => '0.000001', 'billing_increment' => 6,
        ]);
    }
    $makeCall = fn ($tenantId, $ended, $answeredSeconds) => CallRecord::create([
        'uuid' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+12025550100',
        'started_at' => now()->subMinute(), 'ended_at' => $ended,
        'duration_seconds' => 60, 'billable_seconds' => $answeredSeconds,
    ]);
    $call = $makeCall($tenant->id, now(), 7);
    $makeCall($tenant->id, null, 7);
    $makeCall($tenant->id, now(), 0);
    $makeCall($foreign->id, now(), 7);

    $engine = app(RatingEngine::class);
    $this->artisan('nexvary:billing:rate-account', ['account' => $account->id])
        ->expectsOutput('Posted 1 new rating ledger entries.')->assertSuccessful();
    expect($engine->rateUnratedCalls($account))->toBe(0);
    $charge = DB::table('call_charges')->sole();
    expect($charge->call_record_id)->toBe($call->id)->and($charge->prefix_matched)->toBe('1202')
        ->and((int) $charge->billable_seconds)->toBe(12)
        ->and((string) $charge->amount)->toBe('0.002470')->and($charge->currency)->toBe('GBP');
    expect((bool) $call->fresh()->rated)->toBeTrue();
    expect($account->refresh()->balance)->toBe('12.343208');
    $entries = $account->ledgerEntries()->orderBy('sequence')->get();
    expect($entries->pluck('kind')->all())->toBe(['opening', 'call_debit']);
    expect($entries[0]->amount)->toBe('12.345678')->and($entries[0]->balance_after)->toBe('12.345678');
    expect($entries[1]->amount)->toBe('-0.002470')->and($entries[1]->balance_after)->toBe('12.343208')
        ->and($entries[1]->call_charge_id)->toBe($charge->id);

    $path = tempnam(sys_get_temp_dir(), 'provider');
    $rates = tempnam(sys_get_temp_dir(), 'tariffs');
    try {
        $params = ['tenant' => $tenant->id, 'account' => $account->id,
            'day' => $call->started_at->copy()->utc()->toDateString(), 'csv' => $path];
        $header = "uuid,answered_seconds,currency,wholesale\n";
        $row = "{$call->uuid},7,GBP,0.001000\n";
        file_put_contents($path, $header.$row);
        $this->artisan('nexvary:billing:reconcile', $params)
            ->expectsOutput('unassigned GBP wholesale=0.001000 retail=0.002470 gross=0.001470')
            ->expectsOutput('unassigned margin_percent=59.5141')
            ->expectsOutput('account GBP wholesale=0.001000 retail=0.002470 gross=0.001470 margin_percent=59.5141')
            ->assertSuccessful();
        $checkedHeader = "uuid,answered_seconds,currency,wholesale,expected_wholesale\n";
        $checkedRow = "{$call->uuid},7,GBP,0.001000,";
        file_put_contents($path, $checkedHeader.$checkedRow."0.001\n");
        $this->artisan('nexvary:billing:reconcile', $params)
            ->expectsOutput('wholesale_mismatches=0')
            ->expectsOutput('account GBP wholesale=0.001000 retail=0.002470 gross=0.001470 margin_percent=59.5141')
            ->assertSuccessful();
        foreach (['0.000999', '0.001001'] as $expected) {
            file_put_contents($path, $checkedHeader.$checkedRow.$expected."\n");
            $this->artisan('nexvary:billing:reconcile', $params)
                ->expectsOutput('matched=0 missing_provider=0 missing_local=0 mismatched=1')
                ->expectsOutput('wholesale_mismatches=1')
                ->doesntExpectOutputToContain('margin_percent=')
                ->assertFailed();
        }
        foreach ([$row, $checkedRow."\n", $checkedRow."0.0010001\n"] as $invalid) {
            file_put_contents($path, $checkedHeader.$invalid);
            $this->artisan('nexvary:billing:reconcile', $params)->assertExitCode(2);
        }
        $tariffHeader = "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n";
        $contract = "unassigned,1202,GBP,0.004,0.0002,6,6\n";
        $verify = $params + ['--tariffs' => $rates];
        file_put_contents($rates, $tariffHeader."unassigned,1,GBP,0.8,0,1,1\n".$contract);
        file_put_contents($path, $header.$row);
        $this->artisan('nexvary:billing:reconcile', $verify)
            ->expectsOutput('tariff_mismatches=0 unpriced=0')
            ->expectsOutput('account GBP wholesale=0.001000 retail=0.002470 gross=0.001470 margin_percent=59.5141')
            ->assertSuccessful();
        // A matching statement and self-reported expected cost cannot override the contract.
        file_put_contents($path, $checkedHeader."{$call->uuid},7,GBP,0.001001,0.001001\n");
        $this->artisan('nexvary:billing:reconcile', $verify)
            ->expectsOutput('tariff_mismatches=1 unpriced=0')
            ->doesntExpectOutputToContain('margin_percent=')->assertFailed();
        file_put_contents($rates, $tariffHeader.str_replace('unassigned', (string) Str::uuid(), $contract));
        $this->artisan('nexvary:billing:reconcile', $verify)
            ->expectsOutput('tariff_mismatches=0 unpriced=1')
            ->doesntExpectOutputToContain('margin_percent=')->assertFailed();
        foreach ([$contract.$contract, str_replace('GBP', 'USD', $contract), ''] as $invalid) {
            file_put_contents($rates, $tariffHeader.$invalid);
            $this->artisan('nexvary:billing:reconcile', $verify)->assertExitCode(2);
        }
        file_put_contents($path, $header.str_replace('0.001000', '0.004940', $row));
        $this->artisan('nexvary:billing:reconcile', $params)
            ->expectsOutput('account GBP wholesale=0.004940 retail=0.002470 gross=-0.002470 margin_percent=-100.0000')
            ->assertSuccessful();
        file_put_contents($path, $header);
        $this->artisan('nexvary:billing:reconcile', $params)
            ->expectsOutput('matched=0 missing_provider=1 missing_local=0 mismatched=0')->assertFailed();
        file_put_contents($path, $header.$row.Str::uuid().",7,GBP,0.100000\n");
        $this->artisan('nexvary:billing:reconcile', $params)
            ->expectsOutput('matched=1 missing_provider=0 missing_local=1 mismatched=0')->assertFailed();
        file_put_contents($path, $header.$row);
        $this->artisan('nexvary:billing:reconcile', ['tenant' => $foreign->id] + $params)->assertFailed();
        file_put_contents($path, $header.$row.$row);
        $this->artisan('nexvary:billing:reconcile', $params)->assertExitCode(2);
        file_put_contents($path, $header.str_replace(',7,', ',12,', $row));
        $this->artisan('nexvary:billing:reconcile', $params)->assertFailed();
        expect($account->refresh()->balance)->toBe('12.343208');
    } finally {
        unlink($rates);
        unlink($path);
    }

    $originalUuid = $call->uuid;
    $call->delete();
    $replayed = $makeCall($tenant->id, now(), 7);
    $replayed->update(['uuid' => $originalUuid]);
    expect($engine->rateUnratedCalls($account))->toBe(0);
    expect((bool) $replayed->fresh()->rated)->toBeTrue();
    expect($account->ledgerEntries()->count())->toBe(2)->and($account->refresh()->balance)->toBe('12.343208');

    $account->update(['balance' => '12.340000']);
    $pending = $makeCall($tenant->id, now(), 7);
    expect(fn () => $engine->rateUnratedCalls($account))->toThrow(\DomainException::class, __('billing_accounts.ledger_mismatch'));
    expect((bool) $pending->fresh()->rated)->toBeFalse();
    expect(DB::table('call_charges')->count())->toBe(0)->and($account->ledgerEntries()->count())->toBe(2);
});

it('aggregates posted call usage by account, destination and currency for the selected tenant and dates', function () {
    config(['nexvary.installed' => true]);

    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $role = \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
    $admin = \App\Models\User::factory()->create(['tenant_id' => $tenant->id])->assignRole($role);
    $agent = \App\Models\User::factory()->create(['tenant_id' => $tenant->id]);
    $table = RateTable::create(['name' => 'Synthetic usage tariff', 'currency' => 'GBP', 'enabled' => true]);
    DB::table('rates')->insert([
        'id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => '1202',
        'rate_per_minute' => '0.012345', 'connection_fee' => '0.000001', 'billing_increment' => 6,
    ]);

    $makeAccount = fn ($tenantId, $name) => BillingAccount::create([
        'tenant_id' => $tenantId, 'name' => $name, 'currency' => 'GBP',
        'rate_table_id' => $table->id, 'enabled' => true,
    ]);
    $account = $makeAccount($tenant->id, 'Usage account');
    $foreignAccount = $makeAccount($foreign->id, 'Other tenant');
    $makeCall = fn (BillingAccount $account, $seconds) => CallRecord::create([
        'uuid' => (string) Str::uuid(), 'tenant_id' => $account->tenant_id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'destination_number' => '+12025550100', 'caller_id_number' => '1001',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'duration_seconds' => 45,
        'billable_seconds' => $seconds,
    ]);
    $makeCall($account, 7);
    $makeCall($account, 12);
    $makeCall($account, 0);
    $old = $makeCall($account, 12);
    $makeCall($foreignAccount, 12);
    $engine = app(RatingEngine::class);
    expect($engine->rateUnratedCalls($account))->toBe(3)
        ->and($engine->rateUnratedCalls($foreignAccount))->toBe(1);
    $this->assertDatabaseCount('call_charges', 4);

    config(['app.timezone' => 'UTC']);
    $date = '2026-11-29';
    DB::table('call_charges')->update(['rated_at' => "$date 23:59:59"]);
    DB::table('call_charges')->where('call_record_id', $old->id)->update(['rated_at' => '2026-11-30 00:00:00']);
    $url = "/billing/reports?from=$date&to=$date";
    $this->actingAs($agent)->get($url)->assertForbidden();
    $this->actingAs($admin)->get($url)->assertInertia(fn ($page) => $page
        ->component('Billing/Reports')
        ->where('period.from', $date)
        ->has('usage.data', 1)
        ->where('usage.data.0.account_id', $account->id)
        ->where('usage.data.0.destination', '+12025550100')
        ->where('usage.data.0.calls', 2)
        ->where('usage.data.0.billable_seconds', 24)
        ->where('usage.data.0.amount', '0.004940')
        ->where('usage.data.0.currency', 'GBP'));
    foreach (['extension', 'gateway', 'direction'] as $group) {
        $this->get($url.'&group='.$group)->assertInertia(fn ($page) => $page
            ->has('summary', 1)->where('summary.0.minutes', '0.400')
            ->where('summary.0.amount', '0.004940')->where('summary.0.previous', '0.000000')
            ->where('usage.data.0.calls', 2)->where('usage.data.0.destination', $group === 'direction' ? 'outbound' : null));
    }
    $this->get('/billing/reports?from=2026-11-30&to=2026-11-30')->assertInertia(fn ($page) => $page
        ->where('summary.0.previous', '0.004940')->where('summary.0.amount', '0.002470'));
    $extension = \App\Models\Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1125']);
    $gateway = \App\Models\Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Lab only', 'sip_host' => 'example.test',
        'auth_mode' => 'ip', 'enabled' => true]);
    DB::table('call_records')->where('tenant_id', $tenant->id)->update(['extension_id' => $extension->id, 'trunk_id' => $gateway->id]);
    $this->get($url.'&group=extension')->assertInertia(fn ($page) => $page->where('usage.data.0.destination', '1125'));
    $this->get($url.'&group=gateway')->assertInertia(fn ($page) => $page->where('usage.data.0.destination', 'Lab only'));
    $this->get($url.'&group=invalid')->assertSessionHasErrors('group');
    $this->get('/billing/reports?from=2026-11-28&to=2026-11-28')->assertInertia(fn ($page) => $page->has('usage.data', 0));
    $this->get('/billing/reports?from=2026-11-30&to=2026-11-29')->assertSessionHasErrors('to');
});

it('drafts one scoped invoice from unbilled posted call debits with aggregate rounding', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $admin = \App\Models\User::factory()->create(['tenant_id' => $tenant->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $otherAdmin = \App\Models\User::factory()->create(['tenant_id' => $foreign->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $table = RateTable::create(['name' => 'Invoice synthetic rate', 'currency' => 'USD', 'enabled' => true]);
    DB::table('rates')->insert([
        'id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => '1202',
        'rate_per_minute' => '0.060000', 'billing_increment' => 6,
    ]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Invoice source',
        'currency' => 'USD', 'rate_table_id' => $table->id, 'enabled' => true]);
    $outside = BillingAccount::create(['tenant_id' => $foreign->id, 'name' => 'Invoice foreign source',
        'currency' => 'USD', 'rate_table_id' => $table->id, 'enabled' => true]);
    foreach ([$account, $account, $outside] as $billed) {
        CallRecord::create([
            'tenant_id' => $billed->tenant_id, 'billing_account_id' => $billed->id, 'uuid' => (string) Str::uuid(),
            'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+12025550100',
            'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 6, 'duration_seconds' => 6,
        ]);
    }
    $rating = app(RatingEngine::class);
    expect($rating->rateUnratedCalls($account))->toBe(2)->and($rating->rateUnratedCalls($outside))->toBe(1);
    app(\App\Services\Billing\BillingLedger::class)->postAdjustment(
        $account, (string) Str::uuid(), $admin->id, '3.000000', 'Synthetic invoice-test credit',
    );
    $day = now()->toDateString();
    $draft = ['account_id' => $account->id, 'period_from' => $day, 'period_to' => $day];
    $this->actingAs($admin)->get(route('billing.invoices'))->assertInertia(fn ($page) => $page
        ->component('Billing/Invoices')->has('accounts', 1)->where('accounts.0.id', $account->id));
    $this->post(route('billing.invoices.draft'), array_replace($draft, ['account_id' => $outside->id]))->assertNotFound();
    $this->post(route('billing.invoices.draft'), $draft)->assertRedirect();
    $invoice = \App\Models\Invoice::query()->sole();
    $this->post(route('billing.invoices.draft'), $draft)->assertRedirect(route('billing.invoices.show', $invoice));
    $this->get(route('billing.invoices.show', $invoice))->assertInertia(fn ($page) => $page
        ->component('Billing/Invoice')->where('invoice.total', '0.01')->where('invoice.status', 'draft')
        ->where('invoice.line_items.0.count', 2));
    $this->assertDatabaseCount('billing_invoice_entries', 2);
    $csv = route('billing.invoices.csv', $invoice);
    $export = $this->get($csv)->assertOk()->assertDownload("invoice-{$invoice->id}.csv")->streamedContent();
    expect(substr_count($export, '0.006000'))->toBe(2);
    $this->actingAs($otherAdmin)->get($csv)->assertNotFound();
    $this->actingAs($admin);
    $this->patch(route('billing.invoices.schedule', $outside), ['enabled' => true])->assertNotFound();
    $this->patch(route('billing.invoices.schedule', $account), ['enabled' => true])->assertRedirect();
    expect(\App\Services\Billing\InvoiceDrafts::enabled($tenant->id, $account->id))->toBeTrue();
    $this->post(route('billing.invoices.draft'), array_replace($draft, ['period_from' => now()->subDay()->toDateString()]))
        ->assertSessionHasErrors('period_to');
    expect($account->refresh()->balance)->toBe('2.988000');
    $this->actingAs($otherAdmin)->get(route('billing.invoices.show', $invoice))->assertNotFound();
    $this->get(route('billing.invoices'))->assertInertia(fn ($page) => $page->has('invoices.data', 0));

    $admin->forceFill(['mfa_enabled' => true])->save();
    $mobile = $admin->createToken('synthetic invoice grant', ['mobile', 'mobile.billing.manage'], now()->addHour());
    auth('web')->logout();
    auth()->forgetGuards();
    $this->withToken($mobile->plainTextToken)->postJson('/api/mobile/v1/billing/invoices', $draft)->assertOk()
        ->assertJsonPath('id', $invoice->id)->assertJsonPath('total', '0.01');
    $this->getJson('/api/mobile/v1/billing/invoices/'.$invoice->id)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('status', 'draft')->assertJsonPath('line_items.0.count', 2);
    $mobile->accessToken->delete();
    auth()->forgetGuards();
    $this->withToken($mobile->plainTextToken)->getJson('/api/mobile/v1/billing/invoices/'.$invoice->id)
        ->assertUnauthorized()->assertJsonMissing(['id' => $invoice->id]);
    $foreign->update(['status' => 'active', 'settings' => [\App\Services\Billing\InvoiceDrafts::SETTING => [$outside->id]]]);
    $this->travelTo(now()->startOfMonth()->addMonth()->addDay());
    $this->artisan('nexvary:billing:monthly-drafts')->assertSuccessful();
    $this->artisan('nexvary:billing:monthly-drafts')->assertSuccessful();
    expect(\App\Models\Invoice::where('billing_account_id', $outside->id)->count())->toBe(1);
    $this->assertDatabaseCount('billing_invoice_entries', 3);
    $this->travelBack();
});

it('assesses posted spending in the account tenant billing day with exact limits', function () {
    config(['nexvary.installed' => true, 'app.timezone' => 'UTC']);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 22:15:00', 'UTC'));
    $tenant = Tenant::factory()->create(['timezone' => 'Africa/Cairo']);
    $foreign = Tenant::factory()->create(['timezone' => 'UTC']);
    $admin = \App\Models\User::factory()->create(['tenant_id' => $tenant->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $account = BillingAccount::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic limited account', 'currency' => 'EUR',
        'type' => 'postpaid', 'balance' => '-0.100000', 'daily_limit' => '1.50',
        'credit_limit' => '0.20', 'enabled' => true,
    ]);
    $other = BillingAccount::create([
        'tenant_id' => $foreign->id, 'name' => 'Synthetic foreign budget', 'currency' => 'EUR', 'enabled' => true,
    ]);
    foreach ([
        [$account, 'call_debit', '-100', '2026-11-29 21:59:59'],
        [$account, 'call_debit', '-2', '2026-11-29 22:00:00'],
        [$account, 'call_debit', '-9', '2026-12-02 21:59:59'],
        [$account, 'call_debit', '-0.999999', '2026-12-02 22:00:00'],
        [$account, 'adjustment', '-9', '2026-12-02 22:01:00'],
        [$account, 'call_debit', '-0.500001', '2026-12-02 22:14:00'],
        [$other, 'call_debit', '-9', '2026-12-02 22:15:00'],
    ] as $sequence => [$target, $kind, $amount, $createdAt]) {
        DB::table('billing_ledger_entries')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $target->tenant_id, 'billing_account_id' => $target->id,
            'sequence' => $sequence + 1, 'kind' => $kind, 'currency' => 'EUR', 'amount' => $amount,
            'balance_after' => '0', 'created_at' => $createdAt,
        ]);
    }

    $this->actingAs($admin)->get(route('billing.accounts.show', $account))->assertInertia(fn ($page) => $page
        ->component('Billing/Accounts/Show')->where('budget.timezone', 'Africa/Cairo')
        ->where('budget.status', 'daily')->where('budget.daily_spend', '1.500000')
        ->where('budget.weekly_spend', '12.500000')->where('budget.monthly_spend', '10.500000'));
    $this->get(route('billing.accounts.show', $other))->assertNotFound();
    $this->patch(route('billing.accounts.update', $account), [
        'name' => $account->name, 'currency' => 'EUR', 'daily_limit' => '1.500001',
    ])->assertSessionHasErrors('daily_limit');
    $this->patch(route('billing.accounts.update', $account), [
        'name' => $account->name, 'currency' => 'EUR', 'daily_limit' => '1.51',
    ])->assertRedirect(route('billing.accounts.index'));

    $budget = app(\App\Services\Billing\BillingBudget::class);
    expect($budget->assess($account->refresh())['status'])->toBe('within');
    $account->forceFill(['monthly_limit' => '10.50']);
    expect($budget->assess($account)['status'])->toBe('monthly')
        ->and($budget->funded($account, '0.000001'))->toBeFalse();
    $account->forceFill(['monthly_limit' => '10.51']);
    expect($budget->funded($account, '0.01'))->toBeTrue()
        ->and($budget->funded($account, '0.010001'))->toBeFalse();
    $account->forceFill(['balance' => '-0.200000']);
    expect($budget->assess($account)['status'])->toBe('credit');
    $account->forceFill(['type' => 'prepaid', 'balance' => '0.000000']);
    expect($budget->assess($account)['status'])->toBe('prepaid');
    $account->forceFill(['enabled' => false]);
    expect($budget->assess($account)['status'])->toBe('disabled');
});

it('shares billing actions with a dedicated tenant mobile grant and preserves web calculations', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $role = \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
    $admin = \App\Models\User::factory()->create(['tenant_id' => $tenant->id, 'mfa_enabled' => true])->assignRole($role);
    $agent = \App\Models\User::factory()->create(['tenant_id' => $tenant->id]);
    $platform = \App\Models\User::factory()->create(['tenant_id' => null])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin', 'web'));
    $scope = ['mobile', \App\Services\Mobile\ManagementScope::Billing->ability()];
    $base = '/api/mobile/v1/billing';
    foreach ([[$admin, ['mobile', 'mobile.admin'], 403], [$agent, $scope, 401], [$platform, $scope, 401]] as [$user, $abilities, $status]) {
        auth()->forgetGuards();
        $token = $user->createToken('synthetic mobile billing role check', $abilities, now()->addHour());
        $this->withToken($token->plainTextToken)->getJson($base.'/accounts')->assertStatus($status);
    }

    $makeAccount = fn ($id) => BillingAccount::create(['tenant_id' => $id, 'name' => 'Synthetic mobile account',
        'currency' => 'USD', 'balance' => '12.345678', 'enabled' => true]);
    $account = $makeAccount($tenant->id);
    $outside = $makeAccount($foreign->id);
    auth()->forgetGuards();
    $token = $admin->createToken('synthetic mobile billing manager', $scope, now()->addHour());
    $this->withToken($token->plainTextToken);
    $this->getJson($base.'/accounts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $account->id);
    $this->getJson($base.'/accounts/'.$outside->id)->assertNotFound();

    $detail = $base.'/accounts/'.$account->id;
    $this->patchJson($base.'/accounts/'.$outside->id.'/limits', ['daily_limit' => '0'])->assertNotFound();
    $this->patchJson($detail.'/limits', ['daily_limit' => '0.001'])->assertUnprocessable()->assertJsonValidationErrors('daily_limit');
    $this->patchJson($detail.'/limits', ['monthly_limit' => '30.001'])->assertUnprocessable()->assertJsonValidationErrors('monthly_limit');
    $this->patchJson($detail.'/limits', ['monthly_limit' => '30.00'])->assertOk();
    $this->patchJson($detail.'/limits', ['daily_limit' => '3.21', 'credit_limit' => '1.2'])->assertOk();
    $this->patchJson($detail.'/limits', ['credit_limit' => null])->assertOk();
    $this->getJson($detail)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('account.balance', '12.345678')->assertJsonPath('account.daily_limit', '3.210000')
        ->assertJsonPath('account.monthly_limit', '30.000000')
        ->assertJsonPath('account.credit_limit', null)->assertJsonPath('budget.status', 'within')
        ->assertJsonPath('budget.reserved', '0.000000')
        ->assertJsonPath('budget.weekly_spend', '0.000000')->assertJsonPath('budget.monthly_spend', '0.000000');
    $extension = \App\Models\Extension::factory()->create(['tenant_id' => $tenant->id]);
    $this->patchJson($detail.'/extensions', ['extension_id' => $extension->id, 'assigned' => true])->assertOk();
    expect($extension->fresh()->billing_account_id)->toBe($account->id);
    $operation = ['operation_id' => (string) Str::uuid(), 'reason' => 'Synthetic credit', 'amount' => '0.000001'];
    $this->postJson($detail.'/adjustments', $operation)->assertOk();
    $this->postJson($detail.'/adjustments', $operation)->assertOk();
    $this->getJson($detail)->assertOk()->assertJsonPath('account.balance', '12.345679')->assertJsonCount(2, 'ledger');

    $day = now()->toDateString();
    $foreignInvoice = \App\Models\Invoice::create(['invoice_number' => 'SYNTHETIC-FOREIGN',
        'billing_account_id' => $outside->id, 'status' => 'draft', 'period_from' => $day, 'period_to' => $day,
        'currency' => 'USD', 'subtotal' => '1.00', 'tax' => '0.00', 'total' => '1.00', 'line_items' => []]);
    $this->getJson($base.'/invoices/'.$foreignInvoice->id)->assertNotFound();
    $this->getJson($base.'/invoices')->assertOk()->assertJsonCount(0, 'invoices.data')->assertJsonCount(1, 'accounts');
    $this->postJson($base.'/invoices', ['account_id' => $outside->id, 'period_from' => $day, 'period_to' => $day])->assertNotFound();
});

it('projects tenant billing eligibility before matching outbound bridges and keeps the emergency freeze authoritative', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 23:59:00', 'UTC'));
    $directory = sys_get_temp_dir().'/outbound-billing-check-'.Str::uuid();
    \Illuminate\Support\Facades\File::makeDirectory($directory);
    config(['nexvary.installed' => true, 'nexvary.billing.enforce_outbound_limits' => true,
        'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.conf_dir' => $directory]);
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $foreign = Tenant::factory()->create(['status' => 'active']);
    $actor = \App\Models\User::factory()->create(['tenant_id' => $tenant->id]);
    $trunk = \App\Models\Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Synthetic gateway', 'sip_host' => 'example.test',
        'auth_mode' => 'ip', 'enabled' => true]);
    $route = \App\Models\OutboundRoute::create(['tenant_id' => $tenant->id, 'name' => 'Test outbound',
        'trunk_id' => $trunk->id, 'dial_pattern' => '([0-9]{4})', 'priority' => 1, 'enabled' => true]);
    foreach ([[$tenant, '1010', '0'], [$tenant, '1011', '2.30'], [$foreign, '1012', '0']] as [$org, $number, $balance]) {
        $account = BillingAccount::create(['tenant_id' => $org->id, 'name' => 'Synthetic limited caller', 'type' => 'prepaid',
            'balance' => $balance, 'currency' => 'USD', 'enabled' => true]);
        \App\Models\Extension::factory()->create(['tenant_id' => $org->id, 'number' => $number,
            'billing_account_id' => $account->id, 'enabled' => true]);
    }
    $switch = $this->mock(\App\Services\PBX\FreeSwitchService::class);
    $switch->shouldReceive('reloadDialplan')->times(4)->andReturn(true);
    $path = "$directory/dialplan/{$tenant->sipDomain()}/nexvary-outbound-routes.xml";

    try {
        $this->artisan('nexvary:billing:refresh-outbound-limits')->assertSuccessful();
        $compiled = \Illuminate\Support\Facades\File::get($path);
        $xml = simplexml_load_string($compiled);
        expect((string) $xml->extension[0]['name'])->toBe('nexvary-private-outbound-requires-admission');
        $guard = (string) $xml->extension[0]->condition[1]['expression'];
        foreach ([':::', '::none:none'] as $public) {
            expect(preg_match("~$guard~", $public))->toBe(0);
        }
        foreach (['id:::', ':route::', '::ID;critical:', ':::id', '::none:id'] as $private) {
            expect(preg_match("~$guard~", $private))->toBe(1);
        }
        expect((string) $xml->extension[1]['name'])->toBe("nexvary-billing-{$route->id}-blocked");
        expect($compiled)->toContain('1010', '1011', '202612022359|202612030000|202612030001', '403 Billing limit reached',
            '503 Billing status unavailable', '${sip_auth_realm}', '${sip_auth_username}', 'nexvary_managed_outbound=true')
            ->not->toContain('1012');
        $routeActions = iterator_to_array($xml->extension[3]->condition->action, false);
        [$marker, $bridge] = array_slice($routeActions, -2);
        expect((string) $marker['application'])->toBe('set')
            ->and((string) $marker['data'])->toBe("nexvary_gateway_id={$trunk->id}")
            ->and((string) $bridge['application'])->toBe('bridge')
            ->and((string) $bridge['data'])->toBe("sofia/gateway/nexvary-{$trunk->id}/\$1");
        config(['nexvary.billing.enforce_outbound_limits' => false]);
        $this->artisan('nexvary:billing:refresh-outbound-limits')->assertSuccessful();
        expect(\Illuminate\Support\Facades\File::get($path))->toContain('application="bridge"')->not->toContain('nexvary-billing-');
        $this->artisan('nexvary:billing:refresh-outbound-limits')->assertSuccessful();
        config(['nexvary.billing.enforce_outbound_limits' => true]);
        $this->artisan('nexvary:billing:refresh-outbound-limits')->assertSuccessful();
        \App\Models\CallFreeze::create(['tenant_id' => $tenant->id, 'scope' => 'tenant', 'active' => true,
            'reason' => 'Synthetic test', 'activated_by' => $actor->id, 'activated_at' => now()]);
        $this->artisan('nexvary:billing:refresh-outbound-limits')->assertSuccessful();
        expect(\Illuminate\Support\Facades\File::get($path))->toContain('503 Outbound service temporarily suspended')
            ->not->toContain('Billing limit reached', 'application="bridge"');
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($directory);
    }
});

it('matches an independent cent-per-second tariff with a seven-cent connection fee', function (int $minimum, int $step, array $expected) {
    $tenant = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Boundary lab', 'currency' => 'USD', 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Lab', 'currency' => 'USD',
        'balance' => '10.00', 'rate_table_id' => $table->id, 'enabled' => true]);
    DB::table('rates')->insert(['id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => '99',
        'rate_per_minute' => '0.600000', 'connection_fee' => '0.070000', 'minimum_duration' => $minimum, 'billing_increment' => $step]);
    $engine = app(RatingEngine::class);
    foreach ([0, 1, 29, 30, 31, 35, 36, 59, 60, 61, 119, 120, 121] as $i => $seconds) {
        $quote = $engine->quote($account, '+9911', $seconds);
        if ($seconds === 0) {
            expect($quote)->toBeNull();
            continue;
        }
        // Fixed reference vectors, no production rounding or decimal helpers.
        $cents = $expected[$i] + 7;
        expect($quote['billable_seconds'])->toBe($expected[$i])
            ->and($quote['amount'])->toBe(sprintf('%d.%02d0000', intdiv($cents, 100), $cents % 100));
    }
})->with([
    '1/1' => [1, 1, [0, 1, 29, 30, 31, 35, 36, 59, 60, 61, 119, 120, 121]],
    '30/6' => [30, 6, [0, 30, 30, 30, 36, 36, 36, 60, 60, 66, 120, 120, 126]],
    '60/60' => [60, 60, [0, 60, 60, 60, 60, 60, 60, 60, 60, 120, 120, 120, 180]],
]);

it('posts one exact compensating entry and refuses a foreign or conflicting reversal', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $actor = \App\Models\User::factory()->create(['tenant_id' => $tenant->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $make = fn ($owner) => BillingAccount::create(['tenant_id' => $owner, 'currency' => 'USD',
        'balance' => '3', 'name' => 'Lab', 'type' => 'prepaid', 'enabled' => true]);
    $account = $make($tenant->id);
    $foreign = $make(Tenant::factory()->create()->id);
    $ledger = app(\App\Services\Billing\BillingLedger::class);
    $ledger->postAdjustment($account, (string) Str::uuid(), $actor->id, '0.012345', 'Synthetic adjustment');
    $original = $account->ledgerEntries()->where('kind', 'adjustment')->sole();
    $endpoint = route('billing.accounts.reverse', [$account, $original->id]);
    $data = ['operation_id' => (string) Str::uuid(), 'reason' => 'Synthetic correction'];
    $this->actingAs($actor)->postJson(route('billing.accounts.reverse', [$foreign, $original->id]), $data)->assertNotFound();
    $this->post($endpoint, $data + ['amount' => '9'])->assertSessionHasErrors("amount");
    $this->post($endpoint, $data)->assertRedirect(route('billing.accounts.show', $account));
    $this->post($endpoint, $data)->assertRedirect(route('billing.accounts.show', $account));
    $this->post($endpoint, ['reason' => 'Different intent'] + $data)->assertSessionHasErrors("reason");
    $this->post($endpoint, ['operation_id' => (string) Str::uuid()] + $data)->assertSessionHasErrors("reason");
    $reversal = $account->ledgerEntries()->where('kind', 'reversal')->sole();
    $this->postJson(route('billing.accounts.reverse', [$account, $reversal->id]), $data)->assertNotFound();
    expect($reversal->amount)->toBe('-0.012345')->and($reversal->reverses_id)->toBe($original->id)
        ->and($reversal->recorded_by)->toBe($actor->id)->and($original->fresh()->amount)->toBe('0.012345')
        ->and($account->refresh()->balance)->toBe('3.000000')
        ->and($ledger->reconcile($account)['status'])->toBe('balanced');
});

it('drafts only the previous local month at a UTC date boundary and tolerates reruns', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-31 22:30:00', 'UTC'));
    $tenant = Tenant::factory()->create(['timezone' => 'Africa/Cairo', 'status' => 'active']);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Calendar',
        'type' => 'postpaid', 'currency' => 'USD', 'enabled' => true]);
    $tenant->update(['settings' => [\App\Services\Billing\InvoiceDrafts::SETTING => [$account->id]]]);
    foreach (['2026-11-30 21:59:59', '2026-11-30 22:00:00', '2026-12-31 21:59:59', '2026-12-31 22:00:00'] as $n => $at) {
        DB::table('billing_ledger_entries')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'billing_account_id' => $account->id,
            'sequence' => $n + 1, 'kind' => 'call_debit', 'currency' => 'USD',
            'amount' => '-'.(1 << $n), 'balance_after' => '0', 'created_at' => $at,
        ]);
    }
    $this->artisan('nexvary:billing:monthly-drafts')->assertSuccessful();
    $this->artisan('nexvary:billing:monthly-drafts')->assertSuccessful();
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseHas('invoices', ['period_from' => '2026-12-01', 'period_to' => '2026-12-31', 'total' => '6.00']);
    $this->assertDatabaseCount('billing_invoice_entries', 2);
});

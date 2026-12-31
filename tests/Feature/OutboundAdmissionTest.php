<?php

use App\Models\BillingAccount;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Billing\BillingBudget;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\ProviderReconciliation;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\OutboundAdmission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('re-authorizes a gateway transfer on the same live call only for its original tenant, account and destination', function () {
    $tenant = Tenant::factory()->create(['settings' => ['outbound_policy' => [
        'allowed_prefixes' => ['99'], 'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    $table = RateTable::create(['name' => 'Gateway transfer funding', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '99', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
        'billing_increment' => 1, 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Gateway transfer account',
        'type' => 'prepaid', 'currency' => 'GBP', 'balance' => '10.00', 'rate_table_id' => $table->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '4101', 'enabled' => true,
        'billing_account_id' => $account->id]);
    $gatewayA = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Transfer A', 'sip_host' => 'a.test',
        'auth_mode' => 'ip_acl', 'enabled' => true]);
    $gatewayB = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Transfer B', 'sip_host' => 'b.test',
        'auth_mode' => 'ip_acl', 'enabled' => true]);
    $routeA = (string) Str::uuid();
    $routeB = (string) Str::uuid();
    $uuid = (string) Str::uuid();
    $admit = fn (string $gateway, string $route, string $destination = '+9912345') => app(OutboundAdmission::class)->admit(
        $tenant->id, $uuid, $tenant->sipDomain(), $line->number, $destination,
        intent: ['voice', $gateway, $route, false, '+12025550101'],
    );

    expect($admit($gatewayA->id, $routeA))->toBe(60)
        ->and($admit($gatewayB->id, $routeB))->toBe(60)
        ->and(DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('reserved_amount'))->toBe('1.200000')
        ->and($admit($gatewayB->id, $routeB))->toBeGreaterThan(0)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('reserved_amount'))->toBe('1.200000')
        ->and($admit($gatewayB->id, $routeB, '+9912999'))->toBe('duplicate');
});

it('settles one admitted CDR through hold release, wallet, ledger, invoice and mobile billing', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00:00 UTC'));
    config(['nexvary.installed' => true, 'nexvary.freeswitch.cdr_secret' => Str::random(48)]);
    $tenant = Tenant::factory()->create(['timezone' => 'UTC', 'settings' => ['outbound_policy' => [
        'allowed_prefixes' => ['99'], 'maximum_seconds' => 120, 'reserve_spending' => true,
    ]]]);
    $domain = $tenant->sipDomain();
    Domain::create(['tenant_id' => $tenant->id, 'name' => $domain, 'type' => 'sip', 'enabled' => true]);
    $table = RateTable::create(['name' => 'Integrated settlement', 'currency' => 'GBP', 'enabled' => true]);
    $rate = $table->rates()->create(['prefix' => '99', 'rate_per_minute' => '0.600000', 'connection_fee' => '0.100000',
        'minimum_duration' => 30, 'billing_increment' => 30]);
    $rate->forceFill(['connection_fee' => '0.100000'])->saveOrFail();
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Isolated customer', 'type' => 'prepaid',
        'currency' => 'GBP', 'balance' => '3.000000', 'rate_table_id' => $table->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '4101', 'enabled' => true,
        'billing_account_id' => $account->id]);
    $gateway = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Isolated primary',
        'sip_host' => 'gateway.test', 'auth_mode' => 'ip', 'enabled' => true]);
    $uuid = (string) Str::uuid();

    expect(app(OutboundAdmission::class)->admit($tenant->id, $uuid, $domain, $line->number, '+9912345', intent: [
        'voice', $gateway->id, (string) Str::uuid(), false, '+12025550101',
    ]))->toBe(120)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('reserved_amount'))->toBe('1.300000');
    $rate->forceFill(['rate_per_minute' => '8.000000', 'connection_fee' => '2.000000'])->saveOrFail();

    $end = now()->timestamp;
    $start = $end - 90;
    $cdr = <<<XML
<cdr><variables>
  <uuid>{$uuid}</uuid><domain_name>{$domain}</domain_name><nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id>
  <nexvary_managed_outbound>true</nexvary_managed_outbound><nexvary_admission_attempted>true</nexvary_admission_attempted>
  <nexvary_gateway_id>{$gateway->id}</nexvary_gateway_id><sip_auth_realm>{$domain}</sip_auth_realm>
  <sip_auth_username>{$line->number}</sip_auth_username><destination_number>+9912345</destination_number>
  <start_epoch>{$start}</start_epoch><answer_epoch>{$start}</answer_epoch><end_epoch>{$end}</end_epoch>
  <duration>90</duration><billsec>90</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
</variables></cdr>
XML;
    $deliver = fn (string $body) => $this->call('POST', '/webhooks/freeswitch/cdr', server: [
        'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => config('nexvary.freeswitch.cdr_secret'),
        'CONTENT_TYPE' => 'application/xml',
    ], content: $body);
    // Caller answers ten seconds before the provider. The switch reports the full A-leg.
    $early = $start - 10;
    $connected = str_replace(
        ["<start_epoch>{$start}</start_epoch>", "<answer_epoch>{$start}</answer_epoch>", '<duration>90</duration><billsec>90</billsec>'],
        ["<start_epoch>{$early}</start_epoch>", "<answer_epoch>{$early}</answer_epoch><bridge_epoch>{$start}</bridge_epoch>", '<duration>100</duration><billsec>100</billsec>'],
        $cdr
    );
    $deliver($connected)->assertOk();
    $deliver($connected)->assertOk();
    $engine = app(RatingEngine::class);
    $engine->settleReservation($tenant->id, $account->id, $uuid);
    expect($engine->rateUnratedCalls($account))->toBe(0)
        ->and(DB::table('call_records')->where('uuid', $uuid)->value('billable_seconds'))->toBe(90);

    expect($account->fresh()->balance)->toBe('2.000000')
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('hold_released_at'))->not->toBeNull()
        ->and(DB::table('call_records')->where('uuid', $uuid)->count())->toBe(1)
        ->and(DB::table('call_charges')->where('billing_account_id', $account->id)->count())->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->where('kind', 'call_debit')->count())->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->where('kind', 'call_debit')->value('amount'))->toBe('-1.000000');

    $rate->forceFill(['rate_per_minute' => '0.600000', 'connection_fee' => '0.100000'])->saveOrFail();
    $failedUuid = (string) Str::uuid();
    expect(app(OutboundAdmission::class)->admit($tenant->id, $failedUuid, $domain, $line->number, '+9912345', intent: [
        'voice', $gateway->id, (string) Str::uuid(), false, '+12025550101',
    ]))->toBe(120);
    $failedStart = $end - 5;
    $failedCdr = str_replace([
        "<uuid>{$uuid}</uuid>", "<start_epoch>{$start}</start_epoch>",
        "<answer_epoch>{$start}</answer_epoch>", '<duration>90</duration>', '<billsec>90</billsec>',
        '<hangup_cause>NORMAL_CLEARING</hangup_cause>',
    ], [
        "<uuid>{$failedUuid}</uuid>", "<start_epoch>{$failedStart}</start_epoch>",
        '<answer_epoch>0</answer_epoch>', '<duration>5</duration>', '<billsec>0</billsec>',
        '<hangup_cause>USER_BUSY</hangup_cause>',
    ], $cdr);
    $deliver($failedCdr)->assertOk();
    $deliver($failedCdr)->assertOk();
    expect(DB::table('outbound_call_reservations')->where('call_uuid', $failedUuid)->value('hold_released_at'))->not->toBeNull()
        ->and(DB::table('call_records')->where('uuid', $failedUuid)->value('billable_seconds'))->toBe(0)
        ->and(DB::table('call_charges')->where('billing_account_id', $account->id)->count())->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('kind', 'call_debit')->count())->toBe(1)
        ->and($account->fresh()->balance)->toBe('2.000000');

    foreach (['NO_ANSWER', 'SUBSCRIBER_ABSENT', 'USER_NOT_REGISTERED'] as $cause) {
        $attempt = (string) Str::uuid();
        expect(app(OutboundAdmission::class)->admit($tenant->id, $attempt, $domain, $line->number, '+9912345', intent: [
            'voice', $gateway->id, (string) Str::uuid(), false, '+12025550101',
        ]))->toBe(120);
        $body = str_replace([$uuid, 'NORMAL_CLEARING'], [$attempt, $cause], $cdr);
        $deliver($body)->assertOk();
        $deliver($body)->assertOk();
        expect(DB::table('call_records')->where('uuid', $attempt)->value('billable_seconds'))->toBe(0)
            ->and(DB::table('outbound_call_reservations')->where('call_uuid', $attempt)->value('hold_released_at'))->not->toBeNull();
    }
    expect(DB::table('billing_ledger_entries')->where('kind', 'call_debit')->count())->toBe(1);

    $invoice = app(InvoiceDrafts::class)->create($tenant->id, ['account_id' => $account->id,
        'period_from' => '2026-12-29', 'period_to' => '2026-12-29']);
    $invoice = app(InvoiceDrafts::class)->issue($tenant->id, $invoice->id, '2027-01-10');
    expect($invoice->status)->toBe('issued')->and($invoice->subtotal)->toBe('1.00')
        ->and(DB::table('billing_invoice_entries')->where('invoice_id', $invoice->id)->count())->toBe(1);

    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'mfa_enabled' => true])
        ->assignRole(Role::findOrCreate('admin', 'web'));
    $grant = $admin->createToken('Isolated balance verification', ['mobile', 'mobile.billing.manage'], now()->addHour());
    auth('web')->logout();
    auth()->forgetGuards();
    try {
        $mobile = $this->withToken($grant->plainTextToken)
            ->getJson('/api/mobile/v1/billing/accounts/'.$account->id)->assertOk()->json();
        expect($mobile['account']['balance'])->toBe('2.000000');
    } finally {
        $grant->accessToken->delete();
        $this->withoutToken();
        auth()->forgetGuards();
    }
});

it('authenticates the switch tenant, applies policy to rewritten digits, and keeps one hold per call', function (bool $late) {
    config(['nexvary.freeswitch.admission_secret' => Str::random(48)]);
    $policy = ['outbound_policy' => ['allowed_prefixes' => ['99'], 'denied_prefixes' => ['998'],
        'concurrent_limit' => 1, 'maximum_seconds' => 60, 'reserve_spending' => true]];
    $tenant = Tenant::factory()->create(['settings' => $policy, 'slug' => 'synthetic-admission']);
    $foreign = Tenant::factory()->create(['settings' => $policy]);
    $rate = RateTable::create(['name' => 'Synthetic allowance', 'currency' => 'USD', 'enabled' => true]);
    $rate->rates()->create(['prefix' => '99', 'rate_per_minute' => '0.25'])
        ->forceFill(['connection_fee' => '0.10'])->saveOrFail();
    $first = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => 'Sales-01', 'enabled' => true]);
    $second = Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => 'Sales-01', 'enabled' => true]);
    foreach ([[$tenant, $first], [$foreign, $second]] as [$owner, $extension]) {
        $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Synthetic balance', 'type' => 'prepaid',
            'currency' => 'USD', 'balance' => '2.00', 'rate_table_id' => $rate->id, 'enabled' => true]);
        $extension->forceFill(['billing_account_id' => $account->id])->save();
    }
    $uuid = (string) Str::uuid();
    $input = ['tenant' => $tenant->id, 'token' => OutboundAdmission::credential($tenant->id), 'realm' => $tenant->sipDomain(),
        'extension' => 'Sales-01', 'call' => $uuid, 'destination' => '+9911'];
    $post = fn (array $change = []) => $this->call('POST', route('webhooks.freeswitch.outbound_admission'), $change + $input,
        server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $post(['tenant' => $foreign->id])->assertUnauthorized();
    foreach (['id', 'true', '1', '2'] as $privacy) {
        $post(['privacy' => $privacy])->assertForbidden()->assertContent('NX-DENY:identity');
    }
    expect(DB::table('outbound_call_reservations')->count())->toBe(0);
    $post(['realm' => $foreign->sipDomain()])->assertForbidden()->assertContent('NX-UNAVAILABLE');
    $post(['destination' => '+9981'])->assertForbidden()->assertContent('NX-DENY:destination');
    $post(['destination' => '8811'])->assertForbidden()->assertContent('NX-DENY:destination');
    $post()->assertOk()->assertSee('NX-ADMIT:');
    $post()->assertOk()->assertSee('NX-ADMIT:');
    $post(['destination' => '+9912'])->assertForbidden()->assertContent('NX-UNAVAILABLE');
    $post(['call' => (string) Str::uuid()])->assertForbidden()->assertContent('NX-DENY:concurrency');
    $post(['tenant' => $foreign->id, 'token' => OutboundAdmission::credential($foreign->id),
        'realm' => $foreign->sipDomain(), 'call' => (string) Str::uuid()])->assertOk();

    $local = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->sole();
    expect($local->call_uuid)->toBe($uuid)->and($local->destination)->toBe('+9911')
        ->and((string) $local->reserved_amount)->toBe('0.350000');
    expect(DB::table('outbound_call_reservations')->where('tenant_id', $foreign->id)->count())->toBe(1);

    $budget = app(BillingBudget::class);
    $funded = BillingAccount::forTenant($tenant->id)->findOrFail($first->billing_account_id);
    expect($budget->reserved($funded))->toBe('0.350000');
    // Reprice the prefix after admission. Settlement must use the reserved tariff.
    $rate->rates()->where('prefix', '99')->update(['rate_per_minute' => '8.00', 'connection_fee' => '2.00']);
    expect(app(RatingEngine::class)->firstMinute($first->fresh(), '+9911'))->toBe('10.000000 USD');
    $cdrSecret = Str::random(48);
    $start = now()->subMinute()->timestamp;
    $end = $start + 60;
    $domain = $tenant->sipDomain();
    Domain::create(['tenant_id' => $tenant->id, 'name' => $domain, 'type' => 'sip', 'enabled' => true]);
    $xml = <<<XML
<cdr><variables>
  <uuid>{$uuid}</uuid><domain_name>{$domain}</domain_name>
  <nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id><nexvary_managed_outbound>true</nexvary_managed_outbound>
  <nexvary_admission_attempted>true</nexvary_admission_attempted><sip_auth_realm>{$domain}</sip_auth_realm>
  <sip_auth_username>Sales-01</sip_auth_username><destination_number>+9911</destination_number>
  <start_epoch>{$start}</start_epoch><answer_epoch>{$start}</answer_epoch><end_epoch>{$end}</end_epoch>
  <duration>60</duration><billsec>60</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
</variables></cdr>
XML;
    $deliver = fn (?string $payload = null) => $this->call('POST', '/webhooks/freeswitch/cdr', server: [
        'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $cdrSecret, 'CONTENT_TYPE' => 'application/xml',
    ], content: $payload ?? $xml);
    config(['nexvary.freeswitch.cdr_secret' => '']);
    $deliver()->assertServiceUnavailable();
    $post(['call' => (string) Str::uuid()])->assertForbidden()->assertContent('NX-DENY:concurrency');
    expect(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('hold_released_at'))->toBeNull();

    config(['nexvary.freeswitch.cdr_secret' => $cdrSecret]);
    $accountId = $first->billing_account_id;
    $this->mock(RatingEngine::class)->shouldReceive('settleReservation')->once()
        ->with($tenant->id, $accountId, $uuid)->andReturnUsing(function () use ($tenant, $uuid) {
            expect(DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $uuid)->exists())->toBeTrue();
            expect(DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
                ->where('call_uuid', $uuid)->value('ended_at'))->not->toBeNull();
            throw new ServiceUnavailableHttpException;
        });
    $deliver()->assertServiceUnavailable();
    $this->app->forgetInstance(RatingEngine::class);
    expect(DB::table('call_records')->where('uuid', $uuid)->exists())->toBeFalse()
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('ended_at'))->toBeNull()
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->exists())->toBeFalse();

    if ($late) {
        $this->travel(4)->minutes();
        $this->artisan('nexvary:billing:release-expired-holds')->expectsOutput('Released 0 overdue reservations.')->assertSuccessful();
        $this->travel(3)->minutes();
        $this->artisan('nexvary:billing:release-expired-holds')->expectsOutput('Released 2 overdue reservations.')->assertSuccessful();
        $this->artisan('nexvary:billing:release-expired-holds')->expectsOutput('Released 0 overdue reservations.')->assertSuccessful();
        expect($budget->reserved($funded))->toBe('0.000000')
            ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->count())->toBe(0);
        $post()->assertForbidden();
    }
    $deliver()->assertOk();
    $deliver()->assertOk();
    $this->assertDatabaseCount('cdr_settlement_conflicts', 0);
    $changed = str_replace("<end_epoch>{$end}</end_epoch>", '<end_epoch>'.($end + 1).'</end_epoch>', $xml);
    $deliver($changed)->assertOk();
    $deliver($changed)->assertOk();
    $this->assertDatabaseCount('cdr_settlement_conflicts', 1);
    $scope = ['tenant' => $tenant->id, 'uuid' => $uuid];
    $debit = fn () => ProviderReconciliation::calls(
        $funded, new DateTimeImmutable('@'.($start - 10)), new DateTimeImmutable('@'.($end + 10))
    )->sole()->debit_id;
    expect($debit())->toBeNull();
    $command = 'nexvary:billing:review-cdr';
    $this->artisan($command, ['tenant' => $foreign->id, 'uuid' => $uuid])->assertFailed();
    $this->artisan($command, $scope + ['--keep-original' => 'invalid', '--ticket' => 'QA-18'])->assertFailed();
    expect(Artisan::call($command, $scope))->toBe(0);
    $token = substr(trim(Artisan::output()), -64);
    $decision = $scope + ['--keep-original' => $token, '--ticket' => 'QA-18'];
    $balance = $funded->fresh()->balance;
    $this->artisan($command, $decision)->assertSuccessful();
    $this->artisan($command, $decision)->assertSuccessful();
    $deliver($changed)->assertOk();
    $deliver()->assertOk();
    expect($debit())->not->toBeNull();
    $second = str_replace("<end_epoch>{$end}</end_epoch>", '<end_epoch>'.($end + 2).'</end_epoch>', $xml);
    $deliver($second)->assertOk();
    expect($debit())->toBeNull()->and($funded->fresh()->balance)->toBe($balance);
    $this->assertDatabaseCount('cdr_settlement_conflicts', 2);
    $this->assertDatabaseCount('cdr_settlement_reviews', 1);
    expect($budget->reserved($funded))->toBe('0.000000');
    $charge = DB::table('call_charges')->where('billing_account_id', $accountId)->sole();
    expect((string) $charge->amount)->toBe('0.350000')
        ->and((int) $charge->billable_seconds)->toBe(60);
    expect(DB::table('call_records')->where('uuid', $uuid)->count())->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->where('kind', 'call_debit')->count())->toBe(1)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('hold_released_at'))->not->toBeNull()
        ->and(DB::table('outbound_call_reservations')->where('tenant_id', $foreign->id)->whereNull('hold_released_at')->count())->toBe($late ? 0 : 1);
})->with(['normal' => [false], 'late after release' => [true]]);

it('records one tenant-scoped policy denial per call and reason without retaining dialing details', function () {
    config(['nexvary.freeswitch.admission_secret' => Str::random(48)]);
    $policy = ['outbound_policy' => ['denied_prefixes' => ['998'], 'maximum_seconds' => 60]];
    $tenant = Tenant::factory()->create(['settings' => $policy]);
    $other = Tenant::factory()->create(['settings' => $policy]);
    foreach ([$tenant, $other] as $owner) {
        Extension::factory()->create(['tenant_id' => $owner->id, 'number' => '4101', 'enabled' => true]);
    }

    $call = (string) Str::uuid();
    $post = fn (Tenant $owner, array $overrides = []) => $this->call('POST',
        route('webhooks.freeswitch.outbound_admission'), $overrides + [
            'tenant' => $owner->id, 'token' => OutboundAdmission::credential($owner->id),
            'realm' => $owner->sipDomain(), 'extension' => '4101', 'call' => $call, 'destination' => '+99821',
        ], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $events = DB::table('audit_logs')->where('action', 'like', 'outbound.policy.denied.%');

    $post($tenant, ['token' => OutboundAdmission::credential($other->id)])->assertUnauthorized();
    $post($tenant, ['realm' => $other->sipDomain()])->assertForbidden()->assertContent('NX-UNAVAILABLE');
    expect((clone $events)->count())->toBe(0);

    $post($tenant)->assertForbidden()->assertContent('NX-DENY:destination');
    $post($tenant)->assertForbidden()->assertContent('NX-DENY:destination');
    $post($other)->assertForbidden()->assertContent('NX-DENY:destination');
    $post($tenant, ['call' => (string) Str::uuid(), 'destination' => '+99123'])->assertOk();

    foreach ([$tenant, $other] as $owner) {
        $event = (clone $events)->where('tenant_id', $owner->id)->sole();
        expect($event->action)->toBe('outbound.policy.denied.destination')
            ->and($event->model_id)->toBeNull()
            ->and($event->new_values)->toBeNull()
            ->and($event->old_values)->toBeNull()
            ->and($event->ip_address)->toBeNull();
    }
    expect((clone $events)->count())->toBe(2)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $call)->count())->toBe(0);

    expect(DB::table('fraud_alert_deliveries')->count())->toBe(0);
    config([
        'nexvary.fraud_alert_recipient' => 'operator@example.test',
        'mail.default' => 'log',
        'mail.from.address' => 'pbx@example.test',
    ]);
    $notificationCall = (string) Str::uuid();
    $post($tenant, ['call' => $notificationCall])->assertForbidden();
    $post($tenant, ['call' => $notificationCall])->assertForbidden();
    $delivery = DB::table('fraud_alert_deliveries')->sole();
    $this->artisan('nexvary:pbx:dispatch-fraud-alerts')->assertSuccessful();
    expect(DB::table('fraud_alert_deliveries')->sole()->attempts)->toBe(0);
    expect(DB::table('fraud_alert_deliveries')->value('sent_at'))->toBeNull();

    config(['mail.default' => 'smtp']);
    $transport = new ArrayTransport;
    $mailer = Mail::getFacadeRoot();
    $mailer->extend('smtp', fn () => $transport);
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('Synthetic transport interruption'));
    $this->artisan('nexvary:pbx:dispatch-fraud-alerts')->assertSuccessful();
    $this->artisan('nexvary:pbx:dispatch-fraud-alerts')->assertSuccessful();
    expect(DB::table('fraud_alert_deliveries')->sole()->attempts)->toBe(1);
    expect(DB::table('fraud_alert_deliveries')->value('sent_at'))->toBeNull();

    Mail::swap($mailer);
    $this->travel(2)->minutes();
    $this->artisan('nexvary:pbx:dispatch-fraud-alerts')->assertSuccessful();
    $this->artisan('nexvary:pbx:dispatch-fraud-alerts')->assertSuccessful();
    expect(DB::table('fraud_alert_deliveries')->sole()->attempts)->toBe(2);
    $message = $transport->messages()->sole();
    $original = $message->getOriginalMessage();
    expect($original->getTo()[0]->getAddress())->toBe('operator@example.test')
        ->and($original->getHeaders()->get('Message-ID')->getBodyAsString())->toContain($delivery->event_id)
        ->and($original->getTextBody())->not->toContain('+99821', $notificationCall);
    expect(DB::table('fraud_alert_deliveries')->value('sent_at'))->not->toBeNull();

    config(['nexvary.installed' => true]);
    $admin = Role::findOrCreate('admin', 'web');
    foreach ([$tenant, $other] as $owner) {
        $user = User::factory()->create(['tenant_id' => $owner->id])->assignRole($admin);
        $this->actingAs($user)->get(route('admin.call_freeze'))->assertInertia(fn ($page) => $page
            ->component('Admin/CallFreeze')->has('policy_alerts', $owner->is($tenant) ? 2 : 1)
            ->where('policy_alerts.0.organization', $owner->name)
            ->where('policy_alerts.0.reason', 'destination')
            ->missing('policy_alerts.0.call_uuid')->missing('policy_alerts.0.destination'));
    }
    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    $this->actingAs($member)->getJson(route('admin.call_freeze'))->assertForbidden();
});

it('pins a line override through admission and restores account pricing on revocation', function () {
    $this->freezeSecond();
    config(['nexvary.freeswitch.admission_secret' => Str::random(48)]);
    $tenant = Tenant::factory()->create(['settings' => ['outbound_policy' => [
        'allowed_prefixes' => ['99'], 'concurrent_limit' => 8, 'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    foreach (['0.60', '0.25'] as $minute) {
        $table = RateTable::create(['name' => "Tariff $minute", 'currency' => 'USD', 'enabled' => true]);
        $table->rates()->create(['prefix' => '99', 'rate_per_minute' => $minute]);
        $tables[] = $table;
    }
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Test', 'type' => 'prepaid',
        'currency' => 'USD', 'balance' => '10.00', 'rate_table_id' => $tables[0]->id, 'enabled' => true]);
    foreach (['101', '102'] as $number) {
        $lines[] = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => $number,
            'billing_account_id' => $account->id, 'enabled' => true]);
    }
    $scope = ['tenant' => $tenant->id, 'extension' => $lines[0]->id, 'account' => $account->id];
    $set = fn (string $table, array $replace = []) => $this->artisan('nexvary:billing:extension-tariff',
        $replace + $scope + ['table' => $table]);
    $set($tables[1]->id, ['tenant' => Tenant::factory()->create()->id])->assertFailed();
    $set(RateTable::create(['name' => 'Wrong', 'currency' => 'EUR', 'enabled' => true])->id)->assertFailed();
    $set($tables[1]->id)->assertSuccessful();
    $set($tables[1]->id)->assertSuccessful();
    $set('clear')->assertFailed();
    $engine = app(RatingEngine::class);
    expect($engine->firstMinute($lines[0], '+9911'))->toBe('0.600000 USD');
    $this->travel(2)->seconds();
    $during = now();
    expect($engine->firstMinute($lines[0], '+9911'))->toBe('0.250000 USD')
        ->and($engine->firstMinute($lines[1], '+9911'))->toBe('0.600000 USD');
    $admit = fn ($uuid) => $this->call('POST', route('webhooks.freeswitch.outbound_admission'), [
        'tenant' => $tenant->id, 'token' => OutboundAdmission::credential($tenant->id), 'realm' => $tenant->sipDomain(),
        'extension' => '101', 'call' => $uuid, 'destination' => '+9911',
    ], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $first = (string) Str::uuid();
    $admit($first)->assertOk();
    $tables[1]->update(['enabled' => false]);
    $admit((string) Str::uuid())->assertForbidden()->assertContent('NX-DENY:spending');
    $tables[1]->update(['enabled' => true]);
    $set('clear')->assertSuccessful();
    $this->travel(2)->seconds();
    $second = (string) Str::uuid();
    $admit($second)->assertOk();
    expect($engine->firstMinute($lines[0], '+9911'))->toBe('0.600000 USD')
        ->and($engine->quote($account, '+9911', 60, $during, $lines[0]->id)['amount'])->toBe('0.250000');
    foreach ([$first => '0.250000', $second => '0.600000'] as $uuid => $expected) {
        expect(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->sole()->reserved_amount)->toBe($expected);
    }
    $this->assertDatabaseCount('extension_tariff_events', 2);
});

it('limits one line including open holds and posted debits through local midnight', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 20:58:00 UTC'));
    $tenant = Tenant::factory()->create(['slug' => 'Synthetic-Line-Limit', 'timezone' => 'Asia/Kuwait', 'settings' => ['outbound_policy' => [
        'allowed_prefixes' => ['99'], 'concurrent_limit' => 8, 'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    $plan = RateTable::create(['name' => 'Shared', 'currency' => 'USD', 'enabled' => true]);
    $plan->rates()->create(['prefix' => '99', 'rate_per_minute' => '0.600001']);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Test', 'type' => 'prepaid',
        'daily_limit' => '5.00', 'monthly_limit' => '12.00', 'currency' => 'USD', 'balance' => '10.00', 'rate_table_id' => $plan->id, 'enabled' => true]);
    foreach (['101', '102'] as $number) {
        $lines[] = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => $number,
            'billing_account_id' => $account->id, 'enabled' => true]);
    }
    $set = fn ($amount, $currency = 'USD') => $this->artisan('nexvary:billing:extension-limit', [
        'tenant' => $tenant->id, 'extension' => $lines[0]->id, 'account' => $account->id,
        'currency' => $currency, 'amount' => $amount,
    ]);
    $set('0.60', 'EUR')->assertFailed();
    $set('0.6000001')->assertExitCode(2);
    $set('0.600001')->assertSuccessful();
    $admit = fn ($number, $uuid) => app(OutboundAdmission::class)->admit($tenant->id, $uuid, $tenant->sipDomain(), $number, '+9911');
    $uuid = (string) Str::uuid();
    expect($admit('101', $uuid))->toBe(60)
        ->and($admit('101', $uuid))->toBe(60)
        ->and($admit('101', (string) Str::uuid()))->toBe('spending')
        ->and($admit('102', (string) Str::uuid()))->toBe(60);
    $engine = app(RatingEngine::class);
    expect($engine->retailReview($lines[0]->fresh(), '+9911', 60))->toBe(['error' => 'spending_unavailable']);
    $this->travel(1)->minutes();
    $cdrSecret = Str::random(48);
    $start = now()->subMinute()->timestamp;
    $end = $start + 60;
    $domain = $tenant->sipDomain();
    Domain::create(['tenant_id' => $tenant->id, 'name' => $domain, 'type' => 'sip', 'enabled' => true]);
    $xml = <<<XML
<cdr><variables>
  <uuid>{$uuid}</uuid><domain_name>{$domain}</domain_name>
  <nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id><nexvary_managed_outbound>true</nexvary_managed_outbound>
  <nexvary_admission_attempted>true</nexvary_admission_attempted><sip_auth_realm>{$domain}</sip_auth_realm>
  <sip_auth_username>101</sip_auth_username><destination_number>+9911</destination_number>
  <start_epoch>{$start}</start_epoch><answer_epoch>{$start}</answer_epoch><end_epoch>{$end}</end_epoch>
  <duration>60</duration><billsec>60</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
</variables></cdr>
XML;
    $deliver = fn (?string $payload = null) => $this->call('POST', '/webhooks/freeswitch/cdr', server: [
        'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $cdrSecret, 'CONTENT_TYPE' => 'application/xml',
    ], content: $payload ?? $xml);
    config(['nexvary.freeswitch.cdr_secret' => $cdrSecret]);
    $deliver()->assertSuccessful();
    expect(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('hold_released_at'))->not->toBeNull();
    $this->assertDatabaseCount('call_charges', 1);
    $budget = app(BillingBudget::class);
    $usage = $budget->assess($account->fresh(), includePeriods: true);
    expect($usage['daily_spend'])->toBe('0.600001')
        ->and($usage['monthly_spend'])->toBe('0.600001')
        ->and($usage['reserved'])->toBe('0.600001')
        ->and($account->fresh()->balance)->toBe('9.399999');
    foreach (['daily' => '3.799998', 'monthly' => '10.799998'] as $period => $left) {
        $spent = bcadd($usage[$period.'_spend'], $usage['reserved'], 6);
        expect(bcsub($account->{$period.'_limit'}, $spent, 6))->toBe($left);
    }
    expect($admit('101', (string) Str::uuid()))->toBe('spending');
    $this->travel(1)->minutes();
    expect($admit('101', (string) Str::uuid()))->toBe(60);
    $set('clear')->assertSuccessful();
    expect($admit('101', (string) Str::uuid()))->toBe(60);
});

it('finds the last affordable second without changing admission or creating a hold', function () {
    $owner = Tenant::factory()->create(['status' => 'active', 'settings' => ['outbound_policy' => ['maximum_seconds' => 180]]]);
    $table = RateTable::create(['name' => 'Cutoff', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '99', 'rate_per_minute' => '0.60',
        'minimum_duration' => 30, 'billing_increment' => 60])->forceFill(['connection_fee' => '0.10'])->saveOrFail();
    $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Cutoff', 'type' => 'prepaid',
        'currency' => 'GBP', 'balance' => '0.70', 'rate_table_id' => $table->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $owner->id, 'enabled' => true, 'billing_account_id' => $account->id]);
    $engine = app(RatingEngine::class);
    expect($engine->affordableSeconds($line, '+9911', 180))->toBe(60)
        ->and($engine->affordableSeconds($line, '+9911', 45))->toBe(45)
        ->and($engine->affordableSeconds($line, '+4411', 180))->toBeNull();
    $account->forceFill(['daily_limit' => '0.39'])->saveOrFail();
    expect($engine->affordableSeconds($line, '+9911', 180))->toBe(0);
    $this->assertDatabaseCount('outbound_call_reservations', 0);
});

it('requires an explicit tenant country and loopback zero tariff for a synthetic emergency policy without dialing', function () {
    $tenant = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Exercise', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '991800000000', 'rate_per_minute' => '0', 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Exercise',
        'type' => 'prepaid', 'currency' => 'GBP', 'balance' => '0', 'rate_table_id' => $table->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '4101', 'enabled' => true,
        'billing_account_id' => $account->id]);
    $gateway = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Isolated', 'sip_host' => '127.0.0.1',
        'auth_mode' => 'ip_acl', 'enabled' => true]);
    $admit = function ($country) use ($tenant, $gateway, $line) {
        $tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 30, 'reserve_spending' => true,
            'emergency_lab' => ['country' => $country, 'gateway' => $gateway->id, 'countries' => ['GB' => 'zero_tariff']]]]]);
        return app(OutboundAdmission::class)->admit($tenant->id, (string) Str::uuid(), $tenant->sipDomain(),
            $line->number, '+991800000000', intent: ['voice', $gateway->id, (string) Str::uuid()]);
    };
    expect($admit('US'))->toBe('destination')->and($admit('GB'))->toBe(30);
    $table->rates()->update(['rate_per_minute' => '0.30']);
    expect($admit('GB'))->toBe('spending');
    $this->assertDatabaseCount('outbound_call_reservations', 1);
    expect(app(BillingBudget::class)->reserved($account))->toBe('0.000000');
    $this->assertDatabaseCount('billing_ledger_entries', 0);
});

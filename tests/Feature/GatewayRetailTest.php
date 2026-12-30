<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\Billing\BillingLedger;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\ProviderReconciliation;
use App\Services\Billing\RatingEngine;
use App\Services\Billing\SupplierTariffs;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\SwitchBridgeTree;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('selects gateway windows after line policy and freezes a one-second affordable hold', function () {
    $this->freezeSecond();
    $tenant = Tenant::factory()->create(['timezone' => 'UTC', 'settings' => ['outbound_policy' => [
        'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    foreach (['0.15', '0.60', '1.20'] as $price) {
        $table = RateTable::create(['name' => 'Retail '.$price, 'currency' => 'GBP', 'enabled' => true]);
        $table->rates()->create(['prefix' => '4', 'rate_per_minute' => '4.00']);
        $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $price, 'minimum_duration' => 1, 'billing_increment' => 1]);
        $tables[] = $table;
    }
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Prepaid', 'type' => 'prepaid',
        'currency' => 'GBP', 'balance' => '0.01', 'rate_table_id' => $tables[0]->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '101',
        'billing_account_id' => $account->id, 'enabled' => true]);
    $scope = ['tenant' => $tenant->id, 'account' => $account->id, 'source' => $tables[0]->id,
        'start' => now('UTC')->addMinute()->format('Y-m-d\TH:i'),
        'end' => now('UTC')->addMinutes(5)->format('Y-m-d\TH:i'), '--fit-balance' => true];
    foreach ([1, 2] as $i) {
        $gw[$i] = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Transit '.$i, 'sip_host' => 'example.test',
            'auth_mode' => 'ip', 'enabled' => true])->id;
        $args = $scope + ['gateway' => $gw[$i], 'table' => $tables[$i]->id];
        $this->artisan('nexvary:billing:gateway-tariff', $args)->assertSuccessful();
        $this->artisan('nexvary:billing:gateway-tariff', $args)->assertFailed();
    }
    $rating = app(RatingEngine::class);
    $review = fn ($id) => $rating->retailReview($line, '+44222', null, $id);
    expect($review($gw[1])['estimate'])->toBe('0.150000 GBP');
    $this->travel(2)->minutes();
    expect($review($gw[1])['estimate'])->toBe('0.600000 GBP')
        ->and($review($gw[2])['estimate'])->toBe('1.200000 GBP')
        ->and($review(null))->toBeNull()
        ->and($rating->affordableSeconds($line, '+44222', 60, $gw[1]))->toBe(1)
        ->and($rating->affordableSeconds($line, '+44222', 60, $gw[2]))->toBe(0)
        ->and($rating->retailReview($line, '+44222', 60, $gw[1])['affordableSeconds'])->toBe(1)
        ->and($rating->retailReview($line, '+44222', 60, $gw[2]))->toBe(['error' => 'spending_unavailable']);
    $uuid = (string) Str::uuid();
    $admit = fn ($id, $gateway) => app(OutboundAdmission::class)->admit($tenant->id, $id, $tenant->sipDomain(),
        $line->number, '+44222', intent: ['voice', $gateway]);
    expect($admit($uuid, $gw[1]))->toBe(1)
        ->and($admit($uuid, $gw[2]))->toBe('duplicate')
        ->and($admit((string) Str::uuid(), $gw[1]))->toBe('spending');
    $hold = DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->sole();
    expect(json_decode($hold->rate, true)['maximum_seconds'])->toBe(1);
    $call = new CallRecord(['tenant_id' => $tenant->id, 'uuid' => $uuid, 'extension_id' => $line->id,
        'trunk_id' => $gw[2], 'billing_account_id' => $account->id, 'destination_number' => '+44222',
        'duration_seconds' => 5, 'billable_seconds' => 5]);
    $call->billable = true;
    expect($rating->rateCall($call, $account)['reason'])->toBe('gateway_mismatch');
    $call->trunk_id = $gw[1];
    $this->travel(6)->minutes();
    expect($review($gw[1])['estimate'])->toBe('0.150000 GBP')
        ->and($rating->rateCall($call, $account)['amount'])->toBe('0.010000');
    $call->forceFill(['direction' => 'outbound', 'caller_id_number' => $line->number,
        'started_at' => now()->subSeconds(5), 'answered_at' => now()->subSeconds(5), 'ended_at' => now()])->saveOrFail();
    DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->update(['ended_at' => now()]);
    foreach ([1, 2] as $pass) {
        $rating->settleReservation($tenant->id, $account->id, $uuid);
    }
    expect($rating->rateUnratedCalls($account))->toBe(0)
        ->and($account->fresh()->balance)->toBe('0.000000')
        ->and(DB::table('call_charges')->where('call_record_id', $call->id)->sole()->billable_seconds)->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->where('kind', 'call_debit')->count())->toBe(1)
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $uuid)->value('hold_released_at'))->not->toBeNull();
});

it('settles two gateway legs in reverse delivery order without charging consults or overlap', function (string $mode) {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00 UTC'));
    $tenant = Tenant::factory()->create(['timezone' => 'UTC', 'settings' => ['outbound_policy' => [
        'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    foreach (['0.15', '0.60', '1.20'] as $price) {
        $table = RateTable::create(['name' => 'Retail '.$price, 'currency' => 'GBP', 'enabled' => true]);
        $table->rates()->create(['prefix' => '4', 'rate_per_minute' => '4.00']);
        $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $price, 'minimum_duration' => 1, 'billing_increment' => 1]);
        $tables[] = $table;
    }
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Prepaid', 'type' => 'prepaid',
        'currency' => 'GBP', 'balance' => '10.00', 'rate_table_id' => $tables[0]->id, 'enabled' => true]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '101',
        'billing_account_id' => $account->id, 'enabled' => true]);
    $scope = ['tenant' => $tenant->id, 'account' => $account->id, 'source' => $tables[0]->id,
        'start' => now('UTC')->addMinute()->format('Y-m-d\TH:i'),
        'end' => now('UTC')->addMinutes(5)->format('Y-m-d\TH:i'), '--fit-balance' => true];
    foreach ([1, 2] as $i) {
        $gw[$i] = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Transit '.$i, 'sip_host' => 'example.test',
            'auth_mode' => 'ip', 'enabled' => true])->id;
        $args = $scope + ['gateway' => $gw[$i], 'table' => $tables[$i]->id];
        $this->artisan('nexvary:billing:gateway-tariff', $args)->assertSuccessful();
        $this->artisan('nexvary:billing:gateway-tariff', $args)->assertFailed();
    }
    $financialTariffPath = null;
    if ($mode === 'automatic') {
        $financialTariffPath = tempnam(sys_get_temp_dir(), 'rc3-supplier-');
        file_put_contents($financialTariffPath, "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n"
            .$gw[1].",44,GBP,0.30,0,1,1\n".$gw[2].",44,GBP,0.45,0,1,1\n");
        config(['nexvary.billing.supplier_tariffs' => $financialTariffPath]);
    }
    $this->travel(2)->minutes();
    config(['nexvary.installed' => true, 'nexvary.freeswitch.cdr_secret' => Str::random(48)]);
    $domain = $tenant->sipDomain();
    Domain::create(['tenant_id' => $tenant->id, 'name' => $domain, 'type' => 'sip', 'enabled' => true]);
    $admission = app(OutboundAdmission::class);
    $original = (string) Str::uuid();
    $transfer = (string) Str::uuid();
    $consult = (string) Str::uuid();
    $routes = [$original => $gw[1], $transfer => $gw[2], $consult => $gw[2]];
    foreach ($routes as $uuid => $gateway) {
        expect($admission->admit($tenant->id, $uuid, $domain, $line->number, '+44222', intent: ['voice', $gateway]))->toBe(60);
    }
    if ($mode === 'esl') {
        $fs = Mockery::mock(FreeSwitchService::class);
        $fs->shouldReceive('connect')->once()->andReturn(true);
        $fs->shouldReceive('disconnect')->once();
        foreach ([$original, $transfer] as $leg) {
            $fs->shouldReceive('api')->with("uuid_getvar {$leg} domain_name")->once()->andReturn($domain);
            $fs->shouldReceive('api')->with("uuid_getvar {$leg} signal_bond")->once()->andReturn('_undef_');
        }
        $fs->shouldReceive('attendedTransfer')->with($original, $transfer)->once()->andReturn(true);
        expect((new ActiveCallService($fs))->attendedTransfer($original, $transfer, $tenant->id))->toBeTrue();
    }
    if ($mode === 'explicit') {
        $admission->bindSerialPath($tenant->id, $account->id, [
            $original => ['kind' => 'bridge'],
            $transfer => ['parent' => $original, 'kind' => 'transfer'],
            $consult => ['parent' => $original, 'kind' => 'consult'],
        ]);
    }
    $base = now()->timestamp;
    $this->travel(85)->seconds();
    $send = function ($uuid, $from, $until, $shift = 0) use (&$routes, $tenant, $domain, $line, $base, $mode, $original, $transfer, $consult) {
        $gateway = $routes[$uuid];
        $authNumber = in_array($mode, ['wrong-line', 'wrong-line-no-bridge'], true) && $uuid === $transfer
            ? '199' : $line->number;
        $start = $base + $from;
        $end = $base + $until;
        $seconds = $until - $from;
        // A consultation that never bridges has no connected media and must
        // be represented by the switch as zero billable seconds.
        $billsec = $uuid === $consult && $mode !== 'chain' ? 0 : $seconds;
        $events = '';
        if (! in_array($mode, ['explicit', 'esl', 'bridge-uuid', 'wrong-line-no-bridge'], true)
            && in_array($uuid, [$original, $transfer], true)) {
            $peer = $uuid === $original ? $transfer : $original;
            $at = $base + $shift + ($mode === 'conflict' && $uuid === $original ? 57 : 52);
            $event = rawurlencode("{$at}:{$uuid}:uuid_br:{$peer}");
            // The switch can repeat the same event in the stacked history and final source.
            $events = "<transfer_history>{$event}</transfer_history><transfer_source>{$event}</transfer_source>";
        }
        if ($mode === 'chain') {
            $events = '';
            foreach ([[$original, $transfer, 52], [$transfer, $consult, 75]] as [$a, $b, $offset]) {
                if ($uuid === $a || $uuid === $b) {
                    $peer = $uuid === $a ? $b : $a;
                    $event = rawurlencode(($base + $offset).":{$uuid}:uuid_br:{$peer}");
                    $events .= "<transfer_history>{$event}</transfer_history>";
                }
            }
        }
        if ($mode === 'missing' && $uuid === $original) {
            $events = '';
        }
        $bridge = ! in_array($mode, ['explicit', 'chain'], true) && $uuid === $consult ? 0 : $start;
        $bridgePeer = '';
        $bridgeAt = $bridge;
        if ($mode === 'bridge-uuid' && in_array($uuid, [$original, $transfer], true)) {
            $bridgePeer = $uuid === $original ? $transfer : $original;
        }
        $body = <<<XML
<cdr><variables>
<uuid>{$uuid}</uuid><domain_name>{$domain}</domain_name><nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id>
<nexvary_managed_outbound>true</nexvary_managed_outbound><nexvary_admission_attempted>true</nexvary_admission_attempted>
<nexvary_gateway_id>{$gateway}</nexvary_gateway_id><sip_auth_realm>{$domain}</sip_auth_realm>
<sip_auth_username>{$authNumber}</sip_auth_username><destination_number>+44222</destination_number>
<start_epoch>{$start}</start_epoch><answer_epoch>{$start}</answer_epoch><bridge_epoch>{$bridgeAt}</bridge_epoch>
<bridge_uuid>{$bridgePeer}</bridge_uuid>{$events}
<end_epoch>{$end}</end_epoch><duration>{$seconds}</duration><billsec>{$billsec}</billsec>
<hangup_cause>NORMAL_CLEARING</hangup_cause></variables></cdr>
XML;
        $this->call('POST', '/webhooks/freeswitch/cdr', server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => config('nexvary.freeswitch.cdr_secret'),
            'CONTENT_TYPE' => 'application/xml',
        ], content: $body)->assertOk();
    };
    if ($mode === 'chain') {
        $send($consult, 70, 85);
        $send($original, 0, 60);
        expect($account->fresh()->balance)->toBe('10.000000');
        $send($transfer, 50, 80);
        $send($consult, 70, 85);
        $rate = DB::table('outbound_call_reservations')->where('call_uuid', $consult)->value('rate');
        expect(json_decode($rate, true)['serial_path'][$consult]['parent'])->toBe($transfer)
            ->and($account->fresh()->balance)->toBe('8.900000')
            ->and(DB::table('call_charges')->orderBy('billable_seconds')->pluck('billable_seconds')->all())->toBe([5, 20, 60]);

        return;
    }
    $send($transfer, 50, 80);
    $send($transfer, 50, 80, $mode === 'changed-replay' ? 3 : 0);
    $send($consult, 30, 40);
    $rating = app(RatingEngine::class);
    if (in_array($mode, ['automatic', 'bridge-uuid', 'esl'], true)) {
        $rate = DB::table('outbound_call_reservations')->where('call_uuid', $transfer)->value('rate');
        expect(json_decode($rate, true)['bridge_state'])->toBe(SwitchBridgeTree::PENDING_BRIDGE);
    }
    expect($rating->rateUnratedCalls($account))->toBe(0)->and($account->fresh()->balance)
        ->toBe('10.000000', "Unexpected early charge in {$mode} bridge case");
    $send($original, 0, 60);
    $send($transfer, 50, 80);
    if ($mode === 'wrong-line-no-bridge') {
        $holdRate = json_decode(DB::table('outbound_call_reservations')->where('call_uuid', $transfer)->value('rate'), true);
        $transferRecord = DB::table('call_records')->where('uuid', $transfer)->value('id');
        expect($holdRate['bridge_state'])->toBe(SwitchBridgeTree::CONFLICT_REVIEW)
            ->and(DB::table('call_charges')->where('call_record_id', $transferRecord)->count())->toBe(0)
            ->and(DB::table('call_charges')->count())->toBe(1)
            ->and($account->fresh()->balance)->toBe('9.400000');

        return;
    }
    if (in_array($mode, ['conflict', 'wrong-line', 'missing', 'changed-replay'], true)) {
        expect($rating->rateUnratedCalls($account))->toBe(0)
            ->and($account->fresh()->balance)->toBe('10.000000')
            ->and(DB::table('call_charges')->count())->toBe(0);

        return;
    }
    if (in_array($mode, ['automatic', 'bridge-uuid', 'esl'], true)) {
        $rate = DB::table('outbound_call_reservations')->where('call_uuid', $transfer)->value('rate');
        expect(json_decode($rate, true)['serial_path'][$transfer]['parent'])->toBe($original)
            ->and(json_decode($rate, true)['bridge_state'])->toBe(SwitchBridgeTree::SETTLED)
            ->and($account->fresh()->balance)->toBe('9.000000');
    }
    $rating->settleReservation($tenant->id, $account->id, $original);
    $supplier = tempnam(sys_get_temp_dir(), 'rc3-');
    try {
        file_put_contents($supplier, "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n"
            ."{$gw[1]},44,GBP,0.30,0,1,1\n{$gw[2]},44,GBP,0.45,0,1,1\n");
        $buy = new SupplierTariffs($supplier, 'GBP');
        expect($buy->expected($gw[1], '+44222', 60))->toBe('0.300000')
            ->and($buy->expected($gw[2], '+44222', 30))->toBe('0.225000');
        // Supplier sees 30 seconds of transferred media. Retail absorbs 10 seconds of overlap.
        $rows = [$original => [60, '0.300000', null], $transfer => [30, '0.225000', null]];
        $service = app(ProviderReconciliation::class);
        $day = new DateTimeImmutable('2026-12-29 00:00:00 UTC');
        foreach ([1, 2] as $pass) {
            $matched = $service->compare($account, $day, $rows, $buy, true, [], []);
            expect($matched['complete'])->toBeTrue()
                ->and($matched['groups'][$gw[1]])->toBe(['0.300000', '0.600000', 1])
                ->and($matched['groups'][$gw[2]])->toBe(['0.225000', '0.400000', 1]);
        }
        expect(DB::table('provider_reconciliations')->where('billing_account_id', $account->id)->count())->toBe(1);
    } finally {
        unlink($supplier);
    }
    $charges = DB::table('call_charges')->where('billing_account_id', $account->id);
    expect($charges->orderBy('billable_seconds')->pluck('billable_seconds')->all())->toBe([20, 60])
        ->and($account->fresh()->balance)->toBe('9.000000')
        ->and(DB::table('billing_ledger_entries')->where('kind', 'call_debit')->count())->toBe(2)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $consult)->count())->toBe(0)
        ->and(DB::table('outbound_call_reservations')->whereIn('call_uuid', array_keys($routes))->whereNull('hold_released_at')->count())->toBe(0)
        ->and(app(BillingLedger::class)->reconcile($account->fresh())['status'])->toBe('balanced');
    $drafts = app(InvoiceDrafts::class);
    $draft = $drafts->create($tenant->id, ['account_id' => $account->id,
        'period_from' => '2026-12-29', 'period_to' => '2026-12-29']);
    $bill = $drafts->issue($tenant->id, $draft->id, '2027-01-10');
    expect($bill->subtotal)->toBe('1.00')
        ->and(DB::table('billing_invoice_entries')->where('invoice_id', $bill->id)->count())->toBe(2);
    if ($mode === 'automatic') {
        $financial = DB::table('call_financial_reconciliations')->where('root_call_uuid', $original)->get();
        $legs = $financial->where('record_type', 'leg')->keyBy('gateway_id');
        $pathTotal = $financial->firstWhere('record_type', 'path');
        expect($financial)->toHaveCount(3)
            ->and($legs[$gw[1]]->supplier_seconds)->toBe(60)
            ->and($legs[$gw[1]]->customer_seconds)->toBe(60)
            ->and($legs[$gw[1]]->wholesale)->toBe('0.300000')
            ->and($legs[$gw[1]]->retail)->toBe('0.600000')
            ->and($legs[$gw[2]]->supplier_seconds)->toBe(30)
            ->and($legs[$gw[2]]->customer_seconds)->toBe(20)
            ->and($legs[$gw[2]]->wholesale)->toBe('0.225000')
            ->and($legs[$gw[2]]->retail)->toBe('0.400000')
            ->and($pathTotal->wholesale)->toBe('0.525000')
            ->and($pathTotal->retail)->toBe('1.000000')
            ->and($pathTotal->gross)->toBe('0.475000')
            ->and($pathTotal->supplier_seconds)->toBe(90)
            ->and($pathTotal->customer_seconds)->toBe(80);
        expect(DB::table('call_financial_reconciliations')->where('root_call_uuid', $original)->count())->toBe(3);
        unlink($financialTariffPath);
    }

    // A pre-answer alternate route shares one hold rather than two separate charges.
    $fallback = (string) Str::uuid();
    $routes[$fallback] = $gw[1];
    $intent = ['managed', [$gw[2] => 'primary', $gw[1] => 'alternate']];
    expect($admission->admit($tenant->id, $fallback, $domain, $line->number, '+44222', intent: $intent))->toBe(60);
    expect(DB::table('outbound_call_reservations')->where('call_uuid', $fallback)->sole()->reserved_amount)->toBe('1.200000');
    $this->travel(65)->seconds();
    $send($fallback, 85, 145);
    $send($fallback, 85, 145);
    expect($account->fresh()->balance)->toBe('8.400000')
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $fallback)->sole()->amount)->toBe('-0.600000')
        ->and(DB::table('outbound_call_reservations')->where('call_uuid', $fallback)->sole()->hold_released_at)->not->toBeNull()
        ->and(json_decode(DB::table('outbound_call_reservations')->where('call_uuid', $fallback)->value('rate'), true)['bridge_state'])
        ->toBe(SwitchBridgeTree::SETTLED);
})->with([
    'explicit binding' => 'explicit', 'uuid_br CDR' => 'automatic', 'reciprocal bridge_uuid CDR' => 'bridge-uuid',
    'conflicting event' => 'conflict', 'wrong line' => 'wrong-line', 'wrong line without bridge event' => 'wrong-line-no-bridge',
    'confirmed ESL transfer' => 'esl',
    'missing peer' => 'missing', 'transfer chain' => 'chain', 'changed replay' => 'changed-replay',
]);

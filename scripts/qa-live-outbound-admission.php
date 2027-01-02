<?php

use App\Http\Controllers\Admin\OutboundPolicyController;
use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\Invoice;
use App\Models\OutboundRoute;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Billing\BillingBudget;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\AdmissionReadiness;
use App\Services\PBX\CallerPrivacy;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\OutboundRouteProvisioningService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
const PHONE_DIGITS = '201000000000';
$stage = $argv[1] ?? '';
set_exception_handler(static function (Throwable $failure) use ($stage): never {
    fprintf(STDERR, "Outbound admission fixture failed at %s (%s, line %d).\n", $stage, $failure::class, $failure->getLine());
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);
$run = $argv[2] ?? '';
abort_unless(preg_match('/\A[0-9a-f]{12}\z/', $run), 422);
$tenant = Tenant::where('slug', 'ci-tenant-a')->sole();
$other = Tenant::where('slug', 'ci-tenant-b')->sole();
$domain = $tenant->sipDomain();
$actor = User::where('email', "synthetic-gateway-freeze-{$run}@example.test")->where('tenant_id', $tenant->id)->first();
if ($stage !== 'cleanup') {
    abort_unless($actor, 409);
}
$name = "Synthetic admission {$run}";
$account = BillingAccount::forTenant($tenant->id)->where('name', $name)->first();
$table = RateTable::where('name', $name)->first();
$extension = Extension::forTenant($tenant->id)->where('number', '1001')->sole();
$routes = app(OutboundRouteProvisioningService::class);
$switch = app(FreeSwitchService::class);
$selected = OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} selected");

if ($stage === 'cleanup') {
    if ($account === null || $actor === null) {
        exit;
    }
    $extension->forceFill(['billing_account_id' => null])->saveOrFail();
    DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id)->delete();
    // Retain posted history in the disposable stack until teardown.
    if ($account->ledgerEntries()->exists()) {
        $account->update(['enabled' => false]);
        $table?->update(['enabled' => false]);
    } else {
        DB::table('call_records')->where('billing_account_id', $account->id)->delete();
        $account->delete();
        $table?->delete();
    }
    DB::transaction(function () use ($tenant, $domain, $routes): void {
        $routes->lock($domain);
        $settings = $tenant->settings ?? [];
        unset($settings[OutboundAdmission::POLICY], $settings[CallerPrivacy::KEY]);
        $tenant->update(['settings' => $settings]);
        $routes->reconcile($tenant->id, $domain);
    });
    exit;
}

$cutoff = $stage === 'prepare-cutoff';
$bundle = $stage === 'prepare-bundle';
if ($stage === 'prepare' || $cutoff || $bundle) {
    abort_if(isset($tenant->settings[CallerPrivacy::KEY]) || isset($tenant->settings[OutboundAdmission::POLICY]) || $extension->billing_account_id !== null || $account !== null, 409);
    $table = RateTable::create(['name' => $name, 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '584', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
        'billing_increment' => 1, 'enabled' => true]);
    $table->rates()->create(['prefix' => '2010', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
        'billing_increment' => 1, 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => $name, 'type' => 'prepaid',
        'balance' => $bundle ? '0.06' : ($cutoff ? '0.14' : '10.00'), 'monthly_limit' => ($cutoff || $bundle) ? null : '0.60', 'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true]);
    if ($bundle) {
        app(\App\Services\Billing\BundlePreview::class)->grant($tenant->id, $account->id,
            (string) Illuminate\Support\Str::uuid(), '2010', 1, time() - 2, time() + 300, 1);
    }
    if ($cutoff) {
        $plan = RateTable::create(['name' => "Cutoff {$run}", 'currency' => 'GBP', 'enabled' => true]);
        $plan->rates()->make(['prefix' => '2010', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
            'billing_increment' => 4, 'enabled' => true])->forceFill(['connection_fee' => '0.02'])->saveOrFail();
        DB::table('gateway_retail_windows')->insert([
            'id' => (string) Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id,
            'billing_account_id' => $account->id, 'source_table_id' => $table->id,
            'trunk_id' => $selected->sole()->trunk_id, 'rate_table_id' => $plan->id, 'fit_balance' => true,
            'starts_at' => now()->subMinute(), 'ends_at' => now()->addDay(), 'created_at' => now(),
        ]);
    }
    $extension->forceFill(['billing_account_id' => $account->id])->saveOrFail();
    abort_unless($selected->update(['dial_pattern' => PHONE_DIGITS]) === 1, 500);
    OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} alternate")
        ->update(['dial_pattern' => '(?:584[23]|201000000(?:001|404|488|480|486|500|502|503|504|408|603))']);
}

if ($stage === 'prepare' || $cutoff || $bundle) {
    $request = Request::create('/admin/fraud-protection/policy', 'PATCH', [
        'enabled' => true, 'allowed_prefixes' => ['584', '2010'], 'denied_prefixes' => ['5842'],
        'concurrent_limit' => 2, 'maximum_seconds' => $bundle ? 90 : 60, 'reserve_spending' => true,
    ]);
    $request->setUserResolver(static fn () => $actor);
    abort_unless(app(OutboundPolicyController::class)->update($request, $routes, $switch)->getStatusCode() === 302, 500);
    $loaded = (string) $switch->api("xml_locate dialplan context name {$domain}");
    $foreign = (string) $switch->api('xml_locate dialplan context name '.$other->sipDomain());
    abort_unless(str_contains($loaded, 'nexvary-outbound-admission.lua') && ! str_contains($foreign, 'nexvary-outbound-admission.lua'), 500);
    exit;
}

if ($stage === 'spend-limit') {
    $spent = app(BillingBudget::class)->assess($account, includePeriods: true)['monthly_spend'];
    abort_unless(bccomp($spent, '0', 6) > 0, 409);
    $account->update(['monthly_limit' => $spent]);
    echo "Synthetic monthly spend cap set to already-posted spend.\n";
    exit;
}

if ($stage === 'budget') {
    $fresh = $account->fresh();
    $usage = app(BillingBudget::class)->assess($fresh, includePeriods: true);
    $available = bcsub($fresh->balance, $usage['reserved'], 6);
    abort_unless($fresh->balance === '10.000000' && $usage['reserved'] === '0.600000'
        && $usage['daily_spend'] === '0.000000' && $usage['monthly_spend'] === '0.000000'
        && $available === '9.400000' && $fresh->monthly_limit === '0.600000', 409);
    echo 'Budget snapshot: balance=10.000000 GBP reserved=0.600000 GBP posted=0.000000 GBP available=9.400000 GBP.'.PHP_EOL;
    exit;
}

if ($stage === 'spending-denials') {
    $expected = (int) ($argv[3] ?? 0);
    abort_unless(in_array($expected, [1, 2], true), 422);
    $count = DB::table('audit_logs')->where('tenant_id', $tenant->id)
        ->where('action', OutboundAdmission::DENIAL_ACTION_PREFIX.'spending')
        ->where('created_at', '>=', $account->created_at)->count();
    abort_unless($count === $expected, 409);
    echo "Recorded {$count} isolated spending denial(s) for this fixture.".PHP_EOL;
    exit;
}

if ($stage === 'clear-spend-limit') {
    $account->update(['monthly_limit' => null]);
    echo "Synthetic monthly spend cap cleared.\n";
    exit;
}

if (in_array($stage, ['approved', 'unsupported', 'unauthorized', 'conflict'], true)) {
    $settings = $tenant->settings;
    $settings[CallerPrivacy::KEY] = [];
    foreach (['selected', 'alternate'] as $key) {
        $route = OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} {$key}")->sole();
        $gateway = Trunk::forTenant($tenant->id)->findOrFail($route->trunk_id);
        abort_unless($gateway->sip_host === '127.0.0.1' && in_array((int) $gateway->sip_port, [5610, 5612], true), 500);
        $gateway->forceFill(['provider' => 'telnyx', 'preset_key' => 'telnyx', 'caller_id_number' => '+12025550100'])->saveOrFail();
        $settings[CallerPrivacy::KEY][$gateway->id] = [
            'mode' => $stage === 'unsupported' ? 'off' : 'telnyx',
            'binding' => $stage === 'conflict' ? 'stale' : CallerPrivacy::binding($gateway->refresh()),
            'lines' => $stage === 'unauthorized' ? [] : [$extension->id], 'routes' => [$route->id],
        ];
    }
    $tenant->update(['settings' => $settings]);
    exit;
}

if (in_array($stage, ['preview', 'history'], true)) {
    if ($stage === 'preview') {
        $checks = AdmissionReadiness::inspect($tenant->id, $switch);
        foreach ($checks as $name => $ready) {
            if (! $ready) {
                fprintf(STDERR, "Not ready: %s\n", $name);
                exit(1);
            }
        }
    }
    // Exercise the actual phone routes in-process, then hand only the approved
    // digits and synthetic trunk UUID back to the isolated SIPp process.
    config(['nexvary.phone_tenant' => $tenant->id]);
    $kernel = app(Illuminate\Contracts\Http\Kernel::class);
    $post = static function (string $path, array $body, ?string $token = null) use ($kernel) {
        $request = Request::create('https://localhost/api/mobile/v1/phone/'.$path, 'POST', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => $token ? 'Bearer '.$token : '',
        ], content: json_encode($body, JSON_THROW_ON_ERROR));
        $response = $kernel->handle($request);
        abort_unless($response->getStatusCode() === 200, 500);

        return $response;
    };
    $session = $post('login', ['number' => $extension->number, 'password' => getenv('CI_SIP_PASS_A')])->getData(true);
    $token = $session['token'];
    try {
        abort_unless($session['realm'] === $domain && $session['id'] === $extension->id, 500);
        if ($stage === 'history') {
            $response = $kernel->handle(Request::create('https://localhost/api/mobile/v1/phone/calls', 'GET',
                server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token]));
            abort_unless($response->getStatusCode() === 200, 500);
            $calls = collect($response->getData(true)['calls']);
            $answered = $calls->where('number', PHONE_DIGITS)->where('status', 'answered')->where('outgoing', true);
            abort_unless($answered->count() === 3 && $answered->pluck('id')->unique()->count() === 3, 500);
            $post('logout', [], $token);
            echo 'PASS authenticated history contains all three distinct settled calls.'.PHP_EOL;
            exit;
        }
        $target = ['number' => '+'.PHONE_DIGITS, 'mode' => 'external', 'flexible' => true];
        $route = $selected->sole();
        $first = $post('preview', $target, $token);
        $second = $post('preview', $target, $token);
        $private = $post('preview', $target + ['privacy' => true], $token)->getData(true);
        abort_unless(($private['privacy'] ?? false) === true, 500);
        abort_unless($private['route'] === $route->id && $private['dial'] === PHONE_DIGITS, 500);
        $trace = $first->headers->get('X-Request-ID');
        $confirmation = $second->headers->get('X-Request-ID');
        $quote = $second->getData(true);
        abort_unless(preg_match('/^[0-9a-f]{32}$/D', $trace) && preg_match('/^[0-9a-f]{32}$/D', $confirmation)
            && $trace !== $confirmation && $first->getData(true) === $quote
            && $quote['target'] === $target['number'] && $quote['dial'] === PHONE_DIGITS
            && $quote['route'] === $route->id && $quote['id'] === $route->trunk_id
            && $quote['label'] === $route->name && $quote['estimate'] === '0.600000 GBP', 500);
    } finally {
        $post('logout', [], $token);
    }
    echo $quote['dial'].' '.$quote['id'].PHP_EOL;
    exit;
}

$held = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id);
$charged = DB::table('billing_ledger_entries')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id)
    ->where('kind', 'call_debit');
if ($stage === 'bundle-held') {
    $hold = $held->whereNull('hold_released_at')->sole();
    $rate = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
    abort_unless($account->balance === '0.060000' && $hold->reserved_amount === $account->balance
        && $hold->call_uuid === $argv[3] && $rate['maximum_seconds'] === 66 && $rate['included_seconds'] === 60
        && !$charged->exists(), 409);
    echo "PASS bundle race one winner, 60 included, GBP 0.06 reserved, 66 funded seconds\n";
    exit;
}
if ($stage === 'cutoff-held') {
    $hold = $held->whereNull('hold_released_at')->sole();
    $rate = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
    abort_unless($account->balance === '0.140000' && $hold->reserved_amount === $account->balance
        && $hold->call_uuid === $argv[3] && $rate['maximum_seconds'] === 12 && !$charged->exists(), 409);
    echo "PASS cutoff opening=0.14 reserved=0.14 available=0 max_seconds=12 fee=0.02 increment=4\n";
    exit;
}
if ($stage === 'failure-count') {
    $attempt = (clone $held)->where('destination', '201000000'.$argv[4])->whereNotNull('hold_released_at')->sole();
    $ids = $held->where('destination', 'like', '201000000%')->where('destination', '!=', PHONE_DIGITS)->whereNotNull('hold_released_at')->pluck('call_uuid');
    abort_unless($ids->containsStrict($attempt->call_uuid) && $ids->count() === (int) $argv[3] && $charged->count() === 1
        && $account->balance === bcadd('10', $charged->sole()->amount, 6)
        && DB::table('call_charges')->where('billing_account_id', $account->id)->count() === 1
        && DB::table('call_records')->where('tenant_id', $tenant->id)->whereIn('uuid', $ids)
            ->where('billable_seconds', 0)->count() === $ids->count()
        && app(BillingBudget::class)->reserved($account) === '0.000000', 409);
    exit;
}
if ($stage === 'retry-same') {
    $row = (clone $held)->whereNull('ended_at')->sole();
    $callback = Request::create('/webhooks/freeswitch/outbound-admission', 'POST', [
        'tenant' => $tenant->id, 'token' => OutboundAdmission::credential($tenant->id), 'call' => $row->call_uuid,
        'realm' => $domain, 'extension' => '1001', 'destination' => PHONE_DIGITS,
    ], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($callback);
    // Removing the route changes the intent. Only the original tuple can reuse this hold.
    abort_unless($response->getStatusCode() === 403 && $response->getContent() === 'NX-UNAVAILABLE', 500);
    $route = $selected->sole();
    $retry = $callback->duplicate(request: $callback->request->all() + [
        'route' => $route->id, 'gateway' => $route->trunk_id, 'privacy' => '0',
    ]);
    $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($retry);
    abort_unless($response->getStatusCode() === 200 && str_starts_with($response->getContent(), 'NX-ADMIT:')
        && $held->count() === 1 && (string) $row->reserved_amount === '0.600000', 500);
} elseif (in_array($stage, ['completed', 'cutoff-final', 'bundle-final'], true)) {
    $cutoff = $stage === 'cutoff-final';
    $bundle = $stage === 'bundle-final';
    $expected = (int) ($argv[3] ?? 1);
    $settled = (clone $held)->whereNotNull('hold_released_at')->where('destination', PHONE_DIGITS)->pluck('call_uuid');
    abort_unless($settled->count() === $expected && $charged->count() === $expected
        && DB::table('call_records')->where('tenant_id', $tenant->id)->whereIn('uuid', $settled)->count() === $expected
        && ! DB::table('call_records')->where('tenant_id', $other->id)->whereIn('uuid', $settled)->exists(), 500);
    abort_unless($settled->containsStrict($argv[4] ?? null), 500);
    $balance = $bundle ? '0.060000' : ($cutoff ? '0.140000' : '10.000000');
    $gatewayId = $selected->sole()->trunk_id;
    foreach ($settled as $uuid) {
        $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $uuid)->sole();
        $debit = (clone $charged)->where('call_uuid', $uuid)->sole();
        // The fixture charges one cent per second with no fee or minimum.
        $amount = bcmul((string) $cdr->billable_seconds, '0.01', 6);
        if ($bundle) {
            $usage = DB::table('bundle_preview_calls')->where('tenant_id', $tenant->id)
                ->where('account_id', $account->id)->where('call_id', $uuid)->sole();
            $charge = DB::table('call_charges')->where('call_record_id', $cdr->id)->sole();
            $seconds = min(66, $cdr->billable_seconds) - 60;
            $amount = bcmul((string) $seconds, '0.01', 6);
            abort_unless($uuid === $argv[4] && $cdr->hangup_cause === 'ALLOTTED_TIMEOUT'
                && abs(66 - $cdr->billable_seconds) <= 1 && $usage->used_seconds === 60 && $usage->closed_at
                && $charge->billable_seconds === $seconds && $charge->amount === $amount
                && app(BillingBudget::class)->reserved($account) === '0.000000', 409);
        }
        if ($cutoff) {
            $charge = DB::table('call_charges')->where('call_record_id', $cdr->id)->sole();
            abort_unless($cdr->hangup_cause === 'ALLOTTED_TIMEOUT' && abs(12 - $cdr->billable_seconds) <= 1
                && $charge->billable_seconds === 12 && $charge->amount === '0.140000'
                && app(BillingBudget::class)->reserved($account) === '0.000000', 409);
            $amount = '0.140000';
        }
        abort_unless($cdr->rated && $cdr->direction === 'outbound' && $cdr->billable_seconds > 0
            && $cdr->destination_number === PHONE_DIGITS && $cdr->trunk_id === $gatewayId
            && $cdr->extension_id === $extension->id && $cdr->billing_account_id === $account->id
            && $debit->currency === 'GBP' && bccomp($debit->amount, '-'.$amount, 6) === 0, 500);
        $balance = bcsub($balance, $amount, 6);
    }
    abort_unless(bccomp($account->fresh()->balance, $balance, 6) === 0, 500);
    if ($expected === 3 || $cutoff || $bundle) {
        // Each record above came from FreeSWITCH's real mod_xml_cdr delivery
        // for a SIPp call through the loopback gateway. Replay settlement on
        // those persisted UUIDs to prove charge and ledger idempotency.
        $rating = app(RatingEngine::class);
        foreach ($settled as $uuid) {
            $rating->settleReservation($tenant->id, $account->id, $uuid);
            $rating->settleReservation($tenant->id, $account->id, $uuid);
        }
        abort_unless($charged->count() === $expected
            && DB::table('call_charges')->where('billing_account_id', $account->id)->count() === $expected, 500);

        $zone = InvoiceDrafts::timezone($tenant);
        $period = now($zone)->toDateString();
        $invoiceService = app(InvoiceDrafts::class);
        $invoice = Invoice::query()->where('billing_account_id', $account->id)
            ->where('period_from', $period)->where('period_to', $period)->where('status', '!=', 'cancelled')->first();
        $invoice ??= $invoiceService->create($tenant->id, [
            'account_id' => $account->id, 'period_from' => $period, 'period_to' => $period,
        ]);
        abort_unless($invoice !== null && $invoice->subtotal !== '0.00', 500);
        if ($invoice->status === 'draft') {
            $invoice = $invoiceService->issue($tenant->id, $invoice->id, now($zone)->addDay()->toDateString());
        }
        abort_unless($invoice->status === 'issued'
            && DB::table('billing_invoice_entries')->where('invoice_id', $invoice->id)->count() === $expected, 500);

        // Verify the owner-facing mobile balance API against the wallet that
        // funded these actual loopback SIP calls. The token is short-lived and
        // deleted before this fixture exits.
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        if (! $actor->mfa_enabled) {
            $actor->forceFill(['mfa_enabled' => true])->saveOrFail();
        }
        $grant = $actor->createToken('CI integrated balance check', ['mobile', 'mobile.billing.manage'], now()->addMinutes(5));
        auth()->forgetGuards();
        try {
            $request = Request::create('https://localhost/api/mobile/v1/billing/accounts/'.$account->id, 'GET', server: [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$grant->plainTextToken,
            ]);
            $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
            abort_unless($response->getStatusCode() === 200
                && ($response->getData(true)['account']['balance'] ?? null) === $account->fresh()->balance, 500);
        } finally {
            $grant->accessToken->delete();
            auth()->forgetGuards();
        }
        if ($bundle) {
            abort_unless(bccomp($invoice->total, $amount, 6) === 0, 500);
            echo "PASS bundle CDR={$cdr->billable_seconds} included=60 excess={$seconds} GBP debit={$amount} balance={$balance} invoice={$invoice->total} replay stable\n";
        }
        if ($cutoff) {
            abort_unless($account->fresh()->balance === '0.000000' && bccomp($invoice->subtotal, '0.14', 6) === 0, 500);
            echo "PASS cutoff cdr={$cdr->billable_seconds} billed=12 closing=0 debit=0.14 holds=0 invoice={$invoice->invoice_number}\n";
        }
        echo 'PASS real SIP CDR settlement replay, issued invoice, and mobile balance agree.'.PHP_EOL;
    }
} elseif ($stage === 'rejected') {
    $failed = (clone $held)->where('destination', '201000000001')->whereNotNull('hold_released_at')->sole();
    $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $failed->call_uuid)->sole();
    abort_unless($cdr->hangup_cause === 'CALL_REJECTED' && (int) $cdr->billable_seconds === 0
        && ! (clone $charged)->where('call_uuid', $failed->call_uuid)->exists(), 500);
} elseif ($stage === 'failed') {
    $failed = (clone $held)->where('destination', '5843')->whereNotNull('hold_released_at')->sole();
    $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $failed->call_uuid)->sole();
    abort_unless($cdr->hangup_cause === 'USER_BUSY' && (int) $cdr->billable_seconds === 0 && ! (clone $charged)->where('call_uuid', $failed->call_uuid)->exists(), 500);
    // Compare the same busy CDR with the lab's separate purchase-only
    // contract. The result must never be posted to the subscriber wallet.
    $terms = ['minute' => '0.60', 'setup' => '0.05', 'minimum' => 30, 'increment' => 60];
    $comparison = app(App\Services\Billing\BridgeReconciliation::class)->compare($cdr->id, 'GBP', [[
        'id' => $cdr->uuid, 'original' => $cdr->id, 'parent' => $cdr->id, 'gateway' => $cdr->trunk_id,
        'snapshot' => $cdr->id, 'kind' => 'failure', 'cause' => 'busy',
        'start' => Carbon\CarbonImmutable::parse($cdr->started_at)->timestamp,
        'end' => Carbon\CarbonImmutable::parse($cdr->ended_at)->timestamp,
        'answer' => 0, 'bridge' => 0, 'media_seconds' => (int) $cdr->billable_seconds,
    ]], [$cdr->id => ['gateway' => $cdr->trunk_id, 'currency' => 'GBP',
        'buy' => ['failure' => ['busy' => '0.02']] + $terms, 'sell' => $terms]]);
    abort_unless($comparison['legs'][$cdr->uuid]['buy'] === '0.020000'
        && $comparison['legs'][$cdr->uuid]['sell'] === '0.000000'
        && !(clone $charged)->where('call_uuid', $cdr->uuid)->exists(), 500);
    echo "PASS busy CDR contractual purchase fee 0.02 retail 0.00\n";
} else {
    abort(422);
}
abort_if(DB::table('outbound_call_reservations')->where('tenant_id', $other->id)->exists(), 500);

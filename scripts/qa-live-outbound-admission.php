<?php

use App\Http\Controllers\Admin\OutboundPolicyController;
use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\CallerPrivacy;
use App\Services\Identity\Registry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\OutboundRouteProvisioningService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
$reviewEmail = "synthetic-cid-review-{$run}@example.test";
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

if ($stage === 'ladder') {
    $decision = DB::table('caller_identity_decisions')->where('tenant_id',$tenant->id)->sole();
    abort_unless($decision->privacy && $decision->requested === 'company' && $decision->call_id === ($argv[4] ?? null),409);
    // The shell invokes this stage only after validating PAI and Privacy on the second INVITE.
    \App\Services\Identity\Inspector::lab($tenant->id,$decision->call_id,$argv[3],true);
    $observed = \App\Services\Identity\Inspector::decisions($tenant->id,[])->first();
    abort_unless($observed->ladder !== [] && $observed->verification['display']==='INCONCLUSIVE'
        && array_column($observed->verification['events'],'state')===['PRIVACY_REQUESTED','POLICY_APPROVED','OUTBOUND_HEADER_VERIFIED'],409);
    echo "PASS CID-C observed lab header pair with recipient and provider unverified.\n";
    echo "PASS SIPp timeline linked to selected call.\n";
    exit;
}

if ($stage === 'cleanup') {
    if ($account === null || $actor === null) {
        exit;
    }
    User::where('tenant_id', $tenant->id)->where('email', $reviewEmail)
        ->where('active', false)->where('name', 'Synthetic CID reviewer')->delete();
    $fixture = Cache::pull('qa-cid:'.$run);
    if ($fixture) {
        Cache::forget($fixture['session']);
        DB::table('caller_identity_decisions')->where('tenant_id',$tenant->id)->where('identity',$fixture['id'])->delete();
        Registry::revisions($tenant->id)->whereIn('operation',$fixture['operations'])->delete();
    }
    $extension->forceFill(['billing_account_id' => null])->saveOrFail();
    DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id)->delete();
    DB::table('billing_ledger_entries')->where('billing_account_id', $account->id)->delete();
    DB::table('call_records')->where('billing_account_id', $account->id)->delete();
    $account->delete();
    $table?->delete();
    DB::transaction(function () use ($tenant, $domain, $routes): void {
        $routes->lock($domain);
        $settings = $tenant->settings ?? [];
        unset($settings[OutboundAdmission::POLICY], $settings[CallerPrivacy::KEY]);
        $tenant->update(['settings' => $settings]);
        $routes->reconcile($tenant->id, $domain);
    });
    exit;
}

if ($stage === 'prepare') {
    abort_if(isset($tenant->settings[CallerPrivacy::KEY]) || isset($tenant->settings[OutboundAdmission::POLICY]) || $extension->billing_account_id !== null || $account !== null, 409);
    $table = RateTable::create(['name' => $name, 'currency' => 'USD', 'enabled' => true]);
    $table->rates()->create(['prefix' => '584', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
        'billing_increment' => 1, 'enabled' => true]);
    $table->rates()->create(['prefix' => '2010', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
        'billing_increment' => 1, 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => $name, 'type' => 'prepaid',
        'balance' => '1.10', 'currency' => 'USD', 'rate_table_id' => $table->id, 'enabled' => true]);
    $extension->forceFill(['billing_account_id' => $account->id])->saveOrFail();
    abort_unless($selected->update(['dial_pattern' => PHONE_DIGITS]) === 1, 500);
    OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} alternate")
        ->update(['dial_pattern' => '(?:584[23]|201000000001)']);
}

if (in_array($stage, ['prepare', 'raise-limit'], true)) {
    $request = Request::create('/admin/fraud-protection/policy', 'PATCH', [
        'enabled' => true, 'allowed_prefixes' => ['584', '2010'], 'denied_prefixes' => ['5842'],
        'concurrent_limit' => $stage === 'prepare' ? 1 : 2, 'maximum_seconds' => 60, 'reserve_spending' => true,
    ]);
    $request->setUserResolver(static fn () => $actor);
    abort_unless(app(OutboundPolicyController::class)->update($request, $routes, $switch)->getStatusCode() === 302, 500);
    $loaded = (string) $switch->api("xml_locate dialplan context name {$domain}");
    $foreign = (string) $switch->api('xml_locate dialplan context name '.$other->sipDomain());
    abort_unless(str_contains($loaded, 'nexvary-outbound-admission.lua') && !str_contains($foreign, 'nexvary-outbound-admission.lua'), 500);
    exit;
}

if (in_array($stage, ['approved', 'unsupported', 'unauthorized', 'conflict'], true)) {
    $settings = $tenant->settings;
    $settings[CallerPrivacy::KEY] = [];
    foreach (['selected', 'alternate'] as $key) {
        $route = OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} {$key}")->sole();
        $gateway = \App\Models\Trunk::forTenant($tenant->id)->findOrFail($route->trunk_id);
        abort_unless($gateway->sip_host === '127.0.0.1' && in_array((int) $gateway->sip_port, [5610, 5612], true), 500);
        $gateway->forceFill(['caller_id_number' => '+12025550100'])->saveOrFail();
        $settings[CallerPrivacy::KEY][$gateway->id] = [
            'mode' => $stage === 'unsupported' ? 'off' : 'telnyx',
            'binding' => $stage === 'conflict' ? 'stale' : CallerPrivacy::binding($gateway->refresh()),
            'lines' => $stage === 'unauthorized' ? [] : [$extension->id], 'routes' => [$route->id],
        ];
    }
    $tenant->update(['settings' => $settings]);
    exit;
}

if (in_array($stage, ['preview', 'history', 'selection'], true)) {
    if ($stage === 'preview') {
        $checks = \App\Services\PBX\AdmissionReadiness::inspect($tenant->id, $switch);
        foreach ($checks as $name => $ready) {
            if (!$ready) {
                fprintf(STDERR, "Not ready: %s\n", $name);
                exit(1);
            }
        }
    }
    // Exercise the actual phone routes in-process, then hand only the approved
    // digits and synthetic trunk UUID back to the isolated SIPp process.
    config(['nexvary.phone_tenant' => $tenant->id]);
    $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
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
        if ($stage === 'selection') {
            $path = $selected->sole();
            $gateway = \App\Models\Trunk::forTenant($tenant->id)->findOrFail($path->trunk_id);
            abort_unless($gateway->sip_host === '127.0.0.1' && !Registry::revisions($tenant->id)->exists(), 409);
            $gateway->forceFill(['preset_key'=>'telnyx'])->saveOrFail();
            // audit_logs.user_id references users. Never borrow an existing user.
            $reviewer = User::create(['tenant_id'=>$tenant->id,'email'=>$reviewEmail,
                'name'=>'Synthetic CID reviewer','active'=>false,
                'password'=>\Illuminate\Support\Facades\Hash::make(Str::random(40))])->id;
            $operations = array_map(fn () => (string) Str::uuid(),range(0,3));
            $write = fn ($n,$action,$args) => Registry::change($tenant->id,$n===1?$reviewer:$actor->id,$n===1,
                ['operation'=>$operations[$n],'revision'=>$n,'action'=>$action]+$args);
            $write(0,'add',['number'=>'+12025550123','label'=>'Loopback','private'=>true,'until'=>'+1 day',
                'kind'=>'company','gateways'=>[$gateway->id],'lines'=>[$extension->id],'routes'=>[$path->id]]);
            $id = array_key_first(Registry::read($tenant->id)['pool']);
            Cache::put('qa-cid:'.$run,['id'=>$id,'session'=>'cx-phone:'.hash('sha256',$token),'operations'=>$operations],600);
            $write(1,'verify',compact('id')+['reference'=>'synthetic','until'=>'+1 day']);
            $write(2,'active',compact('id'));
            $write(3,'policy',['required'=>false,'privacy'=>'optional']);
            $quote = $post('preview', ['mode'=>'external','flexible'=>true,'number'=>'+'.PHONE_DIGITS,
                'identity'=>'company','privacy'=>true], $token)->getData(true);
            abort_unless($quote['identity']===$id && $quote['caller']==='+12025550123',500);
            echo $quote['ticket'].PHP_EOL;
            exit;
        }
        if ($stage === 'history') {
            $decision = DB::table('caller_identity_decisions')->where('tenant_id',$tenant->id)->sole();
            abort_unless($decision->privacy && $decision->requested === 'company' && $decision->line === $extension->id
                && DB::table('call_records')->where('tenant_id',$tenant->id)->where('uuid',$decision->call_id)
                    ->where('trunk_id',$decision->gateway)->where('rated',true)->exists(),500);
            echo "PASS selected company identity reconciled to rated CDR.\n";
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
            && $quote['label'] === $route->name && $quote['estimate'] === '0.600000 USD', 500);
    } finally {
        $post('logout', [], $token);
    }
    echo $quote['dial'].' '.$quote['id'].PHP_EOL;
    exit;
}

$held = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id);
$charged = DB::table('billing_ledger_entries')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id)
    ->where('kind', 'call_debit');
if ($stage === 'retry-same') {
    $row = (clone $held)->whereNull('ended_at')->sole();
    $callback = Request::create('/webhooks/freeswitch/outbound-admission', 'POST', [
        'tenant' => $tenant->id, 'token' => OutboundAdmission::credential($tenant->id), 'call' => $row->call_uuid,
        'realm' => $domain, 'extension' => '1001', 'destination' => PHONE_DIGITS,
    ], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $response = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($callback);
    abort_unless($response->getStatusCode() === 200 && str_starts_with($response->getContent(), 'NX-ADMIT:')
        && $held->count() === 1 && (string) $row->reserved_amount === '0.600000', 500);
} elseif ($stage === 'completed') {
    $expected = (int) ($argv[3] ?? 1);
    $settled = (clone $held)->whereNotNull('hold_released_at')->where('destination', PHONE_DIGITS)->pluck('call_uuid');
    abort_unless($settled->count() === $expected && $charged->count() === $expected
        && DB::table('call_records')->where('tenant_id', $tenant->id)->whereIn('uuid', $settled)->count() === $expected
        && !DB::table('call_records')->where('tenant_id', $other->id)->whereIn('uuid', $settled)->exists(), 500);
    abort_unless($settled->containsStrict($argv[4] ?? null), 500);
    $balance = '1.100000';
    $gatewayId = $selected->sole()->trunk_id;
    foreach ($settled as $uuid) {
        $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $uuid)->sole();
        $debit = (clone $charged)->where('call_uuid', $uuid)->sole();
        // The fixture charges one cent per second with no fee or minimum.
        $amount = bcmul((string) $cdr->billable_seconds, '0.01', 6);
        abort_unless($cdr->rated && $cdr->direction === 'outbound' && $cdr->billable_seconds > 0
            && $cdr->destination_number === PHONE_DIGITS && $cdr->trunk_id === $gatewayId
            && $cdr->extension_id === $extension->id && $cdr->billing_account_id === $account->id
            && $debit->currency === 'USD' && bccomp($debit->amount, '-'.$amount, 6) === 0, 500);
        $balance = bcsub($balance, $amount, 6);
    }
    abort_unless(bccomp($account->fresh()->balance, $balance, 6) === 0, 500);
} elseif ($stage === 'rejected') {
    $failed = (clone $held)->where('destination', '201000000001')->whereNotNull('hold_released_at')->sole();
    $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $failed->call_uuid)->sole();
    abort_unless($cdr->hangup_cause === 'CALL_REJECTED' && (int) $cdr->billable_seconds === 0
        && !(clone $charged)->where('call_uuid', $failed->call_uuid)->exists(), 500);
} elseif ($stage === 'failed') {
    $failed = (clone $held)->where('destination', '5843')->whereNotNull('hold_released_at')->sole();
    $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $failed->call_uuid)->sole();
    abort_unless($cdr->hangup_cause === 'USER_BUSY' && (int) $cdr->billable_seconds === 0 && !(clone $charged)->where('call_uuid', $failed->call_uuid)->exists(), 500);
} else {
    abort(422);
}
abort_if(DB::table('outbound_call_reservations')->where('tenant_id', $other->id)->exists(), 500);

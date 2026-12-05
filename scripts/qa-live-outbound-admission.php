<?php

use App\Http\Controllers\Admin\OutboundPolicyController;
use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\OutboundRouteProvisioningService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$stage = $argv[1] ?? '';
set_exception_handler(static function (Throwable $failure) use ($stage): never {
    fprintf(STDERR, "Outbound admission fixture failed at %s (%s).\n", $stage, $failure::class);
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

if ($stage === 'cleanup') {
    if ($account === null || $actor === null) {
        exit;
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
        unset($settings[OutboundAdmission::POLICY]);
        $tenant->update(['settings' => $settings]);
        $routes->reconcile($tenant->id, $domain);
    });
    exit;
}

if ($stage === 'prepare') {
    abort_if(isset($tenant->settings[OutboundAdmission::POLICY]) || $extension->billing_account_id !== null || $account !== null, 409);
    $table = RateTable::create(['name' => $name, 'currency' => 'USD', 'enabled' => true]);
    $table->rates()->create(['prefix' => '584', 'rate_per_minute' => '0.60', 'minimum_duration' => 0,
        'billing_increment' => 1, 'enabled' => true]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => $name, 'type' => 'prepaid',
        'balance' => '1.10', 'currency' => 'USD', 'rate_table_id' => $table->id, 'enabled' => true]);
    $extension->forceFill(['billing_account_id' => $account->id])->saveOrFail();
    OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} alternate")
        ->update(['dial_pattern' => '584[23]']);
}

if (in_array($stage, ['prepare', 'raise-limit'], true)) {
    $request = Request::create('/admin/fraud-protection/policy', 'PATCH', [
        'enabled' => true, 'allowed_prefixes' => ['584'], 'denied_prefixes' => ['5842'],
        'concurrent_limit' => $stage === 'prepare' ? 1 : 2, 'maximum_seconds' => 60, 'reserve_spending' => true,
    ]);
    $request->setUserResolver(static fn () => $actor);
    abort_unless(app(OutboundPolicyController::class)->update($request, $routes, $switch)->getStatusCode() === 302, 500);
    $loaded = (string) $switch->api("xml_locate dialplan context name {$domain}");
    $foreign = (string) $switch->api('xml_locate dialplan context name '.$other->sipDomain());
    abort_unless(str_contains($loaded, 'nexvary-outbound-admission.lua') && !str_contains($foreign, 'nexvary-outbound-admission.lua'), 500);
    exit;
}

$held = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id);
$charged = DB::table('billing_ledger_entries')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id)
    ->where('kind', 'call_debit');
if ($stage === 'retry-same') {
    $row = (clone $held)->whereNull('ended_at')->sole();
    $callback = Request::create('/webhooks/freeswitch/outbound-admission', 'POST', [
        'tenant' => $tenant->id, 'token' => OutboundAdmission::credential($tenant->id), 'call' => $row->call_uuid,
        'realm' => $domain, 'extension' => '1001', 'destination' => '5841',
    ], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $response = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($callback);
    abort_unless($response->getStatusCode() === 200 && str_starts_with($response->getContent(), 'NX-ADMIT:')
        && $held->count() === 1 && (string) $row->reserved_amount === '0.600000', 500);
} elseif ($stage === 'completed') {
    $expected = (int) ($argv[3] ?? 1);
    $settled = (clone $held)->whereNotNull('hold_released_at')->where('destination', '5841')->pluck('call_uuid');
    abort_unless($settled->count() === $expected && $charged->count() === $expected
        && DB::table('call_records')->where('tenant_id', $tenant->id)->whereIn('uuid', $settled)->count() === $expected
        && !DB::table('call_records')->where('tenant_id', $other->id)->whereIn('uuid', $settled)->exists(), 500);
} elseif ($stage === 'failed') {
    $failed = (clone $held)->where('destination', '5843')->whereNotNull('hold_released_at')->sole();
    $cdr = DB::table('call_records')->where('tenant_id', $tenant->id)->where('uuid', $failed->call_uuid)->sole();
    abort_unless($cdr->hangup_cause === 'USER_BUSY' && (int) $cdr->billable_seconds === 0 && !(clone $charged)->where('call_uuid', $failed->call_uuid)->exists(), 500);
} else {
    abort(422);
}
abort_if(DB::table('outbound_call_reservations')->where('tenant_id', $other->id)->exists(), 500);

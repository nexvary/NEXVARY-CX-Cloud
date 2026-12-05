<?php

use App\Http\Controllers\Admin\CallFreezeController;
use App\Models\CallFreeze;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundRouteProvisioningService;
use App\Services\PBX\TrunkLifecycleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Gateway freeze fixture failed at %s (%s).\n", $stage, $failure::class);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);
$operation = $argv[1] ?? '';
abort_unless(in_array($operation, ['setup', 'freeze', 'lift', 'cleanup'], true), 422);
$run = $argv[2] ?? '';
abort_unless(preg_match('/\A[0-9a-f]{12}\z/', $run), 422);

$routes = [
    'selected' => ['a', '5841', 5610],
    'alternate' => ['a', '5842', 5612],
    'other' => ['b', '5841', 5614],
];
$tenants = [];
foreach (['a', 'b'] as $site) {
    $tenants[$site] = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
}
$name = static fn (string $route): string => "Synthetic gateway freeze {$run} {$route}";
$actorEmail = "synthetic-gateway-freeze-{$run}@example.test";
$actor = User::query()->where('email', $actorEmail)->where('tenant_id', $tenants['a']->id)->first();
$outbound = $app->make(OutboundRouteProvisioningService::class);
$gateways = $app->make(TrunkLifecycleService::class);
$query = static fn (string $model, Tenant $tenant, string $route) => $model::forTenant($tenant->id)->where('name', $name($route));
$policy = static fn () => CallFreeze::query()->where('reason', 'Synthetic gateway freeze acceptance')
    ->where('tenant_id', $tenants['a']->id)->where('activated_by', $actor?->id);
$reconcile = static function (Tenant $tenant) use ($outbound): void {
    DB::transaction(static function () use ($tenant, $outbound): void {
        $outbound->lock($tenant->sipDomain());
        $outbound->reconcile($tenant->id, $tenant->sipDomain());
    });
};

if ($operation === 'cleanup') {
    $stage = 'cleanup';
    if (!$actor) {
        exit;
    }
    $records = $policy()->get();
    $policy()->delete();
    DB::table('audit_logs')->where('model_type', CallFreeze::class)->whereIn('model_id', $records->modelKeys())->delete();
    $affected = $records->isEmpty() ? [] : ['a' => true];
    foreach ($routes as $route => [$site]) {
        if ($query(OutboundRoute::class, $tenants[$site], $route)->delete()) {
            $affected[$site] = true;
        }
    }
    foreach (array_keys($affected) as $site) {
        $reconcile($tenants[$site]);
    }
    foreach ($routes as $route => [$site]) {
        if ($trunk = $query(Trunk::class, $tenants[$site], $route)->first()) {
            auth()->setUser(new User(['tenant_id' => $tenants[$site]->id]));
            $gateways->update($trunk, ['enabled' => false], allowOfflineDisable: true);
            $trunk->delete();
        }
    }
    $actor->delete();
    exit;
}

if ($operation === 'setup') {
    $stage = 'setup';
    abort_if($actor, 409);
    $actor = User::create(['tenant_id' => $tenants['a']->id, 'name' => 'Synthetic freeze operator', 'email' => $actorEmail,
        'password' => Hash::make(Str::random(36)), 'active' => true, 'mfa_enabled' => true]);
    $actor->forceFill(['mfa_secret' => Crypt::encryptString((new Google2FA)->generateSecretKey(32))])->saveOrFail();
    $actor->assignRole(Role::findOrCreate('admin', 'web'));

    foreach ($routes as $route => [$site, $number, $port]) {
        $stage = 'setup '.$route.' gateway';
        $tenant = $tenants[$site];
        auth()->setUser(new User(['tenant_id' => $tenant->id]));
        $trunk = Trunk::create(['tenant_id' => $tenant->id, 'name' => $name($route), 'sip_host' => '127.0.0.1',
            'sip_port' => $port, 'auth_mode' => 'ip_acl', 'username' => 'synthetic', 'realm' => 'gateway.test',
            'transport' => 'udp', 'register' => false, 'enabled' => false]);
        $gateways->update($trunk, ['enabled' => true]);
        OutboundRoute::create(['tenant_id' => $tenant->id, 'name' => $name($route), 'trunk_id' => $trunk->id,
            'dial_pattern' => $number, 'priority' => 1, 'enabled' => true]);
    }
    foreach ($tenants as $tenant) {
        $reconcile($tenant);
    }
}

abort_unless($actor, 409);
$switch = $app->make(FreeSwitchService::class);
$snapshot = static function () use ($routes, $tenants, $query, $switch): array {
    $data = [];
    foreach ($routes as $route => [$site, $number]) {
        $saved = $query(OutboundRoute::class, $tenants[$site], $route)->sole();
        $domain = $tenants[$site]->sipDomain();
        $path = config('nexvary.freeswitch.conf_dir')."/dialplan/{$domain}/nexvary-outbound-routes.xml";
        $locate = $switch->api("xml_locate dialplan context name {$domain}");
        abort_unless(is_string($locate), 500);
        $published = simplexml_load_file($path, options: LIBXML_NONET);
        $loaded = simplexml_load_string($locate, options: LIBXML_NONET);
        abort_unless($published && $loaded && $saved->enabled, 500);
        $xpath = "./extension[@name='nexvary-outbound-{$saved->id}']/condition[@expression='^{$number}$']";
        $actions = [];
        foreach ([$published, $loaded] as $xml) {
            $conditions = $xml->xpath($xpath);
            $condition = $conditions[0] ?? null;
            abort_unless($condition, 500);
            $actions[] = [
                count($condition->xpath("./action[@application='respond' and @data='503 Outbound service temporarily suspended']")),
                count($condition->xpath("./action[@application='bridge' and contains(@data, 'nexvary-{$saved->trunk_id}/')]")),
            ];
        }
        abort_unless($actions[0] === $actions[1], 500);
        $data[$route] = ['saved' => $saved->getRawOriginal(), 'actions' => $actions[0]];
    }

    return $data;
};

$stage = 'saved and loaded route baseline';
$before = $snapshot();
$expected = $operation === 'lift' ? [1, 0] : [0, 1];
abort_unless($before['selected']['actions'] === $expected && $before['alternate']['actions'] === [0, 1]
    && $before['other']['actions'] === [0, 1], 500);
if ($operation === 'setup') {
    exit;
}

$stage = $operation;
auth()->setUser($actor);
$controller = $app->make(CallFreezeController::class);
$id = $before['selected']['saved']['trunk_id'];
$form = $operation === 'freeze' ? ['trunk_id' => $id, 'reason' => 'Synthetic gateway freeze acceptance']
    : ['code' => (new Google2FA)->getCurrentOtp(Crypt::decryptString($actor->mfa_secret))];
$request = Request::create('/admin/call-freeze', 'POST', $form);
$request->setUserResolver(static fn () => $actor);
$response = $operation === 'freeze' ? $controller->activateGateway($request)
    : $controller->deactivate($request, $policy()->where('active', true)->sole()->id);
$record = $policy()->sole();
abort_unless($response->getStatusCode() === 302 && $record->scope === 'gateway' && $record->trunk_id === $id
    && $record->active === ($operation === 'freeze'), 500);
$audit = $operation === 'freeze' ? 'freeze.gateway.activated' : 'freeze.deactivated';
abort_unless(DB::table('audit_logs')->where('model_type', CallFreeze::class)->where('model_id', $record->id)
    ->where('user_id', $actor->id)->where('tenant_id', $record->tenant_id)->where('action', $audit)->exists(), 500);
if ($operation === 'lift') {
    abort_unless($record->deactivated_by === $actor->id && $record->deactivated_at !== null, 500);
}

$stage = 'saved and loaded routes after '.$operation;
$after = $snapshot();
$before['selected']['actions'] = $operation === 'freeze' ? [1, 0] : [0, 1];
abort_unless($before === $after, 500);

<?php

use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $error) use (&$stage): never {
    fprintf(STDERR, "Android ring-group fixture failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);

$stage = 'synthetic principals';
[, $operation] = $argv;
$tenants = [];
foreach (['a', 'b'] as $site) {
    $tenants[$site] = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
}
$actorEmail = static fn (string $site) => "android-ring-groups-{$site}@example.test";
$makeActor = static fn (string $site, Tenant $tenant) => User::create([
    'tenant_id' => $tenant->id, 'name' => 'Synthetic Android ring groups', 'email' => $actorEmail($site),
    'password' => Hash::make(bin2hex(random_bytes(24))), 'mfa_enabled' => true, 'active' => true,
]);
if ($operation === 'setup') {
    $grants = [];
    foreach ($tenants as $site => $tenant) {
        $actor = $makeActor($site, $tenant);
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        $grants[] = $actor->createToken('ci-ring-group-pair', ['mobile.pair', 'mobile.pair.ring-groups'], now()->addMinutes(12))->plainTextToken;
    }
    $makeActor('member', $tenants['a']);
    printf("NX_ANDROID_FIXTURE %s %s\n", ...$grants);
    exit;
}

$groupQuery = static fn (Tenant $tenant, string $number) => RingGroup::forTenant($tenant->id)->where('extension', $number);
$groupPath = static fn (Tenant $tenant, RingGroup $group) =>
    config('nexvary.freeswitch.conf_dir')."/dialplan/{$tenant->sipDomain()}/nexvary-rg-{$group->id}.xml";

if ($operation === 'deny-role' || $operation === 'deny-tenant') {
    $stage = $operation;
    $tenant = $tenants['a'];
    $group = $groupQuery($tenant, '5692')->sole();
    $path = $groupPath($tenant, $group);
    $checksum = hash_file('sha256', $path);
    $original = $group->load('members')->toArray();
    $actor = $operation === 'deny-role'
        ? User::where('tenant_id', $tenant->id)->where('email', $actorEmail('member'))->sole()
        : User::where('tenant_id', $tenants['b']->id)->where('email', $actorEmail('b'))->sole();
    $abilities = $operation === 'deny-role' ? ['mobile'] : ['mobile', 'mobile.ring-groups.manage'];
    $token = $actor->createToken('ci-ring-group-denial', $abilities, now()->addMinute());
    try {
        $request = Request::create("/api/mobile/v1/ring-groups/{$group->id}", 'PATCH',
            ['enabled' => false, 'timeout' => 90], server: [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken,
            ]);
        $status = $app->make(Kernel::class)->handle($request)->getStatusCode();
        $expected = $operation === 'deny-role' ? 403 : 404;
        $dataPreserved = $original === $groupQuery($tenant, '5692')->with('members')->sole()->toArray();
        $configPreserved = $checksum && is_file($path) && $checksum === hash_file('sha256', $path);
        if ($status !== $expected || !$dataPreserved || !$configPreserved) {
            fprintf(STDERR, "Expected HTTP %d, received %d (database preserved: %s, switch XML preserved: %s).\n",
                $expected, $status, $dataPreserved ? 'yes' : 'no', $configPreserved ? 'yes' : 'no');
            throw new RuntimeException('Denied mutation failed to preserve the database or switch configuration.');
        }
        printf("Denied Android API mutation (%s, HTTP %d) preserved the database and switch XML.\n", $operation, $status);
    } finally {
        $token->accessToken->delete();
    }
    exit;
}

$stage = 'saved groups and managed switch XML';
if ($operation !== 'verify') {
    throw new InvalidArgumentException('Unexpected ring-group fixture operation.');
}
foreach ($tenants as $site => $tenant) {
    $domain = $tenant->sipDomain();
    [$first, $second] = $site === 'a' ? ['1002', '1001'] : ['1001', '1002'];
    foreach (['5690' => 'simultaneous', '5691' => 'sequential', '5692' => 'sequential'] as $number => $strategy) {
        $number = (string) $number;
        $stage = "saved groups and managed switch XML for tenant {$site} group {$number}";
        $members = $number === '5692' ? [$first] : [$first, $second];
        $fallback = $number === '5692' ? $second : null;
        $group = $groupQuery($tenant, $number)->sole();
        if ($group->name !== "Android ring group {$number}" || $group->strategy !== $strategy || $group->timeout !== 10
            || !$group->enabled || $group->members()->pluck('number')->all() !== $members
            || $group->destination !== $fallback || $group->destination_type !== ($fallback ? 'extension' : null)) {
            throw new RuntimeException('Persisted Android configuration did not match the scenario.');
        }
        $config = simplexml_load_file($groupPath($tenant, $group), options: LIBXML_NONET);
        if ($config === false) {
            throw new RuntimeException('Could not load the published ring-group XML.');
        }
        $condition = $config->extension->condition;
        $bridge = implode($strategy === 'simultaneous' ? ',' : '|', array_map(
            static fn (string $member) => "[leg_timeout=10]user/{$member}@{$domain}", $members,
        ));
        $actions = [];
        foreach ($condition[1]->action as $action) {
            $actions[(string) $action['application']][] = (string) $action['data'];
        }
        if ((string) $condition[0]['field'] !== '${domain_name}'
            || (string) $condition[0]['expression'] !== '^'.preg_quote($domain, '~').'$'
            || (string) $condition[1]['expression'] !== "^(?:{$number}|".preg_quote($group->id, '~').')$'
            || !in_array("ring_group_id={$group->id}", $actions['set'] ?? [], true)
            || ($actions['bridge'] ?? []) !== [$bridge]
            || ($actions['transfer'] ?? []) !== ($fallback ? ["{$fallback} XML {$domain}"] : [])) {
            throw new RuntimeException('Managed switch XML did not match the saved settings.');
        }
        printf("%s %s %s\n", $site, $number, $group->id);
    }
}
$deleted = $groupQuery($tenants['a'], '5693')->onlyTrashed()->sole();
if ($deleted->enabled || is_file($groupPath($tenants['a'], $deleted))) {
    throw new RuntimeException('Disabling and deleting from Android left an active route.');
}

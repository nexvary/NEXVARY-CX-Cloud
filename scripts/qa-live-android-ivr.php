<?php

use App\Models\Domain;
use App\Models\IvrMenu;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ExtensionService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $error) use (&$stage): never {
    fprintf(STDERR, "Android IVR fixture failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);

[, $operation] = $argv;
$stage = 'synthetic principals';
$tenants = [];
foreach (['a', 'b'] as $site) {
    $slug = "ci-android-ivr-{$site}";
    if ($operation === 'setup') {
        $tenant = Tenant::create(['name' => "Synthetic Android IVR {$site}", 'slug' => $slug, 'status' => 'active']);
        $domain = Domain::create([
            'tenant_id' => $tenant->id, 'name' => "{$slug}.pbx.test",
            'type' => 'sip', 'enabled' => true, 'verified' => true,
        ]);
        $tenant->update(['primary_domain_id' => $domain->id]);
        $tenants[$site] = $tenant;
    } else {
        $tenants[$site] = Tenant::where('slug', $slug)->sole();
    }
}
$email = static fn (string $site) => "android-ivr-{$site}@example.test";
$makeActor = static fn (string $site, Tenant $tenant) => User::create([
    'tenant_id' => $tenant->id, 'name' => 'Synthetic Android IVR', 'email' => $email($site),
    'password' => Hash::make(bin2hex(random_bytes(24))), 'mfa_enabled' => true, 'active' => true,
]);
if ($operation === 'setup') {
    $grants = [];
    foreach ($tenants as $site => $tenant) {
        $stage = "synthetic endpoints for tenant {$site}";
        $password = getenv('QA_IVR_SIP_PASS_'.strtoupper($site));
        if (!is_string($password) || !preg_match('/\A[[:xdigit:]]{32}\z/', $password)) {
            throw new RuntimeException('The synthetic endpoints require a disposable credential.');
        }
        $actor = $makeActor($site, $tenant);
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        auth()->setUser($actor);
        $extensions = $app->make(ExtensionService::class);
        foreach (['7754' => 'caller', '7755' => 'destination'] as $number => $label) {
            $extensions->create(['number' => (string) $number, 'description' => "Android IVR {$label}", 'sip_password' => $password]);
        }
        $grants[] = $actor->createToken('ci-ivr-pair', ['mobile.pair', 'mobile.pair.ivr'], now()->addMinutes(12))->plainTextToken;
    }
    $makeActor('member', $tenants['a']);
    printf("NX_ANDROID_FIXTURE %s %s\n", ...$grants);
    exit;
}

$query = static fn (Tenant $tenant) => IvrMenu::forTenant($tenant->id)->where('name', 'Android IVR acceptance')->with('entries');
$paths = static function (Tenant $tenant, IvrMenu $menu): array {
    $root = config('nexvary.freeswitch.conf_dir');
    $filename = "nexvary-ivr-{$menu->id}.xml";

    return ["{$root}/ivr_menus/{$filename}", "{$root}/dialplan/{$tenant->sipDomain()}/{$filename}"];
};
$snapshot = static function (array $files): array {
    return array_map(static function (string $file): string {
        if (!is_file($file) || ($digest = hash_file('sha256', $file)) === false) {
            throw new RuntimeException('Missing active switch configuration.');
        }

        return $digest;
    }, $files);
};

if ($operation === 'deny-role' || $operation === 'deny-tenant') {
    $stage = $operation;
    $tenant = $tenants['a'];
    $menu = $query($tenant)->sole();
    $original = $menu->toArray();
    $files = $paths($tenant, $menu);
    $before = $snapshot($files);
    $roleDenied = $operation === 'deny-role';
    $actor = User::where('tenant_id', ($roleDenied ? $tenant : $tenants['b'])->id)
        ->where('email', $email($roleDenied ? 'member' : 'b'))->sole();
    $token = $actor->createToken('ci-ivr-denial', $roleDenied ? ['mobile'] : ['mobile', 'mobile.ivr.manage'], now()->addMinute());
    try {
        $request = Request::create("/api/mobile/v1/ivr/{$menu->id}", 'PATCH',
            ['enabled' => false, 'timeout_ms' => 9000], server: [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken,
            ]);
        $status = $app->make(Kernel::class)->handle($request)->getStatusCode();
        $expected = $roleDenied ? 403 : 404;
        if ($status !== $expected || $original !== $query($tenant)->sole()->toArray() || $before !== $snapshot($files)) {
            fprintf(STDERR, "The denied IVR edit returned HTTP %d (expected %d) or changed stored state.\n", $status, $expected);
            throw new RuntimeException('Denied mutation did not preserve the database and switch XML.');
        }
        printf("Denied IVR mutation (%s, HTTP %d) preserved the database, menu XML and dialplan.\n", $operation, $status);
    } finally {
        $token->accessToken->delete();
    }
    exit;
}

if ($operation !== 'verify') {
    throw new InvalidArgumentException('Unexpected IVR fixture operation.');
}
foreach ($tenants as $site => $tenant) {
    $stage = "published Android IVR for tenant {$site}";
    $menu = $query($tenant)->sole();
    $locale = $site === 'a' ? 'ar' : 'en';
    $files = array_map(static fn (string $prompt) => "ivr/nexvary-qa-{$prompt}.wav", ['greeting', 'invalid', 'exit']);
    if (!$menu->enabled || $menu->prompt_locale !== $locale
        || [$menu->greeting_file, $menu->invalid_file, $menu->exit_file] !== $files
        || (int) $menu->timeout_ms !== 2500 || (int) $menu->max_retries !== 1
        || $menu->entries->sortBy('digit')->map(static fn ($entry) => [$entry->digit, $entry->action, $entry->param])->values()->all()
            !== [['0', 'hangup', null], ['1', 'transfer', '7755']]
        || IvrMenu::forTenant($tenant->id)->where('name', 'Android IVR lifecycle')->exists()) {
        throw new RuntimeException('Saved Android IVR settings did not match the scenario.');
    }

    [$menuPath, $routePath] = $paths($tenant, $menu);
    $config = simplexml_load_file($menuPath, options: LIBXML_NONET)->menu;
    $route = simplexml_load_file($routePath, options: LIBXML_NONET)->extension;
    $sounds = '$${sounds_dir}/'.($locale === 'ar' ? 'ar/sa/nexvary' : 'en/us/callie');
    $expected = [
        'name' => "nexvary-ivr-{$menu->id}", 'greet-long' => "{$sounds}/{$files[0]}", 'greet-short' => "{$sounds}/{$files[0]}",
        'invalid-sound' => "{$sounds}/{$files[1]}", 'exit-sound' => "{$sounds}/{$files[2]}",
        'digit-len' => '1', 'timeout' => '2500', 'max-failures' => '1', 'max-timeouts' => '1',
    ];
    foreach ($expected as $attribute => $value) {
        if ((string) $config[$attribute] !== $value) {
            throw new RuntimeException('Switch menu settings did not match the saved configuration.');
        }
    }
    $domain = $tenant->sipDomain();
    if ((string) $route->condition[0]['expression'] !== '^'.preg_quote($domain, '~').'$'
        || (string) $route->condition[1]['expression'] !== "^{$menu->id}$"
        || (string) $route->condition[1]->action[1]['data'] !== "nexvary-ivr-{$menu->id}"
        || $config->entry->count() !== 2
        || (string) $config->entry[0]['digits'] !== '0'
        || (string) $config->entry[0]['param'] !== 'hangup NORMAL_CLEARING'
        || (string) $config->entry[1]['digits'] !== '1'
        || (string) $config->entry[1]['param'] !== "transfer 7755 XML {$domain}") {
        throw new RuntimeException('Switch route did not match the saved destinations or tenant.');
    }
    printf("%s %s %s\n", $site, $locale, $menu->id);
}

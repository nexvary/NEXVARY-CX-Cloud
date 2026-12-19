<?php

use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\RingGroupProvisioningService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Live ring group validation failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);

$operation = $argv[1] ?? '';
abort_unless(in_array($operation, ['setup', 'reject', 'fail-after-reload', 'update', 'delete'], true), 422);
$number = '5678';
$name = 'Synthetic ring group validation';
$tenants = [];
foreach (['a', 'b'] as $site) {
    $tenants[$site] = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
}
$query = static fn (Tenant $tenant) => RingGroup::forTenant($tenant->id)
    ->where('name', $name)->where('extension', $number);
$check = static function (bool $passed): void {
    if (!$passed) {
        throw new RuntimeException('Ring group validation assertion failed.');
    }
};

if ($operation === 'delete') {
    $stage = 'synthetic cleanup';
    $publisher = $app->make(RingGroupProvisioningService::class);
    foreach ($tenants as $tenant) {
        if ($group = $query($tenant)->first()) {
            $publisher->deprovision($group);
            $group->members()->delete();
            $group->forceDelete();
        }
    }
    exit;
}

$request = static function (Tenant $tenant, string $method, string $suffix, array $payload) use ($app): Response {
    $actor = User::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic ring group administrator',
        'email' => 'ring-validation-'.bin2hex(random_bytes(12)).'@example.test',
        'password' => Hash::make(bin2hex(random_bytes(24))), 'mfa_enabled' => true, 'active' => true,
    ]);
    try {
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        $token = $actor->createToken('ci-ring-validation', ['mobile', 'mobile.ring-groups.manage'], now()->addMinute());
        $app['auth']->forgetGuards();

        return $app->make(Kernel::class)->handle(Request::create('/api/mobile/v1/ring-groups'.$suffix, $method, $payload,
            server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken]));
    } finally {
        if (isset($token)) {
            $token->accessToken->delete();
        }
        $actor->delete();
    }
};

$switch = $app->make(FreeSwitchService::class);
$snapshot = static function (Tenant $tenant) use ($query, $switch, $check): array {
    $group = $query($tenant)->with('members')->sole();
    $domain = $tenant->sipDomain();
    $path = config('nexvary.freeswitch.conf_dir')."/dialplan/{$domain}/nexvary-rg-{$group->id}.xml";
    $config = is_file($path) ? file_get_contents($path) : false;
    $loaded = $switch->api("xml_locate dialplan context name {$domain}");
    $xml = is_string($loaded) ? simplexml_load_string($loaded, options: LIBXML_NONET) : false;
    $check(is_string($config) && $xml !== false && (string) $xml['name'] === $domain);
    $route = $xml->xpath("./extension[@name='nexvary-rg-{$group->id}']/condition/action[@application='bridge']");
    $check(is_array($route) && count($route) === 1);

    return ['row' => $group->toArray(), 'file' => hash('sha256', $config), 'context' => $loaded,
        'bridge' => (string) $route[0]['data']];
};

if ($operation === 'setup') {
    foreach ($tenants as $site => $tenant) {
        $stage = 'valid baseline '.$site;
        $member = $site === 'a' ? '1002' : '1001';
        $result = $request($tenant, 'POST', '', [
            'name' => $name, 'extension' => $number, 'strategy' => 'simultaneous',
            'timeout' => 10, 'enabled' => true, 'members' => [$member],
        ]);
        $check($result->getStatusCode() === 201);
        $check($snapshot($tenant)['bridge'] === "[leg_timeout=10]user/{$member}@".$tenant->sipDomain());
    }
    exit;
}

$before = array_map($snapshot, $tenants);
$path = '/'.$before['a']['row']['id'];
if ($operation === 'reject') {
    $stage = 'input rejection';
    $result = $request($tenants['a'], 'PATCH', $path, ['timeout' => 9, 'members' => ['1001', '1001']]);
    $errors = json_decode($result->getContent(), true)['errors'] ?? [];
    $check($result->getStatusCode() === 422 && isset($errors['timeout'], $errors['members.0']));
    $check(array_map($snapshot, $tenants) === $before);

    $stage = 'foreign mutation rejection';
    $result = $request($tenants['b'], 'PATCH', $path, ['timeout' => 12, 'members' => ['1001']]);
    $check($result->getStatusCode() === 404 && array_map($snapshot, $tenants) === $before);
    echo "HTTP 422 and 404 preserved both saved groups, published files and loaded dialplans.\n";
    exit;
}

$changes = ['timeout' => 12, 'members' => ['1001']];
$candidate = '[leg_timeout=12]user/1001@'.$tenants['a']->sipDomain();
if ($operation === 'fail-after-reload') {
    $stage = 'injected acknowledgement failure';
    $fault = new class(
        config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'),
        config('nexvary.freeswitch.esl_password'),
        static fn (): bool => $snapshot($tenants['a'])['bridge'] === $candidate,
    ) extends FreeSwitchService {
        public int $reloads = 0;
        public bool $observedCandidate = false;

        public function __construct(string $host, int $port, string $password, private readonly Closure $candidateIsLive)
        {
            parent::__construct($host, $port, $password);
        }

        public function reloadDialplan(string $context = ''): bool
        {
            $accepted = parent::reloadDialplan($context);
            if (++$this->reloads === 1) {
                $this->observedCandidate = $accepted && ($this->candidateIsLive)();

                return false;
            }

            return $accepted;
        }
    };
    $app->instance(FreeSwitchService::class, $fault);
    $result = $request($tenants['a'], 'PATCH', $path, $changes);
    $check($result->getStatusCode() === 503 && $fault->observedCandidate && $fault->reloads === 2);
    $stage = 'restored group and switch state';
    $check(array_map($snapshot, $tenants) === $before);
    echo "The candidate bridge loaded before the injected failure. HTTP 503 restored both saved groups, published files and loaded dialplans.\n";
    exit;
}

$stage = 'owning tenant update';
$result = $request($tenants['a'], 'PATCH', $path, $changes);
$check($result->getStatusCode() === 200);
$after = array_map($snapshot, $tenants);
$check($after['a']['row']['timeout'] === 12 && array_column($after['a']['row']['members'], 'number') === ['1001']
    && $after['a']['file'] !== $before['a']['file']
    && $after['a']['bridge'] === $candidate
    && $after['b'] === $before['b']);
echo "HTTP 200 applied the new membership and timeout only to the owning tenant.\n";

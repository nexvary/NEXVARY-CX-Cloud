<?php

use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\RingGroupProvisioningService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Live IVR rollback failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);

$operation = $argv[1] ?? '';
abort_unless(in_array($operation, ['setup', 'reject-destinations', 'publish-destination', 'fail-after-reload', 'retry', 'delete'], true), 422);
$name = 'Synthetic IVR rollback';
$ringName = 'Synthetic IVR destination validation';
$tenants = [];
foreach (['a', 'b'] as $site) {
    $tenants[$site] = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
}
$query = static fn (Tenant $tenant) => IvrMenu::forTenant($tenant->id)->where('name', $name);
$check = static function (bool $passed): void {
    if (!$passed) {
        throw new RuntimeException('IVR rollback assertion failed.');
    }
};

if ($operation === 'delete') {
    $stage = 'synthetic cleanup';
    $publisher = $app->make(IvrProvisioningService::class);
    foreach ($tenants as $tenant) {
        if ($menu = $query($tenant)->first()) {
            $publisher->deprovision($menu);
            $menu->delete();
        }
    }
    $group = RingGroup::forTenant($tenants['a']->id)->where('name', $ringName)->where('extension', '5679')->first();
    if ($group) {
        $app->make(RingGroupProvisioningService::class)->deprovision($group);
        $group->members()->delete();
        $group->forceDelete();
    }
    exit;
}

$request = static function (Tenant $tenant, string $method, string $suffix, array $payload) use ($app): Response {
    $actor = User::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic IVR administrator',
        'email' => 'ivr-rollback-'.bin2hex(random_bytes(12)).'@example.test',
        'password' => Hash::make(bin2hex(random_bytes(24))), 'mfa_enabled' => true, 'active' => true,
    ]);
    try {
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        $token = $actor->createToken('ci-ivr-rollback', ['mobile', 'mobile.ivr.manage'], now()->addMinute());
        $app['auth']->forgetGuards();

        return $app->make(Kernel::class)->handle(Request::create('/api/mobile/v1/ivr'.$suffix, $method, $payload,
            server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken]));
    } finally {
        if (isset($token)) {
            $token->accessToken->delete();
        }
        $actor->delete();
    }
};

$switch = $app->make(FreeSwitchService::class);
$loadedMenu = static function (string $id) use ($switch, $check): SimpleXMLElement {
    $result = $switch->api('xml_locate configuration configuration name ivr.conf');
    $config = is_string($result) ? simplexml_load_string($result, options: LIBXML_NONET) : false;
    $check($config !== false && (string) $config['name'] === 'ivr.conf');
    $menu = $config->xpath("./menus/menu[@name='nexvary-ivr-{$id}']");
    $check(is_array($menu) && count($menu) === 1);

    return $menu[0];
};
$snapshot = static function (Tenant $tenant) use ($query, $loadedMenu, $switch, $check): array {
    $menu = $query($tenant)->with('entries')->sole();
    $domain = $tenant->sipDomain();
    $filename = "nexvary-ivr-{$menu->id}.xml";
    $root = config('nexvary.freeswitch.conf_dir');
    $files = array_map(static fn (string $path) => is_file($path) ? hash_file('sha256', $path) : false,
        ["{$root}/ivr_menus/{$filename}", "{$root}/dialplan/{$domain}/{$filename}"]);
    $context = $switch->api("xml_locate dialplan context name {$domain}");
    $check(!in_array(false, $files, true) && is_string($context)
        && str_contains($context, "application=\"ivr\" data=\"nexvary-ivr-{$menu->id}\""));

    return ['row' => $menu->toArray(), 'files' => $files, 'menu' => $loadedMenu($menu->id)->asXML(),
        'context' => $context];
};

if ($operation === 'setup') {
    foreach ($tenants as $site => $tenant) {
        $stage = 'valid baseline '.$site;
        $result = $request($tenant, 'POST', '', [
            'name' => $name, 'enabled' => true, 'timeout_ms' => 4000, 'max_retries' => 2,
            'entries' => [['digit' => '1', 'action' => 'transfer', 'param' => '1002']],
        ]);
        $check($result->getStatusCode() === 201);
        $baseline = $snapshot($tenant);
        $check(str_contains($baseline['menu'], 'transfer 1002 XML '.$tenant->sipDomain()));
        printf("%s\n", $baseline['row']['id']);
    }
    exit;
}

$stage = 'saved and loaded baseline';
$before = array_map($snapshot, $tenants);
$id = $before['a']['row']['id'];
$domain = $tenants['a']->sipDomain();
$changes = ['timeout_ms' => 5000, 'entries' => [['digit' => '1', 'action' => 'transfer', 'param' => '1001']]];
$destination = static fn (string $action, string $param): array => [
    'entries' => [['digit' => '1', 'action' => $action, 'param' => $param]],
];

if ($operation === 'reject-destinations') {
    $stage = 'invalid IVR destinations';
    $countedSwitch = new class(config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'),
        config('nexvary.freeswitch.esl_password')) extends FreeSwitchService {
        public int $reloads = 0;

        public function reloadDialplan(string $context = ''): bool
        {
            $this->reloads++;

            return parent::reloadDialplan($context);
        }
    };
    $app->instance(FreeSwitchService::class, $countedSwitch);
    DB::beginTransaction();
    try {
        $foreign = $tenants['b']->id;
        $extension = Extension::create(['tenant_id' => $foreign, 'number' => '5680',
            'description' => $ringName, 'sip_password' => Hash::make(bin2hex(random_bytes(24))), 'enabled' => true]);
        $ring = RingGroup::create(['tenant_id' => $foreign, 'name' => $ringName, 'extension' => '5680', 'enabled' => true]);
        $queue = CallQueue::create(['tenant_id' => $foreign, 'name' => $ringName, 'extension' => '5680', 'enabled' => true]);
        $disabled = IvrMenu::create(['tenant_id' => $tenants['a']->id, 'name' => $ringName, 'enabled' => false]);
        foreach ([['transfer', $extension->number], ['ring_group', $ring->id], ['queue', $queue->id],
            ['ivr', $before['b']['row']['id']], ['ivr', $disabled->id], ['ivr', $id], ['queue', 'not-a-uuid']] as [$action, $param]) {
            $result = $request($tenants['a'], 'PATCH', '/'.$id, $destination($action, $param));
            $errors = json_decode($result->getContent(), true)['errors'] ?? [];
            $check($result->getStatusCode() === 422 && isset($errors['entries.0.param']));
            $check($countedSwitch->reloads === 0 && array_map($snapshot, $tenants) === $before);
        }
    } finally {
        DB::rollBack();
    }
    echo "Seven ineligible IVR destinations returned HTTP 422 before a reload. Both saved menus and live contexts matched their baselines.\n";
    exit;
}

if ($operation === 'publish-destination') {
    $stage = 'authorized IVR destination';
    $group = RingGroup::create(['tenant_id' => $tenants['a']->id, 'name' => $ringName,
        'extension' => '5679', 'strategy' => 'simultaneous', 'timeout' => 10, 'enabled' => true]);
    $group->members()->create(['number' => '1001', 'priority' => 1]);
    $result = $request($tenants['a'], 'PATCH', '/'.$id, $destination('ring_group', $group->id));
    $after = array_map($snapshot, $tenants);
    $entry = $after['a']['row']['entries'][0];
    $check($result->getStatusCode() === 200 && $entry['action'] === 'ring_group' && $entry['param'] === $group->id
        && $after['a']['files'][0] !== $before['a']['files'][0]
        && str_contains($after['a']['menu'], "transfer {$group->id} XML {$domain}") && $after['b'] === $before['b']);
    echo "A valid IVR destination returned HTTP 200 and published the owning tenant's ring group.\n";
    exit;
}

if ($operation === 'fail-after-reload') {
    $stage = 'injected failure after live reload';
    // Inject one unsuccessful acknowledgement after a genuine reload and observation.
    // Compensation uses the real reload path on the next call.
    $fault = new class(
        config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'),
        config('nexvary.freeswitch.esl_password'),
        static fn (): bool => str_contains($loadedMenu($id)->asXML(), "transfer 1001 XML {$domain}"),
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
    $result = $request($tenants['a'], 'PATCH', '/'.$id, $changes);
    $check($result->getStatusCode() === 503 && $fault->observedCandidate && $fault->reloads === 2);
    $stage = 'restored database and live configuration';
    $check(array_map($snapshot, $tenants) === $before);
    echo "The candidate loaded before the injected failure. HTTP 503 restored the saved menu, both managed files and the effective IVR and dialplan.\n";
    exit;
}

$stage = 'successful retry';
$result = $request($tenants['a'], 'PATCH', '/'.$id, $changes);
$after = array_map($snapshot, $tenants);
$check($result->getStatusCode() === 200 && $after['a']['row']['timeout_ms'] === 5000
    && array_column($after['a']['row']['entries'], 'param') === ['1001']
    && $after['a']['files'][0] !== $before['a']['files'][0]
    && str_contains($after['a']['menu'], "transfer 1001 XML {$domain}")
    && $after['b'] === $before['b']);
echo "The same update returned HTTP 200 on retry and changed only the owning tenant's menu.\n";

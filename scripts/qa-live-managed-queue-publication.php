<?php

use App\Http\Controllers\PBX\CallQueueController;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\QueueProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Managed queue publication fixture failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);
$operation = $argv[1] ?? '';
abort_unless(in_array($operation, ['setup', 'reject', 'fail-after-activation', 'retry', 'delete'], true), 422);

$name = 'Synthetic queue publication';
$agentNames = [$name.' primary', $name.' alternate'];
$tenants = [];
foreach (['a', 'b'] as $site) {
    $tenants[$site] = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
}
$check = static function (bool $passed): void {
    if (!$passed) {
        throw new RuntimeException('Managed queue publication assertion failed.');
    }
};
$query = static fn (Tenant $tenant) => CallQueue::forTenant($tenant->id)->where('name', $name);
$agents = static fn (Tenant $tenant) => CallAgent::forTenant($tenant->id)->whereIn('name', $agentNames);
$asTenant = static function (Tenant $tenant, array $payload): Request {
    $actor = new User(['tenant_id' => $tenant->id]);
    auth()->setUser($actor);
    $request = Request::create('/synthetic-queue', 'PATCH', $payload);
    $request->setUserResolver(static fn () => $actor);

    return $request;
};
$payload = ['name' => $name, 'extension' => '5684', 'strategy' => CallQueue::MANAGED_STRATEGY,
    'timeout' => 30, 'minimum_agent_skill' => 2, 'overflow_extension' => '1002', 'enabled' => true];
$real = $app->make(FreeSwitchService::class);
$liveTiers = static function (string $queue) use ($real, $check): array {
    $response = $real->api("callcenter_config queue list tiers {$queue}");
    $check(is_string($response) && str_ends_with(trim($response), '+OK'));
    $tiers = [];
    foreach (explode("\n", $response) as $line) {
        [$name, $agent, , $level, $position] = array_pad(explode('|', trim($line)), 5, null);
        if ($name === $queue) {
            $tiers[$agent] = ['level' => $level, 'position' => $position,
                'status' => trim((string) $real->api("callcenter_config agent get status {$agent}"))];
        }
    }
    ksort($tiers);

    return $tiers;
};
$snapshot = static function (Tenant $tenant) use ($query, $real, $liveTiers, $check): array {
    $queue = $query($tenant)->sole();
    $id = $queue->id;
    $domain = $tenant->sipDomain();
    $root = config('nexvary.freeswitch.conf_dir');
    $paths = ["{$root}/dialplan/{$domain}/nexvary-queue-dp-{$id}.xml"];
    foreach (['queues', 'agents', 'tiers'] as $section) {
        $paths[] = "{$root}/autoload_configs/nexvary-callcenter/{$section}/{$id}.xml";
    }
    $files = array_map(static fn (string $path) => is_file($path) ? hash_file('sha256', $path) : false, $paths);
    $context = $real->api("xml_locate dialplan context name {$domain}");
    $xml = is_string($context) ? simplexml_load_string($context, options: LIBXML_NONET) : false;
    $check(!in_array(false, $files, true) && $xml !== false && (string) $xml['name'] === $domain);
    $route = $xml->xpath("./extension[@name='nexvary-q-{$id}']/condition[@field='destination_number']");
    $overflow = $xml->xpath("./extension[@name='nexvary-q-overflow-{$id}']/condition/action[@application='bridge']");
    $check(count($route) === 1 && count($overflow) === 1
        && (string) $route[0]->xpath('./action[@application="callcenter"]')[0]['data'] === "nexvary-q-{$id}@{$domain}");
    $members = DB::table('call_queue_memberships')->where('call_queue_id', $id)->orderBy('call_agent_id')->get();

    return ['row' => $queue->toArray(), 'members' => json_encode($members, JSON_THROW_ON_ERROR), 'files' => $files,
        'context' => $context, 'route' => (string) $route[0]['expression'], 'overflow' => (string) $overflow[0]['data'],
        'tiers' => $liveTiers("nexvary-q-{$id}@{$domain}")];
};

if ($operation === 'delete') {
    $stage = 'cleanup';
    foreach ($tenants as $tenant) {
        $asTenant($tenant, []);
        if ($queue = $query($tenant)->first()) {
            $app->make(QueueProvisioningService::class)->deprovision($queue);
            $queue->delete();
        }
        $agents($tenant)->delete();
    }
    exit;
}

if ($operation === 'setup') {
    foreach ($tenants as $site => $tenant) {
        $stage = 'setup '.$site;
        $members = [];
        foreach ($site === 'a' ? ['1002', '1001'] : ['1002'] as $index => $number) {
            $extension = Extension::forTenant($tenant->id)->where('number', $number)->sole();
            $members[] = CallAgent::create(['tenant_id' => $tenant->id, 'name' => $agentNames[$index],
                'extension_id' => $extension->id, 'status' => 'available', 'enabled' => true,
                'skill_level' => 2 - $index])->id;
        }
        $request = $asTenant($tenant, $payload + ['agent_ids' => $members]);
        $check($app->make(CallQueueController::class)->store($request)->getStatusCode() === 302);
        $queue = $query($tenant)->sole();
        foreach ($members as $id) {
            $queue->agents()->updateExistingPivot($id, ['status' => 'available']);
        }
        $app->make(QueueProvisioningService::class)->provision($queue);
        $baseline = $snapshot($tenant);
        $check($baseline['tiers']["nx-q-{$queue->id}-{$members[0]}"]['status'] === 'Available');
        if ($site === 'a') {
            $check($baseline['tiers']["nx-q-{$queue->id}-{$members[1]}"]['status'] === 'Logged Out');
        }
    }
    exit;
}

$stage = 'baselines';
$before = array_map($snapshot, $tenants);
$queue = $query($tenants['a'])->sole();
$domain = $tenants['a']->sipDomain();
$queueName = "nexvary-q-{$queue->id}@{$domain}";
$alternate = $agents($tenants['a'])->where('name', $agentNames[1])->sole();
$alternateName = "nx-q-{$queue->id}-{$alternate->id}";
$changes = array_replace($payload, ['extension' => '5685', 'timeout' => 36, 'minimum_agent_skill' => 1,
    'overflow_extension' => '1001', 'agent_ids' => [$alternate->id]]);
$candidateIsLive = static function () use ($snapshot, $tenants, $alternateName, $domain, $queue): bool {
    $candidate = $snapshot($tenants['a']);

    return array_keys($candidate['tiers']) === [$alternateName] && $candidate['tiers'][$alternateName]['status'] === 'Available'
        && $candidate['route'] === '^(?:'.preg_quote($queue->id, '~').'|5685)$'
        && $candidate['overflow'] === "user/1001@{$domain}";
};

if ($operation !== 'retry') {
    $instrumented = new class(config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'),
        config('nexvary.freeswitch.esl_password'), "callcenter_config queue reload {$queueName}",
        $operation === 'fail-after-activation' ? $candidateIsLive : null) extends FreeSwitchService {
        public int $commands = 0;
        public int $queueReloads = 0;
        public bool $observed = false;

        public function __construct(string $host, int $port, string $password, private readonly string $queueCommand,
            private readonly ?Closure $candidateIsLive)
        {
            parent::__construct($host, $port, $password);
        }

        public function api(string $command): string|false
        {
            $this->commands++;
            $result = parent::api($command);
            if ($command === $this->queueCommand && ++$this->queueReloads === 1 && $this->candidateIsLive !== null) {
                $this->observed = trim((string) $result) === '+OK' && ($this->candidateIsLive)();

                return '-ERR injected acknowledgement failure';
            }

            return $result;
        }
    };
    $app->instance(FreeSwitchService::class, $instrumented);
}

$update = static fn (array $fields) => $app->make(CallQueueController::class)
    ->update($asTenant($tenants['a'], $fields), $queue);
if ($operation === 'reject') {
    $stage = 'queue validation';
    $foreign = $agents($tenants['b'])->sole();
    foreach ([['agent_ids', [$foreign->id], 'agent_ids.0'], ['agent_ids', [$alternate->id, $alternate->id], 'agent_ids.0'],
        ['overflow_extension', '5680', 'overflow_extension'], ['extension', 'bad route', 'extension']] as [$field, $value, $key]) {
        try {
            $update(array_replace($changes, [$field => $value]));
            $check(false);
        } catch (ValidationException $failure) {
            $check($failure->status === 422 && isset($failure->errors()[$key]));
        }
        $check($instrumented->commands === 0 && array_map($snapshot, $tenants) === $before);
    }
    echo "Four invalid membership and route updates returned validation errors before any ESL command. Both tenants retained their saved and effective queues.\n";
    exit;
}

if ($operation === 'fail-after-activation') {
    $stage = 'queue activation fault';
    try {
        $update($changes);
        $check(false);
    } catch (HttpExceptionInterface $failure) {
        $check($failure->getStatusCode() === 503 && $instrumented->observed && $instrumented->queueReloads === 2);
    }
    $stage = 'restored queue and tier state';
    $check(array_map($snapshot, $tenants) === $before);
    echo "The modified queue dialplan and live agent tier were observed before the injected failure. HTTP 503 restored both saved and loaded queue states.\n";
    exit;
}

$stage = 'queue retry';
$check($update($changes)->getStatusCode() === 302 && $candidateIsLive());
$after = array_map($snapshot, $tenants);
$membership = json_decode($after['a']['members'], true, flags: JSON_THROW_ON_ERROR);
$check($after['a']['row']['extension'] === '5685' && $after['a']['row']['timeout'] === 36
    && array_column($membership, 'call_agent_id') === [$alternate->id]
    && $after['a']['files'] !== $before['a']['files'] && $after['b'] === $before['b']);
echo "The managed queue edit succeeded on retry and changed only the owning tenant's active route and membership.\n";

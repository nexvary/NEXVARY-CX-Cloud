<?php

use App\Http\Controllers\PBX\DialplanRuleController;
use App\Models\DialplanRule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\DialplanRuleService;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Dialplan publication fixture failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);
$operation = $argv[1] ?? '';
abort_unless(in_array($operation, ['setup', 'reject', 'fail-after-reload', 'retry', 'delete'], true), 422);

$name = 'Synthetic dialplan publication';
$tenants = [];
foreach (['a', 'b'] as $site) {
    $tenants[$site] = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
}
$check = static function (bool $passed): void {
    if (!$passed) {
        throw new RuntimeException('Dialplan publication assertion failed.');
    }
};
$query = static fn (Tenant $tenant) => DialplanRule::forTenant($tenant->id)->where('name', $name);
$asTenant = static function (Tenant $tenant, array $payload): Request {
    $actor = new User(['tenant_id' => $tenant->id]);
    auth()->setUser($actor);
    $request = Request::create('/synthetic-dialplan-rule', 'PATCH', $payload);
    $request->setUserResolver(static fn () => $actor);

    return $request;
};
$fields = static fn (string $number, string $target, string $domain): array => [
    'name' => $name, 'priority' => 100, 'continue' => false, 'enabled' => true,
    'conditions' => [['field' => 'destination_number', 'expression' => "^{$number}$", 'break' => 'on-false']],
    'actions' => [['application' => 'set', 'data' => 'hangup_after_bridge=true'],
        ['application' => 'bridge', 'data' => "user/{$target}@{$domain}"]],
];
$root = config('nexvary.freeswitch.conf_dir');
$real = $app->make(FreeSwitchService::class);
$snapshot = static function (Tenant $tenant) use ($query, $root, $real, $check): array {
    $rule = $query($tenant)->sole();
    $domain = $tenant->sipDomain();
    $path = "{$root}/dialplan/{$domain}/nexvary-rule-{$rule->id}.xml";
    $context = $real->api("xml_locate dialplan context name {$domain}");
    $xml = is_string($context) ? simplexml_load_string($context, options: LIBXML_NONET) : false;
    $check(is_file($path) && $xml !== false && (string) $xml['name'] === $domain);
    $conditions = $xml->xpath("./extension[@name='nexvary-rule-{$rule->id}']/condition[@field='destination_number']");
    $check(is_array($conditions) && count($conditions) === 1);
    $bridges = $conditions[0]->xpath("./action[@application='bridge']");
    $check(is_array($bridges) && count($bridges) === 1);

    return ['row' => $rule->toArray(), 'file' => hash_file('sha256', $path), 'context' => $context,
        'expression' => (string) $conditions[0]['expression'], 'bridge' => (string) $bridges[0]['data']];
};

if ($operation === 'delete') {
    $stage = 'cleanup';
    foreach ($tenants as $tenant) {
        $asTenant($tenant, []);
        if ($rule = $query($tenant)->first()) {
            $app->make(DialplanRuleService::class)->delete($rule, $tenant->sipDomain());
        }
    }
    exit;
}

if ($operation === 'setup') {
    foreach ($tenants as $site => $tenant) {
        $stage = 'baseline '.$site;
        $target = $site === 'a' ? '1002' : '1001';
        $domain = $tenant->sipDomain();
        $response = $app->make(DialplanRuleController::class)->store($asTenant($tenant, $fields('5686', $target, $domain)));
        $saved = $snapshot($tenant);
        $check($response->getStatusCode() === 302 && $saved['expression'] === '^5686$'
            && $saved['bridge'] === "user/{$target}@{$domain}");
    }
    exit;
}

$stage = 'saved and loaded baselines';
$before = array_map($snapshot, $tenants);
$rule = $query($tenants['a'])->sole();
$domain = $tenants['a']->sipDomain();
$changes = $fields('5687', '1001', $domain);
$candidateIsLive = static function () use ($snapshot, $tenants, $domain): bool {
    $loaded = $snapshot($tenants['a']);

    return $loaded['expression'] === '^5687$' && $loaded['bridge'] === "user/1001@{$domain}";
};

if ($operation !== 'retry') {
    $instrumented = new class(config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'),
        config('nexvary.freeswitch.esl_password'), $operation === 'fail-after-reload' ? $candidateIsLive : null) extends FreeSwitchService {
        public int $reloads = 0;
        public bool $observed = false;

        public function __construct(string $host, int $port, string $password, private readonly ?Closure $candidateIsLive)
        {
            parent::__construct($host, $port, $password);
        }

        public function reloadDialplan(string $context = ''): bool
        {
            $accepted = parent::reloadDialplan($context);
            if (++$this->reloads === 1 && $this->candidateIsLive !== null) {
                $this->observed = $accepted && ($this->candidateIsLive)();
                if ($this->observed) {
                    echo "The candidate rule condition and action were loaded before the injected acknowledgement failure.\n";
                }

                return false;
            }

            return $accepted;
        }
    };
    $app->instance(DialplanRuleService::class, new DialplanRuleService($root, $instrumented));
}

$update = static fn (array $data) => $app->make(DialplanRuleController::class)
    ->update($asTenant($tenants['a'], $data), $rule);
if ($operation === 'reject') {
    $stage = 'invalid rule conditions and actions';
    $invalid = [
        ['conditions', [], 'conditions'],
        ['conditions', [['expression' => '^5687$']], 'conditions.0.field'],
        ['conditions', [['field' => 'destination_number']], 'conditions.0.expression'],
        ['conditions', [['field' => 'destination_number', 'expression' => '^5687$', 'break' => 'invalid']], 'conditions.0.break'],
        ['conditions', [['field' => 'destination_number', 'expression' => '[invalid']], 'validation'],
        ['actions', [], 'actions'],
        ['actions', [['data' => 'user/1001']], 'actions.0.application'],
        ['actions', [['application' => 'bridge', 'anti_action' => 'invalid']], 'actions.0.anti_action'],
    ];
    $session = $app->make('session.store');
    foreach ($invalid as [$field, $value, $key]) {
        $session->forget('errors');
        try {
            $response = $update(array_replace($changes, [$field => $value]));
            $check($response->getStatusCode() === 302 && $session->get('errors')?->has($key));
        } catch (ValidationException $failure) {
            $check($failure->status === 422 && isset($failure->errors()[$key]));
        }
        $check($instrumented->reloads === 0 && array_map($snapshot, $tenants) === $before);
    }
    echo "Eight invalid rule updates were rejected before a reload. Both saved and effective rules matched their baselines.\n";
    exit;
}

if ($operation === 'fail-after-reload') {
    $stage = 'rule activation fault';
    try {
        $response = $update($changes);
        fprintf(STDERR, "Expected a failed publication, got HTTP %d.\n", $response->getStatusCode());
        $check(false);
    } catch (HttpExceptionInterface $failure) {
        $check($failure->getStatusCode() === 503 && $instrumented->observed && $instrumented->reloads === 2);
    }
    $stage = 'restored rule and dialplan';
    $check(array_map($snapshot, $tenants) === $before);
    echo "HTTP 503 restored both rule rows, managed files and live dialplans.\n";
    exit;
}

$stage = 'rule retry';
$check($update($changes)->getStatusCode() === 302 && $candidateIsLive());
$after = array_map($snapshot, $tenants);
$check($after['a']['row']['conditions'] === $changes['conditions'] && $after['a']['row']['actions'] === $changes['actions']
    && $after['a']['file'] !== $before['a']['file'] && $after['b'] === $before['b']);
echo "The rule edit succeeded on retry and changed only the owning tenant's route.\n";

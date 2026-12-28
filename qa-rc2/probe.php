<?php

use App\Http\Controllers\PBX\CallQueueController;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\QueueProvisioningService;
use App\Services\PBX\QueueSnapshot;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

if (! is_file('/.dockerenv') || getenv('DB_DATABASE') !== 'queue_lab' || getenv('DB_HOST') !== '/tmp') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) {
    if ($e->getFile() === __FILE__) {
        echo $e->getMessage().' ';
    }
    echo 'Queue lab failed at '.basename($e->getFile()).':'.$e->getLine().PHP_EOL;
    exit(1);
});
$fs = FreeSwitchService::make();
function api($command)
{
    global $fs;

    return trim((string) $fs->api($command));
}
for ($i = 0; $i < 35 && api('module_exists mod_callcenter') !== 'true'; $i++) {
    sleep(1);
}
check(api('module_exists mod_callcenter') === 'true', 'FreeSWITCH unavailable');
$tenant = Tenant::factory()->create(['slug' => 'queue-'.bin2hex(random_bytes(3))]);
$domain = $tenant->sipDomain();
$service = app(QueueProvisioningService::class);
$agents = [];
$contactCenter = isset($argv[1]);
$size = (int) ($argv[1] ?? 2);
check(in_array($size, [2, 5, 10], true), 'Unsupported agent count');
foreach (range(8001, 8000 + $size) as $number) {
    $ext = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => (string) $number, 'enabled' => true]);
    app(FusionPbxConfigService::class)->writeExtensionConfig($ext, bin2hex(random_bytes(16)), $domain);
    $agents[] = CallAgent::factory()->create(['tenant_id' => $tenant->id, 'extension_id' => $ext->id]);
}
function check($ok, $message)
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}
function rows($command)
{
    $lines = explode("\n", api($command));
    check(array_pop($lines) === '+OK', 'Missing switch acknowledgement');
    if (! $lines) {
        return [];
    }
    $header = explode('|', array_shift($lines));

    return array_map(fn ($line) => array_combine($header, explode('|', $line)), $lines);
}
function waitFor($fn, $message)
{
    for ($i = 0; $i < 80; $i++) {
        if ($result = $fn()) {
            return $result;
        }
        usleep(100000);
    }
    throw new RuntimeException($message);
}
function callQueue($name, $domain, $ids, $strategy, $queue)
{
    if ($strategy === 'managed-random') {
        foreach ($ids as $id) {
            check(api("callcenter_config agent set status $id 'Logged Out'") === '+OK', 'Logout failed');
        }
    }
    $uuid = api('create_uuid');
    $response = api("originate {origination_uuid=$uuid,cc_moh_override=silence_stream://-1,domain_name=$domain,loopback_bowout=false}loopback/8000/probe 3291 XML $domain");
    check($response === "+OK $uuid", 'Caller failed');
    try {
        if ($strategy === 'managed-random') {
            waitFor(function () use ($name, $queue, $uuid) {
                $members = rows("callcenter_config queue list members $name");
                if (count($members) !== 1 || $members[0]['session_uuid'] !== $uuid || $members[0]['state'] !== 'Waiting') {
                    return false;
                }
                $before = time();
                $stats = app(QueueSnapshot::class)->read($queue, true);
                $joined = (int) $members[0]['joined_epoch'];

                return $stats['available_agents'] === 0 && $stats['busy_agents'] === 0 && $stats['active'] === 0 && $stats['waiting'] === 1 && $stats['longest_seconds'] >= 2
                    && $stats['longest_seconds'] >= $before - $joined && $stats['longest_seconds'] <= time() - $joined;
            }, 'Wait or oldest caller mismatch');
            foreach ($ids as $id) {
                check(api("callcenter_config agent set status $id Available") === '+OK', 'Login failed');
            }
        }
        $both = false;
        $winner = waitFor(function () use ($name, $uuid, $ids, &$both, $queue) {
            $agents = rows("callcenter_config queue list agents $name");
            foreach ($agents as $row) {
                check($row['status'] !== 'Logged Out' || !in_array($row['state'], ['Receiving', 'In a queue call'], true), 'Offer to logged-out agent');
            }
            if (count(array_filter($agents, fn ($row) => $row['state'] === 'Receiving')) === 2) {
                $both = true;
            }
            $connected = array_values(array_filter($agents, fn ($row) => $row['state'] === 'In a queue call'));
            if (! $connected) {
                return false;
            }
            check(count($connected) === 1, 'Duplicate answer');
            if (api("uuid_getvar $uuid signal_bond") !== $connected[0]['uuid']) {
                return false;
            }
            $index = array_search($connected[0]['name'], $ids, true);
            check($index !== false, 'Unassigned agent');
            $snapshot = app(QueueSnapshot::class)->read($queue, true);
            if ($snapshot['busy_agents'] !== 1 || $snapshot['active'] !== 1 || $snapshot['waiting'] !== 0) {
                return false;
            }

            return $index + 1;
        }, 'Missing SIP bridge or snapshot');
        check($strategy !== 'managed-ring-all' || $both, 'Ring-all did not offer both agents');
        if ($strategy === 'managed-least-talk') {
            usleep(1100000);
        }
    } finally {
        api("uuid_kill $uuid");
    }
    waitFor(function () use ($name) {
        return count(array_filter(rows("callcenter_config queue list agents $name"), fn ($a) => $a['state'] === 'Waiting')) === 2;
    }, 'Agents did not return to waiting');

    waitFor(fn () => app(QueueSnapshot::class)->read($queue) === ['waiting' => 0, 'active' => 0, 'longest_seconds' => 0], 'Stale member after hangup');

    return $winner;
}
$actor = new User(['tenant_id' => $tenant->id]);
auth()->setUser($actor);
if ($contactCenter) {
    $queue = CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Admission', 'strategy' => 'managed-round-robin',
        'extension' => '3291', 'enabled' => true, 'timeout' => 30, 'max_waiters' => 1, 'no_agent_seconds' => 5]);
    $name = "nexvary-q-{$queue->id}@{$domain}";
    foreach ($agents as $index => $agent) {
        $queue->agents()->attach($agent->id, ['tenant_id' => $tenant->id, 'status' => 'break', 'priority' => $index + 1]);
        $ids[$index] = "nx-q-{$queue->id}-{$agent->id}";
    }
    $service->provision($queue);
    $snapshot = fn () => app(QueueSnapshot::class)->read($queue, true);
    $originate = function () use ($domain) {
        $uuid = api('create_uuid');
        check(api("originate {origination_uuid=$uuid,cc_moh_override=silence_stream://-1,domain_name=$domain,loopback_bowout=false}loopback/8000/probe 3291 XML $domain") === "+OK $uuid", 'Originate failed');
        return $uuid;
    };
    check($snapshot()['available_agents'] === 0, 'Paused agents offered');
    $race = [api("create_uuid"), api("create_uuid")];
    foreach ($race as $leg) {
        api("bgapi originate {origination_uuid=$leg,cc_moh_override=silence_stream://-1,domain_name=$domain,loopback_bowout=false}loopback/8000/probe 3291 XML $domain");
    }
    waitFor(fn () => $snapshot()["waiting"] === 1, "No simultaneous admission");
    usleep(600000);
    $live = array_filter($race, fn ($leg) => api("uuid_exists $leg") === "true");
    check(count($live) === 1 && $snapshot()["waiting"] === 1, "Concurrent admission violated capacity");
    api("uuid_kill ".reset($live));
    waitFor(fn () => $snapshot()["waiting"] === 0, "Stale reservation");
    $abandoned = $originate();
    waitFor(fn () => $snapshot()['waiting'] === 1, 'Missing waiter');
    api("uuid_kill $abandoned");
    waitFor(fn () => $snapshot()['waiting'] === 0, 'Abandoned caller retained');
    $first = $originate();
    waitFor(fn () => $snapshot()['waiting'] === 1, 'Admission failed');
    $second = $originate();
    waitFor(fn () => api("uuid_exists $second") === 'false', 'Full caller still waiting');
    check($snapshot()['waiting'] === 1 && api("uuid_exists $first") === 'true', 'Wrong caller rejected');
    waitFor(fn () => api("uuid_exists $first") === 'false', 'No-agent timeout missed');
    waitFor(fn () => $snapshot()['waiting'] === 0, 'Stale waiter');
    foreach ($ids as $index => $id) {
        $number = 8001 + $index;
        check(api("callcenter_config agent set contact $id sofia/external/$number@127.0.0.1:5081") === '+OK', 'Contact failed');
        check(api("callcenter_config agent set status $id Available") === '+OK', 'Login failed');
    }
    check($snapshot()['available_agents'] === $size, 'Incorrect recovered count');
    $caller = $originate();
    waitFor(fn () => $snapshot()['active'] === 1, 'First bridge failed');
    $peer = $originate();
    waitFor(fn () => $snapshot()['active'] === 2 && $snapshot()['busy_agents'] === 2, 'Concurrent allocation failed');
    $bridges = [api("uuid_getvar $caller signal_bond"), api("uuid_getvar $peer signal_bond")];
    check($bridges[0] !== $bridges[1] && count(array_intersect($bridges, array_column(rows("callcenter_config queue list agents $name"), 'uuid'))) === 2, 'Incorrect bridge identities');
    api("uuid_kill $caller");
    api("uuid_kill $peer");
    waitFor(fn () => $snapshot()['active'] === 0, 'Stale active calls');
    // One ringing callback is disconnected. Only the other agent can answer.
    foreach ($ids as $id) {
        check(api("callcenter_config agent set status $id 'Logged Out'") === '+OK', 'Logout failed');
    }
    check(api("callcenter_config agent set contact $ids[0] sofia/external/8999@127.0.0.1:5081") === '+OK', 'Delayed endpoint failed');
    check(api("callcenter_config agent set status $ids[0] Available") === '+OK', 'First login failed');
    $attempt = $originate();
    $ring = waitFor(function () {
        $list = json_decode(api('show channels as json'), true);
        foreach ($list['rows'] ?? [] as $row) {
            if (str_contains($row['name'], 'sofia/external/8999@')) {
                return $row['uuid'];
            }
        }
        return false;
    }, 'No ringing callback observed');
    check(api("callcenter_config agent set status $ids[0] 'Logged Out'") === '+OK', 'In-flight logout failed');
    api("uuid_kill $ring");
    api("uuid_kill $ring");
    check(api("callcenter_config agent set status $ids[1] Available") === '+OK', 'Replacement login failed');
    waitFor(fn () => $snapshot()['active'] === 1 && $snapshot()['busy_agents'] === 1, 'Lost caller on disconnect');
    $winner = api("uuid_getvar $attempt signal_bond");
    $live = array_filter(rows("callcenter_config queue list agents $name"), fn ($row) => $row['uuid'] === $winner);
    check(count($live) === 1 && reset($live)['name'] === $ids[1] && $winner !== $ring, 'Wrong recovery bridge');
    api("uuid_kill $attempt");
    waitFor(fn () => $snapshot()['active'] === 0 && $snapshot()['waiting'] === 0
        && api("uuid_exists $winner") === 'false' && api("uuid_exists $ring") === 'false'
        && api("uuid_exists $attempt") === 'false', 'Undrained callback');
    echo 'PASS ringing logout + duplicate disconnect + one replacement + drain '.substr(hash('sha256', $attempt), 0, 16).PHP_EOL;
    $service->deprovision($queue);
    $queue->delete();
    echo "PASS $size agents, break, abandonment, full, no-agent timeout, recovery and distinct concurrent bridges\n";
    exit;
}

$request = function ($method, array $params) use ($actor) {
    $input = Request::create('/pbx/queues', $method, $params, [], [], ['HTTP_ACCEPT' => 'application/json']);
    $input->setUserResolver(fn () => $actor);

    return $input;
};
$controller = app(CallQueueController::class);
$fields = ['strategy' => 'managed-priority', 'name' => 'Lifecycle', 'enabled' => true, 'extension' => '3290'];
$controller->store($request('POST', $fields + ['agent_ids' => [$agents[0]->id]]));
$queue = CallQueue::forTenant($tenant->id)->sole();
$name = "nexvary-q-{$queue->id}@{$domain}";
$route = "/tmp/fs/dialplan/$domain/nexvary-queue-dp-{$queue->id}.xml";
$loaded = fn () => in_array($name, array_column(rows('callcenter_config queue list'), 'name'), true);
check($loaded() && str_contains(file_get_contents($route), '|3290)'), 'Queue creation failed');
try {
    $controller->store($request('POST', ['name' => 'Collision'] + $fields));
    throw new RuntimeException('Duplicate queue number accepted');
} catch (ValidationException $e) {
    check(isset($e->errors()['extension']), 'Missing collision error');
}
foreach ([true, false] as $login) {
    $controller->setAgentAvailability($request('PATCH', ['available' => $login]), $queue, $agents[0]);
    check(api("callcenter_config agent get status nx-q-{$queue->id}-{$agents[0]->id}") === ($login ? 'Available' : 'Logged Out'), 'Agent state mismatch');
}
$fields['extension'] = '3291';
$controller->update($request('PATCH', $fields + ['agent_ids' => [$agents[1]->id], 'tiers' => [$agents[1]->id => 3]]), $queue);
check(! str_contains(file_get_contents($route), '|3290)') && str_contains(file_get_contents($route), '|3291)'), 'Stale extension');
$tiers = rows("callcenter_config queue list tiers $name");
check(count($tiers) === 1 && $tiers[0]['agent'] === "nx-q-{$queue->id}-{$agents[1]->id}" && $tiers[0]['level'] === '3', 'Wrong membership');
$controller->update($request('PATCH', ['enabled' => false] + $fields), $queue);
check(! $loaded() && ! is_file($route), 'Disabled queue still active');
$controller->update($request('PATCH', $fields), $queue);
check($loaded() && is_file($route), 'Queue did not resume');
$controller->destroy($request('DELETE', []), $queue);
check(! $loaded() && ! is_file($route) && ! CallQueue::forTenant($tenant->id)->exists(), 'Queue not removed');
echo "Queue lifecycle PASS\n";

// A permanent member and an on-demand member use the normal CX membership,
// availability and publication paths. Only the final SIP contact is synthetic.
$controller->store($request('POST', ['strategy' => 'managed-sequential', 'extension' => '3291',
    'agent_ids' => [$agents[0]->id], 'wrap_up_seconds' => 0] + $fields));
$queue = CallQueue::forTenant($tenant->id)->sole();
$name = "nexvary-q-{$queue->id}@{$domain}";
$ids = array_map(fn ($agent) => "nx-q-{$queue->id}-{$agent->id}", $agents);
$shift = function (int $which, bool $on) use ($controller, $request, $queue, $agents) {
    $controller->setAgentAvailability($request('PATCH', ['available' => $on]), $queue, $agents[$which]);
};
$shift(0, true);
$controller->membership($request('PATCH', ['assigned' => true]), $queue, $agents[1]);
$verify = function (int $eligible) use ($queue, $ids, $domain, $name) {
    $live = array_column(rows("callcenter_config queue list agents $name"), null, 'name');
    check(count($live) === 2, 'Shift membership mismatch');
    foreach ($ids as $index => $id) {
        check($live[$id]['status'] === ($index === $eligible ? 'Available' : 'Logged Out'), 'Unexpected eligibility');
        $number = 8001 + $index;
        check(api("callcenter_config agent set contact $id sofia/external/$number@127.0.0.1:5081") === '+OK', 'Shift contact failed');
    }
    check(callQueue($name, $domain, $ids, 'shift', $queue) === $eligible + 1, 'Logged out agent answered');
};
$verify(0);
$shift(0, false);
$shift(1, true);
$verify(1);
api('reload mod_callcenter');
waitFor(fn () => api('module_exists mod_callcenter') === 'true', 'Distribution module unavailable');
$verify(1);
$shift(1, false);
$shift(0, true);
$verify(0);
$controller->membership($request('PATCH', ['assigned' => false]), $queue, $agents[1]);
check(count(rows("callcenter_config queue list tiers $name")) === 1, 'Dynamic tier remained after removal');
$controller->destroy($request('DELETE', []), $queue);
echo "Shift handoff, module reload and dynamic removal PASS\n";

$expected = [
    'managed-longest-idle' => [1, 2],
    'managed-ring-all' => [null],
    'managed-round-robin' => [1, 2],
    'managed-least-talk' => [1, 2],
    'managed-fewest-calls' => [1, 2],
    'managed-sequential' => [1, 1],
    'managed-priority' => [1, 1],
    'managed-random' => [null],
    'wrap-up' => [1, 2],
];
foreach ($expected as $scenario => $order) {
    echo "$scenario ";
    $strategy = $scenario === 'wrap-up' ? 'managed-sequential' : $scenario;
    $wrap = $scenario === 'wrap-up' ? 6 : 0;
    $queue = CallQueue::create(['tenant_id' => $tenant->id, 'name' => $strategy, 'strategy' => $strategy, 'extension' => '3291', 'enabled' => true, 'timeout' => 30, 'wrap_up_seconds' => $wrap]);
    $name = "nexvary-q-{$queue->id}@{$domain}";
    foreach ($agents as $index => $agent) {
        $queue->agents()->attach($agent->id, ['tenant_id' => $tenant->id, 'status' => 'available', 'priority' => $index + 1]);
        $ids[$index] = "nx-q-{$queue->id}-{$agent->id}";
    }
    $service->provision($queue);
    $live = array_column(rows('callcenter_config queue list'), null, 'name')[$name];
    check($live['strategy'] === CallQueue::MANAGED[$strategy], 'Wrong switch strategy');
    check(($live['tier_rules_apply'] === 'true') === ($strategy === 'managed-priority'), 'Unexpected tier rules');
    // Keep CX tier and status publication intact. Route only synthetic callback legs to a second local SIP profile.
    foreach ($ids as $index => $id) {
        $number = 8001 + $index;
        check(api("callcenter_config agent set contact $id sofia/external/$number@127.0.0.1:5081") === '+OK', 'Synthetic SIP contact rejected');
    }
    $before = app(QueueSnapshot::class)->read($queue, true);
    check($before['available_agents'] === 2 && $before['busy_agents'] === 0, 'Unexpected initial agent counts');
    foreach ($order as $position => $wanted) {
        $actual = callQueue($name, $domain, $ids, $strategy, $queue);
        echo "$actual ";
        check($wanted === null || $actual === $wanted, 'Unexpected selection');
        if ($position === 0 && count($order) > 1) {
            // Exclude FreeSWITCH's one-second timestamp granularity as the reason for changing agent.
            sleep(1);
        }
    }
    $service->deprovision($queue);
    check(! in_array($name, array_column(rows('callcenter_config queue list'), 'name'), true), 'Queue stayed loaded');
    $queue->delete();
    echo "PASS\n";
}

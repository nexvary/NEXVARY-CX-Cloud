<?php

use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\PBX\CallQueueController;
use App\Http\Controllers\PBX\DidController;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Did;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\QueueProvisioningService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Inbound journey fixture failed during %s.\n", $stage);
    exit(1);
});

abort_unless($app->environment('testing', 'ci') && DB::connection()->getDriverName() === 'pgsql', 403);
[, $action, $site] = $argv;
abort_unless(in_array($site, ['a', 'b'], true), 422);
$stage = 'load';
$tenant = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
$actor = new User(['tenant_id' => $tenant->id]);
auth()->setUser($actor);
$label = 'Synthetic inbound journey';
$number = $site === 'a' ? '2025550189' : '2025550190';
$menu = IvrMenu::forTenant($tenant->id)->where('name', $label)->first();
$queue = CallQueue::forTenant($tenant->id)->where('name', $label)->first();
$did = Did::forTenant($tenant->id)->where('number', $number)->where('description', $label)->first();
$menus = $app->make(IvrProvisioningService::class);
$queues = $app->make(QueueProvisioningService::class);
$dids = $app->make(DidController::class);
$request = static function (string $method, array $data) use ($actor): Request {
    $request = Request::create('/synthetic-inbound', $method, $data);
    $request->setUserResolver(static fn () => $actor);

    return $request;
};

if ($action === 'cleanup') {
    $stage = 'cleanup';
    if ($did) {
        $dids->destroy($did);
    }
    if ($menu) {
        $menus->deprovision($menu);
        $menu->delete();
    }
    if ($queue) {
        $queues->deprovision($queue);
        $queue->delete();
    }
    CallAgent::forTenant($tenant->id)->where('name', $label)->delete();
    exit;
}

if ($action === 'setup') {
    $stage = 'queue';
    abort_if($menu || $queue || $did, 409);
    $extension = Extension::forTenant($tenant->id)->where('number', '1002')->sole();
    $queue = CallQueue::create([
        'tenant_id' => $tenant->id, 'name' => $label, 'extension' => '5296',
        'strategy' => CallQueue::MANAGED_STRATEGY, 'minimum_agent_skill' => 2, 'timeout' => 45, 'enabled' => true,
    ]);
    $agent = CallAgent::create([
        'tenant_id' => $tenant->id, 'name' => $label, 'extension_id' => $extension->id,
        'status' => 'available', 'skill_level' => 2, 'enabled' => true,
    ]);
    $queue->agents()->attach($agent->id, ['tenant_id' => $tenant->id, 'status' => 'logged_out', 'priority' => 1]);
    $queues->provision($queue);
    $app->make(CallQueueController::class)->setAgentAvailability($request('PATCH', ['available' => true]), $queue, $agent);

    $stage = 'ivr';
    $menu = IvrMenu::create([
        'tenant_id' => $tenant->id, 'name' => $label, 'timeout_ms' => 8000, 'max_retries' => 2, 'enabled' => true,
    ]);
    $menu->entries()->createMany([
        ['digit' => '1', 'action' => 'transfer', 'param' => $extension->number],
        ['digit' => '2', 'action' => 'queue', 'param' => $queue->id],
    ]);
    $menus->provision($menu);

    $stage = 'did';
    $dids->store($request('POST', [
        'number' => $number, 'description' => $label,
        'destination_type' => 'ivr', 'destination_id' => $menu->id, 'enabled' => true,
    ]));
    echo $number, ' ', $menu->id, ' ', $queue->id, PHP_EOL;
    exit;
}

if ($action === 'dashboard') {
    $stage = 'dashboard-metrics';
    $expected = $argv[3] ?? '';
    abort_unless(ctype_digit($expected), 422);
    $dashboard = $app->make(DashboardController::class);
    $live = $dashboard->metrics($request('GET', []))->getData(true);
    if ($live['active_calls'] !== (int) $expected || !$live['pbx_status']['connected']) {
        fprintf(STDERR, "Inbound journey fixture failed dashboard observation for tenant %s: expected %d, observed %s.\n",
            $site, (int) $expected, is_int($live['active_calls']) ? (string) $live['active_calls'] : 'unavailable');
        exit(1);
    }

    $stage = 'dashboard-persisted';
    $observation = now();
    $day = $observation->copy()->startOfDay();
    $calls = DB::table('call_records')->where('tenant_id', $tenant->id)->where('started_at', '<=', $observation);
    $expectedToday = (clone $calls)->where('started_at', '>=', $day)->count();
    $expectedHour = (clone $calls)->where('started_at', '>=', $observation->copy()->subHour())->count();
    $expectedTickets = DB::table('tickets')->where('tenant_id', $tenant->id)->where('status', 'open')->count();
    $expectedSms = DB::table('sms_conversations')->where('tenant_id', $tenant->id)->where('status', 'new')->count();

    $dashboardRequest = $request('GET', []);
    $dashboardRequest->headers->set('X-Inertia', 'true');
    $page = $dashboard->index($dashboardRequest)->toResponse($dashboardRequest)->getData(true);
    $stats = $page['props']['stats'];
    abort_unless($stats['active_calls'] === (int) $expected && $stats['calls_today'] === $expectedToday
        && $stats['open_tickets'] === $expectedTickets && $stats['unread_sms'] === $expectedSms
        && $live['calls_1h'] === $expectedHour, 500);
    printf("Tenant %s: dashboard reconciled switch and PostgreSQL counters.\n", $site);
    exit;
}

$stage = 'cdr-read';
$uuid = $argv[3] ?? '';
$file = $argv[4] ?? '';
$expectedQueue = $argv[5] ?? '';
abort_unless($action === 'verify-cdr' && $did && Str::isUuid($uuid)
    && preg_match('~\A/tmp/nexvary-journey\.[a-zA-Z0-9]+\z~', $file), 422);
try {
    abort_unless(is_file($file) && !is_link($file) && filesize($file) <= 1048576, 422);
    $xml = file_get_contents($file);
    $cdr = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    abort_unless($cdr instanceof SimpleXMLElement && isset($cdr->variables), 422);
    $vars = $cdr->variables;
    $stage = 'cdr-identity';
    abort_unless($vars && (string) $vars->uuid === $uuid
        && rawurldecode((string) $vars->domain_name) === $tenant->sipDomain()
        && rawurldecode((string) $vars->nexvary_inbound_did) === $number
        && (string) $vars->direction === 'inbound'
        && (string) $vars->hangup_cause === 'NORMAL_CLEARING', 422);

    $stage = 'cdr-queue';
    abort_if($expectedQueue !== '' && rawurldecode((string) $vars->cc_queue) !== $expectedQueue, 422);

    // Exercise the normal authenticated parser with the switch's captured XML.
    $secret = Str::random(40);
    config(['nexvary.freeswitch.cdr_secret' => $secret]);
    $stage = 'cdr-webhook';
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $webhook = Request::create('/webhooks/freeswitch/cdr', 'POST', server: [
            'CONTENT_TYPE' => 'text/xml', 'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('nexvary:'.$secret),
        ], content: $xml);
        $status = $app->make(Kernel::class)->handle($webhook)->getStatusCode();
        if ($status !== 200) {
            fprintf(STDERR, "Inbound journey fixture failed during cdr-webhook with HTTP %d.\n", $status);
            throw new RuntimeException('Could not ingest the synthetic CDR.');
        }
    }
    $stage = 'cdr-postgresql';
    $record = DB::table('call_records')->where('uuid', $uuid)->sole();
    abort_unless($record->tenant_id === $tenant->id && $record->direction === 'inbound'
        && $record->answered_at && $record->ended_at && (int) $record->billable_seconds > 0
        && $record->hangup_cause === 'NORMAL_CLEARING', 500);
    echo "Tenant {$site}: switch UUID correlated with one answered inbound PostgreSQL CDR after replay.\n";
} finally {
    unlink($file);
}

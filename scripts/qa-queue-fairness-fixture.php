<?php

use App\Http\Controllers\PBX\CallAgentController;
use App\Http\Controllers\PBX\CallQueueController;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ExtensionService;
use App\Services\PBX\QueueProvisioningService;
use Illuminate\Http\Request;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Queue fairness fixture failed at %s.\n", $stage);
    exit(1);
});
if (!$app->environment('ci', 'testing')) {
    throw new RuntimeException('The scenario requires the synthetic test application.');
}

[$operation, $site] = array_slice($argv, 1, 2);
if (!in_array($site, ['a', 'b'], true)) {
    throw new InvalidArgumentException('Unknown synthetic tenant.');
}
$stage = 'tenant';
$tenant = Tenant::where('slug', 'ci-tenant-'.$site)->sole();
$actor = new User(['tenant_id' => $tenant->id]);
auth()->setUser($actor);
$label = 'Synthetic queue fairness';
$numbers = $site === 'a' ? ['1002', '5296', '5297'] : ['1002'];
$extensions = $app->make(ExtensionService::class);
$provision = $app->make(QueueProvisioningService::class);
$queue = CallQueue::forTenant($tenant->id)->where('name', $label)->first();

if ($operation === 'cleanup') {
    $stage = 'cleanup';
    if ($queue) {
        $provision->deprovision($queue);
        $queue->delete();
    }
    CallAgent::forTenant($tenant->id)->whereIn('name', array_map(fn ($n) => "$label $n", $numbers))->delete();
    foreach (Extension::forTenant($tenant->id)->whereIn('number', $numbers)->where('description', $label)->get() as $extension) {
        $extensions->delete($extension);
    }
    exit;
}

if ($operation === 'setup') {
    $stage = 'register-fixture';
    if ($queue) {
        throw new RuntimeException('Remove the previous synthetic fixture.');
    }
    $queue = CallQueue::create([
        'tenant_id' => $tenant->id, 'name' => $label, 'extension' => '3292', 'enabled' => true,
        'strategy' => CallQueue::MANAGED_STRATEGY, 'timeout' => 35,
    ]);
    foreach ($numbers as $index => $number) {
        $extension = $index === 0 ? Extension::forTenant($tenant->id)->where('number', $number)->sole()
            : $extensions->create(['number' => $number, 'description' => $label, 'sip_password' => $argv[3]]);
        $agent = CallAgent::create([
            'tenant_id' => $tenant->id, 'extension_id' => $extension->id,
            'name' => "$label $number", 'enabled' => true, 'status' => 'available',
        ]);
        $queue->agents()->attach($agent->id, [
            'tenant_id' => $tenant->id, 'status' => 'available', 'priority' => $index === 0 ? 1 : 2,
        ]);
        printf("%s nx-q-%s-%s\n", $number, $queue->id, $agent->id);
    }
    $stage = 'provision';
    $provision->provision($queue);
    echo "QUEUE nexvary-q-{$queue->id}@{$tenant->sipDomain()}\n";
    exit;
}

$stage = 'presence';
$number = $argv[3] ?? '';
if (!$queue || !in_array($number, $numbers, true)) {
    throw new InvalidArgumentException('Unknown synthetic agent.');
}
$agent = $queue->agents()->where('call_agents.name', "$label $number")->sole();
$state = $argv[4] ?? '';
if ($operation === 'presence' && in_array($state, ['login', 'logout'], true)) {
    $request = Request::create('/synthetic-queue', 'PATCH', ['available' => $state === 'login']);
    $request->setUserResolver(fn () => $actor);
    $app->make(CallQueueController::class)->setAgentAvailability($request, $queue, $agent);
} elseif ($operation === 'status' && in_array($state, ['available', 'unavailable'], true)) {
    $request = Request::create('/synthetic-agent', 'PATCH', ['status' => $state]);
    $request->setUserResolver(fn () => $actor);
    $app->make(CallAgentController::class)->setStatus($request, $agent);
} else {
    throw new InvalidArgumentException('Unknown synthetic transition.');
}

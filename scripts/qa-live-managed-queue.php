<?php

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
if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('Use an isolated test application.');
}

$tenant = Tenant::where('slug', 'ci-tenant-a')->sole();
$actor = new User(['tenant_id' => $tenant->id]);
auth()->setUser($actor);
$extensionService = $app->make(ExtensionService::class);
$provisioning = $app->make(QueueProvisioningService::class);
$queue = CallQueue::forTenant($tenant->id)->where('name', 'Synthetic managed allocation probe')->first();
$extra = Extension::forTenant($tenant->id)->where('number', '5298')
    ->where('description', 'Synthetic managed allocation probe')->first();
$names = ['Synthetic managed primary probe', 'Synthetic managed alternate probe'];

if ($argv[1] === 'cleanup') {
    if ($queue) {
        $provisioning->deprovision($queue);
        $queue->delete();
    }
    CallAgent::forTenant($tenant->id)->whereIn('name', $names)->delete();
    if ($extra) {
        $extensionService->delete($extra);
    }
    exit;
}

if ($argv[1] === 'setup') {
    if ($queue || $extra) {
        throw new RuntimeException('A previous synthetic probe requires cleanup.');
    }
    $extra = $extensionService->create([
        'number' => '5298', 'description' => 'Synthetic managed allocation probe',
        'sip_password' => $argv[2],
    ]);
    $normal = Extension::forTenant($tenant->id)->where('number', '1002')->sole();
    $queue = CallQueue::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic managed allocation probe', 'extension' => '3291',
        'strategy' => CallQueue::MANAGED_STRATEGY, 'timeout' => 30, 'enabled' => true,
    ]);
    foreach ([$normal, $extra] as $index => $extension) {
        $agent = CallAgent::create([
            'tenant_id' => $tenant->id, 'name' => $names[$index], 'extension_id' => $extension->id,
            'status' => 'available', 'enabled' => true,
        ]);
        $queue->agents()->attach($agent->id, [
            'tenant_id' => $tenant->id, 'status' => 'logged_out', 'priority' => $index + 1,
        ]);
    }
    $provisioning->provision($queue);
    echo "nexvary-q-{$queue->id}@{$tenant->sipDomain()}\n";
    exit;
}

if ($argv[1] !== 'presence' || !$queue || !in_array($argv[2] ?? '', ['0', '1'], true)
    || !in_array($argv[3] ?? '', ['login', 'logout'], true)) {
    throw new InvalidArgumentException('Invalid managed queue fixture action.');
}
$agent = $queue->agents()->where('call_agents.name', $names[(int) $argv[2]])->sole();
$request = Request::create('/synthetic-queue', 'PATCH', ['available' => $argv[3] === 'login']);
$request->setUserResolver(fn () => $actor);
$app->make(CallQueueController::class)->setAgentAvailability($request, $queue, $agent);

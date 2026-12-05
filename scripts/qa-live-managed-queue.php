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
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $error) use (&$stage): never {
    $kind = match (true) {
        $error instanceof HttpExceptionInterface => (string) $error->getStatusCode(),
        $error instanceof PDOException => 'database',
        default => 'unexpected',
    };
    fprintf(STDERR, "Managed queue fixture failed during %s (%s).\n", $stage, $kind);
    exit(1);
});
if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('Use an isolated test application.');
}

$stage = 'load';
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
    $stage = 'cleanup';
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
    $stage = 'extension';
    if ($queue || $extra) {
        throw new RuntimeException('A previous synthetic probe requires cleanup.');
    }
    $extra = $extensionService->create([
        'number' => '5298', 'description' => 'Synthetic managed allocation probe',
        'sip_password' => $argv[2],
    ]);
    $normal = Extension::forTenant($tenant->id)->where('number', '1002')->sole();
    $stage = 'create-queue';
    $queue = CallQueue::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic managed allocation probe', 'extension' => '3291',
        'strategy' => CallQueue::MANAGED_STRATEGY, 'minimum_agent_skill' => 2, 'timeout' => 30, 'enabled' => true,
    ]);
    $stage = 'attach-agents';
    foreach ([$normal, $extra] as $index => $extension) {
        $agent = CallAgent::create([
            'tenant_id' => $tenant->id, 'name' => $names[$index], 'extension_id' => $extension->id,
            'status' => 'available', 'skill_level' => $index + 1, 'enabled' => true,
        ]);
        $queue->agents()->attach($agent->id, [
            'tenant_id' => $tenant->id, 'status' => 'logged_out', 'priority' => $index + 1,
        ]);
    }
    $stage = 'provision';
    $provisioning->provision($queue);
    echo "CI_MANAGED_QUEUE=nexvary-q-{$queue->id}@{$tenant->sipDomain()}\n";
    exit;
}

$stage = 'presence';
[$action, $index, $value] = array_slice($argv, 1);
if (!$queue || !in_array($index, ['0', '1'], true)) {
    throw new InvalidArgumentException('Invalid managed queue fixture action.');
}
$agent = $queue->agents()->where('call_agents.name', $names[(int) $index])->sole();
if ($action === 'qualify' && $value === 'on_break') {
    $request = Request::create('/synthetic-agent', 'PATCH', [
        'name' => $agent->name, 'skill_level' => 2, 'status' => $value,
    ]);
    $request->setUserResolver(fn () => $actor);
    $app->make(CallAgentController::class)->update($request, $agent);
    exit;
}
if ($action === 'status' && $value === 'available') {
    $request = Request::create('/synthetic-agent', 'PATCH', ['status' => $value]);
    $request->setUserResolver(fn () => $actor);
    $app->make(CallAgentController::class)->setStatus($request, $agent);
    exit;
}
if ($action !== 'presence' || !in_array($value, ['login', 'logout', 'ineligible'], true)) {
    throw new InvalidArgumentException('Invalid managed queue fixture action.');
}
$request = Request::create('/synthetic-queue', 'PATCH', ['available' => $value !== 'logout']);
$request->setUserResolver(fn () => $actor);
try {
    $app->make(CallQueueController::class)->setAgentAvailability($request, $queue, $agent);
} catch (HttpExceptionInterface $failure) {
    if ($value !== 'ineligible' || $failure->getStatusCode() !== 409) {
        throw $failure;
    }
    exit;
}
if ($value === 'ineligible') {
    throw new RuntimeException('An ineligible agent was signed in.');
}

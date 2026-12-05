<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation, $tenantSlug] = $argv;
$tenant = App\Models\Tenant::where('slug', $tenantSlug)->firstOrFail();
$queue = App\Models\CallQueue::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic FIFO queue']);
$service = $app->make(App\Services\PBX\QueueProvisioningService::class);

if ($operation === 'delete') {
    if ($queue->exists) {
        $service->deprovision($queue);
        $queue->delete();
    }
    exit;
}

if (!in_array($operation, ['enable', 'disable', 'overflow'], true)) {
    throw new InvalidArgumentException('Invalid queue fixture operation.');
}

$queue->fill(['tenant_id' => $tenant->id, 'extension' => '3290', 'timeout' => 30, 'enabled' => $operation !== 'disable']);
$queue->overflow_extension = $operation === 'overflow'
    ? '1002'
    : null;
$queue->save();
$service->provision($queue);
echo "nexvary-q-{$queue->id}@{$tenant->sipDomain()}\n";

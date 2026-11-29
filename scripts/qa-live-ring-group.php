<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation] = $argv;
$tenant = App\Models\Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
$group = App\Models\RingGroup::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic ring group']);
$service = $app->make(App\Services\PBX\RingGroupProvisioningService::class);

if ($operation === 'delete') {
    if ($group->exists) {
        $service->deprovision($group);
        $group->members()->delete();
        $group->forceDelete();
    }
    exit;
}

if (!in_array($operation, ['enable', 'disable', 'simultaneous'], true)) {
    throw new InvalidArgumentException('Invalid ring group fixture operation.');
}

$group->fill([
    'tenant_id' => $tenant->id, 'extension' => '5290', 'timeout' => 10,
    'strategy' => $operation === 'simultaneous' ? 'simultaneous' : 'ordered', 'enabled' => $operation !== 'disable',
]);
$group->save();
$group->members()->delete();
$group->members()->createMany([['number' => '1001', 'priority' => 1], ['number' => '1002', 'priority' => 0]]);
$service->provision($group);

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
$menu = App\Models\IvrMenu::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic ringing fallback']);
$ivr = $app->make(App\Services\PBX\IvrProvisioningService::class);

if ($operation === 'delete') {
    if ($group->exists) {
        $service->deprovision($group);
        $group->members()->delete();
        $group->forceDelete();
    }
    if ($menu->exists) {
        $ivr->deprovision($menu);
        $menu->delete();
    }
    exit;
}

if (!in_array($operation, ['enable', 'disable', 'simultaneous', 'extension-fallback', 'ivr-fallback', 'voicemail-fallback'], true)) {
    throw new InvalidArgumentException('Invalid ring group fixture operation.');
}

if ($operation === 'ivr-fallback') {
    $menu->fill(['tenant_id' => $tenant->id, 'timeout_ms' => 3000, 'max_retries' => 2, 'enabled' => true]);
    $menu->save();
    $menu->entries()->delete();
    $menu->entries()->create(['digit' => '1', 'action' => 'transfer', 'param' => '1001']);
    $ivr->provision($menu);
}

$group->fill([
    'tenant_id' => $tenant->id, 'extension' => '5290', 'timeout' => 10,
    'strategy' => $operation === 'simultaneous' ? 'simultaneous' : 'ordered', 'enabled' => $operation !== 'disable',
    'destination_type' => match ($operation) {
        'extension-fallback' => 'extension',
        'ivr-fallback' => 'ivr',
        'voicemail-fallback' => 'voicemail',
        default => null,
    },
    'destination' => match ($operation) {
        'extension-fallback' => '1001',
        'ivr-fallback' => $menu->id,
        'voicemail-fallback' => '1002',
        default => null,
    },
]);
$group->save();
$group->members()->delete();
$group->members()->create(['number' => '1002', 'priority' => 0]);
if (!in_array($operation, ['extension-fallback', 'ivr-fallback', 'voicemail-fallback'], true)) {
    $group->members()->create(['number' => '1001', 'priority' => 1]);
}
$service->provision($group);

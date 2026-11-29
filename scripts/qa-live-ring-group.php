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

if (in_array($operation, ['pickup-nonmember-create', 'pickup-nonmember-delete'], true)) {
    auth()->setUser(new App\Models\User(['tenant_id' => $tenant->id]));
    $extensions = $app->make(App\Services\PBX\ExtensionService::class);
    $extension = App\Models\Extension::forTenant($tenant->id)
        ->where('number', '5299')->where('description', 'Synthetic pickup nonmember')->first();
    if ($operation === 'pickup-nonmember-delete') {
        if ($extension) {
            $extensions->delete($extension);
        }
    } else {
        $extensions->create([
            'number' => '5299', 'description' => 'Synthetic pickup nonmember',
            'sip_password' => $argv[2],
        ]);
    }
    exit;
}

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

if (!in_array($operation, ['enable', 'disable', 'simultaneous', 'extension-fallback', 'ivr-fallback', 'voicemail-fallback', 'pickup', 'pickup-single'], true)) {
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
    'pickup_enabled' => in_array($operation, ['pickup', 'pickup-single'], true),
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
if (!in_array($operation, ['extension-fallback', 'ivr-fallback', 'voicemail-fallback', 'pickup-single'], true)) {
    $group->members()->create(['number' => '1001', 'priority' => 1]);
}
$service->provision($group);

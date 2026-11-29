<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation] = $argv;
$tenantSlug = 'ci-tenant-a';
$tenant = App\Models\Tenant::where('slug', $tenantSlug)->firstOrFail();
$menu = App\Models\IvrMenu::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic DTMF menu']);
$service = $app->make(App\Services\PBX\IvrProvisioningService::class);
if ($operation === 'delete') {
    if ($menu->exists) {
        $service->deprovision($menu);
        $menu->delete();
    }
    exit;
}
if (!in_array($operation, ['enable', 'disable'], true)) {
    throw new InvalidArgumentException('Invalid IVR fixture operation.');
}

$menu->fill([
    'tenant_id' => $tenant->id, 'timeout_ms' => 1800, 'max_retries' => 2, 'enabled' => $operation === 'enable',
]);
$menu->save();
$menu->entries()->delete();
$menu->entries()->create(['digit' => '1', 'action' => 'transfer', 'param' => '1002']);
$service->provision($menu);
echo "$menu->id\n";

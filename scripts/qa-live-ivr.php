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
$child = App\Models\IvrMenu::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic DTMF submenu']);
$service = $app->make(App\Services\PBX\IvrProvisioningService::class);
$group = App\Models\RingGroup::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic IVR ring group']);
$queue = App\Models\CallQueue::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic IVR queue']);
$groups = $app->make(App\Services\PBX\RingGroupProvisioningService::class);
$queues = $app->make(App\Services\PBX\QueueProvisioningService::class);
if ($operation === 'delete') {
    if ($menu->exists) {
        $service->deprovision($menu);
        $menu->delete();
    }
    if ($child->exists) {
        $service->deprovision($child);
        $child->delete();
    }
    if ($group->exists) {
        $groups->deprovision($group);
        $group->forceDelete();
    }
    if ($queue->exists) {
        $queues->deprovision($queue);
        $queue->delete();
    }
    exit;
}
if (!in_array($operation, ['enable', 'disable', 'nested', 'contact-center'], true)) {
    throw new InvalidArgumentException('Invalid IVR fixture operation.');
}

if ($operation === 'contact-center') {
    $group->fill(['tenant_id' => $tenant->id, 'extension' => '5297', 'strategy' => 'simultaneous', 'enabled' => true]);
    $group->save();
    $group->members()->delete();
    $group->members()->create(['number' => '1002', 'priority' => 0]);
    $groups->provision($group);
    $domain = $tenant->sipDomain();
    $groupFile = "nexvary-rg-{$group->id}.xml";
    $groupPath = config('nexvary.freeswitch.conf_dir')."/dialplan/{$domain}/{$groupFile}";
    $fixture = new DOMDocument();
    $fixture->load($groupPath);
    $condition = (new DOMXPath($fixture))->query('//condition[@field="destination_number"]')->item(0);
    $condition->setAttribute('expression', '^5297$');
    $app->make(App\Services\PBX\FusionPbxConfigService::class)->writeDialplanFile($domain, $groupFile, $fixture->saveXML());
    if (!$app->make(App\Services\PBX\FreeSwitchService::class)->reloadDialplan()) {
        throw new RuntimeException('Could not activate the simulated legacy ring group.');
    }

    $queue->fill(['tenant_id' => $tenant->id, 'extension' => '5298', 'timeout' => 30, 'enabled' => true]);
    $queue->save();
    $queues->provision($queue);
}

if ($operation === 'nested') {
    $child->fill(['tenant_id' => $tenant->id, 'timeout_ms' => 3500, 'max_retries' => 2, 'enabled' => true]);
    $child->save();
    $child->entries()->delete();
    $child->entries()->create(['digit' => '2', 'action' => 'transfer', 'param' => '1002']);
    $service->provision($child);
}

$menu->fill([
    'tenant_id' => $tenant->id, 'timeout_ms' => 1800, 'max_retries' => 2, 'enabled' => $operation !== 'disable',
]);
$menu->save();
$menu->entries()->delete();
$menu->entries()->createMany(match ($operation) {
    'nested' => [['digit' => '1', 'action' => 'ivr', 'param' => $child->id]],
    'contact-center' => [
        ['digit' => '1', 'action' => 'ring_group', 'param' => $group->id],
        ['digit' => '2', 'action' => 'queue', 'param' => $queue->id],
    ],
    default => [['digit' => '1', 'action' => 'transfer', 'param' => '1002']],
});
$service->provision($menu);
echo "$menu->id\n";
if ($operation === 'contact-center') {
    echo "nexvary-q-{$queue->id}@{$tenant->sipDomain()}\n";
}

<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation] = $argv;
$tenant = App\Models\Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
$service = $app->make(App\Services\PBX\BlacklistService::class);
$entry = App\Models\CallBlacklist::forTenant($tenant->id)->where('description', 'Synthetic SIP blacklist')->first();

if ($operation === 'legacy') {
    if ($entry) {
        throw new RuntimeException('The synthetic blacklist already exists.');
    }
    $entry = App\Models\CallBlacklist::create([
        'tenant_id' => $tenant->id, 'pattern' => '1002', 'pattern_type' => 'exact',
        'direction' => 'outbound', 'enabled' => true, 'description' => 'Synthetic SIP blacklist',
    ]);
    $app->make(App\Services\PBX\FusionPbxConfigService::class)->writeDialplanFile(
        $tenant->sipDomain(),
        "nexvary-blacklist-{$entry->id}.xml",
        '<include><extension name="synthetic-legacy-blacklist"><condition field="destination_number" expression="^1002$">'
        .'<action application="answer"/><action application="hangup" data="CALL_REJECTED"/></condition></extension></include>',
    );
    exit;
}

if ($operation === 'assert-replaced') {
    $directory = config('nexvary.freeswitch.conf_dir').'/dialplan/'.$tenant->sipDomain();
    if (!$entry || file_exists("{$directory}/nexvary-blacklist-{$entry->id}.xml")
        || !is_file("{$directory}/00-nexvary-blacklist-{$entry->id}.xml")) {
        throw new RuntimeException('Saving the legacy rule did not replace its old dialplan file.');
    }
    exit;
}

if ($operation === 'delete') {
    if ($entry) {
        $service->delete($entry);
    }
    exit;
}

$data = match ($operation) {
    'outbound' => ['pattern' => '1002', 'pattern_type' => 'exact', 'direction' => 'outbound'],
    'inbound' => ['pattern' => '100', 'pattern_type' => 'prefix', 'direction' => 'inbound'],
    'both' => ['pattern' => '^100[13]$', 'pattern_type' => 'regex', 'direction' => 'both'],
    'disable' => ['enabled' => false],
    default => throw new InvalidArgumentException('Unexpected blacklist fixture operation.'),
};

if ($entry) {
    $service->update($entry, $data + ['enabled' => true]);
} else {
    $service->create($data + ['tenant_id' => $tenant->id, 'enabled' => true, 'description' => 'Synthetic SIP blacklist']);
}

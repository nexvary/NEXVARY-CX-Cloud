<?php

use App\Models\DialplanRule;
use App\Models\Tenant;
use App\Services\PBX\ConfigValidationService;
use App\Services\PBX\DialplanRuleService;
use Illuminate\Contracts\Console\Kernel;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[$_, $operation, $suffix] = $argv;
if (!in_array($operation, ['enable', 'disable', 'delete'], true) || !in_array($suffix, ['a', 'b'], true)) {
    throw new InvalidArgumentException('Unknown dialplan fixture operation or tenant.');
}

$tenant = Tenant::where('slug', "ci-tenant-{$suffix}")->firstOrFail();
$domain = $tenant->sipDomain();
$name = 'Synthetic scoped dialplan';
$rule = DialplanRule::forTenant($tenant->id)->where('name', $name)->first();
$service = $app->make(DialplanRuleService::class);

if ($operation === 'delete') {
    if ($rule) {
        $service->delete($rule, $domain);
    }
    return;
}

$destination = $suffix === 'a' ? '1002' : '1001';
$ruleData = [
    'tenant_id' => $tenant->id,
    'name' => $name,
    'priority' => 100,
    'continue' => false,
    'enabled' => $operation === 'enable',
    'conditions' => [['field' => 'destination_number', 'expression' => '^5293$']],
    'actions' => [
        ['application' => 'set', 'data' => 'hangup_after_bridge=true'],
        ['application' => 'bridge', 'data' => "user/{$destination}@{$domain}"],
    ],
];

$validation = ConfigValidationService::validateDialplanRule($ruleData);
if (!$validation['valid']) {
    throw new RuntimeException(implode(' ', $validation['errors']));
}

if ($rule) {
    $service->update($rule, $ruleData, $domain);
} else {
    $service->create($ruleData, $domain);
}

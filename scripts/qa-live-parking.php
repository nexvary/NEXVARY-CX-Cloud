<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation, $tenantSlug, $uuid, $slot] = $argv;
$tenant = App\Models\Tenant::where('slug', $tenantSlug)->firstOrFail();
$service = $app->make(App\Services\PBX\ActiveCallService::class);
$result = match ($operation) {
    'park' => $service->park($uuid, $tenant->id),
    'list' => $service->listParked($tenant->id),
    'pickup' => $service->pickup($uuid, $slot, $tenant->id),
    'hangup' => $service->hangup($uuid, $tenant->id),
};

echo json_encode($result, JSON_THROW_ON_ERROR), "\n";

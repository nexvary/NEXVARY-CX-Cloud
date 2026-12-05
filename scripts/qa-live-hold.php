<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation, $uuid] = $argv;
$mohClass = $argv[3] ?? 'default';
$tenant = App\Models\Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
$service = $app->make(App\Services\PBX\ActiveCallService::class);
$result = match ($operation) {
    'hold' => $service->hold($uuid, $tenant->id, $mohClass),
    'resume' => $service->resume($uuid, $tenant->id),
};

echo json_encode($result, JSON_THROW_ON_ERROR), "\n";

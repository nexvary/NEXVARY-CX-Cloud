<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci')) {
    throw new RuntimeException('This fixture requires an isolated test application.');
}

[, $operation, $caller, $destination] = $argv;
$tenant = App\Models\Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
if ($operation === 'lock') {
    $lock = Illuminate\Support\Facades\Cache::lock("pbx:transfer:{$tenant->id}", 60);
    if (!$lock->get()) {
        throw new RuntimeException('The transfer lock is already in use.');
    }
    try {
        echo "ready\n";
        flush();
        sleep(6);
    } finally {
        $lock->release();
    }
    exit;
}
$service = $app->make(App\Services\PBX\ActiveCallService::class);
$result = match ($operation) {
    'attended' => $service->attendedTransfer($caller, $destination, $tenant->id),
    'blind' => $service->blindTransfer($caller, $destination, $tenant->id),
};

echo json_encode($result, JSON_THROW_ON_ERROR), "\n";

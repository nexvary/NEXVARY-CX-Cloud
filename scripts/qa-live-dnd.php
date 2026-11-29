<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\ExtensionService;
use Illuminate\Contracts\Console\Kernel;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('testing', 'ci') || !in_array($argv[1] ?? '', ['on', 'off'], true)) {
    throw new RuntimeException('This fixture requires an isolated test application and a DND state.');
}

$tenant = Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
$extension = Extension::forTenant($tenant->id)->where('number', '1002')->firstOrFail();
$service = $app->make(ExtensionService::class);
$service->setDnd($extension, $argv[1] === 'on');

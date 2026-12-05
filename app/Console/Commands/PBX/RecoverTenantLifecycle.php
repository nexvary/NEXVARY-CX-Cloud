<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\TenantLifecycleService;
use Illuminate\Console\Command;

class RecoverTenantLifecycle extends Command
{
    protected $signature = 'nexvary:pbx:recover-tenants';

    protected $description = 'Resume pending standalone tenant lifecycle transitions';

    public function handle(TenantLifecycleService $lifecycle): int
    {
        $lifecycle->reconcile();

        return self::SUCCESS;
    }
}

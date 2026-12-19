<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\PbxServiceMonitor;
use Illuminate\Console\Command;

class SamplePbxHealth extends Command
{
    protected $signature = 'nexvary:pbx:sample-health';

    protected $description = 'Record the current PBX, PostgreSQL and Redis service health';

    public function handle(PbxServiceMonitor $monitor): int
    {
        $monitor->sample();

        return self::SUCCESS;
    }
}

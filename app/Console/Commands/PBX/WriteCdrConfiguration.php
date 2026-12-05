<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Console\Command;

class WriteCdrConfiguration extends Command
{
    protected $signature = 'nexvary:pbx:write-cdr-config {--ca-file=} {--error-directory=}';

    protected $description = 'Render the protected FreeSWITCH CDR configuration for this application';

    public function handle(FusionPbxConfigService $configuration): int
    {
        $configuration->writeCdrConfig(
            (string) config('app.url'),
            (string) config('nexvary.freeswitch.cdr_secret'),
            $this->option('ca-file'),
            $this->option('error-directory'),
        );

        return self::SUCCESS;
    }
}

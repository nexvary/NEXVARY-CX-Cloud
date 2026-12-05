<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\FaxOutbox;
use Illuminate\Console\Command;

class DispatchFax extends Command
{
    protected $signature = 'nexvary:pbx:dispatch-fax';

    protected $description = 'Submit queued fax documents to scoped local SIP extensions';

    public function handle(FaxOutbox $outbox): int
    {
        $processed = $outbox->dispatch();
        $this->info("Fax submissions checked: {$processed}.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\ExtensionService;
use Illuminate\Console\Command;

class RecoverExtensionOperation extends Command
{
    protected $signature = 'nexvary:pbx:recover-extension';

    protected $description = 'Reconcile a pending SIP extension operation after an interrupted worker';

    public function handle(ExtensionService $extensions): int
    {
        $extensions->recoverPendingOperation();

        return self::SUCCESS;
    }
}

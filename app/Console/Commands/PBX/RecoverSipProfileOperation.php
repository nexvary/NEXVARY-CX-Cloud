<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\SipProfileService;
use Illuminate\Console\Command;

class RecoverSipProfileOperation extends Command
{
    protected $signature = 'nexvary:pbx:recover-sip-profile';

    protected $description = 'Reconcile a pending SIP profile operation after an interrupted worker';

    public function handle(SipProfileService $profiles): int
    {
        $profiles->recoverPendingOperation();

        return self::SUCCESS;
    }
}

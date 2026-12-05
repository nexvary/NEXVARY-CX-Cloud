<?php

namespace App\Console\Commands\SMS;

use App\Services\SMS\SmsDispatchService;
use Illuminate\Console\Command;

class DispatchMessages extends Command
{
    protected $signature = 'nexvary:sms:dispatch';

    protected $description = 'Deliver queued text messages';

    public function handle(SmsDispatchService $dispatch): int
    {
        $dispatch->dispatchDue();

        return self::SUCCESS;
    }
}

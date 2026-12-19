<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\FraudAlertDelivery;
use Illuminate\Console\Command;

class DispatchFraudAlerts extends Command
{
    protected $signature = 'nexvary:pbx:dispatch-fraud-alerts';

    protected $description = 'Send opted-in outbound policy alerts through the configured mail transport';

    public function handle(FraudAlertDelivery $delivery): int
    {
        $delivery->dispatch();

        return self::SUCCESS;
    }
}

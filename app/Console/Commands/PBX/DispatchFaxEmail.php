<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\FaxEmailNotice;
use Illuminate\Console\Command;

class DispatchFaxEmail extends Command
{
    protected $signature = 'nexvary:pbx:dispatch-fax-email';

    protected $description = 'Send opted-in notices for received faxes';

    public function handle(FaxEmailNotice $notices): int
    {
        $counts = $notices->dispatch();
        $this->info("Fax notices: {$counts['sent']} sent, {$counts['failed']} failed.");

        return $counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}

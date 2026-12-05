<?php

namespace App\Console\Commands\PBX;

use App\Services\PBX\VoicemailEmail;
use Illuminate\Console\Command;

class DispatchVoicemailEmail extends Command
{
    protected $signature = 'nexvary:pbx:dispatch-voicemail-email';

    protected $description = 'Send opted-in voicemail notifications through the configured mail transport';

    public function handle(VoicemailEmail $email): int
    {
        $counts = $email->dispatch();
        $this->info("Voicemail notifications: {$counts['sent']} sent, {$counts['failed']} failed, {$counts['unavailable']} mailboxes unavailable.");

        return $counts['failed'] > 0 || $counts['unavailable'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}

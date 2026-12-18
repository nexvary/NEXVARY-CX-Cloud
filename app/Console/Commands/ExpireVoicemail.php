<?php

namespace App\Console\Commands;

use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\VoicemailMailbox;
use Illuminate\Console\Command;

class ExpireVoicemail extends Command
{
    protected $signature = 'nexvary:pbx:expire-voicemail';
    protected $description = 'Expire read messages for mailboxes with explicit limits';

    public function handle(VoicemailMailbox $service): int
    {
        $status = self::SUCCESS;
        foreach (Tenant::where('status', 'active')->lazyById(100) as $tenant) {
            $boxes = Extension::forTenant($tenant->id)->where('voicemail_enabled', true)
                ->where(fn ($q) => $q->whereNotNull('vm_retention_days')->orWhereNotNull('vm_max_messages'));
            foreach ($boxes->lazyById(100) as $box) {
                try {
                    $service->expire($tenant, $box);
                } catch (\Throwable) {
                    $this->warn('Mailbox expiry failed. Check the local voicemail service.');
                    $status = self::FAILURE;
                }
            }
        }

        return $status;
    }
}

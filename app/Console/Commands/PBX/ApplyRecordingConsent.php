<?php

namespace App\Console\Commands\PBX;

use App\Models\Tenant;
use App\Services\PBX\PbxMode;
use App\Services\PBX\RecordingConsentService;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApplyRecordingConsent extends Command
{
    protected $signature = 'nexvary:pbx:apply-recording-consent';
    protected $description = 'Activate saved recording consent policies on writable private storage.';

    public function handle(RecordingConsentService $consent): int
    {
        if (!config('nexvary.installed') || !config('nexvary.freeswitch.manage_tenant_xml') || PbxMode::fusionPbx()) {
            return self::SUCCESS;
        }

        $pending = 0;
        foreach (Tenant::query()->where('status', 'active')->whereNotNull('settings->'.RecordingConsentService::SETTING)->lazyById() as $tenant) {
            try {
                if (!$consent->apply($tenant)) {
                    $pending++;
                }
            } catch (HttpExceptionInterface) {
                $pending++;
            }
        }
        if ($pending > 0) {
            $this->warn("Recording consent policies pending reconciliation: {$pending}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands\PBX;

use App\Models\RecordingDeletion;
use App\Models\Tenant;
use App\Services\PBX\RecordingService;
use Illuminate\Console\Command;

class PurgeRecordings extends Command
{
    protected $signature = 'nexvary:pbx:purge-recordings';
    protected $description = 'Apply tenant recording retention and retry pending recording deletions.';

    public function handle(RecordingService $recordings): int
    {
        if (!config('nexvary.installed')) {
            return self::SUCCESS;
        }
        foreach (Tenant::query()->select(['id', 'settings'])->lazyById() as $tenant) {
            $recordings->requestExpired($tenant);
        }
        $failed = 0;
        foreach (RecordingDeletion::whereNull('completed_at')->lazyById(100, 'record_id') as $deletion) {
            if (!$recordings->completeDeletion($deletion)) {
                $failed++;
            }
        }
        if ($failed > 0) {
            $this->warn("Recording deletions pending retry: {$failed}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

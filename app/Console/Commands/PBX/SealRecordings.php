<?php

namespace App\Console\Commands\PBX;

use App\Models\CallRecord;
use App\Services\PBX\RecordingService;
use Illuminate\Console\Command;

final class SealRecordings extends Command
{
    protected $signature = 'nexvary:pbx:seal-recordings';
    protected $description = 'Encrypt finalized recordings and verify their contents before replacement';

    public function handle(RecordingService $service): int
    {
        if (!config('nexvary.installed')) {
            return self::SUCCESS;
        }
        $failed = 0;
        foreach (CallRecord::withoutGlobalScope(\App\Models\Scopes\TenantScope::class)->whereNotNull('recording_path')->whereNull('recording_sealed_at')
            ->where('ended_at', '<', now()->subMinute())->lazyById(50) as $call) {
            try {
                $service->seal($call);
            } catch (\Throwable) {
                $failed++;
            }
        }
        $this->info("Pending recording failures: {$failed}");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

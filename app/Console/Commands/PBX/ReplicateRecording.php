<?php

namespace App\Console\Commands\PBX;

use App\Models\CallRecord;
use App\Services\PBX\RecordingService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ReplicateRecording extends Command
{
    protected $signature = 'nexvary:pbx:lab-replica {tenant} {uuid} {--restore}';

    protected $description = 'Copy a sealed recording to the isolated local MinIO lab or restore a missing file';

    public function handle(RecordingService $service): int
    {
        if (! app()->environment('local', 'testing') || ! Str::isUuid($this->argument('tenant'))
            || ! Str::isUuid($this->argument('uuid'))) {
            return self::INVALID;
        }
        $call = CallRecord::forTenant($this->argument('tenant'))->where('uuid', $this->argument('uuid'))->sole();
        $service->replicate($call, $this->option('restore'));

        return self::SUCCESS;
    }
}

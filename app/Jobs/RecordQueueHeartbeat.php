<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;

final class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public static function path(): string
    {
        return storage_path('app/private/queue-worker-heartbeat');
    }

    public function handle(): void
    {
        $path = self::path();
        File::ensureDirectoryExists(dirname($path), 0750);
        File::replace($path, (string) now()->timestamp, 0640);
    }
}

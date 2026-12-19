<?php

namespace App\Services\Mail;

use App\Jobs\SendAccountRecoveryMail;
use App\Services\PBX\PbxMode;
use Illuminate\Support\Facades\Bus;

final class NotificationQueue
{
    public const MANAGED = 'managed-notifications';

    public static function managed(): bool
    {
        return PbxMode::fusionPbx() && (config('queue.managed_notifications') === true
            || is_file('/etc/nexvary/managed-notifications.enabled'));
    }

    public static function recovery(string $userId, #[\SensitiveParameter] string $token): void
    {
        $job = new SendAccountRecoveryMail($userId, $token);
        if (self::managed()) {
            $job->onConnection(self::MANAGED);
        }

        Bus::dispatch($job);
    }
}

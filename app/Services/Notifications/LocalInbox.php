<?php

namespace App\Services\Notifications;

// Hand back to the authenticated caller only. Never fetch a URL or contact a broker.
final class LocalInbox implements NotificationProvider
{
    public function envelope(string $id, string $kind): array
    {
        return ['event' => $id, 'kind' => $kind];
    }
}

<?php

namespace App\Services\Notifications;

interface NotificationProvider
{
    public function envelope(string $id, string $kind): array;
}

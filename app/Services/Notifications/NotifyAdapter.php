<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

// NEXVARY Notify 91ba3f2. The worker owns retries, the SDK retries internally.
final class NotifyAdapter
{
    public const TYPES = [
        'low_balance' => 'billing.balance.low',
        'balance_restored' => 'billing.balance.restored',
        'balance_exhausted' => 'billing.balance.exhausted',
        'voicemail_new' => 'voicemail.received',
        'fax_received' => 'fax.received',
        'fax_delivered' => 'fax.sent',
        'fax_failed' => 'fax.failed',
        'fax_partial' => 'fax.partial',
    ];

    public function recipient(object $device): string
    {
        return hash('sha256', implode('|', ['cx', config('notify.environment'), config('notify.app_id'),
            $device->tenant_id, $device->user_id, $device->token_id]));
    }

    public function send(object $row): string
    {
        $url = rtrim((string) config('notify.url'), '/');
        $lab = app()->environment('testing', 'local') && config('notify.environment') === 'testing';
        $token = (string) config('notify.token');
        if (! config('notify.enabled') || ! preg_match('/^[1-9][0-9]*$/D', (string) config('notify.app_id'))
            || ! preg_match('/^[!-~]{16,512}$/D', $token)
            || ! (preg_match('~^https://[a-zA-Z0-9.-]+(:[0-9]{1,5})?$~D', $url)
                || ($lab && preg_match('~^http://127\\.0\\.0\\.1:[0-9]{1,5}$~D', $url)))) {
            throw new RuntimeException('Invalid Notify transport configuration');
        }

        $target = $this->recipient($row);
        $reply = Http::withToken($token)->acceptJson()->withoutRedirecting()
            ->timeout(max(1, min(10, (int) config('notify.timeout'))))->post($url.'/api/v1/events', [
                'event_id' => hash('sha256', $target.'|'.$row->event_id),
                'recipient' => ['user_id' => $target],
                'resource_id' => $row->event_id,
                'type' => self::TYPES[$row->kind],
                'ttl_seconds' => 900,
            ]);
        $ids = $reply->json('ids');
        if (! $reply->successful() || ! is_array($ids) || count($ids) !== 1 || ! Str::isUuid($ids[0] ?? null)) {
            throw new RuntimeException('Notify did not accept event');
        }

        return $ids[0];
    }
}

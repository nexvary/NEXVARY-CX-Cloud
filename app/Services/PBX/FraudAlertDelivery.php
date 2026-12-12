<?php

namespace App\Services\PBX;

use App\Models\User;
use App\Services\Mail\ManagedSmtp;
use App\Services\Mail\PbxHealthNotifications;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class FraudAlertDelivery
{
    private const MAX_ATTEMPTS = 5;

    public static function recipient(): ?string
    {
        $configured = config('nexvary.fraud_alert_recipient');
        if (PbxMode::fusionPbx() || blank($configured)) {
            $preferences = PbxHealthNotifications::preference();
            if (array_key_exists('security', $preferences)) {
                $owner = $preferences['security'] ? User::query()->where('active', true)->find($preferences['owner']) : null;
                $configured = $owner ? \App\Services\Mail\OwnerMailbox::recipient($owner) : null;
            }
        }

        return is_string($configured) && filter_var($configured, FILTER_VALIDATE_EMAIL) ? $configured : null;
    }

    public function dispatch(): void
    {
        $recipient = self::recipient();
        if ($recipient === null || !ManagedSmtp::deliveryTransportConfigured()) {
            return;
        }

        $deliveries = DB::table('fraud_alert_deliveries')
            ->join('audit_logs', 'audit_logs.id', '=', 'fraud_alert_deliveries.event_id')
            ->whereNull('sent_at')->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('event_id')
            ->limit(20)->get(['event_id', 'attempts', 'action', 'audit_logs.created_at']);

        foreach ($deliveries as $delivery) {
            $pending = DB::table('fraud_alert_deliveries')->where('event_id', $delivery->event_id)->whereNull('sent_at');
            $claimed = (clone $pending)->where('attempts', $delivery->attempts)->update([
                'attempts' => $delivery->attempts + 1,
                'available_at' => now()->addMinutes(2 ** ($delivery->attempts + 1)),
            ]);
            if ($claimed !== 1) {
                continue;
            }

            // A stable Message-ID lets cooperating transports deduplicate a retried delivery.
            $body = "Event {$delivery->event_id}\nPolicy {$delivery->action}\nRecorded at {$delivery->created_at} UTC";
            try {
                $sent = Mail::raw($body, function (Message $message) use ($delivery, $recipient) {
                    $message->to($recipient)->subject('NEXVARY outbound call policy alert');
                    $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', "{$delivery->event_id}@alerts.nexvary.invalid");
                });
            } catch (Throwable) {
                continue;
            }
            if ($sent !== null) {
                $pending->update(['sent_at' => now()]);
            }
        }
    }
}

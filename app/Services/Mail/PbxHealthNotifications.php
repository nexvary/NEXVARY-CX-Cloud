<?php

namespace App\Services\Mail;

use App\Models\User;
use App\Services\PBX\PbxMode;
use App\Services\PBX\PbxServiceMonitor;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class PbxHealthNotifications
{
    private const PREFERENCE = 'platform.pbx.health-email';
    private const OUTBOX = 'platform.pbx.health-email.outbox';

    public static function preference(): array
    {
        return self::read(self::PREFERENCE);
    }

    public static function configure(User $user, bool $outages, bool $recoveries, ?bool $security = null): void
    {
        $previous = self::preference();
        $settings = [
            'owner' => $user->id, 'outages' => $outages, 'recoveries' => $recoveries,
            'changed_at' => now()->toIso8601String(),
        ];
        if ($security !== null || array_key_exists('security', $previous)) {
            $settings['security'] = $security ?? $previous['security'];
        }
        self::write(self::PREFERENCE, $settings);
    }

    public function dispatch(PbxServiceMonitor $monitor): void
    {
        if (!PbxMode::fusionPbx() || !ManagedSmtp::deliveryTransportConfigured()) {
            return;
        }
        Cache::store('file')->lock('nexvary:pbx-health-email', 120)->get(function () use ($monitor) {
            $preferences = self::preference();
            if (!($preferences['outages'] ?? false) && !($preferences['recoveries'] ?? false)) {
                return;
            }
            $owner = User::query()->where('active', true)->find($preferences['owner']);
            if (!$owner?->isSystemOwner() || !filter_var($owner->email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $now = now();
            $history = $monitor->latest()['history'];
            $outbox = self::read(self::OUTBOX);
            foreach (array_reverse($history) as $event) {
                foreach (['outages' => 'opened_at', 'recoveries' => 'recovered_at'] as $type => $field) {
                    $timestamp = $event[$field];
                    if (!$preferences[$type] || $timestamp === null || $timestamp < $preferences['changed_at']) {
                        continue;
                    }
                    $key = $event['id'].'.'.$type;
                    $outbox[$key] ??= [
                        'service' => $event['service'], 'timestamp' => $timestamp,
                        'type' => $type, 'attempts' => 0, 'next' => $now->timestamp, 'sent' => false,
                    ];
                }
            }
            // Retain receipts at least as long as the monitor can replay the incident.
            $visible = array_column($history, 'id');
            $outbox = array_filter($outbox, static fn (array $entry, string $key): bool =>
                in_array(explode('.', $key, 2)[0], $visible, true)
                || (!$entry['sent'] && $entry['attempts'] < 5 && $entry['timestamp'] >= $now->copy()->subDay()->toIso8601String()),
                ARRAY_FILTER_USE_BOTH
            );
            $remaining = 2;
            foreach ($outbox as $key => &$entry) {
                if ($remaining === 0) {
                    break;
                }
                if (!$preferences[$entry['type']] || $entry['timestamp'] < $preferences['changed_at']
                    || $entry['sent'] || $entry['attempts'] >= 5 || $entry['next'] > $now->timestamp) {
                    continue;
                }
                $remaining--;
                $entry['attempts']++;
                $entry['next'] = $now->timestamp + 60 * 2 ** $entry['attempts'];
                self::write(self::OUTBOX, $outbox);
                try {
                    $entry['sent'] = $this->send($owner, $key, $entry);
                } catch (TransportExceptionInterface) {
                    // SMTP transcripts may include private addresses or credentials.
                }
            }
            unset($entry);
            self::write(self::OUTBOX, $outbox);
        });
    }

    private function send(User $owner, string $key, array $entry): bool
    {
        $arabic = $owner->locale === 'ar';
        $recovered = $entry['type'] === 'recoveries';
        $subject = $arabic
            ? ($recovered ? 'استعادت خدمة PBX عملها' : 'انقطاع خدمة PBX')
            : ($recovered ? 'PBX service recovered' : 'PBX service outage');

        return Mail::raw($subject."\n".$entry['service']."\n".$entry['timestamp'], function (Message $message) use ($owner, $subject, $key) {
            $message->to($owner->email)->subject($subject);
            $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $key.'@alerts.nexvary.invalid');
        }) !== null;
    }

    private static function read(string $key): array
    {
        $value = DB::table('organization_settings')->where('key', $key)->value('value');

        return is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private static function write(string $key, array $value): void
    {
        DB::table('organization_settings')->upsert([[
            'id' => Str::uuid(), 'key' => $key, 'group' => 'mail', 'type' => 'json',
            'value' => json_encode($value, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]], ['key'], ['value', 'updated_at']);
    }
}

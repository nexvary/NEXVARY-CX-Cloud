<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class VoicemailEmail
{
    public function __construct(private readonly VoicemailMailbox $mailbox) {}

    public function available(): bool
    {
        if (!config('nexvary.freeswitch.voicemail_email') || PbxMode::fusionPbx()
            || !is_string(config('app.key')) || config('app.key') === '') {
            return false;
        }

        return config('mail.default') === 'smtp'
            || (app()->environment('testing') && config('mail.default') === 'array');
    }

    public function eligible(Tenant $tenant, Extension $extension, User $user): bool
    {
        return $tenant->isActive() && $tenant->deleted_at === null && $extension->tenant_id === $tenant->id
            && $extension->enabled && $extension->voicemail_enabled && $extension->deleted_at === null
            && $user->tenant_id === $tenant->id && $extension->user_id === $user->id
            && $user->active && $user->deleted_at === null && $user->email_verified_at !== null
            && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false
            && $user->hasAnyRole(['admin', 'superadmin']);
    }

    public function enabled(Tenant $tenant, Extension $extension, User $user): bool
    {
        return $this->eligible($tenant, $extension, $user) && $this->preference($extension, $user)->exists();
    }

    public function attaches(Tenant $tenant, Extension $extension, User $user): bool
    {
        return $this->eligible($tenant, $extension, $user)
            && $this->preference($extension, $user)->where('recipient_fingerprint', $this->audioConsent($extension, $user))->exists();
    }

    public function setEnabled(Tenant $tenant, Extension $extension, User $user, bool $enabled, bool $attach = false): void
    {
        abort_unless($user->tenant_id === $tenant->id && $extension->user_id === $user->id, 403);
        $preferences = DB::table('voicemail_email_preferences');
        if (!$enabled) {
            $preferences->where('user_id', $user->id)->where('extension_id', $extension->id)->delete();

            return;
        }

        abort_unless($this->eligible($tenant, $extension, $user), 403);
        abort_unless($this->available(), 503, __('voicemail.email_unavailable'));
        $consent = $attach ? $this->audioConsent($extension, $user) : $this->fingerprint($user);
        if (!$this->preference($extension, $user)->where('recipient_fingerprint', $consent)->exists()) {
            $preferences->upsert([[
                'user_id' => $user->id,
                'extension_id' => $extension->id,
                'recipient_fingerprint' => $consent,
                'enabled_at' => now(),
            ]], ['user_id'], ['extension_id', 'recipient_fingerprint', 'enabled_at']);
        }
    }

    public function dispatch(): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'unavailable' => 0];
        if (!$this->available()) {
            return $counts;
        }

        $cutoff = now()->subDays(7);
        DB::table('voicemail_email_deliveries')->where('attempted_at', '<', now()->subDays(14))->delete();
        foreach (DB::table('voicemail_email_preferences')->lazyById() as $preference) {
            $mailboxOwner = $this->mailboxOwner($preference->user_id, $preference->extension_id);
            if ($mailboxOwner === null) {
                continue;
            }
            [$tenant, $extension, $user] = $mailboxOwner;
            $attach = hash_equals($preference->recipient_fingerprint, $this->audioConsent($extension, $user));
            if (!$attach && !hash_equals($preference->recipient_fingerprint, $this->fingerprint($user))) {
                continue;
            }

            try {
                $messages = $this->mailbox->messages($tenant, $extension);
            } catch (HttpException $error) {
                if (!in_array($error->getStatusCode(), [404, 503], true)) {
                    throw $error;
                }
                $counts['unavailable']++;

                continue;
            }

            $enabledAt = CarbonImmutable::parse($preference->enabled_at);
            foreach (array_reverse($messages) as $message) {
                $created = CarbonImmutable::parse($message['created_at']);
                if ($message['read'] || $created->lessThanOrEqualTo($enabledAt) || $created->lessThan($cutoff) || $created->isFuture()) {
                    continue;
                }

                // Recheck the owner and exact consent before claiming a delivery.
                $current = $this->mailboxOwner($preference->user_id, $preference->extension_id);
                if ($current === null) {
                    break;
                }
                [, $box, $recipient] = $current;
                if (!$this->preference($box, $recipient)->where('id', $preference->id)
                    ->where('recipient_fingerprint', $preference->recipient_fingerprint)
                    ->where('enabled_at', $preference->enabled_at)->exists()) {
                    break;
                }

                app(\App\Services\Notifications\DeviceOutbox::class)->publish($tenant->id, $recipient->id, 'voicemail_new', $box->id.'|'.$message['id']);
                $state = $this->send($tenant, $box, $recipient, $message['id'], $attach, $preference);
                if ($state !== null) {
                    $counts[$state]++;
                }
                if ($counts['sent'] + $counts['failed'] >= 50) {
                    return $counts;
                }
            }
        }

        return $counts;
    }

    /** @return array{Tenant, Extension, User}|null */
    private function mailboxOwner(string $userId, string $extensionId): ?array
    {
        $user = User::find($userId);
        $tenant = $user?->tenant_id === null ? null : Tenant::find($user->tenant_id);
        if ($tenant === null) {
            return null;
        }

        // Scheduled workers have no web session. Bind the lookup to the recipient's organization.
        $extension = Extension::forTenant($tenant->id)->find($extensionId);

        return $extension === null || !$this->eligible($tenant, $extension, $user) ? null : [$tenant, $extension, $user];
    }

    private function send(Tenant $tenant, Extension $extension, User $user, string $messageId, bool $attach, object $consent): ?string
    {
        $deliveries = DB::table('voicemail_email_deliveries');
        $key = ['user_id' => $user->id, 'extension_id' => $extension->id, 'message_id' => $messageId];
        if (!$deliveries->insertOrIgnore($key + ['state' => 'claimed', 'attempted_at' => now()])) {
            return null;
        }

        // A lost transport response is ambiguous. A claimed message is never resent automatically.
        $locale = $user->locale === 'ar' ? 'ar' : 'en';
        try {
            $audio = null;
            if ($attach) {
                try {
                    $file = $this->mailbox->delivery($tenant, $extension, $messageId);
                    $size = is_string($file) ? filesize($file) : $file->fstat()['size'];
                    $bytes = is_string($file) ? file_get_contents($file, false, null, 0, 4194305) : $file->fread(4194305);
                    if (is_string($bytes) && strlen($bytes) <= 4194304 && strlen($bytes) === $size) {
                        $audio = $bytes;
                    }
                } catch (Throwable) {
                    // An unavailable or oversized attachment never prevents a text notice.
                }
            }
            $owner = $this->mailboxOwner($user->id, $extension->id);
            abort_unless($owner && $this->preference($owner[1], $owner[2])->where('id', $consent->id)
                ->where('recipient_fingerprint', $consent->recipient_fingerprint)
                ->where('enabled_at', $consent->enabled_at)->exists(), 403);
            $mail = Mail::raw(__('voicemail.email_body', [], $locale), function (Message $message) use ($user, $locale, $audio) {
                $message->to($user->email)->subject(__('voicemail.email_subject', [], $locale));
                if ($audio !== null) {
                    $message->attachData($audio, 'voicemail.wav', ['mime' => 'audio/wav']);
                }
            });
            $state = $mail === null ? 'failed' : 'sent';
        } catch (Throwable) {
            $state = 'failed';
        }
        $deliveries->where($key)->update(['state' => $state]);

        return $state;
    }

    private function preference(Extension $extension, User $user): Builder
    {
        return DB::table('voicemail_email_preferences')->where('user_id', $user->id)
            ->where('extension_id', $extension->id)
            ->whereIn('recipient_fingerprint', [$this->fingerprint($user), $this->audioConsent($extension, $user)]);
    }

    // Domain-separated from notice-only preferences. Old grants never include audio.
    private function audioConsent(Extension $extension, User $user): string
    {
        return hash_hmac('sha256', implode('|', ['voicemail-wav-v1', $user->tenant_id, $extension->id,
            $user->id, $this->fingerprint($user)]), (string) config('app.key'));
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->email.'|'.$user->email_verified_at?->getTimestamp(), (string) config('app.key'));
    }
}

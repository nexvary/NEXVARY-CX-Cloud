<?php

namespace App\Services\Mail;

use App\Services\Install\Installation;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManagedSmtp
{
    private const KEY = 'platform.smtp.encrypted.v1';

    public static function hosts(): array
    {
        $hosts = explode(',', (string) config('nexvary.smtp_admin_hosts'));

        return array_values(array_unique(array_filter(array_map(
            static fn (string $host): string => strtolower(trim($host)), $hosts
        ))));
    }

    public static function read(): ?array
    {
        if (!Installation::finished() || self::hosts() === []) {
            return null;
        }

        try {
            $encrypted = DB::table('organization_settings')->where('key', self::KEY)->value('value');
            $settings = is_string($encrypted) ? json_decode(Crypt::decryptString($encrypted), true) : null;
        } catch (QueryException|DecryptException) {
            return null;
        }

        if (!is_array($settings) || !in_array($settings['host'] ?? null, self::hosts(), true)) {
            return null;
        }

        // URL-encoded forms and older encrypted rows may contain a string port.
        // The owner form compares a numeric port when deciding whether to reuse a secret.
        $port = filter_var($settings['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            return null;
        }
        $settings['port'] = $port;

        return $settings;
    }

    public static function store(array $values): void
    {
        DB::table('organization_settings')->upsert([[
            'id' => Str::uuid(),
            'key' => self::KEY,
            'group' => 'mail',
            'type' => 'encrypted',
            'value' => Crypt::encryptString(json_encode($values, JSON_THROW_ON_ERROR)),
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['key'], ['value', 'updated_at']);
    }

    public static function deliveryTransportConfigured(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return in_array($transport, ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'sendmail'], true);
    }

    public static function apply(): void
    {
        $smtp = self::read();
        if (config('mail.nexvary_managed')) {
            // A worker must never reuse a previous submission's credentials after a failed reload.
            app('mail.manager')->purge('smtp');
            config(['mail.default' => 'unavailable', 'mail.mailers.smtp' => null]);
        }
        if (!$smtp) {
            return;
        }

        app('mail.manager')->purge('smtp');
        config([
            'mail.nexvary_managed' => true,
            'mail.default' => filled($smtp['username']) && blank($smtp['smtp_password']) ? 'unavailable' : 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'scheme' => $smtp['encryption'] === 'smtps' ? 'smtps' : 'smtp',
                'require_tls' => $smtp['encryption'] === 'starttls',
                'host' => $smtp['host'],
                'port' => $smtp['port'],
                'username' => $smtp['username'],
                'password' => $smtp['smtp_password'],
                'timeout' => 8,
            ],
            'mail.from' => ['address' => $smtp['from_address'], 'name' => $smtp['from_name']],
            'mail.reply_to' => filled($smtp['reply_to']) ? ['address' => $smtp['reply_to'], 'name' => $smtp['from_name']] : null,
        ]);
    }
}

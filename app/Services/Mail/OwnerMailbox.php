<?php

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Notification destination only. Never used for login or password reset. */
final class OwnerMailbox
{
    private const KEY = 'platform.mail.owner.destination.v1';

    public static function recipient(User $owner): ?string
    {
        if (!$owner->isSystemOwner() || !$owner->active || $owner->deleted_at !== null) {
            return null;
        }
        if (!$owner->uses_native_owner_login) {
            return filter_var($owner->email, FILTER_VALIDATE_EMAIL) ?: null;
        }
        $value = DB::table('organization_settings')->where('key', self::KEY)->value('value');
        if (!is_string($value)) {
            return null;
        }
        try {
            $entry = json_decode(Crypt::decryptString($value), true);
        } catch (DecryptException) {
            return null;
        }

        return ($entry['owner'] ?? null) === $owner->id
            ? (filter_var($entry['address'] ?? null, FILTER_VALIDATE_EMAIL) ?: null) : null;
    }

    public static function confirm(User $owner, string $address): void
    {
        abort_unless($owner->nativeOwnerLogin() !== null && filter_var($address, FILTER_VALIDATE_EMAIL), 403);
        DB::table('organization_settings')->upsert([[
            'id' => (string) Str::uuid(), 'key' => self::KEY, 'group' => 'mail', 'type' => 'encrypted',
            'value' => Crypt::encryptString(json_encode(['owner' => $owner->id, 'address' => $address], JSON_THROW_ON_ERROR)),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['key'], ['value', 'updated_at']);
    }
}

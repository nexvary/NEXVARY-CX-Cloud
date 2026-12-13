<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

final class AccountFactor
{
    public static function verify(User $user, string $input, ?bool &$recovered = null): bool
    {
        $recovered = false;
        if (!$user->mfa_enabled || blank($user->mfa_secret)) {
            return false;
        }

        $input = strtoupper(trim($input));
        if (preg_match('/^[0-9]{6}$/D', $input)) {
            return (new Google2FA())->verifyKey(Crypt::decryptString($user->mfa_secret), $input);
        }

        if (preg_match('/^[A-Z0-9]{12}$/D', $input)) {
            $input = implode('-', str_split($input, 4));
        }
        if ($input === '' || strlen($input) > 30) {
            return false;
        }

        return $recovered = self::consumeRecoveryCode($user, $input);
    }

    private static function consumeRecoveryCode(User $user, string $input): bool
    {
        return DB::transaction(function () use ($user, $input) {
            $current = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (!$current->active || !$current->mfa_enabled || blank($current->mfa_secret)
                || $current->mfa_generation !== $user->mfa_generation
                || !hash_equals($user->mfa_secret, $current->mfa_secret)
                || !hash_equals($user->password, $current->password)) {
                return false;
            }

            $remaining = $current->mfa_recovery_codes ?? [];
            foreach ($remaining as $index => $hash) {
                if (Hash::check($input, $hash)) {
                    unset($remaining[$index]);
                    $current->update(['mfa_recovery_codes' => array_values($remaining)]);

                    return true;
                }
            }

            return false;
        });
    }
}

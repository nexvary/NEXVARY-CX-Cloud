<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EngineeringMfaLease
{
    public const COOKIE = 'nx_engineering_mfa';
    public const SESSION = 'engineering_mfa_until';
    private const MINUTES = 10;

    public static function eligible(Request $request, User $user): bool
    {
        return config('nexvary.engineering_mfa_lease') === true
            && app()->environment(['local', 'testing'])
            && $user->isSystemOwner()
            && $user->mfa_enabled && filled($user->mfa_secret)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && !$request->headers->has('Forwarded') && !$request->headers->has('X-Forwarded-For')
            && !$request->headers->has('X-Forwarded-Host') && !$request->headers->has('X-Forwarded-Proto')
            && !$request->headers->has('X-Real-IP');
    }

    public static function issue(Request $request, User $user): void
    {
        $until = now()->addMinutes(self::MINUTES)->timestamp;
        $lease = json_encode([$user->getKey(), (int) $user->mfa_generation, $until], JSON_THROW_ON_ERROR);
        // Laravel's EncryptCookies provides authenticated encryption and binds the cookie name.
        Cookie::queue(Cookie::make(self::COOKIE, $lease, self::MINUTES, '/', null, $request->isSecure(), true, false, 'strict'));
        self::audit($request, $user, 'mfa.engineering_lease_issued');
    }

    public static function reuse(Request $request, User $user): bool
    {
        if (!self::eligible($request, $user)) {
            return false;
        }
        $lease = json_decode((string) $request->cookie(self::COOKIE, ''), true);
        if (!is_array($lease) || ($lease[0] ?? null) !== $user->getKey()
            || ($lease[1] ?? null) !== (int) $user->mfa_generation
            || !is_int($lease[2] ?? null) || $lease[2] <= now()->timestamp
            || $lease[2] > now()->addMinutes(self::MINUTES)->timestamp) {
            return false;
        }

        $request->session()->put(self::SESSION, $lease[2]);
        self::audit($request, $user, 'mfa.engineering_lease_used');

        return true;
    }

    private static function audit(Request $request, User $user, string $action): void
    {
        DB::table('audit_logs')->insert([
            'id' => Str::uuid(), 'user_id' => $user->getKey(), 'action' => $action,
            'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

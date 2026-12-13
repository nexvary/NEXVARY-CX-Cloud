<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as BrowserCookie;

final class RememberedMfaDevice
{
    public const COOKIE = '__Host-nx_mfa_device';
    public const SESSION = 'remembered_mfa_device';
    private const LIFETIME = 30 * 86400;

    public static function eligible(Request $request, User $user): bool
    {
        return $request->isSecure() && $user->mfa_enabled && filled($user->mfa_secret)
            && !EngineeringMfaLease::eligible($request, $user)
            && TestLoginMfa::current($request) === null;
    }

    public static function issue(Request $request, User $user): void
    {
        // Serialize enrollment with mobile confirmation of the current set.
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $token = bin2hex(random_bytes(32));
        $expires = now()->timestamp + self::LIFETIME;
        DB::table('mfa_devices')->where('user_id', $user->id)->where('expires_at', '<=', now()->timestamp)->delete();
        DB::table('mfa_devices')->insert([
            'user_id' => $user->id, 'digest' => self::digest($request, $user, $token), 'expires_at' => $expires,
        ]);
        self::audit($request, $user, 'mfa.device_issued');
        self::cookie($token, $expires);
    }

    public static function reuse(Request $request, User $user): bool
    {
        $token = $request->cookie(self::COOKIE);
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token) || !self::eligible($request, $user)) {
            return false;
        }
        $digest = self::digest($request, $user, $token);
        if (!self::active($user, $digest)) {
            return false;
        }

        // No fresh authenticator or recovery grant, and no sliding renewal.
        $request->session()->put(self::SESSION, $digest);
        self::audit($request, $user, 'mfa.device_used');

        return true;
    }

    public static function active(User $user, string $digest): bool
    {
        return DB::table('mfa_devices')->where('user_id', $user->id)->where('digest', $digest)
            ->where('expires_at', '>', now()->timestamp)->exists();
    }

    public static function forgetAll(Request $request, User $user): void
    {
        self::revokeTrust($request, $user);
        self::cookie('', 1);
    }

    public static function revokeTrust(Request $request, User $user): void
    {
        DB::table('mfa_devices')->where('user_id', $user->id)->delete();
        self::audit($request, $user, 'mfa.devices_revoked');
    }

    private static function digest(Request $request, User $user, string $token): string
    {
        return hash_hmac('sha256', json_encode([
            $token, $user->id, $user->tenant_id, $request->session()->get('tenant_access_generation'),
            (int) $user->mfa_generation, $user->getAuthPassword(), $user->mfa_secret,
            $user->system_owner, $user->getRoleNames()->sort()->values()->all(),
            $request->getHost(), hash('sha256', (string) $request->userAgent()),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private static function cookie(string $token, int $expires): void
    {
        // Host-only even on deployments with a shared session domain. EncryptCookies seals the token.
        Cookie::queue(new BrowserCookie(self::COOKIE, $token, $expires, '/', null, true, true, false, 'strict'));
    }

    private static function audit(Request $request, User $user, string $action): void
    {
        DB::table('audit_logs')->insert([
            'id' => Str::uuid(), 'user_id' => $user->id, 'tenant_id' => $user->tenant_id,
            'action' => $action, 'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

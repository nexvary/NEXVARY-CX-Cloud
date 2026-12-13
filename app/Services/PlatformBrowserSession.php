<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformBrowserSession
{
    private const POLICY = 'platform.browser_session_idle_minutes';

    public static function idleMinutes(): int
    {
        $maximum = max(1, (int) config('session.lifetime'));
        $stored = DB::table('organization_settings')->where('key', self::POLICY)->value('value');

        return is_numeric($stored) ? min($maximum, max(1, (int) $stored)) : $maximum;
    }

    public static function idleOptions(): array
    {
        $maximum = max(1, (int) config('session.lifetime'));
        $options = array_filter([15, 30, 60, 120, 240], static fn (int $minutes): bool => $minutes < $maximum);

        return [...$options, $maximum];
    }

    public static function setIdleMinutes(int $minutes): void
    {
        DB::table('organization_settings')->upsert([[
            'id' => Str::uuid(), 'key' => self::POLICY, 'value' => (string) $minutes,
            'type' => 'integer', 'group' => 'security', 'created_at' => now(), 'updated_at' => now(),
        ]], ['key'], ['value', 'updated_at']);
    }

    public static function begin(Request $request, User $user): void
    {
        if (!$user->isPlatformAdministrator()) {
            return;
        }

        $id = (string) Str::uuid();
        DB::table('platform_browser_sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'device' => Str::limit((string) $request->userAgent(), 250),
            'generation' => $user->mfa_generation,
            'last_seen_at' => now(),
        ]);
        $request->session()->put('platform_browser_session', $id);
    }

    public static function observe(Request $request, User $user): bool
    {
        if (!$user->isPlatformAdministrator() || !$request->session()->has('platform_browser_session')) {
            return true;
        }

        return DB::table('platform_browser_sessions')
            ->where('id', $request->session()->get('platform_browser_session'))
            ->where('user_id', $user->id)
            ->where('generation', $user->mfa_generation)
            ->whereNull('revoked_at')->where('last_seen_at', '>', now()->subMinutes(self::idleMinutes()))
            ->update(['last_seen_at' => now()]) === 1;
    }

    public static function revoke(Request $request, User $user, string $session): void
    {
        DB::transaction(static function () use ($user, $session, $request) {
            $revoked = DB::table('platform_browser_sessions')->where('user_id', $user->id)
                ->where('id', $session)->where('generation', $user->mfa_generation)->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            abort_unless($revoked === 1, 404);
            DB::table('audit_logs')->insert([
                'id' => Str::uuid(), 'user_id' => $user->id, 'tenant_id' => $user->tenant_id,
                'action' => 'account.session.revoked', 'model_type' => 'platform_browser_session',
                'model_id' => $session, 'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public static function end(Request $request): void
    {
        $id = $request->session()->get('platform_browser_session');
        if ($id && $request->user()) {
            DB::table('platform_browser_sessions')->where('id', $id)
                ->where('user_id', $request->user()->id)->update(['revoked_at' => now()]);
        }
    }
}

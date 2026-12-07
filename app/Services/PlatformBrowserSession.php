<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformBrowserSession
{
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
            ->whereNull('revoked_at')
            ->update(['last_seen_at' => now()]) === 1;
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

<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $current = $request->session()->get('platform_browser_session');
        $sessions = $user->isPlatformAdministrator()
            ? DB::table('platform_browser_sessions')->where('user_id', $user->id)
                ->where('generation', $user->mfa_generation)->whereNull('revoked_at')
                ->latest('last_seen_at')->limit(20)->get(['id', 'device', 'last_seen_at'])
                ->map(static fn ($row) => [
                    'id' => $row->id, 'label' => $row->device, 'detail' => $row->last_seen_at,
                    'category' => 'session', 'active' => true, 'canRevoke' => $current !== null && $row->id !== $current,
                ])->all()
            : [];

        return Inertia::render('Settings/Profile', [
            'identity' => $user->only('name', 'email', 'locale'),
            'mfaEnabled' => (bool) $user->mfa_enabled,
            'sessions' => $sessions,
            'roles' => $user->roles()->with('permissions')->get()->map(static fn ($role) => [
                'id' => (string) $role->id, 'label' => $role->name, 'capabilities' => $role->permissions->pluck('name'),
            ]),
        ]);
    }

    public function revoke(Request $request, string $session): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isPlatformAdministrator() && $request->session()->has('platform_browser_session'), 403);
        abort_if($request->session()->get('platform_browser_session') === $session, 422);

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

        return response()->json(['revoked' => true]);
    }
}

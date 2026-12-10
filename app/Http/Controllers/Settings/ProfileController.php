<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PlatformBrowserSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $current = $request->session()->get('platform_browser_session');
        $idle = $user->isPlatformAdministrator() ? PlatformBrowserSession::idleMinutes() : null;
        $sessions = $idle !== null
            ? DB::table('platform_browser_sessions')->where('user_id', $user->id)
                ->where('generation', $user->mfa_generation)->whereNull('revoked_at')
                ->where('last_seen_at', '>', now()->subMinutes($idle))
                ->latest('last_seen_at')->limit(20)->get(['id', 'device', 'last_seen_at'])
                ->map(static fn ($row) => [
                    'id' => $row->id, 'label' => $row->device, 'detail' => $row->last_seen_at,
                    'category' => 'session', 'active' => true, 'canRevoke' => $current !== null && $row->id !== $current,
                ])->all()
            : [];

        $avatar = $this->avatarPath($user);
        $storage = Storage::disk('local');

        return Inertia::render('Settings/Profile', [
            'identity' => $user->only('name', 'email', 'locale', 'timezone') + ['ownerLogin' => $user->nativeOwnerLogin()],
            'avatarUrl' => $storage->exists($avatar)
                ? route('profile.avatar', ['v' => $storage->lastModified($avatar)], absolute: false)
                : null,
            'mfaEnabled' => (bool) $user->mfa_enabled,
            'sessions' => $sessions,
            'sessionPolicy' => $user->isSystemOwner() && $user->mfa_enabled
                ? ['minutes' => $idle, 'options' => PlatformBrowserSession::idleOptions()] : null,
            'roles' => $user->roles()->with('permissions')->get()->map(static fn ($role) => [
                'id' => (string) $role->id, 'label' => $role->name, 'capabilities' => $role->permissions->pluck('name'),
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['required', 'in:ar,en'],
            'timezone' => ['required', 'timezone:all'],
        ]);
        $request->user()->update($data);

        return to_route('profile')->with('success', __('profile.saved'));
    }

    public function changePassword(Request $request, Google2FA $totp): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'min:'.$this->passwordMinimum($request->user()), 'max:72'],
            'code' => ['nullable', 'digits:6'],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => __('profile.password_bytes')]);
        }

        DB::transaction(function () use ($request, $data, $totp) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->active && $user->deleted_at === null
                && (int) $user->mfa_generation === $request->session()->get('mfa_generation', 0), 403);
            if (!Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => __('validation.current_password')]);
            }
            if ($user->mfa_enabled && (blank($user->mfa_secret) || !isset($data['code'])
                || !$totp->verifyKey(Crypt::decryptString($user->mfa_secret), $data['code']))) {
                throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
            }

            $user->forceFill([
                'password' => $data['password'],
                'remember_token' => Str::random(60),
                'mfa_generation' => (int) $user->mfa_generation + 1,
            ])->saveOrFail();
            Password::broker()->deleteToken($user);
            $user->tokens()->delete();
            DB::table('platform_browser_sessions')->where('user_id', $user->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            DB::table('audit_logs')->insert([
                'id' => Str::uuid(), 'user_id' => $user->id, 'tenant_id' => $user->tenant_id,
                'action' => 'account.password.changed', 'ip_address' => $request->ip(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('success', __('profile.password_changed'));
    }

    public function sessionPolicy(Request $request, Google2FA $totp): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSystemOwner() && $user->mfa_enabled && filled($user->mfa_secret), 403);
        $data = $request->validate([
            'minutes' => ['required', 'integer', Rule::in(PlatformBrowserSession::idleOptions())],
            'password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        if (!$totp->verifyKey(Crypt::decryptString($user->mfa_secret), $data['code'])) {
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }
        DB::transaction(function () use ($request, $user, $data) {
            PlatformBrowserSession::setIdleMinutes((int) $data['minutes']);
            DB::table('audit_logs')->insert([
                'id' => Str::uuid(), 'user_id' => $user->id, 'action' => 'account.session.policy_updated',
                'new_values' => json_encode(['idle_minutes' => (int) $data['minutes']], JSON_THROW_ON_ERROR),
                'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return to_route('profile')->with('success', __('profile.saved'));
    }

    public function avatar(Request $request): StreamedResponse
    {
        $storage = Storage::disk('local');
        $path = $this->avatarPath($request->user());
        abort_unless($storage->exists($path), 404);

        return $storage->response($path, 'avatar.png', [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function saveAvatar(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'avatar' => ['required', 'image', 'mimetypes:image/png', 'max:1024', 'dimensions:max_width=512,max_height=512'],
        ]);
        $directory = 'profile-avatars';
        $storage = Storage::disk('local');
        $temporary = $storage->putFile($directory, $validated['avatar']);
        abort_unless(is_string($temporary), 503);
        try {
            abort_unless($storage->move($temporary, $this->avatarPath($request->user())), 503);
        } finally {
            $storage->delete($temporary);
        }

        return to_route('profile')->with('success', __('profile.saved'));
    }

    private function avatarPath(User $user): string
    {
        return "profile-avatars/{$user->id}.png";
    }

    private function passwordMinimum(User $user): int
    {
        return $user->isPlatformAdministrator() ? 12 : 10;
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

<?php

namespace App\Http\Controllers\Settings;

use App\Jobs\SendAccountRecoveryMail;
use App\Services\Mail\ManagedSmtp;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PlatformAdministratorController
{
    private const DELEGATE = 'manage-platform-administrators';

    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->canManagePlatformAdministrators(), 403);

        $accounts = $this->platformAccounts()->with('permissions:id,name')->orderBy('name')
            ->paginate(20, ['id', 'name', 'email', 'active', 'system_owner', 'mfa_enabled', 'last_login_at', 'mfa_generation'])
            ->through(function (User $target) use ($actor) {
                $manageable = !$target->isOwnerMarker() && $actor->id !== $target->id
                    && ($actor->isSystemOwner() || !$target->permissions->contains('name', self::DELEGATE));

                return [
                    ...$target->only('id', 'name', 'email', 'active', 'mfa_enabled', 'last_login_at'),
                    'owner' => $target->isOwnerMarker(),
                    'delegated' => $target->permissions->contains('name', self::DELEGATE),
                    'manageable' => $manageable,
                    'sessions' => $manageable || $target->id === $actor->id
                        ? DB::table('platform_browser_sessions')->where('user_id', $target->id)
                            ->where('generation', $target->mfa_generation)->whereNull('revoked_at')
                            ->where('last_seen_at', '>=', now()->subMinutes((int) config('session.lifetime')))
                            ->orderByDesc('last_seen_at')->limit(50)->get(['id', 'device', 'last_seen_at']) : [],
                    'devices' => $manageable || $target->id === $actor->id
                        ? $target->tokens()->where(fn ($tokens) => $tokens->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                            ->latest('last_used_at')->limit(50)->get(['id', 'name', 'last_used_at']) : [],
                ];
            });

        return Inertia::render('Settings/SuperAdministrators', [
            'accounts' => $accounts,
            'canDelegate' => $actor->isSystemOwner(),
            'activity' => DB::table('audit_logs')->where('action', 'like', 'platform_admin.%')
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(20, ['id', 'action', 'user_id', 'model_id', 'created_at'], 'activity'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->validateStepUp($request);
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
        ]);

        $this->requireMail();
        [$target, $token] = DB::transaction(function () use ($request, $data) {
            $actor = $this->stepUp($request);
            $target = User::create($data + ['password' => Str::random(64), 'locale' => $actor->locale]);
            $target->assignRole(Role::findOrCreate('superadmin', 'web'));
            $this->audit($request, $actor, $target, 'invited');

            return [$target, Password::broker()->createToken($target)];
        });

        return $this->deliver($target, $token);
    }

    public function update(Request $request, string $administrator): RedirectResponse
    {
        $this->validateStepUp($request);
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($administrator)],
            'active' => ['required', 'boolean'],
            'delegated' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $administrator, $data) {
            $actor = $this->stepUp($request);
            $target = $this->manageableTarget($actor, $administrator);
            $wasDelegated = $target->permissions->contains('name', self::DELEGATE);
            $target->fill(collect($data)->only('name', 'email', 'active')->all());
            $accessChanged = $target->isDirty(['active', 'email']);
            if (array_key_exists('delegated', $data) && (bool) $data['delegated'] !== $wasDelegated) {
                abort_unless($actor->isSystemOwner(), 403);
                $permission = Permission::findOrCreate(self::DELEGATE, 'web');
                $data['delegated'] ? $target->givePermissionTo($permission) : $target->revokePermissionTo($permission);
                $accessChanged = true;
            }
            if ($target->isDirty('email')) {
                DB::table('password_reset_tokens')->where('email', $target->getOriginal('email'))->delete();
                $target->email_verified_at = null;
            }
            if ($accessChanged) {
                $this->revokeAll($target);
            } else {
                $target->saveOrFail();
            }
            $this->audit($request, $actor, $target, 'updated', [
                'active' => $target->active, 'delegated' => (bool) ($data['delegated'] ?? $wasDelegated),
                'sessions_revoked' => $accessChanged,
            ]);
        });

        return $this->success();
    }

    public function reset(Request $request, string $administrator): RedirectResponse
    {
        $this->validateStepUp($request);
        $this->requireMail();
        [$target, $token] = DB::transaction(function () use ($request, $administrator) {
            $actor = $this->stepUp($request);
            $target = $this->manageableTarget($actor, $administrator);
            abort_unless($target->active, 409);
            $this->audit($request, $actor, $target, 'reset_requested');

            return [$target, Password::broker()->createToken($target)];
        });

        return $this->deliver($target, $token);
    }

    public function revoke(Request $request, string $administrator): RedirectResponse
    {
        $this->validateStepUp($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['all', 'browser', 'device'])],
            'browser' => ['required_if:kind,browser', 'nullable', 'uuid'],
            'device' => ['required_if:kind,device', 'nullable', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($request, $administrator, $data) {
            $actor = $this->stepUp($request);
            $target = $actor->id === $administrator ? $actor : $this->manageableTarget($actor, $administrator);
            match ($data['kind']) {
                'all' => $this->revokeAll($target),
                'browser' => DB::table('platform_browser_sessions')->where('user_id', $target->id)
                    ->where('id', $data['browser'])->whereNull('revoked_at')->update(['revoked_at' => now()]) ?: abort(404),
                'device' => $target->tokens()->whereKey($data['device'])->delete() ?: abort(404),
            };
            $this->audit($request, $actor, $target, 'sessions_revoked', ['kind' => $data['kind']]);
        });

        return $this->success();
    }

    private function platformAccounts()
    {
        $role = Role::findByName('superadmin', 'web');
        $members = DB::table('model_has_roles')->where('model_type', User::class)->where('role_id', $role->id)->select('model_id');

        return User::query()->whereIn(DB::raw('CAST(users.id AS VARCHAR)'), $members)
            ->whereNull('tenant_id')->whereNull('deleted_at');
    }

    private function manageableTarget(User $actor, string $id): User
    {
        $target = $this->platformAccounts()->lockForUpdate()->findOrFail($id);
        abort_if($target->isOwnerMarker() || $actor->id === $target->id, 403);
        abort_unless($actor->isSystemOwner() || !$target->permissions->contains('name', self::DELEGATE), 403);

        return $target;
    }

    private function validateStepUp(Request $request): void
    {
        abort_unless($request->user()->canManagePlatformAdministrators(), 403);
        $request->validate(['current_password' => ['required', 'string', 'max:255'], 'code' => ['required', 'digits:6']]);
    }

    private function stepUp(Request $request): User
    {
        // Serialize management against the single owner before locking actor and target.
        $owner = User::where('system_owner', 1)->whereNull('deleted_at')->where('active', true)->lockForUpdate()->first();
        abort_unless($owner?->isSystemOwner(), 409);
        $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($actor->active && $actor->canManagePlatformAdministrators()
            && $actor->mfa_generation === $request->session()->get('mfa_generation', 0), 403);
        if (!Hash::check($request->input('current_password'), $actor->password)) {
            throw ValidationException::withMessages(['current_password' => __('auth.failed')]);
        }
        if (!$actor->mfa_enabled || blank($actor->mfa_secret)
            || !(new Google2FA())->verifyKey(Crypt::decryptString($actor->mfa_secret), $request->input('code'))) {
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }

        return $actor;
    }

    private function revokeAll(User $target): void
    {
        $target->forceFill([
            'mfa_generation' => $target->mfa_generation + 1,
            'remember_token' => Str::random(60),
        ])->saveOrFail();
        $target->tokens()->delete();
        DB::table('platform_browser_sessions')->where('user_id', $target->id)->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    private function requireMail(): void
    {
        if (parse_url((string) config('app.url'), PHP_URL_SCHEME) !== 'https'
            || !ManagedSmtp::deliveryTransportConfigured()) {
            throw ValidationException::withMessages(['email' => __('platform_admin.mail_unavailable')]);
        }
    }

    private function deliver(User $target, #[\SensitiveParameter] string $token): RedirectResponse
    {
        try {
            Bus::dispatch(new SendAccountRecoveryMail($target->id, $token));
        } catch (\Throwable $error) {
            logger()->warning('Platform administrator email failed', ['exception' => $error::class]);

            return to_route('settings.super-administrators')->with('error', __('platform_admin.mail_failed'));
        }

        return $this->success();
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
    }

    private function audit(Request $request, User $actor, User $target, string $action, array $details = []): void
    {
        DB::table('audit_logs')->insert([
            'id' => Str::uuid(), 'user_id' => $actor->id, 'action' => 'platform_admin.'.$action,
            'model_type' => User::class, 'model_id' => $target->id,
            'new_values' => json_encode($details, JSON_THROW_ON_ERROR), 'ip_address' => $request->ip(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function success(): RedirectResponse
    {
        return to_route('settings.super-administrators')->with('success', __('platform_admin.saved'));
    }
}

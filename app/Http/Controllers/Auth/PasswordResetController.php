<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendAccountRecoveryMail;
use App\Services\Mail\ManagedSmtp;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PasswordResetController extends Controller
{
    // ── Forgot Password ───────────────────────────────────────────────────────

    public function showForgotForm(Request $request)
    {
        return Inertia::render('Auth/ForgotPassword', ['status' => $request->session()->get('status')]);
    }

    public function sendResetLink(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // Always return the same response regardless of whether the email exists
        // to prevent user enumeration.
        if (ManagedSmtp::deliveryTransportConfigured()) {
            Password::sendResetLink(
                ['email' => strtolower($request->input('email')), 'active' => true, 'deleted_at' => null],
                static function (User $user, #[\SensitiveParameter] string $token): void {
                    try {
                        Bus::dispatch(new SendAccountRecoveryMail($user->id, $token));
                    } catch (\Throwable $error) {
                        logger()->warning('Account recovery mail could not be dispatched.', ['exception' => $error::class]);
                    }
                },
            );
        }

        return back()->with('status', __('passwords.sent'));
    }

    // ── Reset Password ────────────────────────────────────────────────────────

    public function showResetForm(Request $request, string $token)
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'string', 'min:10', 'confirmed', function ($attribute, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail(__('validation.max.string', ['attribute' => __('auth.password'), 'max' => 72]));
                }
            }],
        ]);

        $status = DB::transaction(function () use ($request) {
            $email = strtolower($request->input('email'));
            $current = User::where('email', $email)->where('active', true)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            if (!$current) {
                return Password::INVALID_USER;
            }

            return Password::reset(
                $request->only('password', 'password_confirmation', 'token') + ['email' => $email, 'active' => true, 'deleted_at' => null],
                function ($user, string $password) use ($request) {
                    if ($user->isPlatformAdministrator() && mb_strlen($password) < 12) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'password' => __('validation.min.string', ['attribute' => __('auth.password'), 'min' => 12]),
                        ]);
                    }
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                        'mfa_generation' => $user->mfa_generation + 1,
                    ])->saveOrFail();
                    $user->tokens()->delete();

                    if ($user->isPlatformAdministrator()) {
                        DB::table('platform_browser_sessions')->where('user_id', $user->id)->whereNull('revoked_at')
                            ->update(['revoked_at' => now()]);
                        DB::table('audit_logs')->insert([
                            'id' => Str::uuid(), 'user_id' => $user->id, 'model_id' => $user->id,
                            'model_type' => $user::class, 'action' => 'platform_admin.password_reset',
                            'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    event(new PasswordReset($user));
                }
            );
        });

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                             ->with('success', __('passwords.reset'));
        }

        return back()->withErrors(['email' => __($status)]);
    }
}

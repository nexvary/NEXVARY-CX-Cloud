<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PlatformBrowserSession;
use App\Services\EngineeringMfaLease;
use App\Services\RememberedMfaDevice;
use App\Services\TestLoginMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function show(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route($request->session()->get('mfa_pending') ? 'mfa' : 'dashboard');
        }

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): \Illuminate\Http\RedirectResponse
    {
        $provided = $request->input('email');
        $nativeOwner = is_string($provided) && strtolower($provided) === User::NATIVE_OWNER_LOGIN;
        $data = $request->validate([
            'email' => ['required', 'string', 'max:255', ...($nativeOwner ? [] : ['email'])],
            'password' => ['required'],
        ]);

        $credentials = $nativeOwner
            ? ['uses_native_owner_login' => true, 'system_owner' => 1, 'tenant_id' => null]
            : ['email' => strtolower($data['email'])];
        $credentials += ['password' => $data['password'], 'active' => true, 'deleted_at' => null];
        $generation = null;
        if (!Auth::attemptWhen($credentials, function (User $user) use (&$generation, $nativeOwner): bool {
            $generation = $user->tenantAccessGeneration();

            return $generation !== null && (!$nativeOwner || $user->nativeOwnerLogin() !== null);
        })) {
            return back()->withErrors(['email' => __('auth.failed')]);
        }

        $user = Auth::user();

        $request->session()->regenerate(true);
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));
        $request->session()->put('tenant_access_generation', $generation);
        $request->session()->put('mfa_generation', (int) $user->mfa_generation);
        $request->session()->forget(['mfa_verified_generation', 'mfa_pending', 'mfa_pending_secret', 'mfa_recovery_grant', EngineeringMfaLease::SESSION, RememberedMfaDevice::SESSION, TestLoginMfa::SESSION]);

        PlatformBrowserSession::begin($request, $user);
        $window = TestLoginMfa::current($request);
        if ($window !== null && ($user->mfa_enabled || $user->isPlatformAdministrator())) {
            $request->session()->put(TestLoginMfa::SESSION, $window);
            $this->audit($request, 'mfa.test_login_paused');
        } elseif ($user->isPlatformAdministrator() && !$user->mfa_enabled) {
            return redirect()->route('settings.mfa.enroll');
        } elseif ($user->mfa_enabled && !EngineeringMfaLease::reuse($request, $user)
            && !RememberedMfaDevice::reuse($request, $user)) {
            $request->session()->put('mfa_pending', true);
            return redirect()->route('mfa');
        }

        $user->update(['last_login_at' => now()]);
        $this->audit($request, 'login');

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): \Illuminate\Http\RedirectResponse
    {
        // A concurrent request can save the old session again after invalidate().
        \Illuminate\Support\Facades\Cache::put('cid:ended:'.hash('sha256',$request->session()->getId()),true,120);
        $this->audit($request, 'logout');
        PlatformBrowserSession::end($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function audit(Request $request, string $action): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $request->user()->tenant_id,
            'id' => Str::uuid(),
            'user_id' => $request->user()->getKey(),
            'action' => $action,
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EngineeringMfaLease;
use App\Services\RememberedMfaDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class MfaController extends Controller
{
    public function show(Request $request): \Inertia\Response|\Illuminate\Http\RedirectResponse
    {
        if (!$request->session()->get('mfa_pending') && $this->verified($request)) {
            return redirect()->route('dashboard');
        }
        abort_unless($request->session()->get('mfa_pending'), 404);

        return Inertia::render('Auth/Mfa', [
            'canTrustEngineering' => EngineeringMfaLease::eligible($request, $request->user()),
            'canRememberDevice' => RememberedMfaDevice::eligible($request, $request->user()),
        ]);
    }

    public function verify(Request $request): \Illuminate\Http\RedirectResponse
    {
        if (!$request->session()->get('mfa_pending') && $this->verified($request)) {
            return redirect()->route('dashboard');
        }
        abort_unless($request->session()->get('mfa_pending'), 404);
        $request->validate(['code' => ['required', 'string', 'max:30'], 'trust_engineering' => ['sometimes', 'boolean'], 'remember_device' => ['sometimes', 'boolean']]);

        $user  = Auth::user();
        $input = trim($request->input('code'));
        $valid = \App\Services\AccountFactor::verify($user, $input, $recovered);

        if (! $valid) {
            return back()->withErrors(['code' => __('auth.mfa_invalid')]);
        }

        $request->session()->forget(['mfa_pending', 'mfa_recovery_grant', 'mfa_pending_secret']);
        $request->session()->forget([EngineeringMfaLease::SESSION, RememberedMfaDevice::SESSION]);
        if (!$recovered && $request->boolean('trust_engineering') && EngineeringMfaLease::eligible($request, $user)) {
            EngineeringMfaLease::issue($request, $user);
        }
        $request->session()->put('mfa_verified_generation', (int) $user->mfa_generation);
        if ($recovered) {
            $request->session()->put('mfa_recovery_grant', [
                'user_id' => $user->getKey(),
                'secret_version' => hash('sha256', $user->mfa_secret),
                'expires_at' => now()->addMinutes(10)->timestamp,
            ]);
        }
        DB::transaction(function () use ($request, $user, $recovered) {
            if (!$recovered && $request->boolean('remember_device') && RememberedMfaDevice::eligible($request, $user)) {
                RememberedMfaDevice::issue($request, $user);
            }
            $user->update(['last_login_at' => now()]);
            DB::table('audit_logs')->insert([
                'id' => Str::uuid(), 'user_id' => $user->id, 'tenant_id' => $user->tenant_id,
                'action' => 'login', 'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $request->session()->regenerate(true);

        return redirect()->intended(route('dashboard'));
    }

    public function forgetDevices(Request $request): \Illuminate\Http\RedirectResponse
    {
        DB::transaction(fn () => RememberedMfaDevice::forgetAll($request, $request->user()));

        return back();
    }

    private function verified(Request $request): bool
    {
        return $request->user()->mfa_enabled
            && $request->session()->get('mfa_verified_generation') === (int) $request->user()->mfa_generation;
    }
}

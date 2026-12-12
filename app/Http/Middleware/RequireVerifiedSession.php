<?php

namespace App\Http\Middleware;

use App\Services\EngineeringMfaLease;
use App\Services\RememberedMfaDevice;
use App\Services\TestLoginMfa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiedSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $window = $request->session()->get(TestLoginMfa::SESSION);
        if ($window !== null && $window !== TestLoginMfa::current($request)) {
            $request->session()->forget(TestLoginMfa::SESSION);
            $window = null;
            if ($request->user()->mfa_enabled) {
                $request->session()->put('mfa_pending', true);
            }
        }

        $device = $request->session()->get(RememberedMfaDevice::SESSION);
        if ($device !== null && (!$request->isSecure() || !RememberedMfaDevice::active($request->user(), $device))) {
            $request->session()->forget(RememberedMfaDevice::SESSION);
            $request->session()->put('mfa_pending', true);
        }

        $lease = $request->session()->get(EngineeringMfaLease::SESSION);
        if ($lease !== null && ($lease <= now()->timestamp || !EngineeringMfaLease::eligible($request, $request->user()))) {
            $request->session()->forget([EngineeringMfaLease::SESSION, 'mfa_verified_generation']);
            $request->session()->put('mfa_pending', true);
        }
        if ($request->session()->get('mfa_pending')) {
            return redirect()->route('mfa');
        }

        $user = $request->user();
        if ($window === null && $request->session()->has(\Illuminate\Support\Facades\Auth::guard('web')->getName())
            && $user->isPlatformAdministrator() && (!$user->mfa_enabled || blank($user->mfa_secret))
            && !$request->routeIs('settings.mfa.enroll', 'settings.mfa.enable')) {
            return redirect()->route('settings.mfa.enroll');
        }

        return $next($request);
    }
}

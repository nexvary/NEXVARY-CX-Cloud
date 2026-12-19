<?php

namespace App\Http\Middleware;

use App\Services\EngineeringMfaLease;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiedSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $lease = $request->session()->get(EngineeringMfaLease::SESSION);
        if ($lease !== null && ($lease <= now()->timestamp || !EngineeringMfaLease::eligible($request, $request->user()))) {
            $request->session()->forget([EngineeringMfaLease::SESSION, 'mfa_verified_generation']);
            $request->session()->put('mfa_pending', true);
        }
        if ($request->session()->get('mfa_pending')) {
            return redirect()->route('mfa');
        }

        $user = $request->user();
        if ($request->session()->has(\Illuminate\Support\Facades\Auth::guard('web')->getName())
            && $user->isPlatformAdministrator() && (!$user->mfa_enabled || blank($user->mfa_secret))
            && !$request->routeIs('settings.mfa.enroll', 'settings.mfa.enable')) {
            return redirect()->route('settings.mfa.enroll');
        }

        return $next($request);
    }
}

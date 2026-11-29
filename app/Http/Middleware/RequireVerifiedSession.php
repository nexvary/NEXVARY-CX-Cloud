<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiedSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()->active) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new AuthenticationException('Unauthenticated.', ['web']);
        }

        if ($request->session()->get('mfa_pending')) {
            return redirect()->route('mfa');
        }

        return $next($request);
    }
}

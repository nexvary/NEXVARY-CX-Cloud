<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\Middleware\AuthenticateSession;

class AuthenticateBrowserSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        $generation = $request->user()->tenantAccessGeneration();
        if ($generation === null || $generation !== $request->session()->get('tenant_access_generation', 0)) {
            $this->auth->guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new AuthenticationException('Unauthenticated.', ['web']);
        }

        // Only a request authenticated by a persisted web login carries a password binding.
        if ($this->auth->getDefaultDriver() !== 'web' || !$request->hasSession()
            || !$request->session()->has($this->auth->guard('web')->getName())) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}

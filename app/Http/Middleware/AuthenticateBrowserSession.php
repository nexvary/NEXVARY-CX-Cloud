<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

class AuthenticateBrowserSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        // Only a request authenticated by a persisted web login carries a password binding.
        if ($this->auth->getDefaultDriver() !== 'web' || !$request->hasSession()
            || !$request->session()->has($this->auth->guard('web')->getName())) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}

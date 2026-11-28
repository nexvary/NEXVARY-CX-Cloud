<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a personal bearer token with one of the allowed mobile abilities.
 */
class EnsureMobileToken
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $token = $request->user()?->currentAccessToken();
        $abilities = $abilities ?: ['mobile'];
        if (!$request->bearerToken() || !$token instanceof PersonalAccessToken
            || !collect($abilities)->contains(fn (string $ability) => $token->can($ability))) {
            return response()->json([
                'error'   => 'Unauthorized',
                'message' => 'Token does not have the required ability.',
            ], 403);
        }

        return $next($request);
    }
}

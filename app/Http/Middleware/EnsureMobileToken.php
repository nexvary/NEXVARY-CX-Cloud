<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a personal bearer token with one of the allowed mobile abilities.
 */
class EnsureMobileToken
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = $request->user();
        $abilities = $abilities ?: ['mobile'];
        if (!$request->bearerToken() || !$user
            || !collect($abilities)->contains($user->tokenHasExplicitAbility(...))) {
            return response()->json([
                'error'   => 'Unauthorized',
                'message' => 'Token does not have the required ability.',
            ], 403);
        }

        if ($abilities === ['mobile'] && $request->hasHeader('X-CX-Organization')
            && $request->routeIs('mobile.extensions', 'mobile.extensions.*', 'mobile.trunks.*',
                'mobile.ring-groups.*', 'mobile.ivr.*', 'mobile.sip-profiles.*', 'mobile.device-provisions.*',
                'mobile.operator.*', 'mobile.recordings.*', 'mobile.voicemail.*', 'mobile.call-flows.*',
                'mobile.billing.*', 'mobile.sms', 'mobile.sms.*', 'mobile.contacts.*')) {
            $actor = \App\Services\Mobile\OwnerOrganization::scoped($request);
            abort_unless($actor, 403);
            $original = $request->getUserResolver();
            $request->setUserResolver(static fn () => $actor);
            try {
                return $next($request);
            } finally {
                $request->setUserResolver($original);
            }
        }

        return $next($request);
    }
}

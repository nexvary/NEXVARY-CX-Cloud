<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class PhonePreviewDiagnostics
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $id = bin2hex(random_bytes(16));
        $response->headers->set('X-Request-ID', $id);
        $response->headers->set('Cache-Control', 'private, no-store');
        if ($response->isSuccessful()) {
            // Android can cite the last approved preview when SIP setup fails later.
            $format = $request->attributes->get('phone_dial_format');
            if (in_array($format, ['digits', 'e164'], true)) {
                Log::info('phone.preview.approved', [
                    'request_id' => $id, 'status' => $response->getStatusCode(), 'dial_format' => $format,
                ]);
            }

            return $response;
        }

        // Keep exception messages, request values, subscriber IDs and credentials out of diagnostics.
        $status = $response->getStatusCode();
        $reason = match ($status) {
            401 => 'session_invalid',
            403 => $request->attributes->get('phone_preview_failure', 'call_denied'),
            404 => $request->attributes->get('phone_preview_failure', 'preview_unavailable'),
            409 => 'destination_conflict',
            422 => 'invalid_request',
            429 => 'rate_limited',
            default => 'preview_unavailable',
        };
        $response->headers->set('X-Preview-Error', $reason);
        // Before authentication, keep the installation details server-side.
        $diagnosis = $status === 404 ? $request->attributes->get('phone_setup_failure', $reason) : $reason;
        Log::notice('phone.preview.failed', ['request_id' => $id, 'status' => $status, 'reason' => $diagnosis]);

        return $response;
    }
}

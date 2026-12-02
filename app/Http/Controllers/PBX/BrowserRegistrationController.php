<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Cookie;

class BrowserRegistrationController extends Controller
{
    public function show(Request $request): Response
    {
        $this->settings();
        $tenant = $this->tenant($request);

        return Inertia::render('CallCenter/BrowserRegistration', [
            'extensions' => Extension::forTenant($tenant->id)->where('user_id', $request->user()->id)
                ->where('enabled', true)->orderBy('number')->get(['id', 'number']),
        ]);
    }

    public function __invoke(Request $request): JsonResponse
    {
        [$authority, $key] = $this->settings();
        $actor = $request->user();
        $tenant = $this->tenant($request);
        $data = $request->validate(['extension_id' => ['required', 'uuid']]);
        $extension = Extension::forTenant($tenant->id)->where('user_id', $actor->id)->where('enabled', true)
            ->findOrFail($data['extension_id']);
        $realm = $tenant->sipDomain();
        abort_unless(FusionPbxConfigService::validExtensionIdentity($extension->number, $realm), 404);

        $expiry = now()->addMinutes(2);
        $payload = $this->encode(json_encode([
            'aud' => 'nexvary-sip-register',
            'sub' => $actor->id,
            'tenant' => $tenant->id,
            'extension' => $extension->id,
            'user' => $extension->number,
            'realm' => $realm,
            'exp' => $expiry->timestamp,
            'jti' => (string) Str::uuid(),
        ], JSON_THROW_ON_ERROR));
        $signature = $this->encode(hash_hmac('sha256', $payload, $key, true));
        $cookie = new Cookie('__Host-nexvary-rtc', $payload.'.'.$signature, $expiry, '/', null, true, true, false, Cookie::SAMESITE_STRICT);

        return response()->json([
            'socket' => 'wss://'.$authority.'/rtc/register',
            'address' => 'sip:'.$extension->number.'@'.$realm,
            'expires_at' => $expiry->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store')->withCookie($cookie);
    }

    private function settings(): array
    {
        $origin = parse_url((string) config('app.url'));
        $key = config('nexvary.webrtc.registration_signing_key');
        abort_unless(config('nexvary.webrtc.browser_registration')
            && is_string($key) && strlen($key) >= 32
            && ($origin['scheme'] ?? null) === 'https' && !empty($origin['host']), 503);

        return [$origin['host'].(isset($origin['port']) ? ':'.$origin['port'] : ''), $key];
    }

    private function tenant(Request $request): Tenant
    {
        $tenantId = $request->user()->tenant_id;
        abort_unless(Str::isUuid($tenantId ?? ''), 404);

        return Tenant::query()->where('status', 'active')->findOrFail($tenantId);
    }

    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}

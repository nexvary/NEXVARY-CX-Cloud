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
        $id = (string) Str::uuid();
        $calls = (bool) config('nexvary.webrtc.browser_calling');
        $receives = $calls && config('nexvary.webrtc.browser_receiving');
        $payload = $this->encode(json_encode([
            'aud' => 'nexvary-sip-register',
            'sub' => $actor->id,
            'tenant' => $tenant->id,
            'extension' => $extension->id,
            'user' => $extension->number,
            'realm' => $realm,
            'exp' => $expiry->timestamp,
            'jti' => $id,
            'calls' => $calls,
            'receives' => $receives,
        ], JSON_THROW_ON_ERROR));
        $signature = $this->encode(hash_hmac('sha256', $payload, $key, true));
        $cookie = new Cookie('__Host-nexvary-rtc', $payload.'.'.$signature, $expiry, '/', null, true, true, false, Cookie::SAMESITE_STRICT);

        return response()->json([
            'socket' => 'wss://'.$authority.'/rtc/register',
            'address' => 'sip:'.$extension->number.'@'.$realm,
            'expires_at' => $expiry->toIso8601String(),
            'ice_servers' => $this->iceServers($expiry->timestamp, $id),
            'calls_enabled' => $calls,
            'incoming_enabled' => $receives,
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

    private function iceServers(int $expiry, string $id): array
    {
        $url = config('nexvary.webrtc.turn');
        $secret = config('nexvary.webrtc.turn_rest_secret');
        $pattern = '~\A(turns?):(?:[a-zA-Z0-9][a-zA-Z0-9.-]*|\[[a-fA-F0-9:]+\])(?::([0-9]{1,5}))?(?:\?transport=(udp|tcp))?\z~';
        if (!is_string($secret) || strlen($secret) < 32 || !is_string($url) || !preg_match($pattern, $url, $parts)
            || (isset($parts[2]) && $parts[2] !== '' && ((int) $parts[2] < 1 || (int) $parts[2] > 65535))
            || ($parts[1] === 'turns' && ($parts[3] ?? null) === 'udp')) {
            return [];
        }
        $username = "{$expiry}:{$id}";

        return [[
            'urls' => [$url],
            'username' => $username,
            'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true)),
        ]];
    }
}

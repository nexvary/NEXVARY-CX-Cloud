<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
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
            'callQuality' => (bool) config('nexvary.webrtc.call_quality'),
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
        Cache::put($this->sessionCacheKey($id), $request->session()->getId(), $expiry);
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

    public function active(Request $request): HttpResponse
    {
        [, $key] = $this->settings();
        $claims = $this->verifiedClaims($request->bearerToken(), $key);

        $sessionId = Cache::get($this->sessionCacheKey($claims['jti']));
        abort_unless(is_string($sessionId) && $sessionId !== '', 403);
        $user = User::query()->where('tenant_id', $claims['tenant'])->find($claims['sub']);
        abort_unless($user, 403);
        self::verifySession($sessionId, $user);

        $tenant = Tenant::query()->find($claims['tenant']);
        abort_unless($tenant?->sipDomain() === $claims['realm'] && Extension::forTenant($claims['tenant'])
            ->where('user_id', $claims['sub'])->where('number', $claims['user'])
            ->where('enabled', true)->whereKey($claims['extension'])->exists(), 403);

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    public static function verifySession(string $sessionId, User $user): void
    {
        abort_if(Cache::has('cid:ended:'.hash('sha256',$sessionId)),403);
        $tenantGeneration = $user?->tenantAccessGeneration();
        abort_if($tenantGeneration === null, 403);

        $session = clone Session::driver();
        $session->flush();
        $session->setId($sessionId);
        $session->start();
        if ($session->has('platform_browser_session')) {
            abort_unless(\Illuminate\Support\Facades\DB::table('platform_browser_sessions')
                ->where('id',$session->get('platform_browser_session'))->where('user_id',$user->id)
                ->where('generation',$user->mfa_generation)->whereNull('revoked_at')
                ->where('last_seen_at','>',now()->subMinutes(\App\Services\PlatformBrowserSession::idleMinutes()))->exists(),403);
        }
        $guard = Auth::guard('web');
        $passwordBinding = $session->get('password_hash_web');
        abort_unless($session->get($guard->getName()) === $user->getKey()
            && !$session->get('mfa_pending')
            && $session->get('tenant_access_generation') === $tenantGeneration
            && $session->get('mfa_generation') === (int) $user->mfa_generation
            && is_string($passwordBinding) && hash_equals($guard->hashPasswordForCookie($user->getAuthPassword()), $passwordBinding), 403);
    }

    private function verifiedClaims(?string $token, string $key): array
    {
        abort_unless(is_string($token) && preg_match('~\A([A-Za-z0-9_-]{1,2048})\.([A-Za-z0-9_-]{43})\z~', $token, $matches), 401);
        [, $body, $signature] = $matches;
        abort_unless(hash_equals($this->encode(hash_hmac('sha256', $body, $key, true)), $signature), 401);
        $decoded = base64_decode(strtr($body, '-_', '+/'), true);
        $claims = $decoded === false ? null : json_decode($decoded, true, 8);
        $now = now()->timestamp;
        abort_unless(is_array($claims) && ($claims['aud'] ?? null) === 'nexvary-sip-register'
            && is_int($claims['exp'] ?? null) && $claims['exp'] > $now && $claims['exp'] <= $now + 120
            && is_string($claims['realm'] ?? null) && is_string($claims['user'] ?? null), 401);
        foreach (['jti', 'sub', 'tenant', 'extension'] as $claim) {
            abort_unless(Str::isUuid($claims[$claim] ?? ''), 401);
        }

        return $claims;
    }

    private function sessionCacheKey(string $grant): string
    {
        return 'rtc:web-session:'.$grant;
    }

    public static function configured(): bool
    {
        $origin = parse_url((string) config('app.url'));
        $key = config('nexvary.webrtc.registration_signing_key');

        return (bool) config('nexvary.webrtc.browser_registration') && is_string($key)
            && strlen($key) >= 32 && ($origin['scheme'] ?? null) === 'https' && !empty($origin['host']);
    }

    private function settings(): array
    {
        abort_unless(self::configured(), 503);
        $origin = parse_url((string) config('app.url'));

        return [$origin['host'].(isset($origin['port']) ? ':'.$origin['port'] : ''), config('nexvary.webrtc.registration_signing_key')];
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

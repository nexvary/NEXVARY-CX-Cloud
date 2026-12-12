<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Mail\AddressChallenge;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class VerifyEmailController extends Controller
{
    private const LIFE = 300;
    private const MAX_FAILURES = 5;

    private function authenticate(Request $request, string $tenant): string
    {
        abort_unless(config('nexvary.verify_email'), 404);
        abort_unless($request->isSecure() && !$request->query->count() && $request->isJson() && $request->expectsJson(), 400);
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[0-9a-f]{64}\z/', $token), 401);
        $digest = DB::table('organization_settings')->where('key', 'verify.email.v1.'.$tenant)->value('value');
        abort_unless(is_string($digest) && hash_equals($digest, hash('sha256', $token))
            && Tenant::query()->whereKey($tenant)->where('status', 'active')->exists(), 401);

        return $digest;
    }

    private function scope(Request $request, string $tenant): array
    {
        $digest = $this->authenticate($request, $tenant);
        $input = $request->validate([
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'purpose' => ['required', 'string', 'in:contact,signup'],
            'language' => ['sometimes', 'in:ar,en'],
        ]);
        $address = hash_hmac('sha256', $tenant.'|'.strtolower($input['email']), config('app.key'));
        $scope = hash_hmac('sha256', $address.'|'.$input['email'].'|'.$input['purpose'].'|'.$digest, config('app.key'));

        return [$input, 'verify-email:'.$scope, $address];
    }

    private function proof(string $scope, string $id, string $code): string
    {
        return hash_hmac('sha256', $scope.'|'.$id.'|'.$code, config('app.key'));
    }

    public function issue(Request $request, string $tenant): JsonResponse
    {
        [$data, $scope, $address] = $this->scope($request, $tenant);
        abort_unless(config('mail.default') === 'smtp' && config('mail.mailers.smtp.transport') === 'smtp'
            && filled(config('mail.mailers.smtp.host')), 503);
        abort_if(RateLimiter::hit('verify:tenant:'.$tenant, 60) > 20, 429);
        abort_unless(Cache::add('verify:resend:'.$address, true, 60), 429);
        abort_if(RateLimiter::hit('verify:hour:'.$address, 3600) > 5, 429);

        $id = (string) Str::uuid();
        $code = sprintf('%06d', random_int(0, 999999));
        $expires = now()->timestamp + self::LIFE;
        $result = Cache::lock($scope.':mutex', 30)->get(function () use ($scope, $data, $id, $code, $expires) {
            Cache::forget($scope);
            try {
                Mail::to($data['email'])->send(new AddressChallenge($code, $data['purpose'], ($data['language'] ?? 'en') === 'ar'));
            } catch (\Throwable) {
                return false;
            }

            return Cache::put($scope, ['proof' => $this->proof($scope, $id, $code), 'attempts' => 0,
                'expires' => $expires, 'id' => $id], self::LIFE);
        });
        abort_unless($result, 503);

        return response()->json(['challenge_id' => $id, 'expires_at' => $expires], 202)->header('Cache-Control', 'no-store');
    }

    public function confirm(Request $request, string $tenant): JsonResponse
    {
        [, $scope] = $this->scope($request, $tenant);
        $data = $request->validate(['challenge_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]);
        abort_if(RateLimiter::hit('verify:confirm:'.$tenant, 60) > 100, 429);
        $valid = Cache::lock($scope.':mutex', 10)->get(function () use ($scope, $data) {
            $challenge = Cache::get($scope);
            if (!$challenge || $challenge['expires'] <= now()->timestamp || $challenge['id'] !== $data['challenge_id']) {
                return false;
            }
            $matches = hash_equals($challenge['proof'], $this->proof($scope, $challenge['id'], $data['code']));
            if ($matches || ++$challenge['attempts'] >= self::MAX_FAILURES) {
                return Cache::forget($scope) && $matches;
            }
            if (!Cache::put($scope, $challenge, max(1, $challenge['expires'] - now()->timestamp))) {
                Cache::forget($scope);
            }

            return false;
        });

        return response()->json(['verified' => (bool) $valid], $valid ? 200 : 422)->header('Cache-Control', 'no-store');
    }
}

<?php

namespace App\Http\Controllers\API;

use App\Models\CallFreeze;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Billing\OutboundBillingLimits;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\OutboundAdmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class PhoneController
{
    private function reply(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    private function tenant(Request $request): Tenant
    {
        $id = config('nexvary.phone_tenant');
        abort_unless($request->isSecure() && is_string($id) && Str::isUuid($id), 404);

        return Tenant::where('status', 'active')->findOrFail($id);
    }

    private function lines(Tenant $tenant)
    {
        return Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true);
    }

    private function binding(Extension $line): string
    {
        return hash_hmac('sha256', implode('|', [
            $line->tenant_id, $line->id, $line->number, $line->user_id, $line->sip_password,
        ]), config('app.key'));
    }

    private function identity(Request $request): array
    {
        $tenant = $this->tenant($request);
        $key = 'cx-phone:'.hash('sha256', (string) $request->bearerToken());
        $session = Cache::get($key);
        abort_unless(is_array($session) && $session['tenant'] === $tenant->id, 401);
        $line = $this->lines($tenant)->find($session['line']);
        abort_unless($line && hash_equals($session['binding'], $this->binding($line))
            && $tenant->sipDomain() === $session['realm'], 401);

        return [$tenant, $line, $key];
    }

    public function login(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        abort_unless($request->isJson() && ! $request->query->count(), 400);
        $data = $request->validate(['number' => ['required', 'string', 'regex:/^[0-9]{1,20}$/D'],
            'password' => ['required', 'string', 'min:8', 'max:128']]);
        $bucket = 'phone-fail:'.$tenant->id.':'.$data['number'];
        abort_if(RateLimiter::tooManyAttempts($bucket, 6), 429);
        $line = $this->lines($tenant)->where('number', $data['number'])->first();
        if (! hash_equals($line?->sip_password ?? '', hash('sha256', $data['password']))) {
            RateLimiter::hit($bucket, 300);
            abort(401);
        }
        $realm = $tenant->sipDomain();
        abort_unless(FusionPbxConfigService::validExtensionIdentity($line->number, $realm), 409);
        $token = bin2hex(random_bytes(32));
        $until = now()->addDays(30);
        Cache::put('cx-phone:'.hash('sha256', $token), [
            'tenant' => $tenant->id, 'line' => $line->id, 'realm' => $realm, 'binding' => $this->binding($line),
        ], $until);

        return $this->reply(['token' => $token, 'realm' => $realm, 'id' => $line->id,
            'name' => $line->description ?? '', 'expires' => $until->timestamp]);
    }

    public function logout(Request $request): JsonResponse
    {
        [, , $key] = $this->identity($request);
        Cache::forget($key);

        return $this->reply(['ok' => true]);
    }

    public function phoneDirectory(Request $request, FreeSwitchService $switch): JsonResponse
    {
        [$tenant] = $this->identity($request);
        $numbers = Cache::remember('phone-presence:'.$tenant->id, 10,
            fn () => $switch->tenantRegistrationNumbers($tenant->sipDomain()));
        $lines = $this->lines($tenant)->orderBy('number')->get(['id', 'number', 'description'])
            ->filter(fn ($line) => preg_match('/^[0-9]{1,20}$/D', $line->number))
            ->map(fn ($line) => ['id' => $line->id, 'number' => $line->number, 'name' => $line->description ?? '',
                'online' => $numbers === null ? null : in_array($line->number, $numbers, true)])->values();

        return $this->reply(['lines' => $lines]);
    }

    // Advisory only. The switch retains its own admission, freeze and spending checks.
    public function preview(Request $request, OutboundBillingLimits $limits): JsonResponse
    {
        [$tenant, $me] = $this->identity($request);
        $data = $request->validate(['number' => ['required', 'string', 'max:20'], 'mode' => 'required|in:internal,external']);
        $number = $data['number'];
        if ($data['mode'] === 'internal') {
            abort_unless(preg_match('/^[0-9]{1,20}$/D', $number), 422);
            $peer = $this->lines($tenant)->where('number', $number)->where('forward_enabled', false)->firstOrFail();
            abort_if($peer->is($me) || ! empty($peer->follow_me_destinations), 409);

            return $this->reply(['target' => $number, 'label' => $peer->description ?? '', 'id' => $peer->id]);
        }
        abort_unless(preg_match('/^\+[1-9][0-9]{6,14}$/D', $number), 422);
        abort_if($this->lines($tenant)->where('number', $number)->exists(), 409);
        $freeze = CallFreeze::active()->where('tenant_id', $tenant->id)->get();
        abort_if($freeze->contains('scope', 'tenant')
            || in_array($me->number, $limits->forTenant($tenant->id)['blocked'] ?? [], true), 403);
        $policy = $tenant->settings[OutboundAdmission::POLICY] ?? [];
        $digits = substr($number, 1);
        abort_if(Str::startsWith($digits, $policy['denied_prefixes'] ?? [])
            || (! empty($policy['allowed_prefixes']) && ! Str::startsWith($digits, $policy['allowed_prefixes'])), 403);
        foreach (OutboundRoute::forTenant($tenant->id)->where('enabled', true)->orderBy('priority')->orderBy('id')->get() as $route) {
            $match = @preg_match('/(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)\A(?:'.$route->dial_pattern.')\z/D', $number, $parts);
            if ($match === 0) {
                continue;
            }
            abort_unless($match === 1 && $route->trunk_id
                && ! $freeze->where('scope', 'gateway')->contains('trunk_id', $route->trunk_id)
                && in_array(($route->trunk_prefix ?? '').($parts[1] ?? $number), [$digits, $number], true), 403);
            if ($route->allowed_roles) {
                $user = User::where('tenant_id', $tenant->id)->whereKey($me->user_id)
                    ->where('active', true)->whereNull('deleted_at')->first();
                abort_unless($user?->hasAnyRole($route->allowed_roles), 403);
            }
            $trunk = Trunk::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true)->findOrFail($route->trunk_id);

            return $this->reply(['target' => $number, 'label' => $trunk->name, 'id' => $trunk->id]);
        }
        abort(404);
    }

    private function participants(Request $request, string $peer): array
    {
        [$tenant, $me] = $this->identity($request);
        abort_if($peer === $me->id, 422);

        return [$tenant, $me, $this->lines($tenant)->findOrFail($peer)];
    }

    public function history(Request $request, string $peer): JsonResponse
    {
        [$tenant, $me, $other] = $this->participants($request, $peer);
        $request->validate(['before' => 'sometimes|integer|min:1']);
        $ids = [$me->id, $other->id];
        $messages = DB::table('phone_messages')->where('tenant_id', $tenant->id)
            ->whereIn('sender', $ids)->whereIn('recipient', $ids)
            ->when($request->before, fn ($query, $before) => $query->where('id', '<', $before))
            ->selectRaw('id, sender, body, created_at, photo is not null as has_photo')
            ->orderByDesc('id')->limit(50)->get()->reverse()->values()
            ->map(fn ($row) => ['id' => $row->id, 'mine' => $row->sender === $me->id, 'photo' => (bool) $row->has_photo,
                'text' => Crypt::decryptString($row->body), 'time' => $row->created_at]);

        return $this->reply(['messages' => $messages]);
    }

    public function send(Request $request, string $peer): JsonResponse
    {
        [$tenant, $me, $other] = $this->participants($request, $peer);
        abort_unless($request->isJson() && ! $request->query->count(), 400);
        $data = $request->validate(['nonce' => 'required|uuid', 'text' => 'nullable|string|max:4000',
            'photo' => 'nullable|string|max:700000']);
        $text = trim($data['text'] ?? '');
        $photo = $data['photo'] ?? null;
        abort_if($text === '' && ! $photo, 422);
        if ($photo !== null) {
            $bytes = base64_decode($photo, true);
            $info = $bytes ? @getimagesizefromstring($bytes) : false;
            abort_unless($info && $info[2] === IMAGETYPE_JPEG && max($info[0], $info[1]) <= 1600, 422);
            $image = @imagecreatefromstring($bytes);
            abort_unless($image, 422);
            ob_start();
            imagejpeg($image, null, 85);
            $photo = base64_encode(ob_get_clean());
            abort_if(strlen($photo) > 900000, 422);
        }
        $identity = ['tenant_id' => $tenant->id, 'sender' => $me->id, 'nonce' => $data['nonce']];
        DB::table('phone_messages')->insertOrIgnore($identity + [
            'recipient' => $other->id, 'body' => Crypt::encryptString($text),
            'photo' => $photo ? Crypt::encryptString($photo) : null, 'created_at' => now(),
        ]);
        $row = DB::table('phone_messages')->where($identity)->first();
        abort_unless($row && $row->recipient === $other->id && Crypt::decryptString($row->body) === $text
            && ($row->photo ? Crypt::decryptString($row->photo) : null) === $photo, 409);

        return $this->reply(['id' => $row->id]);
    }

    public function photo(Request $request, string $message): JsonResponse
    {
        [$tenant, $me] = $this->identity($request);
        $photo = DB::table('phone_messages')->where('tenant_id', $tenant->id)->where('id', $message)
            ->where(fn ($query) => $query->where('sender', $me->id)->orWhere('recipient', $me->id))->value('photo');
        abort_unless($photo, 404);

        return $this->reply(['photo' => Crypt::decryptString($photo)]);
    }
}

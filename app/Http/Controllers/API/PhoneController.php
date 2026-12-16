<?php

namespace App\Http\Controllers\API;

use App\Models\CallFreeze;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\NumberTranslation;
use App\Models\OutboundRoute;
use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Billing\OutboundBillingLimits;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\OutboundDestination;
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

    private const SETTING = 'platform.phone.organization.v1';

    public static function organization(): ?string
    {
        if (filled($id = config('nexvary.phone_tenant'))) {
            return $id;
        }
        $value = DB::table('organization_settings')->where('key', self::SETTING)->value('value');

        return $value ? Crypt::decryptString($value) : null;
    }

    public function selectOrganization(Request $request): JsonResponse
    {
        $owner = $request->user();
        abort_unless($request->isSecure() && $owner->isSystemOwner()
            && $owner->mfa_enabled && blank(config('nexvary.phone_tenant')), 403);
        \App\Services\PBX\PbxMode::requireLocalManagement();
        $data = $request->validate([
            'organization' => ['present', 'nullable', 'uuid'],
            'password' => ['required', 'string', 'current_password'],
            'code' => ['required', 'string', 'max:30'],
        ]);
        DB::transaction(function () use ($data, $owner, $request) {
            $current = User::query()->lockForUpdate()->findOrFail($owner->id);
            abort_unless($current->active && $current->isSystemOwner()
                && hash_equals($current->password, $owner->password)
                && $current->mfa_generation === $request->session()->get('mfa_generation', 0), 403);
            $id = $data['organization'];
            if ($id !== null) {
                $id = Tenant::where('status', 'active')->findOrFail($id)->id;
            }
            if (!\App\Services\AccountFactor::verify($current, $data['code'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
            }
            if ($id === null) {
                DB::table('organization_settings')->where('key', self::SETTING)->delete();
            } else {
                DB::table('organization_settings')->upsert([[
                    'id' => Str::uuid(), 'key' => self::SETTING, 'group' => 'phone', 'type' => 'encrypted',
                    'value' => Crypt::encryptString($id), 'created_at' => now(), 'updated_at' => now(),
                ]], ['key'], ['value', 'updated_at']);
            }
            DB::table('audit_logs')->insert([
                'id' => Str::uuid(), 'user_id' => $owner->id, 'action' => 'phone.organization.changed',
                'model_type' => 'phone', 'new_values' => json_encode(['organization' => $id], JSON_THROW_ON_ERROR),
                'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return $this->reply(['saved' => true]);
    }

    private function tenant(Request $request): Tenant
    {
        if (!$request->isSecure()) {
            $request->attributes->set('phone_setup_failure', 'https_required');
            abort(404);
        }
        $id = self::organization();
        if (!is_string($id) || !Str::isUuid($id)) {
            $request->attributes->set('phone_setup_failure', 'organization_unconfigured');
            abort(404);
        }
        $tenant = Tenant::where('status', 'active')->find($id);
        if (!$tenant) {
            $request->attributes->set('phone_setup_failure', 'organization_unavailable');
            abort(404);
        }

        return $tenant;
    }

    private function lines(Tenant $tenant)
    {
        return Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhereIn('user_id',
                User::where('tenant_id', $tenant->id)->where('active', true)->whereNull('deleted_at')->select('id')));
    }

    public static function lineBinding(Extension $line): string
    {
        return hash_hmac('sha256', implode('|', [
            $line->tenant_id, $line->id, $line->number, $line->user_id, $line->sip_password,
        ]), config('app.key'));
    }

    private function inboxScope(Extension $line): string
    {
        // Assigned users keep history across password changes. On shared lines
        // the only available boundary is rotation of the SIP credential.
        return $line->phoneScope();
    }

    public function calls(Request $request): JsonResponse
    {
        [$tenant, $me] = $this->identity($request);
        $request->validate(['page' => 'sometimes|integer|min:1|max:10000']);
        $scope = $me->phoneScope();
        $rows = \App\Models\CallRecord::forTenant($tenant->id)->whereNotNull('ended_at')
            ->where(function ($q) use ($me, $scope) {
                $q->where('phone_origin', $scope)->orWhere('phone_recipient', $scope);
                // Legacy CDRs have no privacy or owner snapshot. Only use the
                // stable extension ID after its last change, never a number join.
                if ($me->updated_at) {
                    $q->orWhere(fn ($old) => $old->whereNull('phone_private')
                        ->where('extension_id', $me->id)->where('started_at', '>=', $me->updated_at));
                }
            })->orderByDesc('started_at')->orderByDesc('id')->simplePaginate(50, [
                'id', 'uuid', 'direction', 'started_at', 'answered_at', 'duration_seconds', 'billable_seconds',
                'phone_origin', 'phone_recipient', 'phone_private', 'caller_id_number', 'caller_id_name',
                'destination_number', 'hangup_cause',
            ]);
        $outbound = collect($rows->items())->filter(fn ($row)=>$row->phone_origin===$scope
            && !$row->phone_recipient && $row->direction==='outbound' && Str::isUuid($row->uuid))->pluck('uuid');
        $decisions = DB::table('caller_identity_decisions')->where('tenant_id',$tenant->id)
            ->where('line',$me->id)->whereIn('call_id',$outbound)->get(['call_id','privacy','requested'])->keyBy('call_id');
        $items = [];
        foreach ($rows as $row) {
            $out = $row->phone_origin === $scope || ($row->phone_private === null && $row->direction === 'outbound');
            $internal = $row->direction === 'internal' || ($row->phone_origin && $row->phone_recipient);
            $number = $out ? $row->destination_number : $row->caller_id_number;
            $pattern = $internal ? '/^[0-9]{1,20}$/D' : '/^\+?[1-9][0-9]{6,14}$/D';
            if ((!$out && $row->phone_private !== false) || !preg_match($pattern, (string) $number)) {
                $number = null;
            }
            $cause = in_array($row->hangup_cause, ['NORMAL_CLEARING', 'NO_ANSWER', 'USER_BUSY', 'CALL_REJECTED',
                'ORIGINATOR_CANCEL', 'NO_USER_RESPONSE', 'USER_NOT_REGISTERED', 'NORMAL_TEMPORARY_FAILURE',
                'UNALLOCATED_NUMBER', 'SUBSCRIBER_ABSENT', 'RECOVERY_ON_TIMER_EXPIRE', 'ALLOTTED_TIMEOUT',
                'NETWORK_OUT_OF_ORDER', 'GATEWAY_DOWN', 'INVALID_GATEWAY'], true) ? $row->hangup_cause : null;
            $status = $row->answered_at ? 'answered' : (!$out && in_array($cause, [
                'NO_ANSWER', 'NO_USER_RESPONSE', 'ORIGINATOR_CANCEL', 'NORMAL_CLEARING', 'USER_BUSY',
            ], true) ? 'missed' : 'failed');
            $decision = $out && !$internal && $row->phone_origin===$scope ? $decisions->get($row->uuid) : null;
            $review = $decision ? ['privateRequested'=>(bool)$decision->privacy,
                'choice'=>in_array($decision->requested,['default','company','route','extension'],true)
                    ? $decision->requested : 'selected'] : [];
            $items[] = $review + ['id' => $row->id, 'outgoing' => $out, 'internal' => $internal,
                'number' => $number, 'name' => $number && !$out && !$internal ? $row->caller_id_name : null,
                'status' => $status, 'cause' => $cause, 'time' => $row->started_at->timestamp,
                'duration' => $row->duration_seconds, 'talk' => $row->billable_seconds];
        }

        return $this->reply(['calls' => $items, 'more' => $rows->hasMorePages()]);
    }

    private function identity(Request $request): array
    {
        $tenant = $this->tenant($request);
        $key = 'cx-phone:'.hash('sha256', (string) $request->bearerToken());
        $session = Cache::get($key);
        abort_unless(is_array($session) && $session['tenant'] === $tenant->id
            && ($session['generation'] ?? null) === (int) $tenant->access_generation
            && ($session['expires'] ?? 0) > now()->timestamp, 401);
        $line = $this->lines($tenant)->find($session['line']);
        abort_unless($line && hash_equals($session['binding'], self::lineBinding($line))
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
        $tlsPort = (int) config('nexvary.freeswitch.tls_port', 5061);
        abort_unless($tlsPort >= 1024 && $tlsPort <= 65535, 503);
        $token = bin2hex(random_bytes(32));
        $until = now()->addDays(30);
        abort_unless(Cache::put('cx-phone:'.hash('sha256', $token), [
            'tenant' => $tenant->id, 'line' => $line->id, 'realm' => $realm, 'binding' => self::lineBinding($line),
            'generation' => (int) $tenant->access_generation, 'expires' => $until->timestamp,
        ], $until), 503);

        return $this->reply(['token' => $token, 'tlsPort' => $tlsPort, 'realm' => $realm, 'id' => $line->id,
            'name' => $line->description ?? '', 'expires' => $until->timestamp]);
    }

    public function logout(Request $request): JsonResponse
    {
        [, , $key] = $this->identity($request);
        abort_unless(Cache::forget($key), 503);

        return $this->reply(['ok' => true]);
    }

    public function phoneDirectory(Request $request, FreeSwitchService $switch): JsonResponse
    {
        [$tenant, $me] = $this->identity($request);
        $scope = $this->inboxScope($me);
        $recent = DB::table('phone_messages')->where('tenant_id', $tenant->id)
            ->where('sender', $me->id)->where('sender_scope', $scope)
            ->selectRaw('recipient_scope as peer, max(id) as latest')->groupBy('recipient_scope')
            ->unionAll(DB::table('phone_messages')->where('tenant_id', $tenant->id)
                ->where('recipient', $me->id)->where('recipient_scope', $scope)
                ->selectRaw('sender_scope as peer, max(id) as latest')->groupBy('sender_scope'))
            ->get()->groupBy('peer')->map(fn ($rows) => $rows->max('latest'));
        $numbers = Cache::remember('phone-presence:'.$tenant->id, 10,
            fn () => $switch->tenantRegistrationNumbers($tenant->sipDomain()));
        $lines = $this->lines($tenant)->orderBy('number')->get(['id', 'number', 'description', 'tenant_id', 'user_id', 'sip_password'])
            ->filter(fn ($line) => preg_match('/^[0-9]{1,20}$/D', $line->number))
            ->map(fn ($line) => ['id' => $line->id, 'number' => $line->number, 'name' => $line->description ?? '',
                'latest' => $recent->get($this->inboxScope($line)),
                'online' => $numbers === null ? null : in_array($line->number, $numbers, true)])->values();

        return $this->reply(['lines' => $lines]);
    }

    // Advisory only. The switch retains its own admission, freeze and spending checks.
    public function preview(Request $request, OutboundBillingLimits $limits): JsonResponse
    {
        [$tenant, $me, $session] = $this->identity($request);

        return $this->reviewLine($request, $limits, $tenant, $me, $session);
    }

    public function identities(Request $request): JsonResponse
    {
        [$tenant, $me] = $this->identity($request);

        return $this->reply(\App\Services\Identity\Review::options($tenant, $me));
    }

    public function browserOptions(Request $request): JsonResponse
    {
        abort_unless(config('nexvary.webrtc.browser_calling'), 403);
        $request->validate(['line'=>'required|uuid']);
        $tenant = Tenant::where('status', 'active')->findOrFail($request->user()->tenant_id);
        $line = $this->lines($tenant)->where('user_id', $request->user()->id)->findOrFail($request->input('line'));

        return $this->reply(\App\Services\Identity\Review::options($tenant, $line));
    }

    public function browserReview(Request $request, OutboundBillingLimits $limits): JsonResponse
    {
        abort_unless(config('nexvary.webrtc.browser_calling'), 403);
        $request->validate(['line'=>'required|uuid', 'identity'=>'required|string|max:36', 'mode'=>'required|in:external']);
        $tenant = Tenant::where('status', 'active')->findOrFail($request->user()->tenant_id);
        $line = $this->lines($tenant)->where('user_id', $request->user()->id)->findOrFail($request->input('line'));

        return $this->reviewLine($request, $limits, $tenant, $line,
            \App\Services\Identity\Review::browserBinding($request->user(), $request->session()->getId()));
    }

    private function reviewLine(Request $request, OutboundBillingLimits $limits, Tenant $tenant, Extension $me, array|string $session): JsonResponse
    {
        $request->validate(['identity'=>'sometimes|required|string|max:36']);
        abort_if($request->has('identity') && ($request->input('mode') !== 'external' || $request->json('flexible') !== true), 422);
        $data = $request->validate(['number' => ['required', 'string', 'max:20'], 'mode' => 'required|in:internal,external', 'privacy' => 'sometimes|boolean']);
        $number = $data['number'];
        if ($data['mode'] === 'internal') {
            abort_unless(preg_match('/^[0-9]{1,20}$/D', $number), 422);
            $peer = $this->lines($tenant)->where('number', $number)->where('forward_enabled', false)->first();
            if (! $peer) {
                $request->attributes->set('phone_preview_failure', 'extension_unavailable');
                abort(404);
            }
            abort_if($peer->is($me) || ! empty($peer->follow_me_destinations), 409);

            return $this->reply(['target' => $number, 'label' => $peer->description ?? '', 'id' => $peer->id]);
        }
        $flexible = $request->json('flexible') === true;
        abort_unless(preg_match('/^\+?[1-9][0-9]{6,14}$/D', $number)
            && ($flexible || str_starts_with($number, '+')), 422);
        $freeze = CallFreeze::active()->where('tenant_id', $tenant->id)->get();
        abort_if($freeze->contains('scope', 'tenant')
            || in_array($me->number, $limits->forTenant($tenant->id)['blocked'] ?? [], true), 403);
        $policy = $tenant->settings[OutboundAdmission::POLICY] ?? [];
        $digits = ltrim($number, '+');
        abort_if(Str::startsWith($digits, $policy['denied_prefixes'] ?? [])
            || (! empty($policy['allowed_prefixes']) && ! Str::startsWith($digits, $policy['allowed_prefixes'])), 403);
        $routes = OutboundRoute::forTenant($tenant->id)->where('enabled', true)->orderBy('priority')->orderBy('id')->get();
        $translations = NumberTranslation::forTenant($tenant->id)->where('enabled', true)
            ->whereIn('direction', ['outbound', 'both'])->orderBy('priority')->orderBy('id')->get();
        // Keep E.164 first even for numeric input. A denial on that route must
        // never be retried on a less restrictive route. Older clients dial target.
        $representations = ['+'.$digits, $digits];
        foreach ($flexible ? $representations : [$number] as $dial) {
            $destination = OutboundDestination::translate($dial, $translations);
            abort_unless(in_array($destination, $representations, true), 403);
            $local = array_unique([$dial, $destination]);
            abort_if(Extension::forTenant($tenant->id)->whereIn('number', $local)->exists()
                || RingGroup::forTenant($tenant->id)->whereIn('extension', $local)->exists()
                || CallQueue::forTenant($tenant->id)->whereIn('extension', $local)->exists(), 409);
            foreach ($routes as $route) {
                $match = @preg_match('/(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)\A(?:'.$route->dial_pattern.')\z/D', $destination, $parts, PREG_UNMATCHED_AS_NULL);
                if ($match === 0) {
                    continue;
                }
                abort_unless($match === 1 && $route->trunk_id
                    && ! $freeze->where('scope', 'gateway')->contains('trunk_id', $route->trunk_id)
                    && in_array(($route->trunk_prefix ?? '').(array_key_exists(1, $parts) ? $parts[1] : $destination), $representations, true), 403);
                abort_unless($route->allowsLineRole($me), 403);
                $trunk = Trunk::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true)->find($route->trunk_id);
                if (! $trunk) {
                    $request->attributes->set('phone_preview_failure', 'gateway_unavailable');
                    abort(404);
                }

                $private = $request->boolean('privacy');
                $identity = \App\Services\PBX\CallerPrivacy::decision($tenant, $trunk, $route, $me, $destination, $private);
                if (isset($identity['error'])) {
                    $request->attributes->set('phone_preview_failure', $identity['error']);
                    abort(403);
                }
                $quote = ['target' => $number, 'label' => $trunk->name, 'id' => $trunk->id];

                if ($private) {
                    $quote['privacy'] = true;
                }
                if ($flexible) {
                    $estimate = app(\App\Services\Billing\RatingEngine::class)->firstMinute($me, $number);
                    if ($estimate !== null) {
                        $quote['estimate'] = $estimate;
                    }
                }

                if ($request->has('identity')) {
                    $quote += \App\Services\Identity\Review::issue($tenant, $me, $trunk, $route, $destination,
                        $request->input('identity'), $private, $quote, $session);
                } elseif (isset($identity['number'])) {
                    abort_unless(\App\Services\Identity\Review::permitsGatewayDefault($tenant->id,$me,$private), 403);
                }

                $request->attributes->set('phone_dial_format', str_starts_with($dial, '+') ? 'e164' : 'digits');

                return $this->reply($flexible ? $quote + ['dial' => $dial, 'route' => $route->id] : $quote);
            }
        }
        $request->attributes->set('phone_preview_failure', $routes->isEmpty() ? 'no_active_route' : 'destination_unmatched');
        abort(404);
    }

    // The local dialplan applies the first outbound translation once, before
    // selecting a gateway. The SIP request must still use the pre-transfer dial.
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
        $myScope = $this->inboxScope($me);
        $theirScope = $this->inboxScope($other);
        $messages = DB::table('phone_messages')->where('tenant_id', $tenant->id)
            ->where(fn ($query) => $query
                ->where(['sender' => $me->id, 'recipient' => $other->id, 'sender_scope' => $myScope, 'recipient_scope' => $theirScope])
                ->orWhere(fn ($reverse) => $reverse->where(['sender' => $other->id, 'recipient' => $me->id, 'sender_scope' => $theirScope, 'recipient_scope' => $myScope])))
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
            abort_unless(function_exists('imagecreatefromstring') && function_exists('imagejpeg'), 503);
            $image = @imagecreatefromstring($bytes);
            abort_unless($image, 422);
            ob_start();
            $encoded = imagejpeg($image, null, 85);
            $bytes = ob_get_clean();
            abort_unless($encoded && $bytes, 503);
            $photo = base64_encode($bytes);
            abort_if(strlen($photo) > 900000, 422);
        }
        $identity = ['tenant_id' => $tenant->id, 'sender' => $me->id, 'nonce' => $data['nonce'],
            'sender_scope' => $this->inboxScope($me), 'recipient_scope' => $this->inboxScope($other)];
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
        $scope = $this->inboxScope($me);
        $row = DB::table('phone_messages')->where('tenant_id', $tenant->id)->where('id', $message)
            ->where(fn ($query) => $query->where(['sender' => $me->id, 'sender_scope' => $scope])
                ->orWhere(fn ($reverse) => $reverse->where(['recipient' => $me->id, 'recipient_scope' => $scope])))->first();
        abort_unless($row && $row->photo, 404);
        $mine = $row->sender === $me->id;
        $other = $this->lines($tenant)->findOrFail($mine ? $row->recipient : $row->sender);
        abort_unless($this->inboxScope($other) === ($mine ? $row->recipient_scope : $row->sender_scope), 404);

        return $this->reply(['photo' => Crypt::decryptString($row->photo)]);
    }
}

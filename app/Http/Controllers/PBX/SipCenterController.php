<?php

namespace App\Http\Controllers\PBX;

use App\Models\CallFreeze;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\AdmissionReadiness;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\CallerPrivacy;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\OutboundRouteProvisioningService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class SipCenterController
{
    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, 'Select an active organization.'));
    }

    // Tie the operator's review to the gateway they actually saw, including
    // transport and authentication changes that leave the E.164 number intact.
    private function reviewToken(Trunk $gateway): string
    {
        return hash_hmac('sha256', CallerPrivacy::binding($gateway), config('app.key'));
    }

    public function index(Request $request, FreeSwitchService $switch): \Inertia\Response
    {
        $tenant = $this->tenant($request);
        $routes = OutboundRoute::forTenant($tenant->id)->orderBy('priority')->get(['id', 'name', 'trunk_id', 'enabled']);
        $gateways = Trunk::forTenant($tenant->id)->whereNull('deleted_at')->orderBy('name')->get()
            ->map(function (Trunk $gateway) use ($tenant, $routes) {
                $policy = $tenant->settings[CallerPrivacy::KEY][$gateway->id] ?? [];
                $last = CallRecord::forTenant($tenant->id)->where('trunk_id', $gateway->id)
                    ->whereNull('answered_at')->whereNotNull('ended_at')->latest('ended_at')->value('hangup_cause');

                return $gateway->only('id', 'name', 'provider', 'enabled', 'caller_id_number', 'register') + [
                    'private_capable' => CallerPrivacy::supportsPrivate($gateway),
                    'review' => $this->reviewToken($gateway),
                    'routes' => $routes->where('trunk_id', $gateway->id)->values(),
                    'policy' => array_intersect_key($policy, array_flip(['mode', 'lines', 'routes'])),
                    'changed' => $policy && ($policy['binding'] ?? '') !== CallerPrivacy::binding($gateway),
                    'failure' => is_string($last) && preg_match('/^[A-Z_]{2,64}$/D', $last) ? $last : null,
                ];
            });

        $checks = AdmissionReadiness::inspect($tenant->id, $switch);
        $policy = $tenant->settings[OutboundAdmission::POLICY] ?? null;

        return Inertia::render('PBX/SipCenter', [
            'organization' => $tenant->name, 'gateways' => $gateways,
            'admission' => $policy !== null && !in_array(false, $checks, true),
            'checks' => $checks, 'organizationId' => $tenant->id,
            'limits' => $policy === null ? null : array_intersect_key($policy, array_flip([
                'allowed_prefixes', 'denied_prefixes', 'maximum_seconds', 'concurrent_limit', 'reserve_spending',
            ])),
            'lines' => Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true)
                ->orderBy('number')->get(['id', 'number']),
        ]);
    }

    public function policy(Request $request, Trunk $trunk, OutboundRouteProvisioningService $projection): \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $tenant = $this->tenant($request);
        abort_unless($tenant->id === $trunk->tenant_id, 404);
        $data = $request->validate([
            'review' => 'required|string|size:64',
            'mode' => 'required|in:legacy,public,telnyx', 'confirmed' => 'accepted',
            'number' => 'nullable|string|max:16', 'lines' => 'present|array|list|max:500',
            'lines.*' => 'uuid|distinct', 'routes' => 'present|array|list|max:500', 'routes.*' => 'uuid|distinct',
        ]);
        if ($data['mode'] !== 'legacy') {
            abort_if(in_array(false, AdmissionReadiness::inspect($tenant->id, app(FreeSwitchService::class)), true), 503);
        }
        DB::transaction(function () use ($tenant, $trunk, $data, $projection) {
            $tenant = Tenant::where('status', 'active')->lockForUpdate()->findOrFail($tenant->id);
            $projection->lock($tenant->sipDomain());
            $gateway = Trunk::forTenant($tenant->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($trunk->id);
            abort_unless(hash_equals($this->reviewToken($gateway), $data['review']), 409);
            $settings = $tenant->settings ?? [];
            unset($settings[CallerPrivacy::KEY][$gateway->id]);
            if ($data['mode'] !== 'legacy') {
                abort_unless(isset($settings[OutboundAdmission::POLICY]) && OutboundAdmission::url()
                    && OutboundAdmission::credential($tenant->id) && filled(config('nexvary.freeswitch.cdr_secret')), 409);
                abort_unless(preg_match('/^\+[1-9][0-9]{6,14}$/D', (string) $gateway->caller_id_number)
                    && $gateway->caller_id_number === ($data['number'] ?? null), 422);
                abort_unless(Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true)
                    ->whereIn('id', $data['lines'])->count() === count($data['lines']), 422);
                abort_unless(OutboundRoute::forTenant($tenant->id)->where('trunk_id', $gateway->id)
                    ->whereIn('id', $data['routes'])->count() === count($data['routes']), 422);
                abort_if($data['mode'] === 'telnyx' && (!CallerPrivacy::supportsPrivate($gateway) || !$data['lines'] || !$data['routes']), 422);
                $settings[CallerPrivacy::KEY][$gateway->id] = [
                    'mode' => $data['mode'], 'binding' => CallerPrivacy::binding($gateway),
                    'lines' => $data['lines'], 'routes' => $data['routes'],
                ];
            }
            $tenant->update(['settings' => $settings]);
            $projection->reconcile($tenant->id, $tenant->sipDomain());
        });

        return $request->expectsJson() ? response()->json(['saved' => true]) : back();
    }

    public function testNumber(Request $request, RatingEngine $rating): \Illuminate\Http\JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['number' => ['required', 'regex:/^\+[1-9][0-9]{6,14}$/D'],
            'trunk_id' => 'required|uuid', 'extension' => 'required|string|max:20',
            'dial_pattern' => 'required|string|max:200', 'trunk_prefix' => 'nullable|string|max:20',
            'priority' => 'required|integer|min:1|max:999', 'id' => 'nullable|uuid', 'enabled' => 'required|boolean',
            'scope' => 'nullable|in:admin,agent,supervisor', 'privacy' => 'required|boolean']);
        $id = $tenant->id;
        $line = Extension::forTenant($id)->whereNull('deleted_at')->where('enabled', true)->where('number', $data['extension'])->firstOrFail();
        $trunk = Trunk::forTenant($id)->whereNull('deleted_at')->findOrFail($data['trunk_id']);
        $number = $data['number'];
        $digits = substr($number, 1);
        $deny = fn ($error) => response()->json(['number' => $number, 'error' => $error]);
        $policy = $tenant->settings[OutboundAdmission::POLICY] ?? [];
        if (!empty($policy['denied_prefixes']) && \Illuminate\Support\Str::startsWith($digits, $policy['denied_prefixes'])
            || !empty($policy['allowed_prefixes']) && !\Illuminate\Support\Str::startsWith($digits, $policy['allowed_prefixes'])) {
            return $deny('destination');
        }
        $draft = !empty($data['id']) ? OutboundRoute::forTenant($id)->findOrFail($data['id']) : new OutboundRoute(['tenant_id' => $id]);
        if (!$draft->exists && $draft->getKey() === null) {
            // Sort after existing routes of equal priority. A draft has no CLIR grant.
            $draft->id = '~draft';
            if (!empty($data['scope'])) $draft->allowed_roles = [$data['scope']];
        }
        $draft->fill($request->only('trunk_id', 'dial_pattern', 'trunk_prefix', 'priority', 'enabled'));
        $routes = OutboundRoute::forTenant($id)->where('enabled', true)->get()->reject(fn ($r) => $r->id === $draft->id);
        if ($draft->enabled) {
            $routes->push($draft);
        }
        $routes = $routes->sortBy([['priority', 'asc'], ['id', 'asc']]);
        $rules = \App\Models\NumberTranslation::forTenant($id)->where('enabled', true)
            ->whereIn('direction', ['outbound', 'both'])->orderBy('priority')->orderBy('id')->get();
        foreach ([$number, $digits] as $input) {
            $dial = \App\Services\PBX\OutboundDestination::translate($input, $rules);
            if (!in_array($dial, [$number, $digits], true)) return $deny('translation');
            $local = [$input, $dial];
            if (Extension::forTenant($id)->whereIn('number', $local)->exists()
                || \App\Models\RingGroup::forTenant($id)->whereIn('extension', $local)->exists()
                || \App\Models\CallQueue::forTenant($id)->whereIn('extension', $local)->exists()) return $deny('local');
            foreach ($routes as $route) {
                $match = @preg_match('/(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)\A(?:'.$route->dial_pattern.')\z/D', $dial, $parts, PREG_UNMATCHED_AS_NULL);
                if ($match === false) return $deny('pattern');
                if (!$match) continue;
                $target = ($route->trunk_prefix ?? '').(array_key_exists(1, $parts) ? $parts[1] : $dial);
                if (!in_array($target, [$number, $digits], true)) return $deny('translation');
                $gateway = Trunk::forTenant($id)->whereNull('deleted_at')->find($route->trunk_id);
                if (!$gateway || !$gateway->enabled || CallFreeze::active()->where('tenant_id', $id)
                    ->where(fn ($q) => $q->where('scope', 'tenant')->orWhere('trunk_id', $gateway->id))->exists()) return $deny('gateway');
                $decision = CallerPrivacy::decision($tenant, $gateway, $route, $line, $target, $data['privacy']);
                if (isset($decision['error'])) return $deny($decision['error']);

                $review = $rating->retailReview($line, $number,
                    ($policy['reserve_spending'] ?? false) ? (int) ($policy['maximum_seconds'] ?? 0) : null, $gateway->id);
                if (isset($review['error'])) return $deny($review['error']);
                $estimate = $review['estimate'] ?? null;
                if (($policy['reserve_spending'] ?? false) && $estimate === null) return $deny('tariff_unavailable');

                return response()->json(['number' => $number, 'gateway' => $gateway->name,
                    'route' => $route === $draft ? null : $route->name, 'estimate' => $estimate] + array_intersect_key($review ?? [], ['affordableSeconds' => true]));
            }
        }

        return $deny('unmatched');
    }
}

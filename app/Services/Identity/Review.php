<?php

namespace App\Services\Identity;

use App\Models\CallFreeze;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\CallerPrivacy;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\PbxMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class Review
{
    public static function browserBinding(\App\Models\User $user, string $session): array
    {
        return ['web'=>$session,'user'=>$user->id,
            'roles'=>$user->getRoleNames()->sort()->values()->all(),
            'permissions'=>$user->getAllPermissions()->pluck('name')->sort()->values()->all()];
    }

    public static function checkBrowser(array $binding, Extension $line): void
    {
        abort_unless(config('nexvary.webrtc.browser_calling') && $line->user_id
            && $line->user_id === ($binding['user'] ?? null), 403);
        $user = \App\Models\User::where('tenant_id',$line->tenant_id)->where('active',true)
            ->whereNull('deleted_at')->lockForUpdate()->findOrFail($line->user_id);
        abort_unless(self::browserBinding($user, $binding['web']) === $binding, 403);
        \App\Http\Controllers\PBX\BrowserRegistrationController::verifySession($binding['web'], $user);
    }

    private static function linePrivacy(array $state, Extension $line): string
    {
        $policy = $state['linePrivacy'][$line->id] ?? null;
        if ($state['privacy'] === 'optional' && $policy && $policy['scope'] === $line->phoneScope()) {
            return $policy['mode'];
        }

        return $state['privacy'];
    }

    public static function permitsGatewayDefault(string $tenant, Extension $line, bool $private): bool
    {
        $state = Registry::read($tenant);
        if (!($state['policySet'] ?? false)) {
            return true;
        }
        $mode = self::linePrivacy($state, $line);

        return !$state['required'] && ($private ? $mode !== 'disabled' : $mode !== 'required');
    }

    public static function options(Tenant $tenant, Extension $line): array
    {
        if (PbxMode::fusionPbx()) {
            return ['items'=>[], 'privacy'=>'disabled', 'required'=>false];
        }
        $state = Registry::read($tenant->id);
        $group = $line->user_id ? $line->user()->where('tenant_id',$tenant->id)->where('active',true)
            ->whereNull('deleted_at')->value('group_id') : null;
        $items = [];
        foreach ($state['pool'] as $id => $item) {
            if (Selector::state($item, time()) === 'active' && $item['tenant'] === $tenant->id
                && (($item['scopes'][$line->id] ?? null) === $line->phoneScope() || ($group && in_array($group,$item['groups'],true)))) {
                $items[] = ['id'=>$id, 'label'=>$item['label'], 'number'=>$item['number'], 'kind'=>$item['kind']];
            }
        }

        return ['items'=>$items, 'privacy'=>self::linePrivacy($state, $line), 'required'=>$state['required']];
    }

    public static function resolve(Tenant $tenant, Extension $line, Trunk $gateway, OutboundRoute $route,
        string $destination, string $choice, bool $private): array
    {
        $state = Registry::read($tenant->id);
        $policy = $tenant->settings[CallerPrivacy::KEY][$gateway->id] ?? null;
        abort_unless(!PbxMode::fusionPbx() && $policy && isset($tenant->settings[OutboundAdmission::POLICY])
            && Carrier::adapter($gateway) !== null && filled(config('nexvary.freeswitch.cdr_secret'))
            && Selector::number('+'.ltrim($destination, '+'))
            && isset(CallerPrivacy::decision($tenant, $gateway, $route, $line, $destination, $private)['number']), 403);
        $owner = $line->user_id ? $line->user()->where('tenant_id', $tenant->id)->where('active', true)->whereNull('deleted_at')->first() : null;
        abort_if($line->user_id && !$owner, 403);
        $plan = Carrier::destination($destination);
        abort_unless($plan && (!$private || $plan['privateCandidate']),403);
        $members = ['queue'=>[], 'ring'=>[], 'agent'=>[]];
        if (array_filter($state['rules'],fn ($rule) => $rule['enabled'] && array_intersect_key($rule['conditions'],$members))) {
            $agents = \App\Models\CallAgent::forTenant($tenant->id)->where('extension_id',$line->id)
                ->where('enabled',true)->where('status','available')->pluck('id')->all();
            $members['agent'] = $agents;
            $members['queue'] = DB::table('call_queue_memberships as m')->join('call_queues as q','q.id','=','m.call_queue_id')
                ->where('m.tenant_id',$tenant->id)->where('q.tenant_id',$tenant->id)->where('q.enabled',true)
                ->whereIn('m.call_agent_id',$agents)->where('m.status','available')->pluck('q.id')->all();
            $members['ring'] = \App\Models\RingGroup::forTenant($tenant->id)->where('enabled',true)
                ->whereHas('members',fn ($q)=>$q->where('number',$line->number))->pluck('id')->all();
        }
        $context = $members + ['countryGroup'=>$plan['countryGroup'],'platform'=>'local', 'tenant'=>$tenant->id, 'organization'=>$tenant->id, 'extension'=>$line->id,
            'department'=>$owner?->department, 'country'=>$plan['country'], 'group'=>$owner?->group_id, 'user'=>$owner?->id, 'route'=>$route->id, 'gateway'=>$gateway->id,
            'binding'=>CallerPrivacy::binding($gateway), 'destination'=>$destination, 'privacy'=>self::linePrivacy($state, $line)];
        try {
            $selected = Selector::choose($state['pool'], $state['rules'], $context, $choice, $private, time());
        } catch (\DomainException $e) {
            abort(403, $e->getMessage());
        }
        $grant = $state['pool'][$selected['id']];
        abort_unless(($grant['scopes'][$line->id] ?? null) === $line->phoneScope()
            || ($owner?->group_id && in_array($owner->group_id,$grant['groups'],true)), 403);

        return $selected + ['revision'=>$state['revision'], 'binding'=>$context['binding'],
            'policy'=>hash('sha256',serialize([$policy,$tenant->settings[OutboundAdmission::POLICY],
                $route->only(['dial_pattern','priority','trunk_prefix','allowed_roles']),$gateway->preset_key]))];
    }

    public static function issue(Tenant $tenant, Extension $line, Trunk $gateway, OutboundRoute $route,
        string $destination, string $choice, bool $private, array $quote, array|string $session): array
    {
        $selected = self::resolve($tenant, $line, $gateway, $route, $destination, $choice, $private);
        abort_unless(is_string($session) || config('nexvary.webrtc.browser_calling'), 403);
        $token = bin2hex(random_bytes(16));
        $payload = [$tenant->id, $line->id, $gateway->id, $route->id, ltrim($destination, '+'), $private,
            $choice, $selected, $quote['target'], $quote['estimate'] ?? null, $session, $tenant->access_generation, $line->phoneScope()];
        abort_unless(Cache::put('cid:'.hash('sha256', $token), Crypt::encrypt($payload), 45), 503);

        return ['identity'=>$selected['id'], 'caller'=>$selected['number'], 'provider'=>'Telnyx',
            'extension'=>$line->number, 'ticket'=>$token, 'revision'=>$selected['revision'], 'rule'=>$selected['rule']];
    }

    /** Called under the same tenant lock and transaction as the existing spending hold. */
    public static function admit(OutboundAdmission $admission, string $tenant, string $uuid, string $realm,
        string $extension, string $destination, string $gateway, string $route, bool $private, string $token): array
    {
        return DB::transaction(function () use ($admission, $tenant, $uuid, $realm, $extension, $destination, $gateway, $route, $private, $token) {
            $org = Tenant::whereKey($tenant)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $key = hash('sha256', $token);
            $raw = Cache::get('cid:'.$key);
            abort_unless(is_string($raw) && preg_match('/^[a-f0-9]{32}$/D', $token), 403);
            $payload = Crypt::decrypt($raw);
            [$t,$id,$g,$r,$digits,$privacy,$choice,$reviewed,$target,$price,$session,$generation,$scope] = $payload;
            abort_unless([$t,$g,$r,$digits,$privacy,$generation] === [$tenant,$gateway,$route,ltrim($destination, '+'),$private,$org->access_generation]
                && $realm === $org->sipDomain(), 403);
            $line = Extension::forTenant($tenant)->whereNull('deleted_at')->where('number', $extension)->lockForUpdate()->findOrFail($id);
            abort_unless($scope === $line->phoneScope(), 403);
            if (is_string($session)) {
                $auth = Cache::get($session);
                abort_unless(($auth['line'] ?? null) === $id && ($auth['expires'] ?? 0) > now()->timestamp
                    && hash_equals($auth['binding'], \App\Http\Controllers\API\PhoneController::lineBinding($line)), 403);
            } else {
                abort_unless(is_array($session) && isset($session['web']), 403);
                self::checkBrowser($session, $line);
            }
            abort_if(CallFreeze::active()->where('tenant_id', $tenant)->where(fn ($q) => $q->where('scope','tenant')
                ->orWhere('trunk_id', $gateway))->exists(), 403);
            $trunk = Trunk::forTenant($tenant)->whereNull('deleted_at')->lockForUpdate()->findOrFail($gateway);
            $path = OutboundRoute::forTenant($tenant)->lockForUpdate()->findOrFail($route);
            $selected = self::resolve($org, $line, $trunk, $path, $destination, $choice, $private);
            abort_unless($selected === $reviewed && app(RatingEngine::class)->firstMinute($line, $target) === $price, 403);
            $decisions = DB::table('caller_identity_decisions')->where('tenant_id', $tenant);
            $trace = substr($key, 0, 32);
            abort_if($decisions->where(fn ($q) => $q->where('call_id', $uuid)->orWhere('correlation', $trace))->exists()
                || DB::table('outbound_call_reservations')->where('tenant_id',$tenant)->where('call_uuid',$uuid)->exists(), 403);
            $result = $admission->admit($tenant, $uuid, $realm, $extension, $destination);
            if (is_int($result)) {
                DB::table('caller_identity_decisions')->insert(['tenant_id'=>$tenant, 'call_id'=>$uuid, 'gateway'=>$gateway,
                    'route'=>$route, 'line'=>$id, 'identity'=>$selected['id'], 'rule'=>$selected['rule'], 'requested'=>$choice,
                    'privacy'=>$private, 'revision'=>$selected['revision'], 'correlation'=>$trace, 'created_at'=>now()]);
            }

            return [$result, $selected['number']];
        });
    }
}

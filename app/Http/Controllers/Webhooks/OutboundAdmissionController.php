<?php

namespace App\Http\Controllers\Webhooks;

use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\ManagedOutboundCalls;
use App\Services\PBX\PbxMode;
use App\Services\PBX\OutboundAdmission;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class OutboundAdmissionController
{
    public function __invoke(Request $request, OutboundAdmission $admission, ManagedOutboundCalls $managed): Response
    {
        abort_unless($request->isMethod('POST') && $request->getContentTypeFormat() === 'form', 415);
        $probe = $request->request->get('probe');
        if (is_string($probe) && preg_match('/^[a-f0-9]{32}$/D', $probe) && count($request->request->all()) === 1) {
            return response('NX-PROBE:'.$probe, 200)->header('Content-Type', 'text/plain');
        }
        $tenant = $request->request->get('tenant');
        $token = $request->request->get('managed') === '1'
            ? ($request->getUser() === 'nexvary-outbound' ? $request->getPassword() : null)
            : $request->request->get('token');
        $dispatch = $request->request->get('managed') === '1';
        $credential = null;
        if (is_string($tenant) && Str::isUuid($tenant)) {
            $credential = $dispatch && PbxMode::fusionPbx()
                ? ManagedOutboundCalls::credential() : ($dispatch ? null : OutboundAdmission::credential($tenant));
        }
        abort_unless($credential !== null && is_string($token) && hash_equals($credential, $token), 401);

        $uuid = $request->request->get('call');
        $realm = $request->request->get('realm');
        $extension = $request->request->get('extension');
        $destination = $request->request->get('destination');
        if (!is_string($uuid) || !Str::isUuid($uuid) || !is_string($realm) || strlen($realm) > 253
            || !is_string($extension) || !preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $extension)
            || !is_string($destination) || !preg_match('/\A\+?[0-9]{1,29}\z/', $destination)) {
            return response('NX-UNAVAILABLE', 422);
        }
        return \Illuminate\Support\Facades\DB::transaction(function () use ($tenant,$dispatch,$managed,$uuid,$realm,$extension,$destination,$request,$admission) {
            $org = \App\Models\Tenant::whereKey($tenant)->lockForUpdate()->first();
            if (!$org) {
                return response('NX-DENY:identity', 403);
            }
            $deny = function (string $reason = 'identity') use ($tenant,$uuid,$request) {
                \App\Services\Identity\Inspector::audit($tenant,strtolower($uuid),$reason,$request->request->get('privacy') === '1');
                return response('NX-DENY:'.$reason,403)->header('Content-Type','text/plain');
            };
            $rules = \App\Services\Identity\Registry::read($tenant);
            if (($dispatch || !$request->request->has('gateway')) && (!empty($rules['revoked']) || !empty($rules['required'])
                || $rules['privacy'] === 'required' || !empty($rules['linePrivacy']))) {
                return $deny();
            }
            if ($dispatch) {
                return response($managed->plan($tenant, strtolower($uuid), $realm, $extension, $destination))
                    ->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
            }
            $identity = [];
            $gateway = $request->request->get('gateway');
            $private = $request->request->get('privacy') === '1';
            if ($gateway !== null || $private) {
                $routeId = $request->request->get('route');
                if (!is_string($gateway) || !Str::isUuid($gateway) || !is_string($routeId) || !Str::isUuid($routeId)) {
                    return $deny();
                }
                $company = \App\Models\Tenant::where('status', 'active')->find($tenant);
                $trunk = \App\Models\Trunk::forTenant($tenant)->whereNull('deleted_at')->find($gateway);
                $route = \App\Models\OutboundRoute::forTenant($tenant)->find($routeId);
                $line = \App\Models\Extension::forTenant($tenant)->whereNull('deleted_at')->where('number', $extension)->first();
                if (!$company || !$trunk || !$route || !$line) {
                    return $deny();
                }
                $identity = \App\Services\PBX\CallerPrivacy::decision($company, $trunk, $route, $line, $destination, $private);
                if (isset($identity['error'])) {
                    return $deny();
                }
            }
            $ticket = $request->request->get('selection');
            if ($ticket !== null) {
                if (!is_string($ticket) || !isset($identity['number'], $routeId)) {
                    return $deny();
                }
                try {
                    [$result, $identity['number']] = \App\Services\Identity\Review::admit($admission, $tenant, strtolower($uuid),
                        $realm, $extension, $destination, $gateway, $routeId, $private, $ticket);
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                    return $deny();
                }
            } else {
                if (isset($identity['number']) && !\App\Services\Identity\Review::permitsGatewayDefault($tenant,$line,$private)) {
                    return $deny();
                }
                $result = $admission->admit($tenant, strtolower($uuid), $realm, $extension, $destination);
            }
            if (is_int($result)) {
                return response('NX-ADMIT:'.$result.(isset($identity['number']) ? ':'.$identity['number'] : ''), 200)->header('Content-Type', 'text/plain');
            }

            if (in_array($result, ['destination', 'concurrency', 'spending'], true)) {
                return $deny($result);
            }

            return response('NX-UNAVAILABLE', 403)->header('Content-Type', 'text/plain');
        });
    }
}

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
        if ($dispatch) {
            return response($managed->plan($tenant, strtolower($uuid), $realm, $extension, $destination))
                ->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
        }
        $result = $admission->admit($tenant, strtolower($uuid), $realm, $extension, $destination);
        if (is_int($result)) {
            return response('NX-ADMIT:'.$result, 200)->header('Content-Type', 'text/plain');
        }

        if (in_array($result, ['destination', 'concurrency', 'spending'], true)) {
            return response('NX-DENY:'.$result, 403)->header('Content-Type', 'text/plain');
        }

        return response('NX-UNAVAILABLE', 403)->header('Content-Type', 'text/plain');
    }
}

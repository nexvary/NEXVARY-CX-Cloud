<?php

namespace App\Http\Controllers\Webhooks;

use App\Services\PBX\PbxMode;
use App\Services\PBX\RecordingQuota;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class RecordingReservationController
{
    public function __invoke(Request $request, RecordingQuota $quota): Response
    {
        $tenant = $request->post('tenant');
        $call = $request->post('call');
        $token = $request->post('token');
        if (!PbxMode::fusionPbx() && config('nexvary.freeswitch.manage_tenant_xml')
            && Str::isUuid($tenant) && Str::isUuid($call) && is_string($token)
            && hash_equals($quota->credential($tenant), $token)) {
            $seconds = $quota->reserve($tenant, strtolower($call));
            if ($seconds > 0) {
                return response("NX-RECORD:$seconds", 200, ['Cache-Control' => 'no-store']);
            }
        }

        return response('NX-DENY', 403);
    }
}

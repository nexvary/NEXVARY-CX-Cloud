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
        if ($request->has('box')) {
            $box = $request->post('box');
            $allowed = !PbxMode::fusionPbx() && config('nexvary.freeswitch.manage_tenant_xml')
                && is_string($tenant) && Str::isUuid($tenant) && is_string($call) && Str::isUuid($call)
                && is_string($box) && Str::isUuid($box) && is_string($token)
                && app(\App\Services\PBX\MailboxCapacity::class)->reserve($tenant, $box, strtolower($call), $token);

            return response($allowed ? 'NX-MAILBOX:1' : 'NX-DENY', $allowed ? 200 : 403, ['Cache-Control' => 'no-store']);
        }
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

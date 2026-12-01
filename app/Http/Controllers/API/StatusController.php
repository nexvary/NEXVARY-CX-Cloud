<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatusController extends Controller
{
    public function __construct(private readonly FreeSwitchService $pbx, private readonly ActiveCallService $calls) {}

    public function health(): JsonResponse
    {
        return response()->json([
            'status'    => 'ok',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function pbxStatus(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        abort_if($request->hasSession() && $request->session()->get('mfa_pending'), 403);

        return response()->json($this->pbx->healthCheck());
    }

    public function liveMetrics(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->tenant_id !== null || $user->isPlatformAdministrator(), 403);

        return response()->json([
            'active_calls' => $this->calls->getCallsForTenant($user->tenant_id),
            'timestamp'    => now()->toIso8601String(),
        ]);
    }

    public function activeCalls(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->tenant_id !== null || $user->isPlatformAdministrator(), 403);

        return response()->json($this->calls->getCallsForTenant($user->tenant_id));
    }
}

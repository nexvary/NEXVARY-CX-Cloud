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

    public function pbxStatus(): JsonResponse
    {
        return response()->json($this->pbx->healthCheck());
    }

    public function liveMetrics(Request $request): JsonResponse
    {
        return response()->json([
            'active_calls' => $this->calls->getCallsForTenant($request->user()->tenant_id),
            'timestamp'    => now()->toIso8601String(),
        ]);
    }

    public function activeCalls(Request $request): JsonResponse
    {
        return response()->json($this->calls->getCallsForTenant($request->user()->tenant_id));
    }
}

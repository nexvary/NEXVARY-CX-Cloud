<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ActiveCallController extends Controller
{
    public function __construct(private ActiveCallService $calls) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->tenant_id !== null || $user->isPlatformAdministrator(), 403);
        $calls = $this->calls->getCallsForTenant($user->tenant_id);
        return response()->json(['calls' => array_values($calls)]);
    }

    public function hold(Request $request, string $uuid): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $data = $request->validate([
            'moh_class' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,63}\z/'],
        ]);
        $mohClass = $data['moh_class'] ?? null;
        $ok = $this->calls->hold($uuid, $tenantId, $mohClass);
        return response()->json(['ok' => $ok], $ok ? 200 : 422);
    }

    public function resume(Request $request, string $uuid): JsonResponse
    {
        $ok = $this->calls->resume($uuid, $this->tenantId($request));
        return response()->json(['ok' => $ok], $ok ? 200 : 422);
    }

    public function transfer(Request $request, string $uuid): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $request->validate([
            'type'        => ['required', 'in:blind,attended'],
            'destination' => ['required_if:type,blind', 'nullable', 'string', 'regex:' . FusionPbxConfigService::EXTENSION_NUMBER_PATTERN],
            'consult_uuid'=> ['required_if:type,attended', 'nullable', 'string', 'uuid'],
        ]);

        if ($request->input('type') === 'attended') {
            $ok = $this->calls->attendedTransfer($uuid, $request->input('consult_uuid'), $tenantId);
        } else {
            $ok = $this->calls->blindTransfer($uuid, $request->input('destination'), $tenantId);
        }

        return response()->json(['ok' => $ok], $ok ? 200 : 422);
    }

    public function park(Request $request, string $uuid): JsonResponse
    {
        $slot = $this->calls->park($uuid, $this->tenantId($request));
        $ok   = $slot !== '';
        return response()->json(['ok' => $ok, 'slot' => $slot ?: null], $ok ? 200 : 422);
    }

    public function listParked(Request $request): JsonResponse
    {
        $parked = $this->calls->listParked($this->tenantId($request));
        return response()->json(['parked' => $parked]);
    }

    public function pickup(Request $request, string $slot): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $request->validate([
            'retrieve_uuid' => ['required', 'string', 'uuid'],
        ]);
        $ok = $this->calls->pickup($request->input('retrieve_uuid'), $slot, $tenantId);
        return response()->json(['ok' => $ok], $ok ? 200 : 422);
    }

    private function tenantId(Request $request): string
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        abort_if($token instanceof PersonalAccessToken && !$user->tokenHasExplicitAbility('calls.manage'), 403, 'Call management permission required.');
        $tenantId = $user->tenant_id;
        abort_if($tenantId === null, 403, 'A tenant context is required.');

        return $tenantId;
    }
}

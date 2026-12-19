<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\User;
use App\Services\Mobile\ManagementScope;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\ConsultationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ConsultationController extends Controller
{
    public function __construct(private readonly ConsultationService $consultations) {}

    public function mobileCalls(Request $request, ActiveCallService $calls): JsonResponse
    {
        $actor = $this->actor($request);
        abort_if($actor->tenant_id === null, 403);
        $active = array_map(static fn (array $call) => [
            'id' => $call['uuid'], 'peer_id' => $call['b_uuid'],
            'caller' => $call['cid_num'] ?? $call['caller_id_number'] ?? '',
            'destination' => $call['dest'] ?? $call['destination_number'] ?? '',
        ], $calls->getCallsForTenant($actor->tenant_id, consultationCandidates: true));
        $extensions = Extension::forTenant($actor->tenant_id)->where('enabled', true)->orderBy('number')->get(['id', 'number', 'description']);

        return response()->json(['calls' => $active, 'extensions' => $extensions]);
    }

    public function start(Request $request, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);
        abort_if($actor->tenant_id === null, 403);
        $data = $request->validate(['extension_id' => ['required', 'uuid']]);

        return response()->json($this->consultations->start($actor, $uuid, $data['extension_id']), 202);
    }

    public function status(Request $request, string $consultation): JsonResponse
    {
        return response()->json($this->consultations->status($this->actor($request), $consultation));
    }

    public function cancel(Request $request, string $consultation): JsonResponse
    {
        return response()->json($this->consultations->finish($this->actor($request), $consultation, complete: false));
    }

    public function complete(Request $request, string $consultation): JsonResponse
    {
        return response()->json($this->consultations->finish($this->actor($request), $consultation, complete: true));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        $ability = $request->routeIs('mobile.operator.*') ? ManagementScope::Calls->ability() : 'calls.manage';
        abort_if($token instanceof PersonalAccessToken && !$user->tokenHasExplicitAbility($ability), 403);

        return $user;
    }
}

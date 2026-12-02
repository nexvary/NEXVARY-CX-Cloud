<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PBX\ConsultationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ConsultationController extends Controller
{
    public function __construct(private readonly ConsultationService $consultations) {}

    public function start(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['extension_id' => ['required', 'uuid']]);

        return response()->json($this->consultations->start($this->actor($request), $uuid, $data['extension_id']), 202);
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
        abort_if($token instanceof PersonalAccessToken && !$token->can('calls.manage'), 403);

        return $user;
    }
}

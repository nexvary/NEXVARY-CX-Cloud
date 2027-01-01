<?php

namespace App\Http\Controllers\API;

use App\Services\Mobile\ManagementScope;
use App\Services\Notifications\DeviceOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DeviceNotificationController
{
    public function __invoke(Request $request, DeviceOutbox $outbox, string $topic): JsonResponse
    {
        abort_if($request->hasHeader('X-CX-Organization'), 403);
        $input = $request->validate([
            'action' => ['required', 'string', 'in:subscribe,revoke,poll,ack'],
            'event' => ['required_if:action,ack', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);
        $payload = $outbox->transition($request->user(), ManagementScope::from($topic), $input['action'], $input['event'] ?? null);

        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}

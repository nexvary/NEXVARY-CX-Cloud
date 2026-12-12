<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\SmsMessage;
use App\Services\Mobile\ManagementScope;
use App\Services\SMS\SmsDispatchService;
use App\Services\SMS\SmsSegments;
use App\Services\SMS\TenantMessaging;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileSmsController extends Controller
{
    public function __construct(private readonly SmsDispatchService $dispatch) {}

    public function senders(Request $request): array
    {
        $user = $request->user();
        if (!$user->tenant_id || !$user->mfa_enabled || !$user->hasAnyRole(['admin', 'superadmin'])
            || !$user->tokenHasExplicitAbility(ManagementScope::Sms->ability())) {
            return [];
        }
        $account = TenantMessaging::forTenant($user->tenant_id);

        return $this->dispatch->sendableDids($user)->where('tenant_id', $user->tenant_id)
            ->whereIn('number', $account->senders() ?? [])->orderBy('number')->pluck('number')->all();
    }

    public function preview(Request $request): JsonResponse
    {
        [$data, $quote] = $this->review($request);

        return response()->json($quote + ['confirmation' => $quote['permitted'] ? $this->seal($request, $data, $quote) : null])
            ->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request): JsonResponse
    {
        [$data, $quote] = $this->review($request);
        $input = $request->validate(['confirmation' => ['required', 'string', 'size:64']]);
        abort_unless(hash_equals($this->seal($request, $data, $quote), $input['confirmation']), 409);
        $user = $request->user();
        // New messages reserve under lock. Repeated confirmed requests return
        // the original item even when its own reservation exhausted the budget.
        $thread = $this->dispatch->enqueue($user, $data['from'], $data['to'], $data['body'],
            $data['dispatch_id'], $user->tenant_id, null, $quote['usd_micros']);
        $message = SmsMessage::query()->where('sent_by', $user->id)->where('dispatch_id', $data['dispatch_id'])
            ->where('conversation_id', $thread->id)->firstOrFail();

        return response()->json(['conversation_id' => $thread->id, 'status' => $message->status], 202)
            ->header('Cache-Control', 'private, no-store');
    }

    private function review(Request $request): array
    {
        $data = $request->validate([
            'from' => ['required', 'string', 'regex:/^\\+[1-9][0-9]{7,14}$/D'],
            'to' => ['required', 'string', 'regex:/^\\+[1-9][0-9]{7,14}$/D'],
            'body' => ['required', 'string', 'max:1600'],
            'dispatch_id' => ['required', 'uuid'],
        ]);
        abort_unless(in_array($data['from'], $this->senders($request), true), 403);
        $account = TenantMessaging::forTenant($request->user()->tenant_id);
        $parts = SmsSegments::estimate($data['body']);
        $quote = $account->quote($data['to'], $parts['parts']);
        abort_unless(isset($quote['permitted']), 403);
        $quote['permitted'] = $quote['permitted'] && $parts['parts'] <= SmsSegments::LIMIT;

        return [$data, $parts + $quote];
    }

    private function seal(Request $request, array $data, array $quote): string
    {
        $actor = $request->user();

        return hash_hmac('sha256', json_encode(['mobile.sms.v1', $actor->tenant_id, $actor->id,
            $actor->currentAccessToken()->getKey(), $data, $quote['parts'], $quote['usd_micros']], JSON_THROW_ON_ERROR),
            (string) config('app.key'));
    }
}

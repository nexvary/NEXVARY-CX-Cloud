<?php

namespace App\Http\Controllers\SMS;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Scopes\TenantScope;
use App\Models\SmsConversation;
use App\Models\SmsMessage;
use App\Services\SMS\SmsDispatchService;
use App\Services\SMS\SmsSegments;
use App\Services\SMS\TenantMessaging;
use App\Services\Telnyx\TelnyxService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SmsController extends Controller
{
    public function __construct(private readonly SmsDispatchService $dispatch) {}

    // ── Web UI ────────────────────────────────────────────────────────────────

    public function index(Request $request): Response
    {
        return $this->page($request, $this->tenantId($request));
    }

    public function show(Request $request, SmsConversation $conversation): Response
    {
        $tenantId = $this->tenantId($request);
        abort_unless($conversation->tenant_id === $tenantId, 404);
        $conversation->load(['messages' => fn ($query) => $query
            ->select(['id', 'conversation_id', 'body', 'direction', 'status', 'sender_id', 'created_at'])
            ->oldest('created_at')->orderBy('id')]);
        $conversation->update(['status' => 'read']);

        return $this->page($request, $tenantId, $conversation);
    }

    private function page(Request $request, string $tenantId, ?SmsConversation $conversation = null): Response
    {
        $account = TenantMessaging::forTenant($tenantId);
        $available = $account->configured();

        return Inertia::render('SMS/Index', [
            'conversations' => SmsConversation::forTenant($tenantId)->latest('last_message_at')->paginate(30),
            'active_conversation' => $conversation,
            'telnyx_available' => $available,
            'brand_available' => $account->hasBrand(),
            'senders' => $available
                ? $this->dispatch->sendableDids($request->user())->where('tenant_id', $tenantId)
                    ->when($account->senders() !== null, fn ($query) => $query->whereIn('number', $account->senders()))
                    ->orderBy('number')->pluck('number')->all()
                : [],
        ]);
    }

    public function send(Request $request, SmsConversation $conversation): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        abort_unless($conversation->tenant_id === $tenantId, 404);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1600'],
            'dispatch_id' => ['nullable', 'uuid'],
            'confirmed_usd_micros' => ['nullable', 'integer', 'min:0'],
        ]);
        if (!TenantMessaging::forTenant($tenantId)->configured()) {
            return redirect()->back()->withErrors(['body' => __('operations.sms_unavailable')]);
        }

        $this->dispatch->enqueue($request->user(), $conversation->did_number, $conversation->contact_number,
            $data['body'], $data['dispatch_id'] ?? (string) Str::uuid(), $tenantId, $conversation, $data['confirmed_usd_micros'] ?? null);

        return redirect()->route('sms.show', $conversation);
    }

    public function preview(Request $request): JsonResponse
    {
        $tenant = $this->tenantId($request);
        $account = TenantMessaging::forTenant($tenant);
        $this->normalizeDestination($request);
        $data = $request->validate([
            'brand' => ['sometimes', 'boolean'],
            'from' => ['required', 'string', 'max:16'],
            'to' => ['nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/D'],
            'body' => ['required', 'string', 'max:1600'],
        ]);
        abort_unless($this->dispatch->sendableDids($request->user())
            ->where('tenant_id', $tenant)->where('number', $data['from'])->exists(), 403);

        abort_if($account->senders() !== null && !in_array($data['from'], $account->senders(), true), 403);
        $estimate = SmsSegments::estimate($data['body']);

        return response()->json($estimate + $account->quote($data['to'] ?? '', $estimate['parts'], $request->boolean('brand')))->header('Cache-Control', 'no-store');
    }

    private function normalizeDestination(Request $request): void
    {
        if (is_string($request->input('to'))) {
            $request->merge(['to' => strtr($request->input('to'), [
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            ])]);
        }
    }

    public function compose(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $this->normalizeDestination($request);
        $data = $request->validate([
            'to' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'brand' => ['sometimes', 'boolean'],
            'from' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'body' => ['required', 'string', 'max:1600'],
            'dispatch_id' => ['nullable', 'uuid'],
            'confirmed_usd_micros' => ['nullable', 'integer', 'min:0'],
        ]);
        if (!TenantMessaging::forTenant($tenantId)->configured()) {
            return redirect()->back()->withErrors(['body' => __('operations.sms_unavailable')]);
        }

        $conversation = $this->dispatch->enqueue($request->user(), $data['from'], $data['to'],
            $data['body'], $data['dispatch_id'] ?? (string) Str::uuid(), $tenantId, null, $data['confirmed_usd_micros'] ?? null, $request->boolean('brand'));

        return redirect()->route('sms.show', $conversation);
    }

    private function tenantId(Request $request): string
    {
        return TenantContext::id($request, __('operations.select_organization'));
    }

    // ── Webhook (Telnyx → server) ─────────────────────────────────────────────

    /**
     * Processes inbound Telnyx webhook events.
     *
     * Security requirements:
     *  - Ed25519 signature MUST be verified before any processing
     *  - If webhook_public_key is not configured, we FAIL CLOSED (403)
     *  - Replay protection: reject events older than 5 minutes
     *  - The event receipt and message changes commit together
     */
    public function webhook(Request $request): HttpResponse
    {
        // ── 1. Fail closed: reject if no public key configured ────────────────
        // Unsigned routing hints select a candidate verification key only.
        // Recheck ownership under lock before applying the authenticated event.
        $hint = $request->json('data.payload');
        $number = $hint['to'][0]['phone_number'] ?? null;
        $id = $hint['id'] ?? null;
        $tenant = null;
        if ($request->json('data.event_type') === 'message.received') {
            if (is_string($number) && strlen($number) <= 20) {
                $tenant = DB::table('dids')->where('number', $number)->value('tenant_id');
            }
        } elseif (is_string($id) && strlen($id) <= 255) {
            $tenant = DB::table('sms_messages')->join('sms_conversations', 'sms_conversations.id', '=', 'sms_messages.conversation_id')
                ->where('sms_messages.telnyx_message_id', $id)->value('sms_conversations.tenant_id');
        }
        $account = $tenant === null ? null : TenantMessaging::forTenant($tenant);
        $publicKey = $account?->webhook() ?? config('nexvary.telnyx.webhook_public_key');
        if (empty($publicKey)) {
            Log::warning('Telnyx webhook rejected: no matching verification key.');
            return response('Webhook not configured', 403);
        }

        // ── 2. Verify Ed25519 signature ───────────────────────────────────────
        try {
            if (!TelnyxService::verifyIncomingWebhook($request, $publicKey)
                || ($account?->senders() !== null && (($hint['messaging_profile_id'] ?? null) !== $account->profile()
                    || ($request->json('data.event_type') === 'message.received' && !in_array($number, $account->senders(), true))))) {
                Log::warning('Telnyx webhook rejected: invalid signature');
                return response('Forbidden', 403);
            }
        } catch (\Throwable) {
            Log::error('Telnyx webhook signature verification failed');
            return response('Forbidden', 403);
        }

        $event = $request->json('data');
        $eventId = $event['id'] ?? null;
        $eventType = $event['event_type'] ?? null;
        $occurredAt = $event['occurred_at'] ?? null;
        $payload = $event['payload'] ?? null;

        if (!is_string($eventId) || $eventId === '' || strlen($eventId) > 255
            || !is_string($eventType) || !is_array($payload)) {
            return response('Bad Request', 400);
        }

        if (!in_array($eventType, ['message.received', 'message.sent', 'message.delivered', 'message.failed', 'message.finalized'], true)) {
            return response('', 200);
        }

        try {
            $processed = DB::transaction(function () use ($eventId, $eventType, $payload, $occurredAt, $tenant): bool {
                $receipts = DB::table('telnyx_webhook_receipts');
                if ($receipts->insertOrIgnore(['event_id' => $eventId, 'processed_at' => now()]) === 0
                    || SmsMessage::where('telnyx_event_id', $eventId)->exists()) {
                    return true;
                }

                if ($eventType === 'message.received') {
                    $this->handleInboundMessage($payload, $eventId, $occurredAt, $tenant);
                    return true;
                }

                if (!$this->handleMessageStatus($payload, $eventType, $tenant)) {
                    // A fast callback can precede the outbound message commit. Let Telnyx retry it.
                    $receipts->where('event_id', $eventId)->delete();
                    return false;
                }

                return true;
            }, 3);
        } catch (\Throwable) {
            Log::error('Telnyx webhook processing failed', ['event_type' => $eventType]);
            return response('Internal Server Error', 500);
        }

        return $processed ? response('', 200) : response('Retry later', 503);
    }

    // ── Private webhook handlers ──────────────────────────────────────────────

    private function handleInboundMessage(array $payload, string $eventId, mixed $occurredAt, ?string $verifiedTenant): void
    {
        $from    = $payload['from']['phone_number'] ?? null;
        $to      = $payload['to'][0]['phone_number'] ?? null;
        $text    = $payload['text'] ?? '';
        $msgId   = $payload['id'] ?? null;

        if (!is_string($from) || $from === '' || !is_string($to) || $to === '' || !is_string($text)
            || ($msgId !== null && !is_string($msgId))) {
            Log::warning('Telnyx webhook: invalid inbound message');
            return;
        }

        // Determine the owning tenant from DID ownership in the database.
        // The webhook has no authenticated user, so we resolve tenant explicitly.
        $tenantId = DB::table('dids')
            ->where('number', $to)
            ->whereNotNull('tenant_id')
            ->lockForUpdate()
            ->value('tenant_id');

        if ($tenantId === null || $tenantId !== $verifiedTenant) {
            Log::warning('Telnyx webhook: inbound message has no assigned DID');
            return;
        }

        $conversation = SmsConversation::withoutGlobalScope(TenantScope::class)->firstOrCreate(
            ['did_number' => $to, 'contact_number' => $from],
            ['tenant_id' => $tenantId, 'status' => 'new'],
        );

        if ($conversation->tenant_id !== null && $conversation->tenant_id !== $tenantId) {
            Log::warning('Telnyx webhook: inbound DID ownership changed');
            return;
        }

        if ($msgId !== null && SmsMessage::where('telnyx_message_id', $msgId)->exists()) {
            return;
        }

        $conversation->messages()->create([
            'body'              => $text,
            'direction'         => 'inbound',
            'status'            => 'received',
            'telnyx_message_id' => $msgId,
            'telnyx_event_id'   => $eventId,
            'sent_at'           => now(),
        ]);

        $conversation->update(['last_message_at' => now(), 'status' => 'new']);
        if ($conversation->contact_id === null && ($contact = Contact::uniqueIdForPhone($tenantId, $from))) {
            SmsConversation::forTenant($tenantId)->whereKey($conversation->id)->whereNull('contact_id')
                ->update(['contact_id' => $contact]);
        }
        $this->dispatch->applyConsent($conversation, $text, $occurredAt);
    }

    private function handleMessageStatus(array $payload, string $eventType, ?string $verifiedTenant): bool
    {
        $messageId = $payload['id'] ?? null;
        if (!is_string($messageId) || $messageId === '' || strlen($messageId) > 255) {
            return true;
        }

        $message = SmsMessage::where('telnyx_message_id', $messageId)->lockForUpdate()->first();
        if (!$message) {
            return $eventType !== 'message.finalized';
        }

        if ($verifiedTenant === null || $message->conversation()->withoutGlobalScope(TenantScope::class)->value('tenant_id') !== $verifiedTenant) {
            return false;
        }
        if ($message->direction !== 'outbound') {
            return true;
        }

        $status = match ($eventType) {
            'message.sent' => 'sent',
            'message.delivered' => 'delivered',
            'message.failed' => 'failed',
            'message.finalized' => $this->finalizedRecipientStatus($message, $payload['to'] ?? []),
        };

        // Keep the strongest observed outcome regardless of callback arrival order.
        $rank = ['sent' => 1, 'unconfirmed' => 2, 'failed' => 3, 'delivered' => 4];
        if ($status === null || $rank[$status] <= ($rank[$message->status] ?? 0)) {
            return true;
        }

        $update = ['status' => $status];
        if ($status === 'delivered') {
            $update['delivered_at'] = now();
            $update['error_message'] = null;
        }

        $message->update($update);
        return true;
    }

    private function finalizedRecipientStatus(SmsMessage $message, mixed $recipients): ?string
    {
        if (!is_array($recipients)) {
            return null;
        }

        $contact = $message->conversation()->withoutGlobalScope(TenantScope::class)->value('contact_number');
        foreach ($recipients as $recipient) {
            if ($contact !== null && ($recipient['phone_number'] ?? null) === $contact) {
                return match ($recipient['status'] ?? null) {
                    'delivered' => 'delivered',
                    'delivery_unconfirmed' => 'unconfirmed',
                    'delivery_failed', 'sending_failed' => 'failed',
                    default => null,
                };
            }
        }

        return null;
    }
}

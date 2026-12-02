<?php

namespace App\Http\Controllers\SMS;

use App\Http\Controllers\Controller;
use App\Models\Scopes\TenantScope;
use App\Models\SmsConversation;
use App\Models\SmsMessage;
use App\Services\Telnyx\TelnyxService;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class SmsController extends Controller
{
    // ── Web UI ────────────────────────────────────────────────────────────────

    public function index(): Response
    {
        return Inertia::render('SMS/Index', [
            'conversations'    => SmsConversation::with('latestMessage')
                ->latest('last_message_at')
                ->paginate(30),
            'telnyx_available' => TelnyxService::configured(),
        ]);
    }

    public function show(SmsConversation $conversation): Response
    {
        $conversation->load('messages');
        $conversation->update(['status' => 'read']);

        return Inertia::render('SMS/Index', [
            'conversations'       => SmsConversation::latest('last_message_at')->paginate(30),
            'active_conversation' => $conversation,
            'telnyx_available'    => TelnyxService::configured(),
        ]);
    }

    public function send(Request $request, SmsConversation $conversation): \Illuminate\Http\RedirectResponse
    {
        $request->validate(['body' => ['required', 'string', 'max:1600']]);

        if (!TelnyxService::configured()) {
            return redirect()->back()->withErrors(['body' => 'Telnyx is not configured. Connect your account in Settings → Integrations.']);
        }

        // Verify the conversation's DID is owned by the authenticated user's tenant.
        // ->when($tenantId, ...) would silently become an unrestricted lookup for
        // null tenant_id — so we use an explicit branch instead.
        $didOwned = $this->tenantOwnsDid(auth()->user(), $conversation->did_number);
        if (!$didOwned) {
            return redirect()->back()->withErrors(['body' => 'You are not authorized to send from that number.']);
        }

        try {
            $telnyx = TelnyxService::make();
            $result = $telnyx->sendSms(
                from: $conversation->did_number,
                to:   $conversation->contact_number,
                text: $request->input('body'),
            );

            DB::transaction(function () use ($conversation, $request, $result) {
                $message = $conversation->messages()->create([
                    'body'              => $request->input('body'),
                    'direction'         => 'outbound',
                    'status'            => $result['success'] ? 'sent' : 'failed',
                    'telnyx_message_id' => $result['message_id'],
                    'error_message'     => $result['error'],
                    'cost'              => $result['cost'] ? (float) ($result['cost']['amount'] ?? 0) : null,
                    'sent_at'           => $result['success'] ? now() : null,
                    'sent_by'           => auth()->id(),
                ]);

                $conversation->update(['last_message_at' => now()]);

                return $message;
            });

            if (!$result['success']) {
                return redirect()->back()->withErrors(['body' => 'SMS delivery failed: ' . ($result['error'] ?? 'Unknown error')]);
            }
        } catch (\RuntimeException $e) {
            return redirect()->back()->withErrors(['body' => $e->getMessage()]);
        }

        return redirect()->route('sms.show', $conversation);
    }

    public function compose(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'to'   => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'from' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'body' => ['required', 'string', 'max:1600'],
        ]);

        if (!TelnyxService::configured()) {
            return redirect()->back()->withErrors(['body' => 'Telnyx is not configured.']);
        }

        // Verify the caller owns the from-number (tenant-scoped DID check).
        $didOwned = $this->tenantOwnsDid(auth()->user(), $request->input('from'));
        if (!$didOwned) {
            return redirect()->back()->withErrors(['from' => 'You are not authorized to send from that number.']);
        }

        // Resolve the DID's owning tenant so the conversation carries the correct tenant_id.
        // For regular tenant users this matches their own tenant; for superadmin it may differ.
        $didTenantId = DB::table('dids')
            ->where('number', $request->input('from'))
            ->value('tenant_id');

        try {
            $telnyx = TelnyxService::make();
            $result = $telnyx->sendSms(
                from: $request->input('from'),
                to:   $request->input('to'),
                text: $request->input('body'),
            );

            $from = $request->input('from');
            $to   = $request->input('to');
            $body = $request->input('body');

            $convo = DB::transaction(function () use ($from, $to, $body, $result, $didTenantId) {
                // Bypass TenantScope so we can search/create by the natural unique key
                // (did_number, contact_number). The DID is globally unique so this lookup
                // is implicitly tenant-scoped. We pass tenant_id explicitly in defaults.
                $convo = SmsConversation::withoutGlobalScope(TenantScope::class)
                    ->firstOrCreate(
                        ['did_number' => $from, 'contact_number' => $to],
                        ['tenant_id' => $didTenantId, 'status' => 'open'],
                    );
                $convo->messages()->create([
                    'body'              => $body,
                    'direction'         => 'outbound',
                    'status'            => $result['success'] ? 'sent' : 'failed',
                    'telnyx_message_id' => $result['message_id'],
                    'error_message'     => $result['error'],
                    'cost'              => $result['cost'] ? (float) ($result['cost']['amount'] ?? 0) : null,
                    'sent_at'           => $result['success'] ? now() : null,
                    'sent_by'           => auth()->id(),
                ]);
                $convo->update(['last_message_at' => now()]);
                return $convo;
            });

            if (!$result['success']) {
                return redirect()->back()->withErrors(['body' => 'SMS delivery failed: ' . ($result['error'] ?? 'Unknown error')]);
            }

            return redirect()->route('sms.show', $convo);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withErrors(['body' => $e->getMessage()]);
        }
    }

    // ── DID ownership verification ────────────────────────────────────────────

    /**
     * Verify that $user is authorized to send from $didNumber.
     *
     * - Regular tenant user: DID must exist and belong to their tenant.
     * - Verified superadmin (tenant_id = null + superadmin role): DID must exist
     *   in the system (tenant unrestricted — superadmin manages all tenants).
     * - Any other null-tenant user: denied (no tenant context, not superadmin).
     */
    private function tenantOwnsDid(\App\Models\User $user, string $didNumber): bool
    {
        $tenantId = $user->tenant_id;

        if ($tenantId !== null) {
            return DB::table('dids')
                ->where('number', $didNumber)
                ->where('tenant_id', $tenantId)
                ->exists();
        }

        if ($user->hasRole('superadmin')) {
            return DB::table('dids')->where('number', $didNumber)->exists();
        }

        // No tenant context and not superadmin: deny unconditionally.
        return false;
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
        $publicKey = config('nexvary.telnyx.webhook_public_key');
        if (empty($publicKey)) {
            Log::critical('Telnyx webhook rejected: webhook_public_key not configured. Configure it in nexvary.telnyx.webhook_public_key.');
            return response('Webhook not configured', 403);
        }

        // ── 2. Verify Ed25519 signature ───────────────────────────────────────
        try {
            if (!TelnyxService::verifyIncomingWebhook($request)) {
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
        $payload = $event['payload'] ?? null;

        if (!is_string($eventId) || $eventId === '' || strlen($eventId) > 255
            || !is_string($eventType) || !is_array($payload)) {
            return response('Bad Request', 400);
        }

        if (!in_array($eventType, ['message.received', 'message.sent', 'message.delivered', 'message.failed', 'message.finalized'], true)) {
            return response('', 200);
        }

        try {
            $processed = DB::transaction(function () use ($eventId, $eventType, $payload): bool {
                $receipts = DB::table('telnyx_webhook_receipts');
                if ($receipts->insertOrIgnore(['event_id' => $eventId, 'processed_at' => now()]) === 0
                    || SmsMessage::where('telnyx_event_id', $eventId)->exists()) {
                    return true;
                }

                if ($eventType === 'message.received') {
                    $this->handleInboundMessage($payload, $eventId);
                    return true;
                }

                if (!$this->handleMessageStatus($payload, $eventType)) {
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

    private function handleInboundMessage(array $payload, string $eventId): void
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

        if ($tenantId === null) {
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
    }

    private function handleMessageStatus(array $payload, string $eventType): bool
    {
        $messageId = $payload['id'] ?? null;
        if (!is_string($messageId) || $messageId === '' || strlen($messageId) > 255) {
            return true;
        }

        $message = SmsMessage::where('telnyx_message_id', $messageId)->lockForUpdate()->first();
        if (!$message) {
            return $eventType !== 'message.finalized';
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

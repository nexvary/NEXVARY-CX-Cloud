<?php

use App\Models\SmsConversation;
use App\Models\SmsMessage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

// ── Helpers ───────────────────────────────────────────────────────────────────

function makeSmsAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

/**
 * Seed a DID number assigned to a specific tenant.
 */
function seedDid(string $number, string $tenantId): void
{
    DB::table('dids')->insert([
        'id'          => Str::uuid(),
        'tenant_id'   => $tenantId,
        'number'      => $number,
        'sms_enabled' => true,
        'enabled'     => true,
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
}

/**
 * Build and sign a Telnyx webhook payload.
 *
 * The signature is computed over the raw JSON string (timestamp|body).
 * Callers must POST the rawBody verbatim so $request->getContent() matches
 * exactly what was signed — posting a decoded array would give form-encoded
 * content that doesn't match.
 */
function buildWebhookRequest(array $payload, string $secretKey, ?int $timestamp = null): array
{
    $timestamp = $timestamp ?? now()->timestamp;
    $rawBody   = json_encode($payload);
    $signed    = $timestamp . '|' . $rawBody;
    $sig       = base64_encode(sodium_crypto_sign_detached($signed, $secretKey));

    return [
        'rawBody' => $rawBody,
        'headers' => [
            'telnyx-signature-ed25519' => $sig,
            'telnyx-timestamp'         => (string) $timestamp,
        ],
    ];
}

/**
 * Post a signed Telnyx webhook request with the correct JSON content type.
 *
 * Headers must be placed in the server array with the HTTP_ prefix so that
 * $request->getContent() returns exactly the signed JSON string and
 * $request->header() can find the signature and timestamp.
 */
function postWebhook(\Tests\TestCase $test, array $req): \Illuminate\Testing\TestResponse
{
    return $test->call(
        'POST',
        '/webhooks/telnyx',
        [],   // parameters (not used — body is in $content)
        [],   // cookies
        [],   // files
        [
            'CONTENT_TYPE'                     => 'application/json',
            'HTTP_TELNYX_SIGNATURE_ED25519'    => $req['headers']['telnyx-signature-ed25519'],
            'HTTP_TELNYX_TIMESTAMP'            => $req['headers']['telnyx-timestamp'],
        ],
        $req['rawBody']
    );
}

function inboundPayload(string $to, string $from, string $text = 'Hello'): array
{
    return [
        'data' => [
            'id'         => Str::uuid(),
            'event_type' => 'message.received',
            'payload'    => [
                'from' => ['phone_number' => $from],
                'to'   => [['phone_number' => $to]],
                'text' => $text,
                'id'   => Str::uuid(),
            ],
        ],
    ];
}

function statusPayload(string $eventType, string $messageId): array
{
    return [
        'data' => [
            'id'         => Str::uuid(),
            'event_type' => $eventType,
            'payload'    => ['id' => $messageId],
        ],
    ];
}

function finalizedSmsPayload(string $messageId, string $number, string $status): array
{
    $payload = statusPayload('message.finalized', $messageId);
    $payload['data']['payload']['to'] = [
        ['phone_number' => '+15550000099', 'status' => 'delivered'],
        ['phone_number' => $number, 'status' => $status],
    ];

    return $payload;
}

// ── Webhook signature verification ───────────────────────────────────────────

it('rejects webhook when webhook_public_key is not configured', function () {
    config(['nexvary.telnyx.webhook_public_key' => null]);

    $this->post('/webhooks/telnyx', [], [])->assertForbidden();
});

it('rejects webhook with an invalid Ed25519 signature', function () {
    $kp        = sodium_crypto_sign_keypair();
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    $rawBody = json_encode(inboundPayload('+10000000001', '+15550000001'));
    $this->call('POST', '/webhooks/telnyx', [], [], [], [
        'CONTENT_TYPE'                     => 'application/json',
        'HTTP_TELNYX_SIGNATURE_ED25519'    => base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES)),
        'HTTP_TELNYX_TIMESTAMP'            => (string) now()->timestamp,
    ], $rawBody)->assertForbidden();
});

it('rejects webhook with a timestamp older than 5 minutes (replay protection)', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    $payload = inboundPayload('+10000000001', '+15550000001');
    $req     = buildWebhookRequest($payload, $secretKey, now()->subMinutes(6)->timestamp);

    postWebhook($this, $req)->assertForbidden();
});

// ── Inbound message: tenant resolution via DID ────────────────────────────────

it('creates inbound conversation with correct tenant_id resolved from DID ownership', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    [$tenant,] = makeSmsAdmin();
    seedDid('+10000000001', $tenant->id);

    $payload = inboundPayload('+10000000001', '+15550000001');
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    $this->assertDatabaseHas('sms_conversations', [
        'did_number'     => '+10000000001',
        'contact_number' => '+15550000001',
        'tenant_id'      => $tenant->id,
    ]);

    $this->assertDatabaseHas('sms_messages', [
        'direction' => 'inbound',
        'status'    => 'received',
        'body'      => 'Hello',
    ]);
});

it('discards inbound message for a DID not assigned to any tenant', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    // No DID seeded for this number
    $payload = inboundPayload('+19990000000', '+15550000001');
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    $this->assertDatabaseMissing('sms_conversations', ['did_number' => '+19990000000']);
    $this->assertDatabaseCount('sms_messages', 0);
});

it('discards inbound message for a DID seeded with no tenant_id', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    // DID exists but has no tenant assigned
    DB::table('dids')->insert([
        'id' => Str::uuid(), 'tenant_id' => null, 'number' => '+18880000001',
        'sms_enabled' => true, 'enabled' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $payload = inboundPayload('+18880000001', '+15550000001');
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    $this->assertDatabaseCount('sms_messages', 0);
});

// ── Idempotency ───────────────────────────────────────────────────────────────

it('processes a duplicate webhook event idempotently (no duplicate message)', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    [$tenant,] = makeSmsAdmin();
    seedDid('+10000000002', $tenant->id);

    $eventId   = Str::uuid();
    $messageId = Str::uuid();
    $payload   = [
        'data' => [
            'id'         => $eventId,
            'event_type' => 'message.received',
            'payload'    => [
                'from' => ['phone_number' => '+15550000002'],
                'to'   => [['phone_number' => '+10000000002']],
                'text' => 'Duplicate test',
                'id'   => $messageId,
            ],
        ],
    ];
    $req = buildWebhookRequest($payload, $secretKey);

    // First delivery
    postWebhook($this, $req)->assertOk();
    $count1 = SmsMessage::where('telnyx_event_id', $eventId)->count();
    expect($count1)->toBe(1);

    // Re-delivery of same event (new timestamp so signature must be re-generated)
    $req2 = buildWebhookRequest($payload, $secretKey);
    postWebhook($this, $req2)->assertOk();
    $count2 = SmsMessage::where('telnyx_event_id', $eventId)->count();
    expect($count2)->toBe(1); // still exactly one — idempotent
});

// ── Delivery status updates ───────────────────────────────────────────────────

it('updates message status for a matching delivery event', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    [$tenant, $user] = makeSmsAdmin();
    $convo = SmsConversation::withoutGlobalScopes()->create([
        'id' => Str::uuid(), 'tenant_id' => $tenant->id,
        'did_number' => '+10000000003', 'contact_number' => '+15550000003',
        'status' => 'open',
    ]);
    $telnyxMessageId = Str::uuid();
    $convo->messages()->create([
        'body'              => 'Hello',
        'direction'         => 'outbound',
        'status'            => 'sent',
        'telnyx_message_id' => $telnyxMessageId,
        'sent_by'           => $user->id,
    ]);

    $payload = statusPayload('message.delivered', $telnyxMessageId);
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    $this->assertDatabaseHas('sms_messages', [
        'telnyx_message_id' => $telnyxMessageId,
        'status'            => 'delivered',
    ]);
});

it('ignores delivery event for an unknown telnyx_message_id without touching other records', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    $payload = statusPayload('message.delivered', Str::uuid());
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    // No crash, no data mutation
    $this->assertDatabaseCount('sms_messages', 0);
});

it('does not overwrite delivered status with a late sent event', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    [$tenant, $user] = makeSmsAdmin();
    $convo = SmsConversation::withoutGlobalScopes()->create([
        'id' => Str::uuid(), 'tenant_id' => $tenant->id,
        'did_number' => '+10000000004', 'contact_number' => '+15550000004',
        'status' => 'open',
    ]);
    $telnyxMessageId = Str::uuid();
    $convo->messages()->create([
        'body'              => 'Already delivered',
        'direction'         => 'outbound',
        'status'            => 'delivered',         // already at final state
        'telnyx_message_id' => $telnyxMessageId,
        'sent_by'           => $user->id,
        'delivered_at'      => now(),
    ]);

    // A late 'message.sent' event must not regress the status
    $payload = statusPayload('message.sent', $telnyxMessageId);
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    $this->assertDatabaseHas('sms_messages', [
        'telnyx_message_id' => $telnyxMessageId,
        'status'            => 'delivered',         // unchanged
    ]);
});

it('applies the addressed finalized result once and preserves stronger delivery evidence', function () {
    $keys = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($keys);
    config(['nexvary.telnyx.webhook_public_key' => base64_encode(sodium_crypto_sign_publickey($keys))]);

    [$tenant] = makeSmsAdmin();
    $conversation = SmsConversation::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id, 'did_number' => '+10000000004', 'contact_number' => '+15550000004',
    ]);
    $message = $conversation->messages()->create([
        'body' => 'Synthetic outgoing message', 'direction' => 'outbound', 'status' => 'sent',
        'telnyx_message_id' => Str::uuid(),
    ]);

    $post = fn (array $payload) => postWebhook($this, buildWebhookRequest($payload, $secretKey));
    $unconfirmed = finalizedSmsPayload($message->telnyx_message_id, $conversation->contact_number, 'delivery_unconfirmed');
    $post($unconfirmed)->assertOk();
    expect($message->refresh()->status)->toBe('unconfirmed');

    $failure = finalizedSmsPayload($message->telnyx_message_id, $conversation->contact_number, 'delivery_failed');
    $post($failure)->assertOk();
    expect($message->refresh()->status)->toBe('failed');

    $changedReplay = $unconfirmed;
    $changedReplay['data']['payload']['to'][1]['status'] = 'delivered';
    $post($changedReplay)->assertOk();
    $post(statusPayload('message.sent', $message->telnyx_message_id))->assertOk();
    expect($message->refresh()->status)->toBe('failed');

    $delivered = finalizedSmsPayload($message->telnyx_message_id, $conversation->contact_number, 'delivered');
    $post($delivered)->assertOk();
    $message->refresh();
    expect($message->status)->toBe('delivered')->and($message->delivered_at)->not->toBeNull();
    $firstDelivery = $message->delivered_at->toDateTimeString();

    $this->travel(10)->seconds();
    $post($delivered)->assertOk();
    $post(finalizedSmsPayload($message->telnyx_message_id, $conversation->contact_number, 'sending_failed'))->assertOk();
    $post(statusPayload('message.delivered', $message->telnyx_message_id))->assertOk();
    $message->refresh();
    expect($message->status)->toBe('delivered')->and($message->delivered_at->toDateTimeString())->toBe($firstDelivery);
    $this->assertDatabaseCount('telnyx_webhook_receipts', 6);
});

it('retries finalized events received before the outbound message is saved', function () {
    $keys = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($keys);
    config(['nexvary.telnyx.webhook_public_key' => base64_encode(sodium_crypto_sign_publickey($keys))]);

    $messageId = (string) Str::uuid();
    $payload = finalizedSmsPayload($messageId, '+15550000004', 'delivered');
    postWebhook($this, buildWebhookRequest($payload, $secretKey))->assertServiceUnavailable();
    $this->assertDatabaseCount('telnyx_webhook_receipts', 0);

    [$tenant] = makeSmsAdmin();
    $conversation = SmsConversation::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id, 'did_number' => '+10000000004', 'contact_number' => '+15550000004',
    ]);
    $message = $conversation->messages()->create([
        'body' => 'Synthetic outgoing message', 'direction' => 'outbound', 'status' => 'sent',
        'telnyx_message_id' => $messageId,
    ]);

    postWebhook($this, buildWebhookRequest($payload, $secretKey))->assertOk();
    expect($message->refresh()->status)->toBe('delivered');
    $this->assertDatabaseCount('telnyx_webhook_receipts', 1);
});

it('keeps a reassigned DID webhook out of the previous tenant conversation', function () {
    $keys = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($keys);
    config(['nexvary.telnyx.webhook_public_key' => base64_encode(sodium_crypto_sign_publickey($keys))]);

    [$oldTenant] = makeSmsAdmin();
    [$currentTenant] = makeSmsAdmin();
    seedDid('+10000000004', $currentTenant->id);
    SmsConversation::withoutGlobalScopes()->create([
        'tenant_id' => $oldTenant->id, 'did_number' => '+10000000004', 'contact_number' => '+15550000004',
    ]);

    $payload = inboundPayload('+10000000004', '+15550000004');
    postWebhook($this, buildWebhookRequest($payload, $secretKey))->assertOk();
    $this->assertDatabaseCount('sms_messages', 0);
});

// ── Cross-tenant isolation ────────────────────────────────────────────────────

it('prevents tenant A from reading tenant B SMS conversations via show route', function () {
    [$tenantA, $userA] = makeSmsAdmin();
    [$tenantB,]        = makeSmsAdmin();

    $convoB = SmsConversation::withoutGlobalScopes()->create([
        'id' => Str::uuid(), 'tenant_id' => $tenantB->id,
        'did_number' => '+10000000005', 'contact_number' => '+15550000005',
        'status' => 'open',
    ]);

    // Route model binding applies TenantScope — tenantA cannot resolve tenantB's conversation
    $this->actingAs($userA)->get("/sms/{$convoB->id}")->assertNotFound();
});

it('prevents tenant A from sending on a DID owned by tenant B', function () {
    [$tenantA, $userA] = makeSmsAdmin();
    [$tenantB,]        = makeSmsAdmin();

    // DID owned by tenant B
    seedDid('+10000000006', $tenantB->id);

    $convoB = SmsConversation::withoutGlobalScopes()->create([
        'id' => Str::uuid(), 'tenant_id' => $tenantB->id,
        'did_number' => '+10000000006', 'contact_number' => '+15550000006',
        'status' => 'open',
    ]);

    // tenantA tries to send on tenantB's conversation — blocked by both route model binding
    // (scope) AND tenantOwnsDid check.
    $this->actingAs($userA)
        ->post("/sms/{$convoB->id}", ['body' => 'Cross-tenant message'])
        ->assertNotFound(); // route model binding rejects it first
});

// ── Legacy null-tenant conversation ───────────────────────────────────────────

it('handles a legacy null-tenant conversation without creating a duplicate', function () {
    $kp        = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($kp);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($kp));
    config(['nexvary.telnyx.webhook_public_key' => $publicKey]);

    [$tenant,] = makeSmsAdmin();
    seedDid('+10000000007', $tenant->id);

    // Pre-existing conversation with no tenant_id (legacy record)
    SmsConversation::withoutGlobalScopes()->create([
        'id'             => Str::uuid(),
        'tenant_id'      => null,
        'did_number'     => '+10000000007',
        'contact_number' => '+15550000007',
        'status'         => 'open',
    ]);

    $payload = inboundPayload('+10000000007', '+15550000007');
    $req     = buildWebhookRequest($payload, $secretKey);

    postWebhook($this, $req)->assertOk();

    // The unique constraint prevents a second conversation — only one exists
    $count = SmsConversation::withoutGlobalScopes()
        ->where('did_number', '+10000000007')
        ->where('contact_number', '+15550000007')
        ->count();
    expect($count)->toBe(1);

    // A message was added (to the existing legacy conversation)
    $this->assertDatabaseHas('sms_messages', [
        'direction' => 'inbound',
        'body'      => 'Hello',
    ]);
});

it('composes SMS from an eligible own number and reports the resulting status in the thread', function () {
    [$tenant, $user] = makeSmsAdmin();
    [$otherTenant] = makeSmsAdmin();
    $eligible = '+12025550101';
    $disabled = '+12025550102';
    $foreign = '+12025550103';
    $recipient = '+12025550104';
    seedDid($eligible, $tenant->id);
    seedDid($disabled, $tenant->id);
    seedDid($foreign, $otherTenant->id);
    DB::table('dids')->where('number', $disabled)->update(['sms_enabled' => false]);

    $this->actingAs($user)->get(route('sms.index'))->assertInertia(fn ($page) => $page
        ->component('SMS/Index')->where('telnyx_available', false)->has('senders', 0));
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))]);
    $provider = \Illuminate\Support\Facades\Http::class;
    $provider::preventStrayRequests();
    $provider::fake(['https://api.telnyx.com/v2/messages' => $provider::sequence()
        ->push(['data' => ['id' => (string) Str::uuid()]], 200)
        ->push(['errors' => [['detail' => 'Synthetic refusal']]], 422)]);

    $this->get(route('sms.index'))->assertInertia(fn ($page) => $page
        ->where('telnyx_available', true)->where('senders', [$eligible]));
    foreach ([$disabled, $foreign] as $from) {
        $this->from(route('sms.index'))->post(route('sms.compose'), [
            'from' => $from, 'to' => $recipient, 'body' => 'Fixture body',
        ])->assertSessionHasErrors('from');
    }
    $provider::assertNothingSent();

    $submission = ['from' => $eligible, 'to' => $recipient, 'body' => 'Fixture body', 'dispatch_id' => (string) Str::uuid()];
    $this->post(route('sms.compose'), $submission)->assertRedirect();
    $this->post(route('sms.compose'), $submission)->assertRedirect();
    $this->post(route('sms.compose'), array_replace($submission, ['body' => 'Changed body']))
        ->assertSessionHasErrors('body');
    $conversation = SmsConversation::query()->where('contact_number', $recipient)->sole();
    expect($conversation->tenant_id)->toBe($tenant->id);
    expect($conversation->messages()->count())->toBe(1);
    expect($conversation->messages()->sole()->status)->toBe('queued');
    $provider::assertNothingSent();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();

    $this->get(route('sms.show', $conversation))->assertInertia(fn ($page) => $page
        ->where('senders', [$eligible])
        ->where('active_conversation.messages.0.status', 'sent')
        ->missing('active_conversation.messages.0.telnyx_message_id'));

    $this->post(route('sms.send', $conversation), ['body' => 'Fixture reply'])->assertRedirect();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();

    $this->get(route('sms.show', $conversation))->assertInertia(fn ($page) => $page
        ->where('active_conversation.messages.1.status', 'failed')
        ->missing('active_conversation.messages.1.error_message'));
    $provider::assertSentCount(2);
});

it('retries an explicitly rate-limited SMS with the same provider key and denies senders disabled before dispatch', function () {
    [$tenant, $user] = makeSmsAdmin();
    $from = '+12025550111';
    seedDid($from, $tenant->id);
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))]);
    $provider = \Illuminate\Support\Facades\Http::class;
    $provider::preventStrayRequests();
    $ref = (string) Str::uuid();
    $provider::fake(['https://api.telnyx.com/v2/messages' => $provider::sequence()
        ->push([], 429)
        ->push(['data' => ['id' => $ref]], 200)]);

    $this->actingAs($user)->post(route('sms.compose'), ['from' => $from, 'to' => '+12025550112', 'body' => 'Fixture retry'])
        ->assertRedirect();
    $message = SmsMessage::query()->sole();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    expect($message->refresh()->status)->toBe('queued');
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $provider::assertSentCount(1);
    $this->travel(61)->seconds();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    expect($message->refresh()->status)->toBe('sent')->and($message->telnyx_message_id)->toBe($ref);
    $provider::assertSentCount(2);
    expect($provider::recorded()->map(fn ($entry) => $entry[0]->header('Idempotency-Key'))->all())
        ->toBe([[$message->id], [$message->id]]);

    $this->post(route('sms.compose'), ['from' => $from, 'to' => '+12025550113', 'body' => 'Fixture no send'])
        ->assertRedirect();
    DB::table('dids')->where('number', $from)->update(['sms_enabled' => false]);
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $provider::assertSentCount(2);
    expect(SmsMessage::query()->where('body', 'Fixture no send')->sole()->status)->toBe('failed');
});

it('applies signed STOP and START in order for the owning sender and recipient', function () {
    [$tenant, $user] = makeSmsAdmin();
    $sender = '+12025550121';
    $otherSender = '+12025550122';
    $recipient = '+12025550123';
    seedDid($sender, $tenant->id);
    seedDid($otherSender, $tenant->id);
    $pair = sodium_crypto_sign_keypair();
    config([
        'nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32)),
        'nexvary.telnyx.webhook_public_key' => base64_encode(sodium_crypto_sign_publickey($pair)),
    ]);
    $provider = \Illuminate\Support\Facades\Http::class;
    $provider::preventStrayRequests();
    $provider::fake(['https://api.telnyx.com/v2/messages' => $provider::response(['data' => ['id' => (string) Str::uuid()]])]);
    $base = now()->subMinutes(2);
    $event = function (string $body, ?string $occurredAt) use ($sender, $recipient, $pair) {
        $payload = inboundPayload($sender, $recipient, $body);
        $payload['data']['occurred_at'] = $occurredAt;

        return postWebhook($this, buildWebhookRequest($payload, sodium_crypto_sign_secretkey($pair)));
    };

    $request = ['from' => $sender, 'to' => $recipient, 'body' => 'Before opt-out'];
    $this->actingAs($user)->post(route('sms.compose'), $request)->assertRedirect();
    $event(' STOP ', $base->copy()->addSeconds(30)->toIso8601String())->assertOk();
    $thread = SmsConversation::query()->where('did_number', $sender)->sole();
    expect($thread->opted_out_at)->not->toBeNull();
    expect(SmsMessage::query()->where('body', $request['body'])->sole()->status)->toBe('failed');
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $provider::assertNothingSent();
    $this->get(route('sms.show', $thread))->assertInertia(fn ($page) => $page->has('active_conversation.opted_out_at'));
    $this->post(route('sms.send', $thread), ['body' => 'Blocked reply'])->assertSessionHasErrors('body');
    $event('START', null)->assertOk();
    expect($thread->refresh()->opted_out_at)->not->toBeNull();
    $this->post(route('sms.compose'), array_replace($request, ['from' => $otherSender]))->assertRedirect();

    $event('START', $base->copy()->addSeconds(60)->toIso8601String())->assertOk();
    $event('STOP', $base->copy()->addSeconds(20)->toIso8601String())->assertOk();
    expect($thread->refresh()->opted_out_at)->toBeNull();
    $this->post(route('sms.send', $thread), ['body' => 'After opt-in'])->assertRedirect();
    expect(SmsMessage::query()->where('body', 'After opt-in')->sole()->status)->toBe('queued');
});

it('limits new sends per organization without charging duplicate submissions', function () {
    [$tenant, $actor] = makeSmsAdmin();
    [$otherTenant, $otherActor] = makeSmsAdmin();
    $colleague = User::factory()->create(['tenant_id' => $tenant->id]);
    $from = '+12025550131';
    $otherFrom = '+12025550132';
    seedDid($from, $tenant->id);
    seedDid($otherFrom, $otherTenant->id);
    config([
        'nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32)),
        'nexvary.telnyx.sms_per_tenant_minute' => 1,
    ]);
    $api = \Illuminate\Support\Facades\Http::class;
    $api::preventStrayRequests();

    $first = ['from' => $from, 'to' => '+12025550133', 'body' => 'First', 'dispatch_id' => (string) Str::uuid()];
    $this->actingAs($actor)->post(route('sms.compose'), $first)->assertRedirect();
    $this->post(route('sms.compose'), $first)->assertRedirect();
    expect(SmsMessage::query()->count())->toBe(1);

    $second = array_replace($first, ['to' => '+12025550134', 'dispatch_id' => (string) Str::uuid()]);
    $this->actingAs($colleague)->post(route('sms.compose'), $second)
        ->assertSessionHasErrors(['body' => 'sms.rate_limited']);
    expect(SmsMessage::query()->count())->toBe(1);

    $this->actingAs($otherActor)->post(route('sms.compose'), array_replace($second, ['from' => $otherFrom]))
        ->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->travel(61)->seconds();
    $this->actingAs($colleague)->post(route('sms.compose'), $second)
        ->assertRedirect()->assertSessionDoesntHaveErrors();
    expect(SmsMessage::query()->count())->toBe(3);
    $api::assertNothingSent();
});

it('lists mobile SMS threads and messages within the authenticated organization', function () {
    [$tenant, $actor] = makeSmsAdmin();
    [$foreignTenant] = makeSmsAdmin();
    $own = SmsConversation::create([
        'tenant_id' => $tenant->id, 'did_number' => '+12025550141', 'contact_number' => '+12025550142',
        'status' => 'new', 'last_message_at' => now(),
    ]);
    $other = SmsConversation::create([
        'tenant_id' => $foreignTenant->id, 'did_number' => '+12025550143', 'contact_number' => '+12025550144',
        'status' => 'new', 'last_message_at' => now(),
    ]);
    $own->messages()->create(['body' => 'My synthetic message', 'direction' => 'inbound', 'status' => 'received']);
    $other->messages()->create(['body' => 'Other synthetic message', 'direction' => 'inbound', 'status' => 'received']);

    $this->getJson('/api/mobile/v1/sms')->assertUnauthorized();
    $token = $actor->createToken('Fixture inbox', ['mobile'])->plainTextToken;
    $this->withToken($token)->getJson('/api/mobile/v1/status?include=details')
        ->assertOk()->assertJsonPath('capabilities.sms_inbox', true);
    $this->getJson('/api/mobile/v1/sms?per_page=0')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id)->assertJsonPath('current_page', 1);
    $this->getJson('/api/mobile/v1/sms/'.$own->id)->assertOk()
        ->assertJsonPath('conversation.id', $own->id)->assertJsonCount(1, 'messages')
        ->assertJsonPath('messages.0.body', 'My synthetic message');
    $this->getJson('/api/mobile/v1/sms/'.$other->id)->assertNotFound();
});

it('links inbound and outgoing conversations only to the unique eligible contact in the same organization', function () {
    [$tenant, $actor] = makeSmsAdmin();
    [$foreign] = makeSmsAdmin();
    $number = '+12025550181';
    $own = \App\Models\Contact::create(['tenant_id' => $tenant->id, 'name' => 'Own fixture', 'phone' => $number]);
    \App\Models\Contact::create(['tenant_id' => $foreign->id, 'name' => 'Foreign fixture', 'phone' => $number]);
    $inbound = '+12025550182';
    $outbound = '+12025550183';
    seedDid($inbound, $tenant->id);
    seedDid($outbound, $tenant->id);
    $keyPair = sodium_crypto_sign_keypair();
    config([
        'nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32)),
        'nexvary.telnyx.webhook_public_key' => base64_encode(sodium_crypto_sign_publickey($keyPair)),
    ]);
    postWebhook($this, buildWebhookRequest(inboundPayload($inbound, $number), sodium_crypto_sign_secretkey($keyPair)))->assertOk();
    $this->actingAs($actor)->post(route('sms.compose'), ['from' => $outbound, 'to' => $number, 'body' => 'Queued fixture'])
        ->assertRedirect();
    expect(SmsConversation::forTenant($tenant->id)->where('contact_number', $number)->pluck('contact_id')->all())
        ->toBe([$own->id, $own->id]);
});

it('uses only the server profile and holds rate-limited retries across profile changes', function () {
    [$tenant, $user] = makeSmsAdmin();
    $from = '+12025550111';
    seedDid($from, $tenant->id);
    $profile = (string) Str::uuid();
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32)),
        'nexvary.telnyx.messaging_profile_id' => $profile]);
    $http = \Illuminate\Support\Facades\Http::class;
    $http::preventStrayRequests();
    $http::fake(['https://api.telnyx.com/v2/messages' => $http::response([], 429)]);

    $this->actingAs($user)->post(route('sms.compose'), ['from' => $from, 'to' => '+12025550112',
        'body' => 'Synthetic profile test', 'messaging_profile_id' => (string) Str::uuid()])
        ->assertSessionHasNoErrors();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $message = SmsMessage::query()->sole();
    $http::assertSent(fn ($request) => $request['from'] === $from && $request['messaging_profile_id'] === $profile
        && $request->header('Idempotency-Key') === [$message->id]);
    config(['nexvary.telnyx.messaging_profile_id' => (string) Str::uuid()]);
    $this->travel(61)->seconds();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $http::assertSentCount(1);
    expect($message->refresh()->status)->toBe('unconfirmed');
});

it('normalizes Arabic destination digits before validating and rejects an invalid configured profile', function () {
    [$tenant, $user] = makeSmsAdmin();
    $from = '+12025550111';
    seedDid($from, $tenant->id);
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32)),
        'nexvary.telnyx.messaging_profile_id' => 'invalid']);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake();
    $this->actingAs($user)->post(route('sms.compose'), ['from' => $from, 'to' => '+١٢٠٢٥٥۵۰۱۱۲',
        'body' => 'Synthetic digit test'])->assertSessionHasNoErrors();
    expect(SmsConversation::query()->sole()->contact_number)->toBe('+12025550112');
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    \Illuminate\Support\Facades\Http::assertNothingSent();
    expect(SmsMessage::query()->sole()->status)->toBe('failed');
});

it('estimates billable units without queuing, disclosing message text or accepting another tenant sender', function () {
    [$tenant, $user] = makeSmsAdmin();
    [$other] = makeSmsAdmin();
    $from = '+12025550121';
    seedDid($from, $tenant->id);
    seedDid('+12025550122', $other->id);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake();
    $this->actingAs($user);
    foreach ([
        ['A', 160, 'GSM-7', 160, 1], ['A', 161, 'GSM-7', 161, 2],
        ['€', 81, 'GSM-7', 162, 2], ['€', 153, 'GSM-7', 306, 3], ['🌍', 67, 'Unicode', 134, 3], ['س', 70, 'Unicode', 70, 1],
        ['س', 71, 'Unicode', 71, 2], ["\u{1F30D}", 36, 'Unicode', 72, 2],
        ['س', 671, 'Unicode', 671, 11],
    ] as [$char, $count, $encoding, $units, $parts]) {
        $this->postJson(route('sms.preview'), ['from' => $from, 'body' => str_repeat($char, $count)])
            ->assertOk()->assertExactJson(compact('encoding', 'units', 'parts') + ['limit' => 10]);
    }
    $this->postJson(route('sms.preview'), ['from' => '+12025550122', 'body' => 'private'])->assertForbidden();
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))]);
    $this->post(route('sms.compose'), ['from' => $from, 'to' => '+12025550123', 'body' => str_repeat('س', 671)])
        ->assertSessionHasErrors('body');
    expect(SmsMessage::query()->count())->toBe(0);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('holds uncertain SMS results across retries and duplicate submissions', function (int $code) {
    [$tenant, $user] = makeSmsAdmin();
    seedDid('+12025550111', $tenant->id);
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))]);
    $http = \Illuminate\Support\Facades\Http::class;
    $http::preventStrayRequests();
    $calls = 0;
    $http::fake(function () use ($http, $code, &$calls) {
        $calls++;
        if ($code === 0) {
            throw new \Illuminate\Http\Client\ConnectionException('Synthetic connection loss');
        }

        return $http::response($code === 429 ? ['data' => ['id' => (string) Str::uuid()]] : [], $code);
    });
    $payload = ['from' => '+12025550111', 'to' => '+12025550112', 'body' => 'Ambiguous outcome',
        'dispatch_id' => (string) Str::uuid()];
    $this->actingAs($user)->post(route('sms.compose'), $payload)->assertSessionHasNoErrors();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $this->travel(120)->seconds();
    $this->post(route('sms.compose'), $payload)->assertSessionHasNoErrors();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $message = SmsMessage::query()->sole();
    expect($calls)->toBe(1)->and($message->status)->toBe('unconfirmed')
        ->and($message->dispatch_due_at)->toBeNull()->and($message->dispatch_claim)->toBeNull();
})->with([0, 200, 307, 408, 409, 429, 500, 503]);

it('never resubmits an expired bound claim or a legacy uncertain queue item', function (string $status) {
    [$tenant, $user] = makeSmsAdmin();
    seedDid('+12025550111', $tenant->id);
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $this->actingAs($user)->post(route('sms.compose'), ['from' => '+12025550111', 'to' => '+12025550112',
        'body' => 'Worker interruption'])->assertSessionHasNoErrors();
    $message = SmsMessage::query()->sole();
    $message->update(['status' => $status, 'dispatch_attempts' => 1, 'dispatch_claim' => (string) Str::uuid(),
        'dispatch_due_at' => now()->subMinute(), 'dispatch_provider' => \App\Services\Telnyx\TelnyxService::make()->dispatchScope()]);
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    expect($message->refresh()->status)->toBe('unconfirmed')->and($message->dispatch_due_at)->toBeNull();
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->with(['queued', 'sending']);

function syntheticSmsPolicy(string $from, string $public): array
{
    return [
        'api_key' => Str::random(40), 'profile' => (string) Str::uuid(), 'webhook' => base64_encode($public),
        'senders' => [$from], 'monthly_usd_micros' => 10000, 'rates' => ['+1' => 9000, '+1202' => 5000],
    ];
}

it('isolates encrypted profiles, enforces approved numbers and reserves the longest prefix quote once', function () {
    [$tenant, $user] = makeSmsAdmin();
    [$other, $otherUser] = makeSmsAdmin();
    $from = '+12025550110';
    $otherFrom = '+12025550112';
    seedDid($from, $tenant->id);
    seedDid('+12025550111', $tenant->id);
    seedDid($otherFrom, $other->id);
    $policy = syntheticSmsPolicy($from, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    $otherPolicy = syntheticSmsPolicy($otherFrom, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    $account = \App\Services\SMS\TenantMessaging::class;
    $account::store($tenant->id, $policy);
    $account::store($other->id, $otherPolicy);
    expect(DB::table('organization_settings')->where('group', 'sms')->pluck('value')->implode(''))
        ->not->toContain($policy['api_key'])->not->toContain($otherPolicy['api_key']);
    $http = \Illuminate\Support\Facades\Http::class;
    $http::preventStrayRequests();
    $http::fake(fn () => $http::response(['data' => ['id' => (string) Str::uuid()]], 200));
    $this->actingAs($user)->get(route('sms.index'))->assertInertia(fn ($p) => $p->where('senders', [$from]))
        ->assertDontSee($policy['api_key'])->assertDontSee($otherPolicy['api_key']);
    $post = ['from' => $from, 'to' => '+12025550119', 'body' => str_repeat('س', 71), 'dispatch_id' => (string) Str::uuid()];
    $this->postJson(route('sms.preview'), $post)->assertOk()->assertJson(['parts' => 2, 'usd_micros' => 10000, 'permitted' => true]);
    $this->postJson(route('sms.preview'), ['from' => '+12025550111'] + $post)->assertForbidden();
    $this->postJson(route('sms.preview'), ['to' => '+442079460123'] + $post)->assertJson(['permitted' => false, 'usd_micros' => null]);
    $this->post(route('sms.compose'), ['to' => '+442079460123', 'confirmed_usd_micros' => 0] + $post)->assertSessionHasErrors('body');
    $this->post(route('sms.compose'), ['confirmed_usd_micros' => 1] + $post)->assertSessionHasErrors('body');
    $this->post(route('sms.compose'), $post)->assertSessionHasErrors('body');
    $post['confirmed_usd_micros'] = 10000;
    $this->post(route('sms.compose'), $post)->assertSessionHasNoErrors();
    $this->post(route('sms.compose'), $post)->assertSessionHasNoErrors();
    $this->post(route('sms.compose'), ['dispatch_id' => (string) Str::uuid()] + $post)->assertSessionHasErrors('body');
    expect(DB::table('organization_settings')->where('key', 'like', 'sms.reserve.%')->sole()->value)->toBe('10000');
    $this->actingAs($otherUser)->post(route('sms.compose'), ['from' => $otherFrom] + $post)->assertSessionHasNoErrors();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $http::assertSentCount(2);
    foreach ([$policy, $otherPolicy] as $expected) {
        $http::assertSent(fn ($req) => $req['from'] === $expected['senders'][0]
            && $req['messaging_profile_id'] === $expected['profile'] && $req->hasHeader('Authorization', 'Bearer '.$expected['api_key']));
    }
});

it('verifies tenant-bound webhook signatures and profiles for both directions', function () {
    [$tenant, $user] = makeSmsAdmin();
    $pair = sodium_crypto_sign_keypair();
    $foreign = sodium_crypto_sign_keypair();
    config(['nexvary.telnyx.webhook_public_key' => base64_encode(sodium_crypto_sign_publickey($foreign))]);
    $from = '+12025550114';
    $to = '+12025550115';
    seedDid($from, $tenant->id);
    $policy = syntheticSmsPolicy($from, sodium_crypto_sign_publickey($pair));
    \App\Services\SMS\TenantMessaging::store($tenant->id, $policy);
    $check = function (array $payload) use ($policy, $foreign, $pair) {
        $payload['data']['payload']['messaging_profile_id'] = (string) Str::uuid();
        postWebhook($this, buildWebhookRequest($payload, sodium_crypto_sign_secretkey($pair)))->assertForbidden();
        $payload['data']['payload']['messaging_profile_id'] = $policy['profile'];
        postWebhook($this, buildWebhookRequest($payload, sodium_crypto_sign_secretkey($foreign)))->assertForbidden();
        $signed = buildWebhookRequest($payload, sodium_crypto_sign_secretkey($pair));
        postWebhook($this, $signed)->assertOk();
        postWebhook($this, $signed)->assertOk();
    };
    $check(inboundPayload($from, $to));
    $thread = SmsConversation::forTenant($tenant->id)->sole();
    $message = $thread->messages()->create(['direction' => 'outbound', 'body' => 'Fixture', 'status' => 'sent',
        'telnyx_message_id' => (string) Str::uuid(), 'sent_by' => $user->id]);
    $check(finalizedSmsPayload($message->telnyx_message_id, $to, 'delivered'));
    expect($message->refresh()->status)->toBe('delivered')->and($thread->messages()->count())->toBe(2);
});

it('never falls back to global credentials after policy replacement or corruption', function () {
    [$tenant, $user] = makeSmsAdmin();
    $from = '+12025550118';
    seedDid($from, $tenant->id);
    $policy = syntheticSmsPolicy($from, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    $account = \App\Services\SMS\TenantMessaging::class;
    $account::store($tenant->id, $policy);
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(40))]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $this->actingAs($user)->post(route('sms.compose'), ['from' => $from, 'to' => '+12025550119',
        'body' => 'Fixture', 'confirmed_usd_micros' => 5000])->assertSessionHasNoErrors();
    $account::store($tenant->id, ['api_key' => Str::random(40)] + $policy);
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    expect(SmsMessage::query()->sole()->status)->toBe('unconfirmed');
    DB::table('organization_settings')->where('type', 'encrypted')->where('group', 'sms')->update(['value' => 'invalid']);
    $this->get(route('sms.index'))->assertInertia(fn ($page) => $page->where('telnyx_available', false)->where('senders', []));
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('requires a separate mobile grant and binds confirmation to the exact SMS and device', function () {
    [$tenant, $user] = makeSmsAdmin();
    $user->forceFill(['mfa_enabled' => true, 'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))])->save();
    $from = '+12025550111';
    seedDid($from, $tenant->id);
    $policy = syntheticSmsPolicy($from, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    \App\Services\SMS\TenantMessaging::store($tenant->id, $policy);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $post = ['from' => $from, 'to' => '+12025550112', 'body' => str_repeat('س', 71), 'dispatch_id' => (string) Str::uuid()];
    $url = '/api/mobile/v1/sms';
    foreach ([['mobile'], ['mobile', 'mobile.admin'], ['mobile', '*']] as $abilities) {
        auth()->forgetGuards();
        $this->withToken($user->createToken('Inbox', $abilities)->plainTextToken)->postJson($url.'/preview', $post)->assertForbidden();
    }
    auth()->forgetGuards();
    $device = $user->createToken('Sender', ['mobile', 'mobile.sms.send'], now()->addHour());
    $this->withToken($device->plainTextToken)->getJson($url)->assertOk()->assertJsonPath('senders', [$from]);
    $proof = $this->postJson($url.'/preview', $post)->assertOk()->assertJson(['usd_micros' => 10000, 'permitted' => true])
        ->assertJsonMissingPath('body')->json('confirmation');
    $this->postJson($url.'/send', $post)->assertUnprocessable();
    $post['confirmation'] = $proof;
    $this->postJson($url.'/send', ['to' => '+12025550113'] + $post)->assertStatus(409);
    auth()->forgetGuards();
    $other = $user->createToken('Other', ['mobile', 'mobile.sms.send'], now()->addHour());
    $this->withToken($other->plainTextToken)->postJson($url.'/send', $post)->assertStatus(409);
    auth()->forgetGuards();
    $this->withToken($device->plainTextToken)->postJson($url.'/send', $post)->assertStatus(202)->assertJsonPath('status', 'queued');
    $this->postJson($url.'/send', $post)->assertStatus(202);
    expect(SmsMessage::query()->count())->toBe(1);
    $device->accessToken->delete();
    auth()->forgetGuards();
    $this->postJson($url.'/send', $post)->assertUnauthorized();
});

it('requires an explicit unexpired brand route and keeps two-way replies numeric', function () {
    [$tenant, $user] = makeSmsAdmin();
    $from = '+442079460120';
    $to = '+442079460121';
    seedDid($from, $tenant->id);
    $policy = syntheticSmsPolicy($from, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    $policy['rates'] = ['+44' => 1000];
    $policy['brand_routes'] = ['+44' => ['approval' => 'fixture', 'until' => now('UTC')->addDays(2)->toDateString(), 'usd_micros' => 2500],
        '+447' => ['approval' => 'expired', 'until' => now('UTC')->subDay()->toDateString(), 'usd_micros' => 1500]];
    $account = \App\Services\SMS\TenantMessaging::class;
    $account::store($tenant->id, $policy);
    $http = \Illuminate\Support\Facades\Http::class;
    $http::preventStrayRequests();
    $http::fake(fn () => $http::response(['data' => ['id' => (string) Str::uuid()]], 200));
    $draft = ['from' => $from, 'to' => $to, 'body' => 'Fixture', 'brand' => true, 'confirmed_usd_micros' => 2500,
        'dispatch_id' => (string) Str::uuid(), 'sender_id' => 'IMPOSTOR'];
    $this->actingAs($user)->get(route('sms.index'))->assertInertia(fn ($page) => $page->where('brand_available', true));
    foreach (['+12025550121', '+447700900011'] as $blocked) {
        $this->postJson(route('sms.preview'), ['to' => $blocked] + $draft)->assertJson(['permitted' => false, 'usd_micros' => null]);
        $this->post(route('sms.compose'), ['to' => $blocked] + $draft)->assertSessionHasErrors('body');
    }
    $this->postJson(route('sms.preview'), $draft)->assertJson(['permitted' => true, 'usd_micros' => 2500]);
    $this->post(route('sms.compose'), $draft)->assertSessionHasNoErrors();
    $this->post(route('sms.compose'), ['brand' => false] + $draft)->assertSessionHasErrors('body');
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $thread = SmsConversation::query()->sole();
    expect($thread->did_number)->toBe($from)->and($thread->messages()->sole()->sender_id)->toBe('NEXVARY');
    $http::assertSent(fn ($request) => $request['from'] === 'NEXVARY' && $request['messaging_profile_id'] === $policy['profile']);
    $this->post(route('sms.send', $thread), ['body' => 'Numeric', 'confirmed_usd_micros' => 1000])->assertSessionHasNoErrors();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $http::assertSent(fn ($request) => $request['from'] === $from && $request['text'] === 'Numeric');
    $this->post(route('sms.compose'), ['dispatch_id' => (string) Str::uuid()] + $draft)->assertSessionHasNoErrors();
    $this->travel(4)->days();
    $this->artisan('nexvary:sms:dispatch')->assertSuccessful();
    $http::assertSentCount(2);
    expect(SmsMessage::query()->where('status', 'failed')->count())->toBe(1);
});

it('does not authorize brand dispatch through global fallback or an unsupported prefix', function () {
    [$tenant, $user] = makeSmsAdmin();
    $from = '+12025550111';
    seedDid($from, $tenant->id);
    config(['nexvary.telnyx.api_key' => \Illuminate\Support\Facades\Crypt::encryptString(Str::random(32))]);
    $this->actingAs($user)->post(route('sms.compose'), ['from' => $from, 'to' => '+442079460123',
        'body' => 'Fixture', 'brand' => true, 'confirmed_usd_micros' => 0])->assertSessionHasErrors('body');
    $policy = syntheticSmsPolicy($from, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    $policy['brand_routes'] = ['+1' => ['approval' => 'invalid', 'until' => '2027-12-31', 'usd_micros' => 5000]];
    expect(fn () => \App\Services\SMS\TenantMessaging::store($tenant->id, $policy))->toThrow(InvalidArgumentException::class);
    expect(SmsMessage::query()->count())->toBe(0);
});

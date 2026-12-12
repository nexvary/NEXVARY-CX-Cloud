# Server-owned messaging

## Reviewed baseline

Web compose and reply reach SmsController and SmsDispatchService. The
worker claims a message, binds its provider scope and passes the message
ID as an idempotency key. TelnyxService accepts a messaging profile but
the worker passes only the conversation DID. Configuration alone cannot
select an alphanumeric sender. The mobile routes and SmsInboxApiService
offer list and detail reads. The 22 SmsIsolationTest cases passed with
181 assertions in the synthetic PostgreSQL lab. This does not test a
live provider.

## Extension boundary

1. Keep one server dispatch service for authenticated web and paired
   mobile clients. Separate read, send and administration permissions.
   Fetch the current official Telnyx v2 contract before new transport work.
2. Make provider name, type, enabled state, encrypted credentials, signing
   public key, profile and health tenant-scoped. Never return the API key
   after saving. Connection checks must not send a message.
3. Preserve numeric conversation keys. Store a typed, immutable sender
   snapshot per dispatch. Resolve approved numbers or business IDs by
   country and organization. Support defaults and allowed countries.
   Never substitute a sender silently or offer a reply to a one-way ID.
4. Normalize international digits, count GSM-7 escapes and Unicode units,
   show parts and estimated cost, and require explicit confirmation.
   Recheck consent, opt-outs, rate and daily, monthly and user budgets
   atomically at execution. Keep signed, replay-protected events and audit.
5. Separate acceptance, delivery, rejection and unknown outcomes. Preserve
   idempotency across disconnects. Verify provider replay guarantees before
   retry. Never fail over ambiguous sends. Correlate final receipts by tenant,
   provider and message. Test duplicates and out-of-order events.
6. Reuse the same admission for drafts, templates, scheduled tasks, missed
   calls and customer shortcuts. Other adapters (Twilio, Vonage, Plivo,
   SignalWire and AWS End User Messaging SMS) require independent contract
   and lab qualification. No provider is enabled by this document.

## First transport increment

Reviewed the [official OpenAPI schema](https://raw.githubusercontent.com/team-telnyx/openapi/master/openapi/spec3.json)
and [SMS documentation](https://developers.telnyx.com/public/llms/messaging/sms-mms-full.txt)
on 2026-12-12. POST /messages accepts an explicit from address and a
messaging profile. An alphanumeric sender needs a profile and is one-way.
An idempotency key must identify one unchanged logical request.

The worker now forwards the installation's optional TELNYX_MESSAGING_PROFILE_ID
alongside the authorized numeric DID. Review any pre-existing value before
upgrading. It must be a valid UUID for the configured account and intended
numbers. Leave it unset for legacy DID dispatch. A profile change after
an attempt holds the job as unconfirmed. The request cannot select a
profile. This does not enable number pooling, per-tenant provider setup
or alphanumeric sending. Do not configure an installation-wide profile
for organizations that need independent accounts.

## Review before web submission

The compose and reply forms request a scoped preview from CX. It returns
the encoding, units, estimated parts and limit. The preview does not
contact Telnyx. GSM-7 uses 160 or 153 septets, extension characters
consume two and Unicode uses 70 or 67 UTF-16 units. A provider can
transform text. Use the final provider receipt for billable parts.
Pricing remains unavailable until an approved tariff exists. The local
estimate is capped at ten parts for new web submissions, including direct
enqueue requests. The review dialog requires confirmation in the web UI.
It does not attest user intent to an independent API client. Mobile
authorization and server-side spending policy remain separate work.

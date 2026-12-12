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

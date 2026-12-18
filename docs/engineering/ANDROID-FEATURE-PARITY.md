# Mobile delivery delta

## Update 17

Internal 1.0.17 (25) adds domain and privacy review, differentiated HTTP diagnostics and originating-line retail history. Physical pairing, handover, receiving handset privacy, camera delivery and push latency remain open. [Evidence and handoff](update17/README.md).

Keep [the historical parity matrix](../WEB-ANDROID-PARITY.md) and
[the section inventory](NAVIGATION-ARCHITECTURE.md). The existing app
owns pairing, dialer, active calls and the QR scanner. Camera and native
call lifecycle tests require device evidence. A web link is insufficient.

SmsInboxScreen currently reads threads and detail through two GET routes.
Extend the existing mobile API with scoped send, reply, drafts, templates,
schedules and status. The client selects authorized senders, searches
contacts and history, previews segments and cost, confirms, and reconciles
an operation ID after process death. Show sent, failed and pending states
and notifications. Keep all provider calls and secrets on CX. Test revoked
pairing, tenant changes, offline replay and duplicate taps.

Mobile fax must support private capture, boundary detection, lighting and
deskew, merging, preview, upload, status and authorized download. Test
temporary cleanup and denial after revocation. External processing
requires explicit consent. These are pending mobile workflows.

## Inbox search increment

The existing inbox now filters loaded contact and sender numbers, including
localized decimal digits. Thread search stays in memory and only examines
loaded message text. Refresh requests the same scoped conversation again.
Searches do not access device contacts or a provider. Base pairing still
grants no new outbound capability. Device sending requires a distinct
grant, server budget controls and a durable reconciliation strategy.

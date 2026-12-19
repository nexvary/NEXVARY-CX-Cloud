# Mobile delivery delta

## Current qualification on 0717ac55

[Results, decisions and unsigned artifacts](update17/closure.md) supersede the counts below. Q/R/V/F total 119/152 with 10 of the original 43 closed, 33 remaining and no identified historical regression. B 39/86 and X 8/15 are separate. The selected Android 15 suite passed 35/35. All nine additional connected methods passed separately. Recipient display, physical devices and signed upgrade remain unverified.

## Historical evidence

## Update 17

[Continuation](update17/continuation.md) on 898f883. External dialer input invalidates the old review and discloses normalization. The estimate includes billing units and a temporary hold. Account details show weekly and monthly debits and remaining limits after holds. Invoice export binds the picker to the selected snapshot and checks server access before writing. A revoked grant, changed amount or missing selection prevents the write. Voicemail updates send the mailbox revision when available. Legacy API responses remain supported.

[Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712421) passed 34 selected tests on Android 15. Nine additional cases in six Live test classes were excluded. [Coverage and release checks](update17/continuation.md#d--source-under-review).

Physical tests outstanding include a fresh review after rejection, actual recipient display, Wi-Fi to mobile handover, recovery after process loss, document picker permission changes, offline settlement and camera-to-fax delivery. Keep Android test counts independent of criterion closures.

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

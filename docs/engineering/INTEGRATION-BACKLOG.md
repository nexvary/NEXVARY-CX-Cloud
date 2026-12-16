# Integration module queue

Work in order and use prior evidence before reopening a checkpoint. Each batch needs scoped tests, a verified remote commit and a public acceptance summary. Earlier criteria remain in the [versioned queue](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/4220b838be23b549c5ba1c0e6b13491f8af5e577/docs/engineering/INTEGRATION-BACKLOG.md). See [current acceptance](CURRENT-ACCEPTANCE.md), the [feature matrix](../FEATURE-PARITY.md) and [release gates](../ACCEPTANCE-BLOCKERS.md).

## Security gates

| ID | Scope | Checkpoint |
| --- | --- | --- |
| G0.0 | Application key incident | Open release gate |
| G0.1 | Freeze authorization | Web acceptance recorded. Platform-wide routes and mobile grants also enforce the unbound administrator scope. |
| G0.2 | Ticket authorization | Scoped acceptance recorded |
| G0.3 | RTC containment | Scoped acceptance recorded |
| G0.4 | Schedule validation | Scoped acceptance recorded |
| G0.5 | Tariffs and mobile authorization | Scoped acceptance recorded |
| G0.6 | Outbound freeze | Lab acceptance recorded |
| G0.7 | Messaging callbacks | Scoped acceptance recorded |

## Engineering modules

| ID | Scope | Checkpoint or remaining acceptance |
| --- | --- | --- |
| M01 | Installer | Debian 12.15 and 13.8 VMs exercised the private pinned bootstrap, archive tampering rejection, and the unified installation lock. Complete the exact candidate installation, restart and media checks on both suites. Approved official GitHub assets remain a separate gate. [Current installer evidence](CX-CLOUD-TRIXIE-ACCEPTANCE.md) |
| M02 | Gateway | Reconnection verified in the lab |
| M03 | Forwarding and Follow Me | Scoped routing verified in the lab |
| M04 | Secure media | Scoped two-party calls verified in the lab |
| M05 | Devices and sessions | Web and emulator acceptance recorded |
| M06 | Ring groups | CX04-002 passed two-tenant Android management and live FreeSWITCH acceptance. [Evidence](CURRENT-ACCEPTANCE.md#android-ring-groups) |
| M07 | IVR | CX04-001 passed two-tenant Android management and live FreeSWITCH prompt, routing and CDR checks. [Evidence](CURRENT-ACCEPTANCE.md#android-ivr-and-live-prompt-acceptance) |
| M08 | Number and time routing | Scoped routing acceptance recorded |
| M09 | SIP profiles and provisioning | Management and recovery acceptance recorded |
| M10 | Contact-center call control | Scoped consultation and pickup acceptance recorded |
| M11 | Queues | Scoped allocation and recovery acceptance recorded |
| M12 | Recordings | Private playback, retention and inbound consent acceptance recorded |
| M13 | Browser communications | Scoped registration, calls, controls, reconnect and revocation passed. External network qualification remains open. |
| M14 | Messaging | Web messaging, dispatch, consent and limits passed. The native inbox passed on the hosted emulator. Authorized provider checks remain open. |
| M15 | CRM | Contact workflows passed scoped web, API and hosted Android checks. |
| M16 | Billing | Scoped web billing, mobile API and managed call admission passed. The Android emulator passed. Wider billing controls remain open. |
| M17 | Visual PBX Builder | Bilingual web and isolated switch passed. The scoped Android emulator passed. Broader node coverage remains open. |
| M18 | Remaining communications | Scoped voicemail passed the hosted Android emulator and isolated SIP deposit. Synthetic email notices, isolated audio conferences, private announcement previews and scoped announcement call routing passed. Fax inbox creation, isolated SIP reception, T.38, G.711 fallback and authorized TIFF delivery passed. Native TIFF and converted PDF passed scoped downloads. Outbound PDF to a local SIP extension, delivery status and explicit retry passed in the lab. Local SMTP delivered scoped fax and voicemail notices. Document delivery by email, general SMTP and IMAP, independent fax endpoints and video conferences remain open. Continue with remaining communications. |
| M19 | Operations and product experience | Native detachment, failure rollback and unit recreation passed disposable fixture checks. Organization audit attribution and metadata export passed. Encrypted native backup scheduling passed fixture checks. Scoped fax, messaging and workflow diagnostics and JSON export passed. A platform-controlled hold and scoped retention of audit details passed. Monthly audit metadata checkpoints detected changed or deleted events. Continue with a scheduled full restore, external checkpoint custody, health alerts, mobile parity and support workflows. |
| M20 | Optional AI | Scoped organization opt-in, monthly limit settings and finished-session content retention passed. Continue with per-participant consent capture, runtime spending enforcement, authorized provider integration, human handoff and failure fallback. |
| M21 | Release acceptance | The pinned installer archive built and passed verification on GitHub. The Android release dependency inventory passed a Gradle fixture. Verify the hosted Android runtime graph. Native library inventories, full system acceptance and approval remain open. |

External provider, physical device and release acceptance require their applicable evidence and authorization. Keep [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) open, draft and unmerged.


## CX13-CID development record (2026-12-15)

Keep Phase 12 gates open. Track queue and country context, field CLIR evidence, managed regression, browser session revocation, active-call rollback, wholesale reconciliation and trusted SIP events under [CID acceptance](CALLER-IDENTITY-ACCEPTANCE.md). No approval for external calls.


## CX13-CID-B qualification follow-up

Track the remaining [B gates](CALLER-IDENTITY-CX13-CID-B.md), especially multi-session races, transfer and callback authority, provider CDRs, field consent and active-call deployment recovery.

## CX13-CID-C · 2026-12-16

[CID-C](CX13-CID-C-HANDOVER.md) leaves dedicated account validation, external custody, live leg mapping, active-call recovery and phone qualification open.

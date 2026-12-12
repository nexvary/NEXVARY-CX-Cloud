# Product roadmap

Use the [product vision](PRODUCT-VISION.md) for design decisions. Each
phase must be testable and updatable independently. Preserve the historical
requirement IDs, user data and older links. A planned feature grants no
access and creates no placeholder in the application.

| Phase | Deliverable | Evidence needed to leave the phase |
| --- | --- | --- |
| 0 | Current integrated release | [Debian lab evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md), mail, fax, upgrade, rollback and explicit signing and field status |
| 1 | Architecture and inventory | Trace web, API, Android, storage and tests. Mark partial, disconnected or duplicate paths. Resolve ownership before adding code. |
| 2 | Navigation and design | Fifteen authorized section dashboards, reusable cards, search, shortcuts and feedback. Test old links, both languages, both themes, touch and keyboard. |
| 3 | Telnyx messaging | One server policy path for web and the paired Android app. Prove signed events, idempotency, business sender and two-way number flows using isolated fixtures. |
| 4 | Automation and providers | Preview localized templates with customer, company, ticket and date variables. Prove timezone edits, cancellation, restart, cost and consent checks. Deduplicate missed-call sends by cooldown and hours. Qualify each adapter and delivery report independently. |
| 5 | Unified inbox, customer history and mobile fax | Search calls, SMS, mail, fax, WhatsApp and tickets by customer, date, channel and state. Show authorized call popups, notes, tasks, owner, recordings and follow-up. Never merge solely by shared number. Test click-to-SMS, tickets and local multi-page camera correction, preview, PDF transfer, status and download. |
| 6 | WhatsApp Business, meetings and integrations | Official platform only. Verify approved accounts, templates, consent, attachments, events and customer links. Qualify audio and video rooms, scheduling, participants and history. |
| 7 | Operations and routing | Extend diagnostics into NEXVARY Doctor with evidence, previews, authorization and rollback. Simulate call routes offline. Check graph loops, NAT, RTP loss, delay and one-way audio. Validate gateway choices against policy, registration, quality and cost. Record configuration diffs and actor. Redact diagnostic exports. Document health weights out of 100 and flag missing measurements. |
| 8 | Optional voice intelligence | Consent before processing. Review Arabic and English transcripts, summaries, tasks and appointments before attaching to customers or tickets. Separate observations from inference. Measure live translation latency and privacy. Calls must survive engine failure. |
| 9 | Multiple servers and continuity | Isolate trust and roles per server. Rehearse local continuity, partition recovery and replay without duplicate side effects. |
| 10 | Qualification | Sustained load and resource measurements, security review, failure drills, usability and repeatable feature comparisons. Resolve critical and production-impacting high risks before release. |

## Decision record

Track the tested SHA, environment, passing, failing and skipped tests,
security results, affected files, upgrade implications, screenshots for
visual changes and remaining scope. Compute each percentage from named
checks. Keep field trials separate. The owner operates real providers.
Use synthetic isolated data for engineering. No customer systems, paid
operations, AWS, DNS changes, stable publication or mainline merge are
authorized by this roadmap.

## 2026-12-12 owner delivery order

Keep all existing IDs, criteria and historical counts. First freeze the
SMTP, fax, navigation and numeric messaging checkpoint from 176acff
independently of new features. Require per-profile signed upgrades from
each supported source, increasing sequences, channel continuity, recovery,
published byte checks and owner-operated panel installation for each drop.
Qualify fresh Debian 12/13 installers separately.

1. Finish tenant Telnyx accounts, authorized senders, prices and budgets,
   signed receipts and explicitly granted mobile preview/confirm/send.
   Start Call Quality Center with sourced measurements and fault injection.
2. Deliver inbox and customer history, consent-based automation,
   additional providers, Android multipage fax and bilingual section UI.
   Qualify Web Connect, Verify, Live Chat and Video Meetings as independent
   opt-in releases with PBX isolation. Verify email ownership via existing
   SMTP, scoped expiring single-use codes and throttling. This supersedes
   the email deferral. Keep SMS OTP excluded and administrative MFA intact.

Retain later roadmap entries. No field messages, production changes or
paid resources in the synthetic lab.

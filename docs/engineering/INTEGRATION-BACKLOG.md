# Active module closure queue — Codex and Work

Updated 2026-12-01 after the [source review](SOURCE-AUDIT-2026-12-01.md) at application commit `4ecbf4089dbd54274a3c13bde1c0133d8720c0c8`. This queue replaces the old 25/226 and 39/226 checkpoints and the arbitrary target of 75 Verified rows. Historical content remains in [the reviewed revision](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/4ecbf4089dbd54274a3c13bde1c0133d8720c0c8/docs/engineering/INTEGRATION-BACKLOG.md); the old [closure inventory](CLOSURE-AUDIT.md) is background, not the active priority order.

The [full register](../FEATURE-PARITY.md) has 226 stable requirements. The [V1 release subset](../V1_RELEASE_SCOPE.md) has 75 required rows; that is a scope denominator, not a Verified-count target. Preserve all CX01–CX13 requirements, native Android parity, fax, builder and optional AI. A bounded sub-operation may pass without closing a broader row or category.

## Operating contract

1. Fetch current remote branch/PR state before choosing work. The audit baseline is not an instruction to reset newer work. Preserve uncommitted user work.
2. Keep **one primary module in implementation**. Read-only review and independent evidence collection can run in parallel; assign one writer per changed file. Complete or precisely block the active acceptance contract before advancing.
3. Before editing, write stable CX IDs, desired observable behavior, existing evidence to preserve, remaining code, applicable web/mobile/native operations, negative cases, acceptance commands and dependencies.
4. Exposed authorization, unsafe configuration and secret boundaries interrupt the near-completion queue. If a supposed short closure has missing functionality, reclassify it; do not repeatedly test absent behavior.
5. Reuse existing services/harnesses. Preserve TEL-002, TEL-003, rating math, private recording access and native recovery. Rerun affected regressions when their paths change.
6. Use the register's Verified/Implemented/Partial/Missing/Blocked definitions. Label evidence static, simulated, live-lab, provider/device or unverified. A temporary fixture key, emulator or mocked response is not production/device/provider qualification.
7. For an unavailable DNS zone, signing key, carrier, handset or owner policy, finish authorized preparation, record the precise dependency and continue the next independent module. Never mark its blocked gate Verified.
8. Update relevant matrix rows, native parity and the append-only ledger with each tested batch; commit and push, record SHA/PR and inspect applicable checks. Keep PR #10 Draft and unmerged unless later owner authorization applies.

## Gate 0 — exposed trust boundaries, one fix at a time

These are findings with separately recorded fix/evidence states. The subsequent [APP_KEY incident](../security/APP-KEY-INCIDENT-2026-12-01.md) takes priority: start at **G0.0**. If newer code already fixes one, verify that exact behavior and move on.

| Order | Scope and source-review finding | Exit evidence |
| --- | --- | --- |
| G0.0 | APP_KEY incident — cross-cutting release blocker | No committed test key; fresh per-process test key and isolated configuration; dedicated tracked-tree guard and Docker context/image checks pass on the changed revision. Match deployed current/previous fingerprints and assess existing images/caches; where a key was used, complete approved data-preserving remediation. Public history and other affected branches remain explicit until handled. Missing deployment evidence blocks incident closure/release, not independent engineering after repository containment. |
| G0.1 | F02: freeze ownership — CX07-003/016/017, CX13-008 | Tenant A cannot create/lift tenant B's freeze; foreign/null IDs and non-admin actors denied; owner policy explicit; own-tenant success and audit preserved. Actual switch blocking is a separate G0.6 gate. |
| G0.2 | F01: tickets — CX08-002/010, CX07-003 | Data-preserving schema/model alignment; scoped list/binding/contact/assignee/replies/transitions; populated two-tenant HTTP tests. Complete or truthfully disable broken exposed entry points until their workflow exists. |
| G0.3 | F03: RTC containment — CX09-001/002/008 | Malformed frames contained; no unauthenticated reusable TURN disclosure; no shared credential authorizes arbitrary tenant/extension; origin/limits/expiry enforced or incomplete public routes safely disabled. Ordinary SIP remains usable. Full WebRTC is M13. |
| G0.4 | F04: safe schedule XML — CX02-016, CX03-009 | Nested schema and safe XML; rejected input never changes DB/files/switch; apply failures explicit, prior state retained. Temporal routing remains M08. |
| G0.5 | F09/F10: remaining authorization contracts — CX07-003, CX08-004/005, CX10-012 | Shared tariff mutation follows explicit owner/tenant policy; pairing-only/expired/revoked/downgraded tokens denied on generic routes; cross-tenant status/alerts checked. Manually minted privileges cannot prove enrollment. |
| G0.6 | F02: actual freeze enforcement — CX07-016/017, CX13-008 | Managed include/call path uses the rule; real allowed/blocked SIP in two tenants, an explicit active-call policy with unrelated tenant calls unaffected, truthful apply/reload errors and restart recovery. A flag alone fails acceptance. |
| G0.7 | F05: webhook boundary and terminal contract — CX06-002/005/010 | Narrow CSRF boundary with unchanged fail-closed signature checks; production-mode HTTP fixture, official terminal-event payload, duplicate/concurrent/out-of-order results. No external paid account needed for this engineering gate. |

## Nearest dependency-ready closures, then remaining modules

Each row is a bounded work package, not a promise to mark all referenced broad requirements Verified. Within a package finish one coherent workflow at a time. Fix reachable security defects even if their parent product module is later.

| Order | Module / requirements | Remaining implementation and acceptance |
| --- | --- | --- |
| M01 | Installer entry/evidence truth — F11/F12, CX01 | Fix or retire incompatible bootstrap command; align help/platform claims; derive compatibility report from required job outcomes. Test documented entry and failed/skipped reports. Preserve native recovery evidence. CX01-015 safe uninstall is a separate missing module scheduled under M19; it does not delay these bounded fixes. |
| M02 | Gateway truthful reconnect — CX13-005, CX02-017 | Reconnect currently ignores a failed reloadGateway. Return truthful errors and observed state; scoped API negatives plus live gateway recovery. This is separate from fixed TEL-003. |
| M03 | Forwarding / Follow Me — CX03-007 | Reuse current web/mobile service and Android dialog. Prove busy, timed no-answer, all-unavailable, DND precedence, loop/foreign/disabled denial and media/CDR. Preserve current hosted Android evidence and rerun affected cases at the new SHA. Feature codes retain their own row. |
| M04 | Two-party secure media — CX02-012/013 | Enroll two independent endpoints on app-managed profile, including NAT. Prove bridged two-way SRTP, trust/clear-media rejection, tenant identity and CDR. Record separate NAT/security assertions; echo alone is insufficient. |
| M05 | Sessions/devices — CX07-005/018, CX10-012/023 | Real narrowly scoped device-management enrollment, inventory/revoke UI and native recovery. Concurrent MFA replacement, expiry/downgrade/logout, secure cookies, re-pair and refreshed capabilities. |
| M06 | Native ring groups — CX04-002, CX10-017 | Shared versioned management API, native create/edit/publish/disable/delete, tenant checks and localized errors. Device-driven real switch acceptance reuses simultaneous/sequential/fallback/cancellation cases. |
| M07 | Native IVR — CX04-001, CX10-017 | Native authorized menu/prompt editing/publish; Arabic/English invalid/exit clips, SIP INFO/RFC 4733, unavailable targets and tenant denial. Preserve accepted greeting audio. |
| M08 | Translation and temporal routing — CX02-009/016, CX03-009/010 | First finish translation enable/direction/priority/strip semantics and observed apply/rollback with captured digits. Then implement time zones/DST/holidays/day-night destinations and recovery. These need code, beyond CRUD/mocks. |
| M09 | SIP profiles/provisioning — CX02-011/014 | Persistent interrupted-operation recovery; shared mobile/native lifecycle and applied-state reporting. Supported handset/vendor-format acceptance waits only on authorized devices. Download-token revocation is distinct from SIP-password revocation. |
| M10 | Contact-center control — CX03-001/005, CX04-006 | Operator consultation start/hold/cancel/complete and destination failures; then direct/ringing pickup with switch-local arbitration, cancellation and recovery. Native controls progress alongside web/server; preserve existing completion/hold/media tests. |
| M11 | Managed queue agents — CX04-003/004/005/014 | Membership/login/availability to actual offers/answers/busy/timeouts/wrap-up; then strategies, fairness/skills, abandonment/overflow and restart recovery. One queue path first. Scripted ESL dequeue is not app-managed allocation. |
| M12 | Recordings — CX04-009/010 | Consent-controlled capture, tenant retention, audited deletion and native private playback. Test foreign/staff denial, expired/missing media and deletion failure. Preserve accepted path confinement/range/download. |
| M13 | Browser communications — CX09 and related CX10 | Implement selected signaling/client on secured foundation. Browser-to-SIP/browser-to-browser media, TURN/NAT, TLS/DTLS-SRTP, DTMF/mute/hold/hangup, reconnect and authorization. |
| M14 | Messaging — CX06 | After G0.7, working compose/status/error UI, idempotent outbox/retry/opt-out/limits, native inbox and signed synthetic-provider scenarios; then authorized SMS/MMS interop. Email is its own complete module. |
| M15 | CRM — CX08-001/002/003/010 | After G0.2, actual forms/details/replies/assignment/transitions, history/import/export/search and call/message linkage. Real browser/native workflows on populated tenants. Missing pages need implementation. |
| M16 | Billing — CX08 | Preserve rate math/usage. Close tariff ownership/editor and balance display, then account assignment, immutable charges/debits/adjustments, idempotency, currency-safe reconciliation, limits/invoices/native administration. No live payments without authorization. |
| M17 | Visual PBX Builder — CX11 | Tenant graph schema, resource/cycle validation, versioned drafts, safe allowlisted compiler, preview/simulation, publish/observe/rollback via existing orchestrators; then actual web/native editors and live routing. IVR forms are not a graph builder. |
| M18 | Remaining communications — CX03/04/05/06 | Finish outstanding voicemail/conference/call features individually, then fax send/receive/retry/T.38/G.711 and email/mailbox workflows. Each gets its own real-interop gate; retain unimplemented rows. |
| M19 | Operations/mobile platform/UX — CX07/10/12/13 | Safe uninstall CX01-015 with dry run/preservation/reinstall, audit/log lifecycle, incident delivery, scheduled encrypted recovery, fraud/diagnostics, multi-server model, Day/Night/localization/accessibility, support/academy and native parity. Foundational repairs required earlier belong in those earlier batches. |
| M20 | Optional AI — CX09 | After calling, consent/retention and cost controls: opt-in adapters, transcription/agents/translation/analytics, human handoff and outage fallback. PBX stays usable without AI; accounts must be authorized. |
| M21 | Release | Pin a candidate; applicable full regressions, clean single-system V1 acceptance, security/recovery/interop, signed publisher/Android artifacts, physical device gate, SBOMs/licenses, measured capacity and known limits. Owner authorization governs merge/release/deployment. |

Order may change only with a documented defect, prerequisite or smaller fully defined closure. Update this queue and ledger; do not silently reorder via chat. A step requiring substantial design is broken into sequential acceptance contracts without deleting its scope.

## External gates: prepare, record, continue

| Gate | Prepare now | Remaining dependency |
| --- | --- | --- |
| CX01-003 upgrade | Preserve real-revision rollback/upgrade; define compatibility fixture | Supported prior published release or owner's first-release policy; never invent a tag. |
| CX01-004 HTTPS | Native HTTPS and local ACME issue/renew fixtures | Authorized public DNS, reachability and public CA issue/renew acceptance. |
| CX07-014 publisher | Signature/compatibility/downgrade and rotation tests | Owner-approved key/fingerprint channel, sequence policy and actual supported signed release. |
| CX02-004/007, CX13-025 carrier | Registrar/routing/transport/failure cases | Authorized sandbox, DID and destinations; no paid/live calls implied. |
| CX02-014, CX10 release | Formats, debug/emulator and lifecycle tests | Supported physical devices and owner-controlled signing. |
| CX07-009/019 monitoring | Local synthetic delivery sink, retry/dedup and degraded health | Independent read-only managed-PBX pilot and approved notification destination. |
| Load/HA | Test design and isolated instrumentation | Resources/targets and measured workload; proposed SLOs are not current results. |

## Closeout and next session

Report CX IDs; desired versus observed behavior; source paths; tests actually executed/results; evidence environment; exact tested checkout/source tree; commit/PR; risks/dependency; and the next single task. Keep secrets/customer data out of logs and GitHub.

A route, mock HTTP 200, compile or screenshot does not close a requirement. Native parity needs native controls, API authorization and device evidence; a browser link remains a browser link. Promote only the behavior actually accepted without deleting broader criteria; otherwise preserve Partial.

**Next task: G0.0 — APP_KEY containment and deployment fingerprint verification.** Verify the incident change on its exact revision, preserve key material outside logs/Git, and record unresolved deployed environments and affected branches. Once repository containment passes, continue G0.1 while any unavailable runtime evidence remains an explicit release blocker. G0.1 requires a failing two-tenant test and allowed/denied freeze ownership paths. Do not implement unrelated modules concurrently.

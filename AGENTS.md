# NEXVARY CX Cloud — mandatory engineering charter

Owner: Nexvary Inc. | https://nexvary.com
Repository: nexvary/NEXVARY-CX-Cloud
Goal: a production-grade self-hosted unified communications platform with comprehensive enterprise PBX functionality, plus full native Android administration, visual telephony workflows, CRM, billing and optional Voice AI. All requirements below are mandatory product roadmap scope, not claims of existing implementation.

## Baseline and architecture
Read README.md and relevant existing architecture, installation, security, PBX, Telnyx, WebRTC and CRM/billing documentation. Reference FreeSWITCH official documentation and applicable SIP standards. Preserve working Laravel/React/TypeScript/PostgreSQL/Redis/FreeSWITCH architecture and existing Android code; use Kotlin/Compose for new native components where compatible. Do not copy third-party code without license review. Support standalone operation and explicitly documented legacy PBX coexistence/migration modes; never overwrite an existing PBX configuration silently.

## Required feature matrix
Track every item below individually in docs/FEATURE-PARITY.md as Verified, Partial, Missing or Blocked, with commit, test evidence, limitations and next action. Routes, static screens, mock data, disabled draft records and README claims do not establish completion.

- CX01 Installation: reproducible Debian/Ubuntu installer, existing-install detection, safe upgrades, HTTPS domain access, setup wizard, initial administrator, database/Redis/ESL connectivity, certificate reuse, rollback, migration and recovery. Test clean install and failed-install recovery.
- CX02 Core PBX: extensions, SIP credentials, registration, gateways/trunks, provider presets (Telnyx and generic SIP), DIDs, inbound/outbound routing, caller ID/privacy subject to carrier rules, number translation, codecs, SIP profiles, NAT, TLS/SRTP, device provisioning, dialplan editor, validation, actual configuration activation and rollback.
- CX03 Call features: transfer, hold/resume, waiting, parking, pickup, DND, forwarding, Follow Me, blacklist, business hours, holidays, day/night mode, dial by name, hot desking, feature codes, music on hold, announcements and audio management.
- CX04 Contact center: IVR, ring groups, queues, agents, distribution strategies, operator panel, live calls, authorized hangup, CDR, consent-aware recording, recording access and retention, audio/video conferences, voicemail and voicemail-to-email.
- CX05 Fax: fax extensions, PDF send/receive, inbox/outbox, delivery status, retry, fax-to-email, T.38 and G.711 fallback, authorized downloads, actual interoperability tests.
- CX06 Messaging and email: SMS/MMS provider integration, inbound signature-verified webhooks, outbound messaging, conversations, delivery status, consent and rate limits, SMTP/IMAP integration and email management; respect provider capabilities.
- CX07 Administration: tenants/domains, users/groups, granular RBAC, ACLs, MFA/recovery, device management, system variables, FreeSWITCH modules, menu configuration, service health, authorized service restart, audit, logs, backup/restore, updates, monitoring, alerts, fraud controls, destination restrictions, spending limits and emergency call freeze.
- CX08 CRM and billing: contacts, tickets, call/message linkage, rate tables, rating, balances, usage, invoices, reports, reconciliation and configurable plans; no live payment integration without approval.
- CX09 WebRTC and optional Voice AI: browser calling, secure signaling/media, opt-in transcription, translation, voice assistance and analytics with consent, retention controls, provider abstraction, usage limits and cost ledger. Core PBX must work without AI.
- CX10 Android full administration: extend existing versioned mobile API and native app. Every supported web administrative function must have equivalent authorized mobile operations, including create/edit/delete/enable/disable, activation, validation, status and rollback where applicable. Cover extensions, trunks/gateways, DIDs, SIP profiles, dialplan, IVR, queues, agents, recordings, fax, SMS, voicemail, CRM, billing, users, security, backups, services, logs and monitoring. Support multi-server profiles, QR pairing, secure manual connection, device revocation, MFA/step-up authentication, Android Keystore-backed token storage, Arabic RTL/English LTR, notifications and capability discovery. Provide real APK build and device/emulator tests. No unrestricted shell, SQL or raw ESL from mobile.
- CX11 Visual PBX Builder: web and Android graphical workflow creation/editing, reusable templates, triggers, conditions, time rules, branches, IVR, queues, destinations, fallback, preview/simulation, schema validation, loop detection, revision history, safe publish and rollback. Compile allowlisted workflows into actual PBX configuration; no arbitrary code execution.
- CX12 Product UX: glossy deep black, metallic silver frames, meaningful multicolor icons, restrained neon green/red status accents, accessible contrast, responsive desktop/mobile, bilingual Arabic/English RTL/LTR, guided setup, contextual help, separate About System and About Developer pages, real operational data and explicit empty/loading/error states.

## Mandatory navigation, themes and developer support
- Preserve familiar PBX information architecture and menu ordering: Home, Accounts, Dialplan, Applications, Status, Advanced. Use the specified navigation categories to map submenus, labels and workflows; place Extensions, Gateways, Destinations, Inbound/Outbound Routes, IVR, Fax, Queues and other functions in their familiar categories. Keep Nexvary-specific CRM, Billing, Voice AI and mobile management in clearly labeled additional groups without disrupting familiar PBX navigation. Preserve role-based visibility, breadcrumbs and search. Do not copy protected branding or assets.
- Provide both Day (light) and Night (dark) UI themes across web and Android, with a prominent switch, optional system preference, persisted user choice, and consistent accessible contrast. Night retains glossy black and metallic silver; Day uses light surfaces and silver accents. UI theme is independent of telephony day/night routing.
- Use genuinely multicolor semantic SVG/vector or licensed icon assets, not monochrome outline icons or emoji substitutes. Use distinct colored dashboard/module cards with readable labels, meaningful status colors and consistent design tokens in both themes. Verify Arabic RTL and English LTR, desktop/mobile layouts, keyboard accessibility and actual screenshots in both themes.
- Add a dedicated Contact Developer / التواصل مع المطور function on web and Android, separate from About System and About Developer. Provide verified Nexvary support channels, website https://nexvary.com, and a support request form with subject, category, description and optional explicitly approved diagnostic attachment. Never invent contact details or claim delivery without a working transport. Redact secrets and personal call data; show delivery/error state and prevent spam. Do not transmit diagnostics automatically.

## Mandatory development ledger
Maintain docs/DEVELOPMENT-LOG.md as the canonical chronological milestone ledger. After every completed or partial milestone append date, milestone/CX IDs, actual changes, test commands and results (live/simulated/unverified), commit/PR reference, merge status, remaining gaps and next task. Preserve previous entries; never fabricate completion. Read the latest entry and relevant feature matrix rows before resuming; avoid rereading the entire history. Keep docs/FEATURE-PARITY.md as the separate per-function status matrix. Update both in the same development batch.

## Security and acceptance
Use HTTPS, least privilege, server-side authorization, tenant isolation, encrypted secrets, rate limits, signed webhooks, CSRF protection where applicable, safe XML generation, strict input validation, audit logs and confirmation/step-up for destructive operations. Never expose ESL port 8021 publicly. Never leak credentials or private call data into GitHub or logs. Use synthetic fixtures. Do not promise anonymous caller ID delivery, provider features or regulatory compliance without evidence. Recording and messaging must respect consent and applicable law.
Use a shared service layer for web/mobile, versioned API contracts and authorization parity tests. Test actual FreeSWITCH provisioning and calls in an isolated environment; distinguish simulated, live and unverified tests. Verify fax, SMS and other provider operations only with authorized test accounts and destinations. Capture actual running screenshots, not mockups. Test migrations, rollback, cross-tenant denial, failure paths and regression. Do not mark production-ready until real installation, security and recovery gates pass.

## Execution order and cost controls
1. Inspect current HEAD, active PRs and existing progress; establish concise feature matrix and ledger, without repeating completed work.
2. Prioritize installation and real provisioning (CX01–02), then core call features/contact center, fax/messaging, security/operations, Android parity and visual builder, CRM/billing and optional AI. Build mobile API parity incrementally alongside each server module rather than postponing all mobile work.
3. Work in bounded dependency-ready batches. Read only relevant files; reuse implementations; avoid full repeated scans, broad refactors, verbose logs, unnecessary subagents and retry loops. Run focused tests during development and full regressions before merge. No paid services or production server modifications without explicit approval.
4. Commit and push tested changes; update feature matrix and concise progress ledger with evidence. Merge only under explicit owner authorization applicable to this repository and PR; otherwise open/update draft PR. Never force-push or bypass checks. Stop for genuine blockers or material security/architecture decisions.
5. Report only completed work, tests, commit/PR links, blockers and next priority. Do not claim completion without evidence. Token savings never override correctness or security.

## CX13 — Provider ecosystem and advanced operations
- Ship at least 25 documented provider presets, subject to current official SIP documentation: Telnyx, Twilio, Vonage, Plivo, Bandwidth, SignalWire, Flowroute, VoIP.ms, Zadarma, DIDWW, Callcentric, Anveo, BulkVS, Skyetel, SIP.US, SIPTRUNK, VoIP Innovations, Commio, VoIP Unlimited, Gamma, Sipgate, Localphone, VoiceTel, Tata Communications and Sinch. Verify availability and duplicates/rebrands; substitute documented independent providers where necessary. No arbitrary gateway count limit. Support generic custom SIP, registration/IP authentication, UDP/TCP/TLS, proxies, codecs, caller ID, encrypted credentials and provider-specific capabilities. Distinguish documented presets from live-tested integrations.
- Gateway Center: actual registration and health, connection tests, reconnect, call statistics, rate comparison, policy-based failover and least-cost/quality routing with spending limits and loop prevention.
- Call Quality Analyzer: measured latency, jitter, packet loss and available quality metrics; distinguish estimated MOS from measured data.
- SIP Diagnostic Center: registration/authentication failures, SIP response analysis, NAT/media and one-way audio troubleshooting, redacted traces and restricted access.
- Fraud Protection Center: destination restrictions, duration/concurrency limits, daily spending caps, alerts and emergency freeze.
- Legacy PBX Migration Wizard: import accounts, gateways and routes through validated adapters, dry run, conflict resolution, backup and rollback; never silently activate imported settings.
- Disaster Recovery Center: encrypted scheduled backups, retention, restore drills and recovery verification.
- SIP QR Provisioning: compatible clients, short-lived one-time enrollment, no plaintext reusable secrets in public QR codes.
- Multi-Server Control Center: authorized independent server profiles and health/administration from web and Android, isolated credentials and permissions.
- Nexvary Update Center: signed releases, compatibility checks, backup, staged updates and rollback.
- Nexvary Academy: bilingual contextual tutorials and guided workflows.
- Apply web/mobile administrative parity, actual tests and evidence tracking to CX13.

## Independent product identity
Use only NEXVARY CX Cloud / Nexvary branding in UI, menus, help, marketing, screenshots and user-facing migration labels. Do not mention competing PBX product names in newly authored product content or agent instructions. Audit existing references and replace nonessential mentions with neutral terminology; preserve legally required attribution, license notices and technical compatibility identifiers where removal would break functionality or compliance. Never conceal third-party licensing obligations. Keep the familiar navigation and full functional scope unchanged.

## Engineering master plan and evidence gates (2026-11-28)

This section operationalizes CX01–CX13 without reducing any existing mandatory scope. Preserve native Android parity, fax, visual builder, branding, provider ecosystem and both ledgers. The product is self-hosted first; distributed deployments are optional. Keep Laravel 12/PHP 8.3, React/TypeScript, PostgreSQL, Redis and FreeSWITCH unless an evidence-backed architecture decision is approved. Keep core PBX independent of AI and external optional services.

### Execution sequence and exit criteria
| Phase | Required outcome | Acceptance evidence |
| --- | --- | --- |
| 00 Audit | Inventory HEAD, branches, PRs, modules, migrations, dependencies, deployment modes, tests and CX requirements; reconcile feature matrix with actual code | Baseline commit, per-feature evidence and gaps, prioritized backlog; unknowns explicitly marked |
| 01 Foundation | Secure installation, upgrade, recovery, identity, tenant isolation, secrets, audit and operations | Clean install, upgrade and restore drills; negative authorization tests; real screenshots |
| 02 Telephony core | Central provisioning orchestration, ESL, extensions, gateways, routes, CDR and events | Real SIP registration and internal/inbound/outbound calls in isolated lab; two-way media; failure and rollback tests |
| 03 WebRTC | Browser softphone, secure signaling, ICE/STUN/TURN, DTLS-SRTP, hold, transfer and conferencing | Browser-to-SIP and browser-to-browser calls, NAT/TURN scenarios, authorization and reconnect tests |
| 04 Contact center | IVR, ACD, queues, agents, supervisor, recording, voicemail, fax and call features | Real call scenarios, queue distribution, permissions, recording retention and fax interoperability |
| 05 Omnichannel/CRM | Provider presets and integrations, SMS/MMS, email, contacts, tickets and conversation history | Authorized provider tests, signed webhooks, delivery status, retries, consent and tenant isolation |
| 06 Billing | Rating, prepaid/postpaid, balances, invoices, reconciliation and fraud controls | Deterministic rating fixtures, duplicate-event/idempotency tests, ledger reconciliation and spending enforcement |
| 07 Voice AI | Optional real-time voice agents, transcription, translation, analytics and human handoff | Authorized end-to-end calls, latency and cost measurements, consent and provider outage fallback |
| 08 Scale/operations | Optional SBC, routing, HA, monitoring, backups and disaster recovery | SIPp load tests, measured CPS/concurrency, failover and recovery drills; publish hardware and topology |
| 09 Release | Stable versioned release, installation and upgrade artifacts, documentation and support readiness | Full regression, security review, live acceptance, signed release artifacts and owner approval |

Android API/UI parity and visual workflow builder must progress alongside each relevant phase, not be deferred until release. Phase dependencies govern work; do not skip critical security or telephony blockers to add cosmetic features.

### Telephony Orchestrator
Implement a shared, tenant-aware service layer for web and mobile. Separate desired configuration from observed FreeSWITCH state. Track revision, operation ID, actor, tenant, timestamps, applied revision and errors. Validate and authorize; compile allowlisted XML safely; stage and atomically replace files where supported; apply targeted reloads; inspect actual ESL responses and observed state; commit verified status or record failure and perform compensating rollback. Do not claim database/filesystem/FreeSWITCH changes are one ACID transaction. Use idempotency, per-resource locking, retry bounds, reconciliation after restart and audit trails. Preserve existing credentials securely; never expose plaintext secrets. Distinguish configured, enabled, registered and healthy; IP-auth trunks may not register. Avoid interrupting active calls unnecessarily.

### Initial audit hypotheses (verify against current HEAD before fixing)
| ID | Priority | Evidence location | Required verification / correction |
| --- | --- | --- | --- |
| TEL-001 | P0 | rtc-bridge/src/index.js | JSON forwarded to SIP WebSocket is inconsistent with RFC 7118; choose one valid SIP/WSS or Verto design and prove real calls |
| TEL-002 | P0 | app/Http/Controllers/PBX/ExtensionController.php | Disable removes configuration; re-enable without new password may leave DB and PBX inconsistent; test full lifecycle |
| TEL-003 | P0 | app/Http/Controllers/PBX/TrunkController.php | Non-password edits may not regenerate XML; verify service behavior, credentials, activation and rollback |
| SEC-001 | P1 | rtc-bridge/src/index.js | Verify token identity/tenant/extension binding, expiry, origin checks, connection limits and protection of ICE configuration; use short-lived TURN credentials |
| QA-001 | P1 | .github/workflows/ci.yml | Reviewed CI lacks live FreeSWITCH service; inspect other workflows and add isolated live telecom tests if absent |
| GOV-001 | P1 | repository visibility and LICENSE | Public visibility with proprietary licensing requires owner review; do not change visibility without approval |
| DOC-001 | P2 | docs/ARCHITECTURE.md, composer.json, README.md | Reconcile Laravel version and missing/stale documentation links |

These are preliminary findings, not claims of current exploitability or a complete audit. Revalidate, record exact commit and tests, and close only with evidence. P0 = release blocker; P1 = high; P2 = medium; P3 = improvement.

### Mandatory planned-versus-implemented comparison
In docs/FEATURE-PARITY.md maintain one row per independently testable requirement (not just one row per CX category). Use stable IDs such as CX02.001. Required columns: requirement ID, phase, planned behavior, actual observed behavior, status (Verified/Partial/Missing/Blocked), implementation paths, acceptance test, evidence type (live/simulated/static/unverified), evidence link and commit, remaining gap, priority, next action. Unknown behavior is not Missing unless absence is established; use Blocked with reason when inspection cannot establish status. Verified requires applicable acceptance tests, including live telecom/provider tests where required. A UI, route, mock, draft or passing unrelated CI cannot establish completion. Do not invent percentages; if reporting progress, disclose verified count, total scoped requirements and blocked count. Keep historical evidence and invalidate stale verification when relevant code changes.

Before each task: read AGENTS.md, latest ledger entry, relevant matrix rows, current branch/HEAD and relevant code/tests. Compare target vs actual, choose highest-priority dependency-ready gap, define acceptance tests. After each task: update matrix and append ledger entry with actual changes, test commands/results, evidence, commit/PR, blockers and next action. Preserve history. Report failures honestly. Do not repeat work already verified at the relevant revision.

### Quality targets and release governance
Proposed targets, not current measurements: 99.99% availability only for validated HA topology and defined measurement window; MOS >=4.0 under stated conditions (label estimated vs measured); packet loss <1%, jitter <30 ms, one-way media latency <150 ms, internal call setup <1 s under defined lab conditions. Capacity/CPS depend on hardware, codecs, transcoding, recording and topology; publish test parameters and results. No known unresolved critical security findings at release; all critical tenant isolation and business-flow tests must pass. Do not imply certification or regulatory compliance without evidence.

Use existing branches and protections; propose stable main, integration develop, feature/fix/release/hotfix branches only after inventory. Work in bounded branches, use PRs, never force-push or bypass checks. Do not change default branch, visibility, production infrastructure or publish releases without owner approval. Commercial editions (Essential, Professional, Enterprise, AI) are proposals only; use one codebase and feature flags if approved, without reducing existing roadmap scope. No live paid provider use or production deployment without explicit authorization.

### Definition of done
A feature is done only when implementation, authorization, tenant isolation, error handling, applicable web/mobile parity, localization, documentation, regression tests and real operational acceptance evidence are complete. Report partial or blocked work accurately. No fake success, invented test results or silent scope reduction.

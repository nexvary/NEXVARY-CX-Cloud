# Closure audit

**Historical inventory.** Its 120-row baseline, effort estimates and ordering are not the current execution queue. Use the [2026-12-01 source findings](SOURCE-AUDIT-2026-12-01.md) and [active module queue](INTEGRATION-BACKLOG.md) first. Several former acceptance-only candidates require missing code, while other listed tasks have since passed scoped acceptance. The original record below is retained for traceability.

The baseline has 226 requirements, including 1 Implemented and 119 Partial.
The inventory below records those 120 rows from [the reference commit](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/f584ae5be45b097d7b6f1cd6b2ecfb7a578828c3/docs/FEATURE-PARITY.md).
The current engineering status is tracked in the [requirement register](../FEATURE-PARITY.md).

The ranked queue follows the current telephony priorities, starting with hold audio, pickup and consultation. The inventory below retains original acceptance requirements. The queue labels rows that now pass acceptance. It then alternates short acceptance runs with tenant, media and financial integrity work. The first 44 rows are primary candidates. The next 20 can run as prerequisites become available. Effort is a planning range for one engineer and excludes time waiting for external access. The classification reflects the apparent remaining work at the baseline and can change after a live run.

Some IDs cited as partial in the request were Missing in the register at the reference commit. CX08-003, CX08-009, CX08-011, CX09-009, CX10-017 and CX12-004 stay in the register with their original statuses. The four Blocked rows CX02-021, CX06-012, CX10-026 and CX13-025 retain their [release prerequisites](../ACCEPTANCE-BLOCKERS.md).

| Rank | Requirement | Remaining work class | Effort |
| --- | --- | --- | --- |
| 1 · Primary | [CX03-014 — Music on hold](#cx03-014) · Verified | Moderate Development | 3–8 days |
| 2 · Primary | [CX03-005 — Pickup](#cx03-005) | Moderate Development | 3–8 days |
| 3 · Primary | [CX03-001 — Transfer](#cx03-001) | Integration Completion | 2–5 days |
| 4 · Primary | [CX04-004 — Agents](#cx04-004) | Integration Completion | 2–5 days |
| 5 · Primary | [CX04-014 — Skills, availability and agent state](#cx04-014) | Integration Completion | 2–5 days |
| 6 · Primary | [CX04-005 — Distribution strategies](#cx04-005) | Moderate Development | 3–8 days |
| 7 · Primary | [CX04-003 — Queues](#cx04-003) | Moderate Development | 3–8 days |
| 8 · Primary | [CX04-001 — IVR](#cx04-001) | Moderate Development | 3–8 days |
| 9 · Primary | [CX04-002 — Ring groups](#cx04-002) · Android acceptance remains | Integration Completion | 2–5 days |
| 10 · Primary | [CX01-008 — Certificate reuse](#cx01-008) | Acceptance Only | 0.5–2 days |
| 11 · Primary | [CX02-015 — Dialplan editor](#cx02-015) · Verified | Minor Fix | 1–3 days |
| 12 · Primary | [CX03-008 — Blacklist](#cx03-008) · Verified | Minor Fix | 1–3 days |
| 13 · Primary | [CX03-006 — DND](#cx03-006) · Verified | Acceptance Only | 0.5–2 days |
| 14 · Primary | [CX03-010 — Day / night mode](#cx03-010) | Moderate Development | 3–8 days |
| 15 · Primary | [CX03-009 — Business hours / holidays](#cx03-009) | Integration Completion | 2–5 days |
| 16 · Primary | [CX02-009 — Number translation](#cx02-009) | Integration Completion | 2–5 days |
| 17 · Primary | [CX02-011 — SIP profiles](#cx02-011) | Integration Completion | 2–5 days |
| 18 · Primary | [CX02-013 — TLS / SRTP](#cx02-013) | Integration Completion | 2–5 days |
| 19 · Primary | [CX03-013 — Feature codes](#cx03-013) | Acceptance Only | 0.5–2 days |
| 20 · Primary | [CX03-003 — Call waiting](#cx03-003) | Acceptance Only | 0.5–2 days |
| 21 · Primary | [CX07-004 — MFA / recovery](#cx07-004) · Verified | Minor Fix | 1–3 days |
| 22 · Primary | [CX07-018 — Session expiry, rotation and privilege changes](#cx07-018) | Minor Fix | 1–3 days |
| 23 · Primary | [CX07-017 — Emergency call freeze](#cx07-017) | Integration Completion | 2–5 days |
| 24 · Primary | [CX04-010 — Recording access and retention](#cx04-010) | Minor Fix | 1–3 days |
| 25 · Primary | [CX13-003 — Encrypted credentials](#cx13-003) | Integration Completion | 2–5 days |
| 26 · Primary | [CX02-016 — Validation](#cx02-016) | Integration Completion | 2–5 days |
| 27 · Primary | [CX02-017 — Configuration activation and rollback](#cx02-017) | Integration Completion | 2–5 days |
| 28 · Primary | [CX02-023 — Gateway non-secret edits preserving existing credentials](#cx02-023) · Verified | Acceptance Only | 0.5–2 days |
| 29 · Primary | [CX07-001 — Tenants / domains](#cx07-001) | Integration Completion | 2–5 days |
| 30 · Primary | [CX08-004 — Rate tables](#cx08-004) · Verified | Acceptance Only | 0.5–2 days |
| 31 · Primary | [CX08-006 — Usage reports](#cx08-006) · Verified | Moderate Development | 3–8 days |
| 32 · Primary | [CX08-010 — Ticket replies, assignment, priorities and status](#cx08-010) | Acceptance Only | 0.5–2 days |
| 33 · Primary | [CX08-002 — Tickets](#cx08-002) | Integration Completion | 2–5 days |
| 34 · Primary | [CX08-005 — Billing / balances / invoices](#cx08-005) | Moderate Development | 3–8 days |
| 35 · Primary | [CX04-012 — Voicemail](#cx04-012) | Acceptance Only | 0.5–2 days |
| 36 · Primary | [CX09-001 — Browser calling](#cx09-001) | Integration Completion | 2–5 days |
| 37 · Primary | [CX09-002 — Secure signaling / media](#cx09-002) | Integration Completion | 2–5 days |
| 38 · Primary | [CX09-008 — SDP, ICE, STUN, TURN, DTLS and SRTP](#cx09-008) | Integration Completion | 2–5 days |
| 39 · Primary | [CX09-010 — Browser incoming/outgoing, hold, mute, transfer and hangup](#cx09-010) | Integration Completion | 2–5 days |
| 40 · Primary | [CX10-012 — Mobile revocation, expiration and role-change enforcement](#cx10-012) | Integration Completion | 2–5 days |
| 41 · Primary | [CX10-023 — Native mobile capability discovery and role-aware navigation](#cx10-023) | Integration Completion | 2–5 days |
| 42 · Primary | [CX10-013 — Native server dashboard and health](#cx10-013) | Integration Completion | 2–5 days |
| 43 · Primary | [CX12-013 — Real operational data in dashboard](#cx12-013) | Integration Completion | 2–5 days |
| 44 · Primary | [CX12-017 — Confirmation and destructive action states](#cx12-017) | Minor Fix | 1–3 days |
| 45 · Reserve | [CX07-009 — Service health](#cx07-009) | Integration Completion | 2–5 days |
| 46 · Reserve | [CX12-008 — Contextual help](#cx12-008) | Minor Fix | 1–3 days |
| 47 · Reserve | [CX12-003 — Neon green / red status accents](#cx12-003) | Minor Fix | 1–3 days |
| 48 · Reserve | [CX12-014 — Empty / loading / error states](#cx12-014) | Integration Completion | 2–5 days |
| 49 · Reserve | [CX12-015 — Navigation order, roles, breadcrumbs and search](#cx12-015) | Integration Completion | 2–5 days |
| 50 · Reserve | [CX12-016 — Keyboard navigation, focus and non-color cues](#cx12-016) | Integration Completion | 2–5 days |
| 51 · Reserve | [CX12-018 — Independent branding and third-party acknowledgements](#cx12-018) | Acceptance Only | 0.5–2 days |
| 52 · Reserve | [CX02-012 — NAT](#cx02-012) | Integration Completion | 2–5 days |
| 53 · Reserve | [CX13-002 — Generic custom SIP](#cx13-002) | Integration Completion | 2–5 days |
| 54 · Reserve | [CX03-007 — Forwarding / Follow Me](#cx03-007) | Moderate Development | 3–8 days |
| 55 · Reserve | [CX04-006 — Operator panel / live calls](#cx04-006) | Moderate Development | 3–8 days |
| 56 · Reserve | [CX06-006 — Consent and rate limits](#cx06-006) | Minor Fix | 1–3 days |
| 57 · Reserve | [CX08-012 — CRM search, filters, export and import](#cx08-012) | Integration Completion | 2–5 days |
| 58 · Reserve | [CX10-004 — Multi-server profiles](#cx10-004) | Acceptance Only | 0.5–2 days |
| 59 · Reserve | [CX10-008 — Arabic RTL / English LTR](#cx10-008) | Acceptance Only | 0.5–2 days |
| 60 · Reserve | [CX10-018 — Native active calls and call records](#cx10-018) | Integration Completion | 2–5 days |
| 61 · Reserve | [CX12-005 — Responsive desktop / mobile](#cx12-005) | Integration Completion | 2–5 days |
| 62 · Reserve | [CX12-006 — Bilingual Arabic / English RTL / LTR](#cx12-006) | Integration Completion | 2–5 days |
| 63 · Reserve | [CX07-011 — Audit](#cx07-011) | Integration Completion | 2–5 days |
| 64 · Reserve | [CX13-004 — Provider-specific capabilities documented](#cx13-004) | Integration Completion | 2–5 days |

## Current closure candidates

The historical ranking includes 44 primary candidates, eight of which now pass, leaving 36 open primary candidates. Keep the 20 reserve candidates available when a primary requirement depends on an unavailable host, release artifact, or external approval. Ringing group pickup has live evidence. Directed extension pickup and recovery still gate CX03-005. The native hold patch is packaged with the source installer and still awaits native media acceptance.

The current 187 entries outside Verified are distributed as follows. The [requirement register](../FEATURE-PARITY.md) is the per-ID record for implementation, evidence and acceptance. The detailed ranking below records the 120 near-complete candidates from the original audit.

| Area | Verified | Implemented | Partial | Missing | Blocked | Open |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| CX01 | 5 | 1 | 11 | 1 | 0 | 13 |
| CX02 | 11 | 0 | 13 | 0 | 1 | 14 |
| CX03 | 5 | 0 | 7 | 3 | 0 | 10 |
| CX04 | 2 | 0 | 10 | 5 | 0 | 15 |
| CX05 | 0 | 0 | 0 | 9 | 0 | 9 |
| CX06 | 0 | 0 | 8 | 3 | 1 | 12 |
| CX07 | 1 | 0 | 14 | 4 | 0 | 18 |
| CX08 | 3 | 0 | 5 | 8 | 0 | 13 |
| CX09 | 1 | 0 | 4 | 8 | 0 | 12 |
| CX10 | 7 | 0 | 13 | 5 | 1 | 19 |
| CX11 | 0 | 0 | 0 | 13 | 0 | 13 |
| CX12 | 3 | 0 | 14 | 1 | 0 | 15 |
| CX13 | 1 | 0 | 12 | 11 | 1 | 24 |
| Total | 39 | 1 | 111 | 71 | 4 | 187 |

## Requirement inventory

<a id="cx01-001"></a>
### CX01-001 — Reproducible Debian/Ubuntu installer

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `installer/nexvary-install.sh`, `installer/tests/`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) CI, Debian 12/13 and Ubuntu 24.04 stage tests
- **Original remaining criterion** — Run complete native installs on clean hosts.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for reproducible debian/ubuntu installer. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-003"></a>
### CX01-003 — Safe upgrades

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `installer/lib/detect.sh`, `installer/lib/app.sh`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) CI, dependency and PostgreSQL rerun checks
- **Original remaining criterion** — Run supported old-version upgrades with data preservation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for safe upgrades. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-004"></a>
### CX01-004 — HTTPS domain access

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `installer/lib/nginx.sh`, `routes/web.php`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) Chromium checks wizard setup on loopback
- **Original remaining criterion** — Verify real DNS, TLS renewal and hostname reachability.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for https domain access. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-008"></a>
### CX01-008 — Certificate reuse

Implemented · Acceptance Only · 0.5–2 days · 1 · Primary.

- **Implementation** — `installer/lib/nginx.sh`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), existing certificate reuse path
- **Original remaining criterion** — Run a native installation with an existing certificate.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for certificate reuse. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-009"></a>
### CX01-009 — Rollback

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `installer/lib/detect.sh`, `installer/lib/app.sh`
- **Existing evidence** — [L11](../FEATURE-PARITY.md#l11) app and FreeSWITCH file recovery plus failed archive handling
- **Original remaining criterion** — Induce a full failed upgrade and restore DB and services.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for rollback. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-010"></a>
### CX01-010 — Migration and recovery

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `installer/lib/app.sh`, `installer/tests/test-postgres-idempotency.sh`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) PostgreSQL rerun and [L11](../FEATURE-PARITY.md#l11) injected migration failure identifies the pre-upgrade snapshot
- **Original remaining criterion** — Prove database and service recovery with persistent user data.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for migration and recovery. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-011"></a>
### CX01-011 — Clean install test

Partial · Acceptance Only · 0.5–2 days · After ranked candidates.

- **Implementation** — `scripts/qa-installation.sh`, `compose.yaml`, `installer/nexvary-install.sh`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) browser and [D4](../FEATURE-PARITY.md#d4) Docker fresh startup
- **Original remaining criterion** — Run the full native installer outside Docker.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for clean install test. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-012"></a>
### CX01-012 — Failed-install recovery test

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `scripts/qa-installation.mjs`, `installer/lib/app.sh`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) browser recovers after rejected database and cache settings
- **Original remaining criterion** — Induce OS and service installation failures.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for failed-install recovery test. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-013"></a>
### CX01-013 — Dependency validation and service package installation

Partial · Acceptance Only · 0.5–2 days · After ranked candidates.

- **Implementation** — `installer/lib/debian.sh`, `installer/tests/test-deps.sh`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) native dependency-stage coverage
- **Original remaining criterion** — Run unattended full installs with Nginx, PHP, PostgreSQL, Redis, FreeSWITCH, Node and systemd.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for dependency validation and service package installation. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-014"></a>
### CX01-014 — Service health after reboot and upgrade

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `installer/lib/systemd.sh`, `scripts/qa-installation.sh`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) browser and local service restart, [D4](../FEATURE-PARITY.md#d4) container restart
- **Original remaining criterion** — Run reboot and upgrade checks on native hosts.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for service health after reboot and upgrade. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-016"></a>
### CX01-016 — Backup before native upgrade

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `installer/lib/detect.sh`
- **Existing evidence** — [L11](../FEATURE-PARITY.md#l11) private snapshots and rejection of an incomplete archive
- **Original remaining criterion** — Prove PostgreSQL backup and complete upgrade recovery on disposable hosts.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for backup before native upgrade. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx01-018"></a>
### CX01-018 — Standalone tenant profile and operating-system permissions

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `installer/lib/freeswitch.sh`, `installer/tests/test-standalone-pbx.sh`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) Ubuntu hosted filesystem and configured group permissions
- **Original remaining criterion** — Run full bootstrap and registration outside Docker.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for standalone tenant profile and operating-system permissions. Address defects found during acceptance.
- **Acceptance run** — Capture exit codes, service health and the named persisted state before and after the installer action.
- **Dependencies** — Isolated Debian 12/13 or Ubuntu 24.04, systemd, installer fixtures.
- **External prerequisite** — None identified at baseline.

<a id="cx02-001"></a>
### CX02-001 — Extensions

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Services/PBX/ExtensionService.php`, `tests/Feature/ExtensionLifecycleRegressionTest.php`
- **Existing evidence** — [A7](../FEATURE-PARITY.md#a7) PHPUnit, [D7](../FEATURE-PARITY.md#d7) Sofia and SIPp, and [L10](../FEATURE-PARITY.md#l10) held configuration lock test
- **Original remaining criterion** — Complete native installs, sustained concurrent load and legacy migration acceptance.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for extensions. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-002"></a>
### CX02-002 — SIP credentials

Partial · Acceptance Only · 0.5–2 days · After ranked candidates.

- **Implementation** — `app/Services/PBX/ExtensionService.php`, `tests/Feature/ExtensionCommitFailureTest.php`
- **Existing evidence** — [A7](../FEATURE-PARITY.md#a7) PostgreSQL and [D7](../FEATURE-PARITY.md#d7) worker interruption recovery
- **Original remaining criterion** — Audit backups and verify credential recovery on native installations.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for sip credentials. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-004"></a>
### CX02-004 — Gateways / trunks

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Services/PBX/TrunkLifecycleService.php`, `tests/Feature/TrunkLifecycleTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PostgreSQL and [D9](../FEATURE-PARITY.md#d9) real Sofia lifecycle
- **Original remaining criterion** — Verify all registration transitions, transports and external carrier cases.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for gateways / trunks. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-006"></a>
### CX02-006 — DIDs

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Http/Controllers/PBX/DidController.php`, `tests/Feature/DidDialplanTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit with simulated ESL
- **Original remaining criterion** — Route an authorized test DID on Sofia.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for dids. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-007"></a>
### CX02-007 — Inbound / outbound routing

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `routes/web.php`, `tests/Feature/PbxFlowTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit and [D9](../FEATURE-PARITY.md#d9) dial pattern checks in lab
- **Original remaining criterion** — Exercise end-to-end tenant inbound and outbound rules.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for inbound / outbound routing. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-008"></a>
### CX02-008 — Caller ID / privacy

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Services/PBX/NumberTranslationService.php`, `tests/Feature/NumberTranslationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit
- **Original remaining criterion** — Check caller ID and privacy with an authorized provider.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for caller id / privacy. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-009"></a>
### CX02-009 — Number translation

Partial · Integration Completion · 2–5 days · 16 · Primary.

- **Implementation** — `app/Services/PBX/NumberTranslationService.php`, `tests/Feature/NumberTranslationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit
- **Original remaining criterion** — Exercise live number rewriting and fallbacks.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for number translation. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-011"></a>
### CX02-011 — SIP profiles

Partial · Integration Completion · 2–5 days · 17 · Primary.

- **Implementation** — `app/Services/PBX/SipProfileService.php`, `tests/Feature/SipProfileLifecycleTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit with simulated ESL
- **Original remaining criterion** — Exercise provisioning and rollback against real Sofia.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for sip profiles. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-012"></a>
### CX02-012 — NAT

Partial · Integration Completion · 2–5 days · 52 · Reserve.

- **Implementation** — `app/Services/PBX/SipProfileService.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), profile settings
- **Original remaining criterion** — Exercise NAT traversal with independent endpoints.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for nat. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-013"></a>
### CX02-013 — TLS / SRTP

Partial · Integration Completion · 2–5 days · 18 · Primary.

- **Implementation** — `app/Services/PBX/SipProfileService.php`, `app/Services/PBX/FusionPbxConfigService.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), profile options
- **Original remaining criterion** — Verify SIP over TLS and actual SRTP with lab certificates.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for tls / srtp. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-014"></a>
### CX02-014 — Device provisioning

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Services/PBX/DeviceProvisionService.php`, `tests/Feature/DeviceProvisionTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) token and XML tests
- **Original remaining criterion** — Enroll supported physical devices and test revocation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for device provisioning. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-015"></a>
### CX02-015 — Dialplan editor

Partial · Minor Fix · 1–3 days · 11 · Primary.

- **Implementation** — `app/Services/PBX/DialplanRuleService.php`, `tests/Feature/DialplanRuleTest.php`
- **Existing evidence** — [A8](../FEATURE-PARITY.md#a8) XML DOM regression, [L8](../FEATURE-PARITY.md#l8) Chromium and FreeSWITCH loopback
- **Original remaining criterion** — Verify live tenant-context routing on integrated code.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for dialplan editor. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-016"></a>
### CX02-016 — Validation

Partial · Integration Completion · 2–5 days · 26 · Primary.

- **Implementation** — `app/Services/PBX/ConfigValidationService.php`, `tests/Feature/DialplanRuleTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) feature tests
- **Original remaining criterion** — Cover multi-feature interaction, safe application arguments and live rejection.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for validation. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-017"></a>
### CX02-017 — Configuration activation and rollback

Partial · Integration Completion · 2–5 days · 27 · Primary.

- **Implementation** — `app/Services/PBX/ExtensionService.php`, `app/Services/PBX/TrunkLifecycleService.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PostgreSQL rollback and [D9](../FEATURE-PARITY.md#d9) lab gateway operations
- **Original remaining criterion** — Extend rollback evidence across all provisioned resources.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for configuration activation and rollback. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx02-023"></a>
### CX02-023 — Gateway non-secret edits preserving existing credentials

Partial · Acceptance Only · 0.5–2 days · 28 · Primary.

- **Implementation** — `app/Services/PBX/TrunkLifecycleService.php`, `tests/Feature/TrunkLifecycleTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHP rollback tests and [D9](../FEATURE-PARITY.md#d9) observed Sofia config
- **Original remaining criterion** — Verify proxy, caller ID and transport changes on live paths.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for gateway non-secret edits preserving existing credentials. Address defects found during acceptance.
- **Acceptance run** — Publish through the application, check the named behavior with registered endpoints, and compare the second tenant and a failure case.
- **Dependencies** — Laravel, PostgreSQL, Sofia/ESL, synthetic SIP tenants and SIPp.
- **External prerequisite** — None identified at baseline.

<a id="cx03-001"></a>
### CX03-001 — Transfer

Partial · Integration Completion · 2–5 days · 4 · Primary.

- **Implementation** — `app/Services/PBX/ActiveCallService.php`, `tests/Feature/PBX/ActiveCallTest.php`, `scripts/qa-live-transfer.sh`
- **Existing evidence** — [L18](../FEATURE-PARITY.md#l18) live blind and attended transfer services, bidirectional RTP and foreign leg rejection
- **Original remaining criterion** — Verify the complete operator consultation flow and simultaneous requests.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for transfer. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-003"></a>
### CX03-003 — Call waiting

Partial · Acceptance Only · 0.5–2 days · 20 · Primary.

- **Implementation** — `docker/freeswitch/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), engine-level behavior
- **Original remaining criterion** — Verify active, waiting and resumed SIP calls.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for call waiting. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-005"></a>
### CX03-005 — Pickup

Partial · Moderate Development · 3–8 days · 3 · Primary.

- **Implementation** — `app/Services/PBX/ActiveCallService.php`, `tests/Feature/PBX/ActiveCallTest.php`, `scripts/qa-live-parking.sh`
- **Existing evidence** — [L14](../FEATURE-PARITY.md#l14) real parked-call retrieval and cross-tenant denial
- **Original remaining criterion** — Verify directed and group pickup of ringing calls and concurrent demand.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for pickup. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-006"></a>
### CX03-006 — DND

Partial · Acceptance Only · 0.5–2 days · 13 · Primary.

- **Implementation** — `app/Services/PBX/ExtensionService.php`, `tests/Feature/PBX/FeatureCodeExecutionTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit
- **Original remaining criterion** — Verify live routing while DND is active.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for dnd. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-007"></a>
### CX03-007 — Forwarding / Follow Me

Partial · Moderate Development · 3–8 days · 54 · Reserve.

- **Implementation** — `app/Services/PBX/ExtensionService.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) forwarding regression
- **Original remaining criterion** — Exercise live forwarding and implement ordered Follow Me.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for forwarding / follow me. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-008"></a>
### CX03-008 — Blacklist

Verified · Minor Fix · 1–3 days · 12 · Primary.

- **Implementation** — `app/Services/PBX/BlacklistService.php`, `tests/Feature/PBX/BlacklistTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit
- **Original remaining criterion** — Confirm actual call rejection and allowed calls.
- **Acceptance result** — [L42](../FEATURE-PARITY.md#l42) captured SIP 603 before answer on matching calls and two-way media for the allowed calls in both tenants. Disabling and deleting each restored routing.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for blacklist. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-009"></a>
### CX03-009 — Business hours / holidays

Partial · Integration Completion · 2–5 days · 15 · Primary.

- **Implementation** — `app/Services/PBX/BusinessHoursService.php`, `tests/Feature/PBX/BusinessHoursTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit
- **Original remaining criterion** — Verify actual routing across holidays and time zones.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for business hours / holidays. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-010"></a>
### CX03-010 — Day / night mode

Partial · Moderate Development · 3–8 days · 14 · Primary.

- **Implementation** — `app/Models/DayNightMode.php`, `tests/Feature/PBX/BusinessHoursTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit
- **Original remaining criterion** — Verify live selected destinations.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for day / night mode. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-013"></a>
### CX03-013 — Feature codes

Partial · Acceptance Only · 0.5–2 days · 19 · Primary.

- **Implementation** — `routes/web.php`, `tests/Feature/PBX/FeatureCodeExecutionTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHP fixtures and code table
- **Original remaining criterion** — Dial supported codes in SIP sessions and verify tenant scope.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for feature codes. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx03-014"></a>
### CX03-014 — Music on hold

Partial · Moderate Development · 3–8 days · 2 · Primary.

- **Implementation** — `app/Services/PBX/MohService.php`, `tests/Feature/PBX/MohTest.php`
- **Existing evidence** — [L19](../FEATURE-PARITY.md#l19) live FreeSWITCH opened the local music stream during hold, but the receiving endpoint got no RTP during the sampled held interval.
- **Original remaining criterion** — Verify actual audio on held calls.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for music on hold. Address defects found during acceptance.
- **Acceptance run** — Correlate SIP dialogs and ESL UUIDs. Where bridged, measure bidirectional media and confirm teardown.
- **Dependencies** — Laravel call control, Redis, Sofia and two SIPp tenants.
- **External prerequisite** — None identified at baseline.

<a id="cx04-001"></a>
### CX04-001 — IVR

Partial · Moderate Development · 3–8 days · 5 · Primary.

- **Implementation** — `app/Services/PBX/IvrProvisioningService.php`, `resources/js/pages/PBX/IVR/Form.tsx`, `scripts/qa-live-ivr.sh`
- **Existing evidence** — [L16](../FEATURE-PARITY.md#l16) tenant extension and failure cases, [L20](../FEATURE-PARITY.md#l20) SIP INFO across two menus and bidirectional RTP, with HTTP rejection of cyclic and foreign menu routes
- **Original remaining criterion** — Verify RTP telephone events, locale-specific prompt playback, and native Android controls.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for ivr. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-002"></a>
### CX04-002 — Ring groups

Partial · Integration Completion · 2–5 days · 6 · Primary.

- **Implementation** — `app/Services/PBX/RingGroupProvisioningService.php`, `scripts/qa-live-ring-group.sh`
- **Existing evidence** — [L17](../FEATURE-PARITY.md#l17) ordered busy progression and [L20](../FEATURE-PARITY.md#l20) simultaneous ring, SIP cancellation, bidirectional RTP and preserved winner dialog
- **Original remaining criterion** — Verify no-answer progression, all fallback types and the device workflow.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for ring groups. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-003"></a>
### CX04-003 — Queues

Partial · Moderate Development · 3–8 days · 9 · Primary.

- **Implementation** — `app/Services/PBX/QueueProvisioningService.php`, `app/Http/Controllers/PBX/CallQueueController.php`, `scripts/qa-live-queue.sh`
- **Existing evidence** — [L15](../FEATURE-PARITY.md#l15) tenant-isolated FIFO and timeout, [L25](../FEATURE-PARITY.md#l25) live timeout overflow to a tenant extension and caller removed from the queue
- **Original remaining criterion** — Verify application-managed assignment and distribution, abandonment, and restart recovery.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for queues. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-004"></a>
### CX04-004 — Agents

Partial · Integration Completion · 2–5 days · 7 · Primary.

- **Implementation** — `app/Models/CallAgent.php`, `tests/Feature/PBX/CallAgentTest.php`
- **Existing evidence** — [A8](../FEATURE-PARITY.md#a8) administrator path and [A9](../FEATURE-PARITY.md#a9) tenant-scope checks
- **Original remaining criterion** — Verify real agent login, state and allocation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for agents. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-005"></a>
### CX04-005 — Distribution strategies

Partial · Moderate Development · 3–8 days · 10 · Primary.

- **Implementation** — `app/Services/PBX/RingGroupProvisioningService.php`, `app/Services/PBX/QueueProvisioningService.php`
- **Existing evidence** — [L17](../FEATURE-PARITY.md#l17) ordered and [L20](../FEATURE-PARITY.md#l20) simultaneous FreeSWITCH member ringing
- **Original remaining criterion** — Verify application-managed queue distribution, fairness and unavailable agents.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for distribution strategies. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-006"></a>
### CX04-006 — Operator panel / live calls

Partial · Moderate Development · 3–8 days · 55 · Reserve.

- **Implementation** — `app/Http/Controllers/PBX/CallRecordController.php`, `resources/js/pages/CallCenter/Live.tsx`
- **Existing evidence** — [L12](../FEATURE-PARITY.md#l12) live call listing scoped to tenant; [L3](../FEATURE-PARITY.md#l3) managed count
- **Original remaining criterion** — Verify full operator controls and scalability with sustained concurrent calls.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for operator panel / live calls. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-009"></a>
### CX04-009 — Consent-aware recording

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `app/Http/Controllers/PBX/CallRecordController.php`, `resources/js/pages/CallCenter/Recordings.tsx`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), recordings listing
- **Original remaining criterion** — Implement and verify consent-controlled capture.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for consent-aware recording. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-010"></a>
### CX04-010 — Recording access and retention

Partial · Minor Fix · 1–3 days · 24 · Primary.

- **Implementation** — `app/Http/Controllers/PBX/CallRecordController.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), recorded-call query
- **Original remaining criterion** — Verify access enforcement, retention and deletion.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for recording access and retention. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-012"></a>
### CX04-012 — Voicemail

Partial · Acceptance Only · 0.5–2 days · 35 · Primary.

- **Implementation** — `resources/js/pages/PBX/Voicemail/Index.tsx`, `routes/web.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), application surface
- **Original remaining criterion** — Record, play and delete voicemail in a tenant lab.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for voicemail. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx04-014"></a>
### CX04-014 — Skills, availability and agent state

Partial · Integration Completion · 2–5 days · 8 · Primary.

- **Implementation** — `app/Models/CallAgent.php`, `tests/Feature/PBX/CallAgentTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHPUnit CRUD and role fixtures
- **Original remaining criterion** — Prove skills-based allocation and state transitions.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for skills, availability and agent state. Address defects found during acceptance.
- **Acceptance run** — Assert application state and switch behavior, capture event timestamps and check media on connected paths.
- **Dependencies** — Laravel, PostgreSQL, Redis, FreeSWITCH and separate SIPp agents/callers.
- **External prerequisite** — None identified at baseline.

<a id="cx06-001"></a>
### CX06-001 — SMS / MMS provider integration

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Services/Telnyx/TelnyxService.php`, `tests/Feature/SmsIsolationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PHP fixtures
- **Original remaining criterion** — Exercise authorised SMS and MMS adapters.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for sms / mms provider integration. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-002"></a>
### CX06-002 — Inbound signature-verified webhooks

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Http/Controllers/SMS/SmsController.php`, `tests/Feature/SmsIsolationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) signed webhook and tenant regression tests
- **Original remaining criterion** — Verify current provider contract and incoming delivery.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for inbound signature-verified webhooks. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-003"></a>
### CX06-003 — Outbound messaging

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Http/Controllers/SMS/SmsController.php`, `tests/Feature/SmsIsolationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) synthetic provider calls
- **Original remaining criterion** — Verify authorized delivery and destination policy.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for outbound messaging. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-004"></a>
### CX06-004 — Conversations UI

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `resources/js/pages/SMS/`, `app/Http/Controllers/SMS/SmsController.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) HTTP isolation tests
- **Original remaining criterion** — Verify browser flows with a provider sandbox.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for conversations ui. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-005"></a>
### CX06-005 — Delivery status

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Http/Controllers/SMS/SmsController.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), delivery event handler
- **Original remaining criterion** — Verify final, duplicate and out-of-order provider events.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for delivery status. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-006"></a>
### CX06-006 — Consent and rate limits

Partial · Minor Fix · 1–3 days · 56 · Reserve.

- **Implementation** — `routes/web.php`, `app/Http/Controllers/SMS/SmsController.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), partial route/provider controls
- **Original remaining criterion** — Add opt-out history and verify rate-limit enforcement.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for consent and rate limits. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-009"></a>
### CX06-009 — Provider adapters and retry handling

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `app/Services/Telnyx/TelnyxService.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) SMS fixtures
- **Original remaining criterion** — Implement retry policy, validate adapter switching and deduplication.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for provider adapters and retry handling. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx06-010"></a>
### CX06-010 — Webhook idempotency and replay protection

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Http/Controllers/SMS/SmsController.php`, `tests/Feature/SmsIsolationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) synthetic event fixtures
- **Original remaining criterion** — Verify replay window, concurrency and provider delivery.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for webhook idempotency and replay protection. Address defects found during acceptance.
- **Acceptance run** — Exercise delivery and API state for the named operation, including credential scoping, a failure and a duplicate event.
- **Dependencies** — Messaging adapters, isolated HTTP workers, PostgreSQL and provider callbacks.
- **External prerequisite** — None identified at baseline.

<a id="cx07-001"></a>
### CX07-001 — Tenants / domains

Partial · Integration Completion · 2–5 days · 29 · Primary.

- **Implementation** — `app/Models/Tenant.php`, `tests/Feature/TenantIsolationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) PostgreSQL isolation tests
- **Original remaining criterion** — Verify full tenant/domain lifecycle and deployment boundaries.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for tenants / domains. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-002"></a>
### CX07-002 — Users / groups

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `app/Http/Controllers/Settings/UserController.php`, `tests/Feature/UserSettingsTest.php`
- **Existing evidence** — [A3](../FEATURE-PARITY.md#a3) account administration tests
- **Original remaining criterion** — Implement group lifecycle and permission reconciliation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for users / groups. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-003"></a>
### CX07-003 — Granular RBAC / ACLs

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `app/Http/Middleware/EnsureAdmin.php`, `tests/Feature/TenantIsolationTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) role, token ability and tenant tests
- **Original remaining criterion** — Extend least-privilege ACL coverage to all administrative areas.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for granular rbac / acls. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-004"></a>
### CX07-004 — MFA / recovery

Partial · Minor Fix · 1–3 days · 21 · Primary.

- **Implementation** — `tests/Feature/MfaSetupTest.php`, `tests/Feature/MobileExtensionPairingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) enrollment and policy tests
- **Original remaining criterion** — Verify recovery rotation and lost-device workflows.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for mfa / recovery. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-005"></a>
### CX07-005 — Device management

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Http/Controllers/API/MobileController.php`, `routes/api.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) token abilities and revocation endpoint
- **Original remaining criterion** — Verify fleet inventory and revocation on active devices.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for device management. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-009"></a>
### CX07-009 — Service health

Partial · Integration Completion · 2–5 days · 45 · Reserve.

- **Implementation** — `app/Http/Controllers/Server/ServerController.php`, `scripts/qa-freeswitch.sh`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) ESL health and [L3](../FEATURE-PARITY.md#l3) real read-only managed-mode probe
- **Original remaining criterion** — Verify alerting and degraded service across deployment modes.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for service health. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-010"></a>
### CX07-010 — Authorized service restart

Partial · Acceptance Only · 0.5–2 days · After ranked candidates.

- **Implementation** — `app/Http/Controllers/Server/ServerController.php`, `tests/Feature/FusionPbxModeTest.php`
- **Existing evidence** — [A3](../FEATURE-PARITY.md#a3) standalone route and managed-mode rejection
- **Original remaining criterion** — Exercise a valid restart on a disposable native installation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for authorized service restart. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-011"></a>
### CX07-011 — Audit

Partial · Integration Completion · 2–5 days · 63 · Reserve.

- **Implementation** — `app/Http/Controllers/API/MobileController.php`, `tests/Feature/MobileExtensionPairingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) scoped enrollment audit and redaction coverage
- **Original remaining criterion** — Verify audit integrity, export and retention.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for audit. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-013"></a>
### CX07-013 — Backup / restore

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `resources/js/pages/Settings/Backup.tsx`, `installer/lib/detect.sh`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), UI placeholder and upgrade snapshot helper
- **Original remaining criterion** — Add encrypted scheduled backups and prove full data restoration.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for backup / restore. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-014"></a>
### CX07-014 — Updates

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `UPDATE-NEXVARY.sh`, `installer/tests/test-pinned-sha.sh`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) pinned revision checks
- **Original remaining criterion** — Verify signed updates and recovery on a native system.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for updates. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-015"></a>
### CX07-015 — Monitoring / alerts

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `app/Http/Controllers/API/MobileController.php`, `app/Http/Controllers/Server/ServerController.php`
- **Existing evidence** — [L3](../FEATURE-PARITY.md#l3) managed ESL monitoring probe
- **Original remaining criterion** — Exercise configured alerts and incident recovery.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for monitoring / alerts. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-016"></a>
### CX07-016 — Fraud controls / destination restrictions

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `app/Services/PBX/CallFreezeService.php`, `tests/Feature/CallFreezeMfaTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) freeze authorization coverage
- **Original remaining criterion** — Implement destination policy and concurrent/spending controls.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for fraud controls / destination restrictions. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-017"></a>
### CX07-017 — Emergency call freeze

Partial · Integration Completion · 2–5 days · 23 · Primary.

- **Implementation** — `app/Services/PBX/CallFreezeService.php`, `tests/Feature/CallFreezeMfaTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) step-up authorization tests
- **Original remaining criterion** — Prove active-call and gateway freeze behavior on live Sofia.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for emergency call freeze. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-018"></a>
### CX07-018 — Session expiry, rotation and privilege changes

Partial · Minor Fix · 1–3 days · 22 · Primary.

- **Implementation** — `routes/web.php`, `routes/api.php`, `tests/Feature/MobileExtensionPairingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) session and ability checks at enrollment
- **Original remaining criterion** — Verify expiration, revocation and downgrade on active clients.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for session expiry, rotation and privilege changes. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx07-019"></a>
### CX07-019 — Read-only externally managed PBX monitoring

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Services/PBX/FreeSwitchService.php`, `tests/Feature/FusionPbxModeTest.php`
- **Existing evidence** — [A3](../FEATURE-PARITY.md#a3) PHP denials and [L3](../FEATURE-PARITY.md#l3) isolated live ESL count and write rejection; PR #10 adds scoped mobile and filesystem denials
- **Original remaining criterion** — Verify independent pilot configuration and calls with Nexvary stopped.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for read-only externally managed pbx monitoring. Address defects found during acceptance.
- **Acceptance run** — Measure the protected operation using allowed and denied actors and inspect tenant-scoped persisted state or service events.
- **Dependencies** — Laravel, PostgreSQL, authorization fixtures and the relevant disposable services.
- **External prerequisite** — None identified at baseline.

<a id="cx08-001"></a>
### CX08-001 — Contacts

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `resources/js/pages/CRM/Contacts/`, `tests/Feature/CrmBillingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) CRUD and isolation tests
- **Original remaining criterion** — Implement and verify profiles, exports and call/message links.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for contacts. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx08-002"></a>
### CX08-002 — Tickets

Partial · Integration Completion · 2–5 days · 33 · Primary.

- **Implementation** — `resources/js/pages/CRM/Tickets/`, `tests/Feature/CrmBillingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) CRUD and isolation tests
- **Original remaining criterion** — Verify replies, assignment, transitions and client history.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for tickets. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx08-004"></a>
### CX08-004 — Rate tables

Partial · Acceptance Only · 0.5–2 days · 30 · Primary.

- **Implementation** — `app/Services/Billing/RatingEngine.php`, `tests/Unit/RatingEngineTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) rating and decimal calculation tests
- **Original remaining criterion** — Verify applied tariffs against real CDRs and rounding policies.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for rate tables. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx08-005"></a>
### CX08-005 — Billing / balances / invoices

Partial · Moderate Development · 3–8 days · 34 · Primary.

- **Implementation** — `resources/js/pages/Billing/Accounts/`, `resources/js/pages/Billing/Invoices.tsx`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) billing HTTP and rating tests
- **Original remaining criterion** — Prove idempotent debits, audit, invoice generation and balances.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for billing / balances / invoices. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx08-006"></a>
### CX08-006 — Usage reports

Partial · Moderate Development · 3–8 days · 31 · Primary.

- **Implementation** — `resources/js/pages/Billing/Reports.tsx`, `app/Services/Billing/RatingEngine.php`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), reporting screen and rating layer
- **Original remaining criterion** — Verify generated usage reports against rated records.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for usage reports. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx08-010"></a>
### CX08-010 — Ticket replies, assignment, priorities and status

Partial · Acceptance Only · 0.5–2 days · 32 · Primary.

- **Implementation** — `resources/js/pages/CRM/Tickets/`, `tests/Feature/CrmBillingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) ticket and tenant fixtures
- **Original remaining criterion** — Exercise each workflow with role and activity tracking.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for ticket replies, assignment, priorities and status. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx08-012"></a>
### CX08-012 — CRM search, filters, export and import

Partial · Integration Completion · 2–5 days · 57 · Reserve.

- **Implementation** — `resources/js/pages/CRM/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), listing and filter surfaces
- **Original remaining criterion** — Verify authorized imports/exports and advanced filters.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for crm search, filters, export and import. Address defects found during acceptance.
- **Acceptance run** — Compare HTTP and database output against the seeded records and assert that cross-tenant data does not appear.
- **Dependencies** — Laravel, PostgreSQL and authorized CRM users or actual lab CDRs.
- **External prerequisite** — None identified at baseline.

<a id="cx09-001"></a>
### CX09-001 — Browser calling

Partial · Integration Completion · 2–5 days · 36 · Primary.

- **Implementation** — `rtc-bridge/src/index.js`, `resources/js/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), browser softphone and signaling components
- **Original remaining criterion** — Verify browser-to-SIP and SIP-to-browser two-way audio.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for browser calling. Address defects found during acceptance.
- **Acceptance run** — Collect browser stats and SIP logs, and identify audio received by each endpoint. Check unauthorized tokens where applicable.
- **Dependencies** — Chromium, SIPp, Sofia, WebRTC certificates and local TURN.
- **External prerequisite** — None identified at baseline.

<a id="cx09-002"></a>
### CX09-002 — Secure signaling / media

Partial · Integration Completion · 2–5 days · 37 · Primary.

- **Implementation** — `rtc-bridge/src/index.js`, `compose.yaml`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), signaling and authorization surfaces
- **Original remaining criterion** — Verify tenant-bound authorization, expiry, TLS/DTLS and media encryption.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for secure signaling / media. Address defects found during acceptance.
- **Acceptance run** — Collect browser stats and SIP logs, and identify audio received by each endpoint. Check unauthorized tokens where applicable.
- **Dependencies** — Chromium, SIPp, Sofia, WebRTC certificates and local TURN.
- **External prerequisite** — None identified at baseline.

<a id="cx09-008"></a>
### CX09-008 — SDP, ICE, STUN, TURN, DTLS and SRTP

Partial · Integration Completion · 2–5 days · 38 · Primary.

- **Implementation** — `rtc-bridge/src/index.js`, `resources/js/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), signaling and ICE configuration
- **Original remaining criterion** — Exercise end-to-end media with lab TURN and NAT.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for sdp, ice, stun, turn, dtls and srtp. Address defects found during acceptance.
- **Acceptance run** — Collect browser stats and SIP logs, and identify audio received by each endpoint. Check unauthorized tokens where applicable.
- **Dependencies** — Chromium, SIPp, Sofia, WebRTC certificates and local TURN.
- **External prerequisite** — None identified at baseline.

<a id="cx09-010"></a>
### CX09-010 — Browser incoming/outgoing, hold, mute, transfer and hangup

Partial · Integration Completion · 2–5 days · 39 · Primary.

- **Implementation** — `resources/js/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), browser calling controls
- **Original remaining criterion** — Verify each operation with a real SIP endpoint.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for browser incoming/outgoing, hold, mute, transfer and hangup. Address defects found during acceptance.
- **Acceptance run** — Collect browser stats and SIP logs, and identify audio received by each endpoint. Check unauthorized tokens where applicable.
- **Dependencies** — Chromium, SIPp, Sofia, WebRTC certificates and local TURN.
- **External prerequisite** — None identified at baseline.

<a id="cx10-003"></a>
### CX10-003 — All web admin functions via mobile

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `routes/api.php`, `android/app/src/main/`
- **Existing evidence** — [D7](../FEATURE-PARITY.md#d7) extensions and [D9](../FEATURE-PARITY.md#d9) gateways in emulator lab
- **Original remaining criterion** — See [Web–Android parity table](../WEB-ANDROID-PARITY.md) for remaining functions.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for all web admin functions via mobile. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-004"></a>
### CX10-004 — Multi-server profiles

Partial · Acceptance Only · 0.5–2 days · 58 · Reserve.

- **Implementation** — `android/app/src/main/java/com/nexvary/cx/data/CredentialRepository.kt`, `android/app/src/main/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), app stores a server connection profile
- **Original remaining criterion** — Verify independent simultaneous profiles and switching.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for multi-server profiles. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-006"></a>
### CX10-006 — Secure manual connection

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `android/app/src/main/java/com/nexvary/cx/data/PairingClient.kt`, `android/app/src/main/res/xml/network_security_config.xml`
- **Existing evidence** — [M9](../FEATURE-PARITY.md#m9) pairing tests and [D9](../FEATURE-PARITY.md#d9) lab CA trust
- **Original remaining criterion** — Verify manual entry and rejection of invalid certificates on physical devices.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for secure manual connection. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-007"></a>
### CX10-007 — Android Keystore token storage

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `android/app/src/main/java/com/nexvary/cx/data/CredentialStore.kt`, `android/app/src/main/res/xml/backup_rules.xml`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), encrypted storage implementation
- **Original remaining criterion** — Verify keystore behavior, backup exclusion and failure recovery on device.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for android keystore token storage. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-008"></a>
### CX10-008 — Arabic RTL / English LTR

Partial · Acceptance Only · 0.5–2 days · 59 · Reserve.

- **Implementation** — `android/app/src/main/res/values/`, `android/app/src/main/res/values-ar/`
- **Existing evidence** — [M9](../FEATURE-PARITY.md#m9) emulator lifecycle tests; both resource sets in tree
- **Original remaining criterion** — Capture Arabic RTL and English LTR on emulator and hardware.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for arabic rtl / english ltr. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-009"></a>
### CX10-009 — Notifications

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `android/app/src/main/java/com/nexvary/cx/sip/SipCallService.kt`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), native SIP service
- **Original remaining criterion** — Verify incoming and administrative alerts in background and locked-device states.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for notifications. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-012"></a>
### CX10-012 — Mobile revocation, expiration and role-change enforcement

Partial · Integration Completion · 2–5 days · 40 · Primary.

- **Implementation** — `app/Http/Controllers/API/MobileController.php`, `tests/Feature/MobileExtensionPairingTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) token ability and replay regressions
- **Original remaining criterion** — Verify device-side expiration and role downgrade in live sessions.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for mobile revocation, expiration and role-change enforcement. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-013"></a>
### CX10-013 — Native server dashboard and health

Partial · Integration Completion · 2–5 days · 42 · Primary.

- **Implementation** — `android/app/src/main/`, `android/app/src/test/java/com/nexvary/cx/ServerViewModelTest.kt`
- **Existing evidence** — [M9](../FEATURE-PARITY.md#m9) emulator and test fixtures
- **Original remaining criterion** — Verify degraded dependencies and recovery against live deployments.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for native server dashboard and health. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-018"></a>
### CX10-018 — Native active calls and call records

Partial · Integration Completion · 2–5 days · 60 · Reserve.

- **Implementation** — `app/Http/Controllers/API/MobileController.php`, `android/app/src/main/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), endpoints and app surfaces
- **Original remaining criterion** — Verify active control and filtered reports on device.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for native active calls and call records. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-019"></a>
### CX10-019 — Native recording, voicemail, fax and messaging

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `app/Http/Controllers/API/MobileController.php`, `android/app/src/main/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), SMS-related API surface
- **Original remaining criterion** — Verify native parity for all four domains.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for native recording, voicemail, fax and messaging. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-021"></a>
### CX10-021 — Native provider and security settings

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `routes/api.php`, `android/app/src/main/`
- **Existing evidence** — [D9](../FEATURE-PARITY.md#d9) gateway management verified in TLS lab
- **Original remaining criterion** — Verify provider catalog, security and saved account workflows on device.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for native provider and security settings. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-023"></a>
### CX10-023 — Native mobile capability discovery and role-aware navigation

Partial · Integration Completion · 2–5 days · 41 · Primary.

- **Implementation** — `routes/api.php`, `android/app/src/main/`
- **Existing evidence** — [D9](../FEATURE-PARITY.md#d9) scoped route and tenant control
- **Original remaining criterion** — Verify capability refresh and rejected or expired scopes in UI.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for native mobile capability discovery and role-aware navigation. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx10-025"></a>
### CX10-025 — Native full Web–Android acceptance coverage

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `android/app/src/androidTest/`, `scripts/qa-android-live-pbx.sh`
- **Existing evidence** — [D7](../FEATURE-PARITY.md#d7) extension and [D9](../FEATURE-PARITY.md#d9) gateway lab tests
- **Original remaining criterion** — Exercise the remaining functionality in the [Web–Android parity table](../WEB-ANDROID-PARITY.md).
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for native full web–android acceptance coverage. Address defects found during acceptance.
- **Acceptance run** — Exercise the named flow with a signed-in user and include failed, expired or unauthorized states where applicable. Capture actual UI and relevant device state.
- **Dependencies** — Android build, test API, emulator and hardware as specified.
- **External prerequisite** — None identified at baseline.

<a id="cx12-001"></a>
### CX12-001 — Glossy deep black / metallic silver

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `resources/js/layouts/AppLayout.tsx`, `resources/`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) browser screenshots
- **Original remaining criterion** — Verify coverage across all requested web and Android pages.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for glossy deep black / metallic silver. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-002"></a>
### CX12-002 — Meaningful multicolor icons

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `resources/js/components/icons/`, `resources/js/layouts/AppLayout.tsx`, `resources/js/pages/Dashboard/Index.tsx`
- **Existing evidence** — [L21](../FEATURE-PARITY.md#l21) original Fluent UI Color assets in dashboard cards and the primary web sidebar in both languages and themes
- **Original remaining criterion** — Extend the icon registry coverage to remaining modules and Android.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for meaningful multicolor icons. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-003"></a>
### CX12-003 — Neon green / red status accents

Partial · Minor Fix · 1–3 days · 47 · Reserve.

- **Implementation** — `resources/js/pages/Dashboard/Index.tsx`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) screenshots and status labels
- **Original remaining criterion** — Review state colors and redundant labels across modules.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for neon green / red status accents. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-005"></a>
### CX12-005 — Responsive desktop / mobile

Partial · Integration Completion · 2–5 days · 61 · Reserve.

- **Implementation** — `resources/js/layouts/AppLayout.tsx`, `scripts/qa-installation.mjs`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) four setup/dashboard cases and [Q5](../FEATURE-PARITY.md#q5) catalog at 390/1440 px
- **Original remaining criterion** — Extend responsive checks to remaining surfaces.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for responsive desktop / mobile. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-006"></a>
### CX12-006 — Bilingual Arabic / English RTL / LTR

Partial · Integration Completion · 2–5 days · 62 · Reserve.

- **Implementation** — `lang/`, `scripts/check-translations.js`, `app/Http/Controllers/Settings/LocaleController.php`
- **Existing evidence** — [L21](../FEATURE-PARITY.md#l21) locale persisted by account, bilingual views and no loss of the guide search while switching language
- **Original remaining criterion** — Verify all page strings and native RTL layouts.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for bilingual arabic / english rtl / ltr. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-008"></a>
### CX12-008 — Contextual help

Partial · Minor Fix · 1–3 days · 46 · Reserve.

- **Implementation** — `resources/js/pages/Info/Help.tsx`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), help surface
- **Original remaining criterion** — Verify practical bilingual task guidance.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for contextual help. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-011"></a>
### CX12-011 — Contact Developer function

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `resources/js/pages/Info/Developer.tsx`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), developer surface
- **Original remaining criterion** — Provide working independent support transport and consent-controlled attachments.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for contact developer function. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-012"></a>
### CX12-012 — Day / Night UI themes

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `resources/js/layouts/AppLayout.tsx`, `scripts/qa-installation.mjs`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) localized theme switch and persistence across reload in Chromium
- **Original remaining criterion** — Verify Android equivalents and broad contrast.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for day / night ui themes. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-013"></a>
### CX12-013 — Real operational data in dashboard

Partial · Integration Completion · 2–5 days · 43 · Primary.

- **Implementation** — `resources/js/pages/Dashboard/Index.tsx`, `tests/Feature/DashboardTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) dashboard tests with application data and [L24](../FEATURE-PARITY.md#l24) tenant-only live count, private status redaction and unavailable-state rendering
- **Original remaining criterion** — Inventory and replace remaining simulated metrics.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for real operational data in dashboard. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-014"></a>
### CX12-014 — Empty / loading / error states

Partial · Integration Completion · 2–5 days · 48 · Reserve.

- **Implementation** — `resources/js/layouts/AppLayout.tsx`, `android/app/src/main/`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) wizard failure and empty states; [D9](../FEATURE-PARITY.md#d9) native state transitions
- **Original remaining criterion** — Verify consistent loading, empty and error states across modules.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for empty / loading / error states. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-015"></a>
### CX12-015 — Navigation order, roles, breadcrumbs and search

Partial · Integration Completion · 2–5 days · 49 · Reserve.

- **Implementation** — `resources/js/layouts/AppLayout.tsx`, `routes/web.php`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) administration/navigation visibly exercised
- **Original remaining criterion** — Verify agreed order, search, breadcrumbs and role visibility across web/mobile.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for navigation order, roles, breadcrumbs and search. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-016"></a>
### CX12-016 — Keyboard navigation, focus and non-color cues

Partial · Integration Completion · 2–5 days · 50 · Reserve.

- **Implementation** — `resources/js/layouts/AppLayout.tsx`, `resources/js/pages/Install/Wizard.tsx`
- **Existing evidence** — [Q8](../FEATURE-PARITY.md#q8) browser coverage for common forms
- **Original remaining criterion** — Complete keyboard, screen reader and contrast checks.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for keyboard navigation, focus and non-color cues. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-017"></a>
### CX12-017 — Confirmation and destructive action states

Partial · Minor Fix · 1–3 days · 44 · Primary.

- **Implementation** — `resources/js/pages/PBX/`, `android/app/src/main/`
- **Existing evidence** — [D9](../FEATURE-PARITY.md#d9) scoped native gateway confirmations
- **Original remaining criterion** — Verify destructive confirmation patterns throughout the product.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for confirmation and destructive action states. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx12-018"></a>
### CX12-018 — Independent branding and third-party acknowledgements

Partial · Acceptance Only · 0.5–2 days · 51 · Reserve.

- **Implementation** — `README.md`, `docs/OPEN_SOURCE_COMPONENTS.md`, `resources/js/`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), product and compatibility labels
- **Original remaining criterion** — Audit user-facing identity and current required notices together.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for independent branding and third-party acknowledgements. Address defects found during acceptance.
- **Acceptance run** — Exercise the affected interactions using real rendered pages, relevant roles, desktop and mobile widths. Record revision and screenshots for changed screens.
- **Dependencies** — Running Laravel, Chromium, Android where specified, Arabic/English and both themes.
- **External prerequisite** — None identified at baseline.

<a id="cx13-002"></a>
### CX13-002 — Generic custom SIP

Partial · Integration Completion · 2–5 days · 53 · Reserve.

- **Implementation** — `app/Data/SipProviderPresets.php`, `app/Services/PBX/TrunkLifecycleService.php`
- **Existing evidence** — [D9](../FEATURE-PARITY.md#d9) real IP-auth and Digest lab cases
- **Original remaining criterion** — Verify UDP, TCP and TLS interoperability and actual traffic.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for generic custom sip. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-003"></a>
### CX13-003 — Encrypted credentials

Partial · Integration Completion · 2–5 days · 25 · Primary.

- **Implementation** — `app/Models/Trunk.php`, `tests/Feature/TrunkLifecycleTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) encryption and serialization tests, [D9](../FEATURE-PARITY.md#d9) credential continuity
- **Original remaining criterion** — Prove key rotation and recovery on native and managed installs.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for encrypted credentials. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-004"></a>
### CX13-004 — Provider-specific capabilities documented

Partial · Integration Completion · 2–5 days · 64 · Reserve.

- **Implementation** — `app/Data/SipProviderPresets.php`, `tests/Unit/SipProviderPresetsTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) catalog assertions
- **Original remaining criterion** — Independently check each current provider capability and documentation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for provider-specific capabilities documented. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-005"></a>
### CX13-005 — Gateway Center (health, reconnect, stats)

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `app/Http/Controllers/PBX/TrunkController.php`, `android/app/src/main/java/com/nexvary/cx/ui/server/GatewaysScreen.kt`
- **Existing evidence** — [D9](../FEATURE-PARITY.md#d9) real Sofia status and reconnect via lifecycle controls
- **Original remaining criterion** — Extend with call statistics, health and cost/quality comparison.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for gateway center (health, reconnect, stats). Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-008"></a>
### CX13-008 — Fraud Protection Center

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `app/Services/PBX/CallFreezeService.php`, `tests/Feature/CallFreezeMfaTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) freeze policy tests
- **Original remaining criterion** — Add destination, call-count, spend limits and alert workflows.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for fraud protection center. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-009"></a>
### CX13-009 — Legacy PBX Migration Wizard

Partial · External Dependency · 1–5 local days, plus external lead time · After ranked candidates.

- **Implementation** — `app/Console/Commands/PBX/InventoryLegacyExtensions.php`, `tests/Feature/ExtensionLifecycleRegressionTest.php`
- **Existing evidence** — [A7](../FEATURE-PARITY.md#a7) read-only synthetic legacy audit
- **Original remaining criterion** — Verify isolated real inventory, import, undo and operator confirmation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for legacy pbx migration wizard. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-010"></a>
### CX13-010 — Disaster Recovery Center

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `resources/js/pages/Settings/Backup.tsx`, `installer/lib/detect.sh`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), backup UI and upgrade snapshots
- **Original remaining criterion** — Implement encrypted retention schedules and recovery drill.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for disaster recovery center. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-013"></a>
### CX13-013 — Nexvary Update Center

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `UPDATE-NEXVARY.sh`, `.github/workflows/release-bundle.yml`
- **Existing evidence** — [I7](../FEATURE-PARITY.md#i7) pinned installer checks
- **Original remaining criterion** — Add compatibility, signature validation, staged update and rollback evidence.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for nexvary update center. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-015"></a>
### CX13-015 — Web / mobile admin parity for CX13

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `routes/api.php`, `android/app/src/main/`
- **Existing evidence** — [D9](../FEATURE-PARITY.md#d9) gateway parity verified in lab
- **Original remaining criterion** — Extend remaining provider/admin functions on mobile.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for web / mobile admin parity for cx13. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-016"></a>
### CX13-016 — Provider capability matrix and configurable templates

Partial · Integration Completion · 2–5 days · After ranked candidates.

- **Implementation** — `app/Data/SipProviderPresets.php`, `tests/Unit/SipProviderPresetsTest.php`
- **Existing evidence** — [A9](../FEATURE-PARITY.md#a9) catalog schema fixtures
- **Original remaining criterion** — Maintain a verified provider capability and template mapping.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for provider capability matrix and configurable templates. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-021"></a>
### CX13-021 — Migration dry run and conflict resolution

Partial · Major Development · 1–3 weeks · After ranked candidates.

- **Implementation** — `app/Console/Commands/PBX/InventoryLegacyExtensions.php`
- **Existing evidence** — [A7](../FEATURE-PARITY.md#a7) synthetic read-only inventory
- **Original remaining criterion** — Add dry-run import and conflict resolution before activation.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for migration dry run and conflict resolution. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

<a id="cx13-024"></a>
### CX13-024 — Bilingual knowledge and guided support workflows

Partial · Moderate Development · 3–8 days · After ranked candidates.

- **Implementation** — `resources/js/pages/Info/Help.tsx`
- **Existing evidence** — Static inventory [T](../FEATURE-PARITY.md#t), help shell
- **Original remaining criterion** — Add Academy guides and verify completion paths.
- **Engineering work** — Use the cited implementation to satisfy the remaining criterion for bilingual knowledge and guided support workflows. Address defects found during acceptance.
- **Acceptance run** — Verify the named workflow with the appropriate authorized integration and assert authorization, failure behavior and state after recovery.
- **Dependencies** — Provider catalog, lab gateway/Sofia, admin client and relevant persistence/services.
- **External prerequisite** — None identified at baseline.

# NEXVARY CX Cloud — Feature Parity Matrix

Track each CX milestone individually. Status: **Verified** | **Partial** | **Missing** | **Blocked**

Routes, static screens, mock data, disabled draft records and README claims do not establish Verified status.
Update this file in the same commit as development work. Do not infer prior completion without evidence.

---

## CX01 — Installation

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Reproducible Debian/Ubuntu installer | Partial | `INSTALL-NEXVARY.sh` exists; CI installer tests pass (SiteOS installer gate) |
| Existing-install detection | Partial | `installer/lib/detect.sh`: `nx_detect_existing_install()` scans candidate dirs, reads .nexvary-version; `nx_check_upgrade_safety()` guards version mismatch. |
| Safe upgrades | Partial | `nx_check_upgrade_safety()` prompts/guards on --upgrade-from; version mismatch check; full backup before migration. |
| HTTPS domain access | Partial | Web wizard step checks domain |
| Setup wizard | Partial | Laravel and Inertia wizard exercised by `scripts/qa-installation.sh` against PostgreSQL and Redis. See the development log for run evidence. |
| Initial administrator creation | Partial | Wizard creates admin; CI-tested |
| Database / Redis / ESL connectivity checks | Partial | Live PostgreSQL and Redis verified in the wizard. Authenticated ESL and local SIP verified in isolated QA. The rebuilt Docker stack also reached healthy FreeSWITCH. |
| Certificate reuse | Partial | nx_configure_https_existing_cert() in installer/lib/nginx.sh; auto-detected on re-run; --reuse-cert flag. No test evidence. |
| Rollback | Partial | `installer/lib/detect.sh`: `nx_backup_config_before_upgrade()` backs up .env + freeswitch-conf to /var/backups/nexvary/pre-upgrade-{ts}/; `nx_rollback_config()` restores them. `nexvary-install.sh` calls backup before Phase 4. |
| Migration and recovery | Partial | nx_run_migrations() rolls back and surfaces backup path on failure. nx_recover_install() lists pre-upgrade backups at installer start. No OS-level recovery test. |
| Clean install test | Partial | CI covers browser setup, sign-in and an application restart. Docker Compose startup is a separate gate. See the development log for run evidence. |
| Failed-install recovery test | Partial | Browser QA passed recovery from rejected PostgreSQL credentials and Redis connection failure. OS-level failed-install rollback remains unverified. |

**Next action:** Live upgrade test from a prior installed version; certificate reuse; OS-level failed-install rollback test.

---

## CX02 — Core PBX

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Extensions | Partial | CRUD UI + backend; disabled records only; no live provisioning |
| SIP credentials | Partial | Stored encrypted; not activated in FreeSWITCH |
| Registration | Partial | Docker run 45905082801 reached healthy Sofia but sent REGISTER to loopback instead of the bound SIP address. Run 45906367631 confirmed transport recovery and exposed a 401 on the authenticated retry. CI now installs the tenant XML manifests required by stock FreeSWITCH. Run 45906906767 verified registration and wrong-password rejection. Run 45908854069 verified call setup and teardown and bidirectional RTP. Cross-tenant credential isolation still requires a passing Docker run on PR #1. |
| Gateways / trunks | Partial | `PBX/Trunks` UI + backend; 25 provider presets (CX13); disabled records |
| Provider presets (Telnyx + generic SIP) | Partial | 25 documented presets; not live-tested |
| DIDs | Partial | `PBX/DIDs` UI; assignment not provisioned |
| Inbound / outbound routing | Partial | `PBX/Routes` UI + backend; `Routes/Form.tsx` added |
| Caller ID / privacy | Partial | `NumberTranslationService`: `privacy_enabled` sets `privacy=yes`, `sip_h_Privacy=id`, `effective_caller_id_number=anonymous`; `caller_id_override` sets specific caller ID. 4 Pest tests in `NumberTranslationTest`. |
| Number translation | Partial | `NumberTranslationService` renders continue=true dialplan XML to `dialplan/{domain}/nexvary-translate-{id}.xml`. CRUD via `NumberTranslationController`. Direction: inbound/outbound/both. 4 Pest tests in `NumberTranslationTest`. |
| Codecs | Partial | `SipProfile::defaultCodecs()` returns [PCMU, PCMA, G722, G729, opus]; stored per-profile as JSON; rendered in `inbound-codec-prefs` / `outbound-codec-prefs` params of sofia profile XML. |
| SIP profiles | Partial | `SipProfileService` + `FusionPbxConfigService::writeSipProfileConfig()` write sofia profile XML to `sip_profiles/nexvary-{type}-{id}.xml`. `activate()` / `deactivate()` / `getStatus()` via ESL. `SipProfileController` CRUD. 4 Pest tests in `SipProfileLifecycleTest`. |
| NAT | Partial | `SipProfile` model: `nat_enabled`, `ext_sip_ip`, `ext_rtp_ip`, `aggressive_nat_detection`. Rendered in sofia profile XML as `NDLB-force-rport` and `aggressive-nat-detection` params. |
| TLS / SRTP | Partial | `SipProfile` model: `tls_enabled`, `tls_port`, `srtp_mode` (disabled/optional/mandatory). Sofia XML includes `tls`, `tls-sip-port`, `tls-cert-dir`, `tls-version`, `rtp-secure-media` params when configured. |
| Device provisioning | Partial | `DeviceProvision` model (UUID, BelongsToTenant, hashed token, device_type). `DeviceProvisionService` renders vendor-specific XML (Yealink, Polycom, Grandstream, Cisco, Snom, generic). Unauthenticated GET /provision/{token} endpoint (rate-limited 20/min). Token regeneration. 5 Pest tests: create, 404 on unknown token, XML served, disabled record 404, cross-tenant deny. |
| Dialplan editor | Partial | `DialplanRule` model (UUID, BelongsToTenant, conditions/actions JSON, priority, continue). `DialplanRuleService` renders continue=true/false FreeSWITCH dialplan XML to `dialplan/{domain}/nexvary-rule-{id}.xml`. CRUD via `DialplanRuleController`. ESL dialplan reload on change. 4 Pest tests: create, invalid regex, no actions, cross-tenant deny. |
| Validation | Partial | `ConfigValidationService::validateSipProfile()`: port range, IP/hostname, codec allowlist, srtp_mode, rtp_timeout. `validateDialplanRule()`: condition field/regex, action application. `validateXml()`: DOMDocument well-formedness. Used by DialplanRuleController before writing. |
| Configuration activation and rollback | **Partial** | `activate`: writes config → ESL reload (bool-checked) → enable; rolls back config file on ESL failure. `deactivate`: best-effort ESL killgw → removes config file → disables. Tenant isolation enforced via model binding (TenantScope) + explicit tenant_id check. 7 tests in TrunkLifecycleTest (REGED, ESL-down rollback, UNKNOWN status, killgw, ESL-down deactivate, cross-tenant 404). |

**Next action:** Live FreeSWITCH integration test in Docker CI; add registered state polling for TRYING→REGED transitions.

---

## CX03 — Call Features

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Transfer | Partial | `ActiveCallService::blindTransfer/attendedTransfer` via `uuid_transfer`/`uuid_bridge` ESL. `ActiveCallController` POST /{uuid}/transfer. 2 Pest tests. |
| Hold / resume | Partial | `ActiveCallService::hold/resume` via `uuid_hold`/`uuid_hold off` ESL. MoH class applied on hold. `ActiveCallController` POST/DELETE /{uuid}/hold. 2 Pest tests. |
| Call waiting | Partial | FreeSWITCH handles call-waiting by default; `uuid_hold` suspends active leg. No dedicated NEXVARY UI yet. |
| Parking | Partial | `ActiveCallService::park` via `valet_park` ESL. `ActiveCallController` POST /{uuid}/park. Pest test: parks call, returns slot. |
| Pickup | Partial | `ActiveCallService::pickup` via `valet_park {retrieveUuid} {slot}` ESL. `ActiveCallController` POST /parking/{slot}/pickup. |
| DND | Partial | `ExtensionService::setDnd()` writes `dnd_enabled` flag. FreeSWITCH dialplan reads `${dnd_enabled}`. Pest test. |
| Forwarding / Follow Me | Partial | `ExtensionService::setForward()` writes `forward_enabled`/`forward_destination`. Pest tests (enable, null to disable). |
| Blacklist | Partial | CallBlacklist model + BlacklistService writes dialplan XML (CALL_REJECTED). Exact/prefix/regex patterns, inbound/outbound/both. 4 Pest tests. CRUD UI. |
| Business hours / holidays | Partial | BusinessHours model (weekly schedule JSON, holidays, timezone). BusinessHoursService writes time-condition dialplan XML. 4 Pest tests. CRUD UI. |
| Day / night mode | Partial | DayNightMode model with one-click toggle (day↔night). Destinations per mode. UI toggle on Business Hours page. |
| Dial by name | Missing | — |
| Hot desking | Missing | — |
| Feature codes | Partial | Static display page of standard FreeSWITCH codes (*2 pickup, *3 DND, *4 forward, *52 voicemail, *68 park, *88 retrieve, **transfer, etc.). |
| Music on hold | Partial | MohClass model (local files or stream URL, shuffle). MohService + renderConfig() for local_stream.conf. 3 Pest tests. Management UI. |
| Announcements and audio management | Missing | — |

**Next action:** Implement after CX02 live provisioning is established.

---

## CX04 — Contact Center

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| IVR | Partial | `IvrProvisioningService` writes `autoload_configs/ivr.conf.d/nexvary-ivr-{id}.xml`. Wired into `IvrController` store/update/destroy. 2 Pest tests. |
| Ring groups | Partial | `RingGroupProvisioningService` writes dialplan XML with bridge application (simultaneous/sequential). Wired into `RingGroupController`. 3 Pest tests. |
| Queues | Partial | `QueueProvisioningService` writes `autoload_configs/fifo.conf.d/` XML + dialplan entry. Wired into `CallQueueController`. |
| Agents | Partial | `CallAgent` model (tenant-scoped, extension FK, skill level, status). `CallAgentController` CRUD + status toggle. Agents/Index.tsx + Form.tsx. 4 Pest tests. |
| Distribution strategies | Partial | `call_queues.strategy` column (existing). Ring group strategy (simultaneous/sequential/ordered) used by `RingGroupProvisioningService`. |
| Operator panel / live calls | Partial | `CallCenter/Live.tsx` page exists; mock data only |
| Authorized hangup | Missing | Not implemented |
| CDR | Partial | `CallCenter/Records.tsx` page; no live data |
| Consent-aware recording | Partial | `CallCenter/Recordings.tsx` page; no live recording |
| Recording access and retention | Missing | Not implemented |
| Audio / video conferences | Missing | Not implemented |
| Voicemail | Partial | `PBX/Voicemail/Index.tsx`; no live delivery |
| Voicemail-to-email | Missing | Not implemented |

---

## CX05 — Fax

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Fax extensions | Missing | — |
| PDF send / receive | Missing | — |
| Inbox / outbox | Missing | — |
| Delivery status and retry | Missing | — |
| Fax-to-email | Missing | — |
| T.38 and G.711 fallback | Missing | — |
| Authorized downloads | Missing | — |
| Interoperability tests | Missing | — |

---

## CX06 — Messaging and Email

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| SMS / MMS provider integration | Partial | `SMS/Index.tsx` page; Telnyx SMS service skeleton |
| Inbound signature-verified webhooks | Missing | Not implemented |
| Outbound messaging | Missing | Not implemented |
| Conversations UI | Partial | `SMS/Index.tsx` stub |
| Delivery status | Missing | Not implemented |
| Consent and rate limits | Missing | Not implemented |
| SMTP / IMAP integration | Missing | Service skeleton only |
| Email management | Missing | Not implemented |

---

## CX07 — Administration

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Tenants / domains | Partial | Multi-tenant model; admin UI for tenants |
| Users / groups | Partial | RBAC with admin/superadmin/agent; `Settings/` pages |
| Granular RBAC / ACLs | Partial | Spatie roles; not all routes gate-tested |
| MFA / recovery | Partial | 2FA with pragmarx/google2fa; recovery codes page exists |
| Device management | Missing | — |
| System variables | Missing | — |
| FreeSWITCH modules | Missing | — |
| Menu configuration | Missing | — |
| Service health | Partial | Health endpoint; no dashboard |
| Authorized service restart | Missing | — |
| Audit | Partial | spatie/laravel-activitylog wired |
| Logs | Missing | No log viewer |
| Backup / restore | Partial | `Settings/Backup.tsx` stub |
| Updates | Missing | — |
| Monitoring / alerts | Missing | — |
| Fraud controls / destination restrictions | Missing | `Admin/CallFreeze.tsx` exists; spending limits not implemented |
| Emergency call freeze | Partial | `Admin/CallFreeze.tsx` page exists |

---

## CX08 — CRM and Billing

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Contacts | Partial | `CRM/Contacts/Index.tsx`; basic CRUD |
| Tickets | Partial | `CRM/Tickets/Index.tsx`; basic CRUD |
| Call / message linkage | Missing | — |
| Rate tables | Partial | `Billing/Rates/Index.tsx`; no active rating |
| Billing / balances / invoices | Partial | `Billing/Accounts` and `Billing/Invoices` pages; mock data |
| Usage reports | Partial | `Billing/Reports.tsx`; mock data |
| Reconciliation | Missing | — |
| Configurable plans | Missing | — |

---

## CX09 — WebRTC and Optional Voice AI

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Browser calling | Partial | WebRTC bridge exists (`rtc-bridge/`); no live call test |
| Secure signaling / media | Partial | Node.js WebSocket bridge; TLS not verified |
| Opt-in transcription / translation | Missing | AI service skeleton only |
| Voice assistance and analytics | Missing | — |
| Consent / retention controls | Missing | — |
| Provider abstraction | Partial | Pluggable adapter pattern; not implemented |
| Core PBX without AI | Partial | Architecture supports; not live-tested |

---

## CX10 — Android Full Administration

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Native Android app | Missing | No Android project in this repository |
| Versioned mobile API | Missing | — |
| All web admin functions via mobile | Missing | — |
| Multi-server profiles | Missing | — |
| QR pairing | Missing | — |
| Secure manual connection | Missing | — |
| Android Keystore token storage | Missing | — |
| Arabic RTL / English LTR | Missing | — |
| Notifications | Missing | — |

---

## CX11 — Visual PBX Builder

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Web graphical workflow editor | Missing | — |
| Android workflow editor | Missing | — |
| Reusable templates | Missing | — |
| Trigger / condition / time rules | Missing | — |
| IVR / queue / destination nodes | Missing | — |
| Preview / simulation | Missing | — |
| Schema validation / loop detection | Missing | — |
| Revision history | Missing | — |
| Safe publish and rollback | Missing | — |
| Compile to PBX configuration | Missing | — |

---

## CX12 — Product UX

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| Glossy deep black / metallic silver | Partial | Nexvary CSS design system; partial implementation |
| Meaningful multicolor icons | Missing | lucide-react (monochrome); multicolor SVG icons not implemented |
| Neon green / red status accents | Missing | Not verified |
| Accessible contrast | Missing | Not audited |
| Responsive desktop / mobile | Partial | Actual dashboard cards verified without clipped text at 390×844 and 1440×900, in Arabic and English. Broader screen coverage remains partial. |
| Bilingual Arabic / English RTL / LTR | Partial | i18next; layout not fully RTL-verified |
| Guided setup | Partial | Install wizard |
| Contextual help | Partial | `Info/Help.tsx` stub |
| About System page | Partial | `Info/About.tsx` page |
| About Developer page | Partial | `Info/Developer.tsx` page |
| Contact Developer function | Partial | `Info/Developer.tsx` page; form without working transport |
| Day / Night UI themes | Partial | Browser scenarios passed the localized web toggle, card layout in both themes, and theme persistence after reload. Full contrast and Android theme parity remain unverified. |
| Real operational data in dashboard | Missing | Mock data throughout |
| Empty / loading / error states | Missing | Not consistently implemented |

**Next action:** Verify theme contrast and replace monochrome icons with multicolor SVG or licensed assets.

---

## CX13 — Provider Ecosystem and Advanced Operations

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| 25 documented provider presets | **Verified** | All 25 presets in `SipProviderPresets.php`; `documented()` returns 25; tested in `SipProviderPresetsTest.php` |
| Generic custom SIP | **Verified** | `generic` preset covers custom SIP, credential/IP, all transports |
| Encrypted credentials | Partial | defuse/php-encryption used for SIP credentials; presets store no credentials |
| Provider-specific capabilities documented | Partial | Each preset has `docs_url`, `instructions` EN/AR, `auth_modes`; not live-tested |
| Gateway Center (health, reconnect, stats) | Missing | — |
| Call Quality Analyzer | Missing | — |
| SIP Diagnostic Center | Missing | — |
| Fraud Protection Center | Partial | `Admin/CallFreeze.tsx`; full fraud controls missing |
| Legacy PBX Migration Wizard | Missing | — |
| Disaster Recovery Center | Partial | `Settings/Backup.tsx` stub |
| SIP QR Provisioning | Missing | — |
| Multi-Server Control Center | Missing | — |
| Nexvary Update Center | Missing | — |
| Nexvary Academy | Missing | — |
| Web / mobile admin parity for CX13 | Missing | — |

---

## Independent Branding

| Item | Status | Evidence / Notes |
|------|--------|-----------------|
| NEXVARY CX Cloud branding in UI | **Verified** | No competitor PBX names in UI code or navigation |
| README product table | **Verified** | Changed "FusionPBX-compatible XML" → "FreeSWITCH XML" |
| Provider preset docs_url (branding) | **Verified** | FusionPBX-specific URLs removed from Telnyx and VoiceTel presets |
| FusionPBX attribution preserved | **Verified** | `docs/OPEN_SOURCE_COMPONENTS.md` legal attribution unchanged |
| Internal config service comments | Partial | `FusionPbxConfigService.php` retains technical reference comments; not user-facing |

---

*Last updated: 2026-11-27 (CX03 active-call: hold/resume/transfer/park/pickup/DND/forwarding; CX04: IVR/ring-group/queue live provisioning, call agents) | Branch: feature/stage-1-foundation*

## Phase 00 — focused engineering baseline (2026-11-28)

Baseline application revision: `36cc726cc51dc16f106f032ac588f571c73bfe23` (PR #6 base). Existing CX tables remain historical evidence; this focused register does not yet migrate all requirements to the new schema.

| ID | Phase | Planned behavior | Actual observed behavior | Status | Implementation paths | Acceptance test | Evidence type / revision | Gap / priority / next action |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| CX02.001 / TEL-002 | 02 | Disable and re-enable extension with consistent PBX state | Disable deletes directory XML; enable without password sets DB flag but does not recreate XML | Partial | ExtensionController.php; ExtensionService.php | Disable then enable; verify XML, SIP registration, wrong password rejection and ESL failure handling | Static / baseline | P0: design secure credential recovery or require validated replacement password; shared web/mobile lifecycle |
| CX02.002 / TEL-003 | 02 | Trunk edits reconcile all configuration fields | Controller writes XML only when password supplied during update | Partial | TrunkController.php | Change host/port/transport without changing password; verify applied XML and gateway state; rollback on failure | Static / baseline | P0: inspect config service and preserve credentials |
| CX09.001 / TEL-001 | 03 | Standards-compliant browser SIP signaling | Bridge serializes JSON to upstream SIP WebSocket | Partial | rtc-bridge/src/index.js | Real browser-to-SIP and browser-to-browser calls, two-way media | Static / baseline | P0: select interoperable signaling path |
| CX09.002 / SEC-001 | 03 | Tenant-bound short-lived RTC authorization | Shared token and unauthenticated ICE endpoint within bridge | Partial | rtc-bridge/src/index.js | Reject wrong tenant/extension, expired token and unauthorized ICE requests | Static / baseline | P1: inspect reverse proxy and token issuer |
| CX02.003 / QA-001 | 02 | Live SIP and RTP regression gate | Historical matrix reports Docker runs 45906906767 and 45908854069; not independently revalidated in this batch | Partial | Docker integration workflow; existing CX02 registration row | Inspect run artifacts and rerun registration, bidirectional RTP and tenant isolation at current revision | Historical reported evidence / current unverified | P1: inspect existing PR #1 and workflows before adding duplicate tests |

No runtime changes or live tests in this baseline batch. Remaining CX requirements retain existing statuses pending individual evidence reconciliation.

### TEL-002 incremental update (2026-11-28)
CX02.001 remains **Partial**. Commits 21c9ac9, 6057dd3, c8be2509, b1f20e0 add replacement credential validation, positive reloadxml acknowledgement, domain-scoped deletion and failed disabled-activation compensation. Static review only; no tests executed. Remaining: active credential snapshot rollback, disable failure handling, UI/mobile parity, legacy migration ownership verification, registration revocation and live SIP tests. Do not merge until these gaps and regressions are addressed.

### CX02.001 / TEL-002 — shared lifecycle and regression coverage (2026-11-28)
**Partial** (static implementation, regression execution pending). aea022c, 25cae16, eddae91: shared service activation with replacement password and transactional DB flag update, reject ordinary password edits on disabled extensions, disable compensation, mobile v1 endpoint requiring mobile.admin and admin role. 34284b7 adds four regression scenarios using temporary XML, database and mocked ESL: disable/re-enable, tenant file isolation, failed disable/enable compensation, disabled edit rejection and mobile authorization. Earlier Docker run 46181403346 succeeded on 235e2df; run 46183126248 on 34284b7 in progress at inspection, not evidence of passing new tests. Native Android UI, web lifecycle UI, registration revocation, concurrent writes, commit-failure reconciliation and live SIP lifecycle remain P0 gaps. PR #7 draft, not merged.

### CX02.001 / TEL-002 — serialized lifecycle and targeted registration revocation (2026-11-28)

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| Consistent extension create, edit, disable, enable and delete | Partial | `ExtensionService` locks the shared configuration volume through the DB transaction and re-reads the extension under a row lock. It restores XML and reloads on errors. Feature tests use isolated XML, SQLite and simulated ESL. | Verify PostgreSQL commit failures, concurrent workers and reconciliation after process termination. |
| Revoke existing SIP registrations and reject obsolete credentials | Partial | `FreeSwitchService` sends the tenant-qualified user to each active Sofia profile. The Docker suite adds an acceptance scenario for existing contacts, equal extension numbers in two domains, and old/new credentials. [PR #7](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7) | Confirm real SIP results at the current revision and verify tenant directory manifests and registration domain settings on a clean install. |
| Restrict extension credentials and expose lifecycle controls | Partial | Extension XML uses mode 0640. Validation errors and serialized extension records omit credential and PIN values. The web edit screen supports enable, disable and rotation. The authorized mobile endpoint shares this service, and mobile registration status matches the tenant SIP realm. | Verify browser flows and native Android administration with explicit admin enrollment and UI. |

The live registration lifecycle and tenant isolation scenario succeeded in [Docker integration #168 on d8efa68](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46185063120). That scenario uses explicitly provisioned test manifests. A follow-up checks the observed FreeSWITCH directory state before acknowledging a write. PostgreSQL 17 regression suite for the follow-up passed with 222 tests. CX02.001 remains **Partial** pending current-revision CI, clean-install provisioning, native Android parity, and process-interruption recovery.

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| Preserve extension entries of ambiguous ownership | Partial | The lifecycle service checks the tenant realm and record marker. A legacy tenant file requires the product header and a credential matching the stored digest. Regression tests cover legacy rotation and conflict rejection with unchanged DB and XML. | Inventory legacy shared entries on an isolated migration copy before defining an adoption or removal procedure. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| Native Android extension lifecycle | Partial | The bilingual Extensions screen reads registration state and calls the same enable, disable and rotation service as web. Explicit web enrollment verifies password and TOTP, issues a one-use pairing QR and grants only the scoped management ability for one hour. PHP tests exercise the enrollment and authorization. Android CI builds the APK and exercises the UI in an emulator with a simulated API. | Verify native pairing and lifecycle against an isolated live FreeSWITCH server. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| Load tenant SIP directory and contexts on standalone Docker | Partial | Fresh Docker installs preserve the registration realm and require authenticated calls. The app publishes its tenant manifests atomically without replacing existing files. Laravel tests exercise generation and preservation. Docker CI checks the profiles, live registration and media. | Verify standalone Debian/Ubuntu installation and collect live evidence from the updated Docker run. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| Recover an interrupted extension mutation | Partial | The service stages an encrypted snapshot under the shared lock, commits a database operation ID, and reconciles from the scheduled task or next write. PostgreSQL tests cover rejection at commit. A local PHP worker was killed after XML replacement and recovered with real file/SQLite state and simulated ESL. | Verify process interruption with live FreeSWITCH, concurrent workers and an existing registration. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| TEL-002 native Android with a live PBX | Partial | Docker CI runs Android instrumentation against the live Laravel and FreeSWITCH stack over lab TLS. It exchanges a one-time scoped enrollment, drives the extension screen and checks the resulting credential with SIPp. | Collect run evidence on PR #7 and verify deployment enrollment on a physical device if required. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| TEL-002 inventory of shared legacy SIP files | Partial | A read-only command inventories an isolated copy, reports match or review status, and never prints credential material. A synthetic filesystem and SQLite test verified a unique match and preserved input files. | Run against the operator’s isolated migration copy and matching database. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| CX01/TEL-002 standalone tenant profiles and access | Partial | Fresh installer-managed deployments pass the actual configuration path to Laravel, require SIP authentication, retain tenant realms and share credential files through a dedicated group. Ubuntu CI exercises the installer helper and operating-system file permissions. | Run the complete clean installation and recovery drill on an isolated standalone host. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| CX02.002 / TEL-003 gateway settings without credential replacement | Partial | Gateway edits apply the selected host, port, transport, proxy and caller-ID setting. The existing credential is preserved in protected XML. The database and XML roll back when Sofia rejects an active edit. Tests cover successful edits and simulated failure. Docker CI exercises a real Sofia gateway using a loopback address. | Verify registered-provider behavior with an authorized test account and native Android gateway parity. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| TEL-003 deactivate and reactivate without replacing credentials | Partial | The shared gateway lifecycle adopts the existing credential into encrypted storage before removing live XML. Reactivation restores it. HTTP tests exercise the encrypted save and preserved credential. Docker CI exercises the explicit cycle on Sofia. | Collect run evidence on PR #9 and verify a registered external carrier with an authorized test account. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| TEL-003 Android gateway management | Partial | Native management supports drafts, edits, activation, deactivation, status and confirmed deletion. Gateway-only enrollment requires MFA and issues an expiring tenant-scoped token. PHP tests cover authorization and redaction, and Android CI runs lifecycle controls. | Collect the live Laravel/Sofia emulator evidence for the IP-auth lifecycle. Registered-carrier verification still requires an authorized test account. |

| Requirement | Status | Implementation and evidence | Remaining acceptance |
| --- | --- | --- | --- |
| TEL-003 registered gateway recovery | Partial | Docker CI checks real Sofia registration before and after deactivation with an isolated Digest registrar and the same encrypted credential. | Collect CI evidence and verify an authorized third-party carrier account. |

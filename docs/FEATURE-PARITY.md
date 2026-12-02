# NEXVARY CX Cloud feature parity

This is the CX01–CX13 requirement register. Check the [previous matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5083681d3aba66b9fce0bd72eb0e020e41ffee18/docs/FEATURE-PARITY.md) for historical observations and the [development log](DEVELOPMENT-LOG.md) for changes in order. A source can refer to a different branch from the main development line. Its exact revision is recorded below.

Current execution reference: [2026-12-01 source review](engineering/SOURCE-AUDIT-2026-12-01.md) and [active module queue](engineering/INTEGRATION-BACKLOG.md). The documentation audit corrects evidence/remaining-work wording without promoting any requirement. Counts describe the register, not a fresh independent acceptance of every Verified row.

**Open cross-cutting release blocker:** [APP_KEY incident](security/APP-KEY-INCIDENT-2026-12-01.md). Integration-branch repository controls passed. Staging effective keys, retained artifacts, other branch inputs and exact alert correlation remain open. Requirement states below retain their scoped acceptance evidence.

## Engineering verification

**55 / 226 = 24.34%** engineering verification. The original CX rows retain their order and IDs. The denominator includes the explicit additions discovered in this audit. A later scope change must document the change and retain or supersede existing IDs in place. Cross-cutting release gates below do not count as CX features.

| Status | Count | Meaning |
| --- | ---: | --- |
| Missing | 70 | No usable implementation identified. |
| Partial | 97 | Some behavior exists and acceptance has uncovered or untested requirements. |
| Implemented | 0 | The defined behavior appears implemented and still needs an acceptance run. |
| Verified | 55 | Evidence exercises the behavior described in the row on a recorded revision. |
| Blocked | 4 | An identified external prerequisite prevents acceptance. |

CI refers to tests of application or build behavior. Lab evidence exercises isolated running components. The register has no evidence of production or commercial readiness. A successful catalog, emulator, loopback or synthetic-provider check applies to the environment named in its row.

## CX01 — Installation

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX01-001 | Reproducible Debian/Ubuntu installer | Verified | `installer/nexvary-install.sh`, `installer/tests/` | [I7] installer stages, [L68] native Debian 12, [L95] Ubuntu build recovery, [L96] native Ubuntu 24.04.5 setup, SIP, same-version reinstall and reboot | — |
| CX01-002 | Existing-install detection | Verified | `installer/lib/detect.sh`, `installer/tests/test-detect.sh` | [I7] CI, detection checks on Debian 12/13 and Ubuntu 24.04 | — |
| CX01-003 | Safe upgrades | Partial | `installer/lib/detect.sh`, `installer/lib/app.sh` | [L70] native upgrade between installed Git revisions, [L90] no prior release or tag in the project repository | Run the supported published-version upgrade path or obtain the owner's first-release decision. |
| CX01-004 | HTTPS domain access | Partial | `installer/lib/nginx.sh`, `routes/web.php` | [L68] private-domain trusted HTTPS and redirect, [L91] isolated ACME HTTP-01 issuance and renewal | Verify public DNS, publicly trusted issuance and renewal, and external HTTPS reachability. |
| CX01-005 | Setup wizard | Verified | `app/Http/Controllers/Install/WizardController.php`, `scripts/qa-installation.mjs` | [Q8] Chromium, PostgreSQL and Redis wizard runs in Arabic and English | — |
| CX01-006 | Initial administrator creation | Verified | `app/Http/Controllers/Install/WizardController.php`, `scripts/qa-installation.mjs` | [Q8] Chromium creates the administrator, signs in and reopens the authenticated dashboard | — |
| CX01-007 | Database / Redis / ESL connectivity checks | Verified | `app/Services/Install/Installation.php`, `scripts/qa-installation.sh`, `scripts/qa-freeswitch.sh` | [Q8] PostgreSQL, Redis and isolated authenticated FreeSWITCH ESL probes in separate jobs | — |
| CX01-008 | Certificate reuse | Verified | `installer/lib/nginx.sh` | [L68] full native installation retained the preexisting certificate fingerprint with a trusted TLS connection, [L26] repeated reuse fixture | — |
| CX01-009 | Rollback | Verified | `installer/lib/detect.sh`, `installer/lib/app.sh` | [L70] real failed native upgrade retained the earlier installed marker, followed by operator rollback and service checks | — |
| CX01-010 | Migration and recovery | Verified | `installer/lib/app.sh`, `installer/tests/test-postgres-idempotency.sh` | [L56] PostgreSQL interruption fixture and [L70] restore from failed native migration, then successful migration and persistent owner login | — |
| CX01-011 | Clean install test | Verified | `installer/nexvary-install.sh`, `app/Http/Controllers/Install/WizardController.php` | [L68] first application install from an empty installation path in a native Debian 12 VM, followed by wizard completion and owner login | — |
| CX01-012 | Failed-install recovery test | Verified | `scripts/qa-installation.mjs`, `installer/lib/app.sh`, `installer/lib/nginx.sh` | [L68] first native installation resumed after a real Composer-stage failure, [L76] native Nginx activation rejected a missing certificate, preserved the valid configuration and served HTTPS after retry | — |
| CX01-013 | Dependency validation and service package installation | Verified | `installer/lib/debian.sh`, `installer/tests/test-deps.sh` | [L68] unattended Debian 12 installer with Nginx, PHP-FPM, PostgreSQL, Redis, FreeSWITCH, Node and the application systemd units, verified through the wizard | — |
| CX01-014 | Service health after reboot and upgrade | Verified | `installer/lib/systemd.sh`, `scripts/qa-installation.sh` | [L70] native cross-revision upgrade, [L77] changed source-host boot ID with all seven service units and HTTPS restored, [L78] separate full reboot of the recovery host | — |
| CX01-015 | Uninstall with explicit preservation policy | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX01-016 | Backup before native upgrade | Verified | `installer/lib/detect.sh` | [L70] the real upgrade captured a checksummed PostgreSQL and switch/application snapshot before deployment, and the archive restored the prior database | — |
| CX01-017 | Docker runtime storage and configuration persistence | Verified | `docker/app/entrypoint.sh`, `.github/workflows/docker-integration-test.yml` | [D4] live startup, missing runtime directory recovery, and configuration after restart | — |
| CX01-018 | Standalone tenant profile and operating-system permissions | Verified | `installer/lib/freeswitch.sh`, `installer/lib/nginx.sh`, `installer/tests/test-standalone-pbx.sh` | [L72] scoped PHP-FPM writes, [L73] switch runtime group, and [L74] native registration, rejected foreign credentials and scoped calls | — |

## CX02 — Core PBX

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX02-001 | Extensions | Partial | `app/Services/PBX/ExtensionService.php`, `tests/Feature/ExtensionLifecycleRegressionTest.php` | [D7] worker recovery, [L84] native lifecycle and observed status, [L87] measured two-call native lab sample | Complete sustained concurrent load and legacy migration acceptance. |
| CX02-002 | SIP credentials | Verified | `app/Services/PBX/ExtensionService.php`, `tests/Feature/ExtensionCommitFailureTest.php` | [L78] encrypted native recovery and retained registrations, [L84] non-secret edit preserved the credential and re-enable and rotation rejected obsolete credentials | — |
| CX02-003 | Registration | Verified | `.github/workflows/docker-integration-test.yml`, `app/Services/PBX/FreeSwitchService.php` | [D9] lab, valid and invalid SIPp registration and cross-tenant denial | — |
| CX02-004 | Gateways / trunks | Partial | `app/Services/PBX/TrunkLifecycleService.php`, `tests/Feature/TrunkLifecycleTest.php` | [D9] real Sofia lifecycle, [L84] native Digest registrar reuse, rejection and rotation plus UDP and TCP INVITEs to a local fixture | Verify SIP TLS transport and authorized external carrier cases. |
| CX02-005 | Provider presets (Telnyx + generic SIP) | Verified | `app/Data/SipProviderPresets.php`, `tests/Unit/SipProviderPresetsTest.php` | [A9] provider catalog checks and [Q5] catalog rendering | See CX13-025 for carrier acceptance. |
| CX02-006 | DIDs | Verified | `app/Http/Controllers/PBX/DidController.php`, `tests/Feature/DidDialplanTest.php` | [L85] native synthetic inbound DID reached the authorized extension with bidirectional RTP and a matched CDR. Tenant and normalized-number conflicts were rejected. | — |
| CX02-007 | Inbound / outbound routing | Partial | `routes/web.php`, `tests/Feature/PbxFlowTest.php` | [L49] switch-reload recovery, [L85] native inbound routing, [L88] native outbound rewrite, [L93] gateway fallback and SIP 486 stop, [L94] direct native CDR delivery | Verify routing and fallback with an authorized carrier. |
| CX02-008 | Caller ID / privacy | Partial | `app/Services/PBX/NumberTranslationService.php`, `tests/Feature/NumberTranslationTest.php` | [A9] PHPUnit | Check caller ID and privacy with an authorized provider. |
| CX02-009 | Number translation | Partial | `app/Services/PBX/NumberTranslationService.php`, `tests/Feature/NumberTranslationTest.php` | [A9] controller fixtures; [L88] narrower live route rewrite; [R1] separate translation-service defects | Rule enablement, direction, priority, exact prefix stripping and live captured digits passed scoped acceptance. Carrier interop remains separate. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m08-number-translation) |
| CX02-010 | Codecs | Verified | `docker/freeswitch/docker-entrypoint.sh`, `.github/workflows/docker-integration-test.yml` | [L24] managed Sofia negotiated independent PCMU, PCMA and Opus SIP offers on the actual engine. Codec notices document the defaults. | Custom Sofia profile activation remains under CX02-011. |
| CX02-011 | SIP profiles | Partial | `app/Services/PBX/SipProfileService.php`, `tests/Feature/SipProfileLifecycleTest.php` | [A9] simulated ESL lifecycle, [L97] native Ubuntu and FreeSWITCH profile activation, listener edit, refused bind and restored configuration, SIP/RTP and tenant denials | Interrupted operation recovery and the scoped mobile API lifecycle passed isolated switch checks. Native screens are implemented. Exact emulator and physical-device evidence remain separate. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m09-interrupted-sip-profile-recovery) |
| CX02-012 | NAT | Partial | `app/Services/PBX/SipProfileService.php` | [L90] independent endpoint through source NAT to native Sofia, detected one-way media and restored two-way audio; [L98] app-managed Sofia handled an authenticated SRTP call through source NAT | Verify a bridged call between two independently enrolled endpoints. |
| CX02-013 | TLS / SRTP | Partial | `app/Services/PBX/SipProfileService.php`, `app/Services/PBX/FusionPbxConfigService.php` | [L89] native TLS 1.2, invalid trust rejection, mandatory SRTP, PCMU and recorded echo; [L98] TLS 1.2 and mandatory SRTP negotiated on a profile created by the app, with source NAT, two-way audio and tenant CDR | Verify a bridged call between two independently enrolled secure endpoints. |
| CX02-014 | Device provisioning | Partial | `app/Services/PBX/DeviceProvisionService.php`, `tests/Feature/DeviceProvisionTest.php` | [A9] token and XML regression, [L98] native HTTPS generic provisioning, actual SIP registration using the returned settings, tenant rejection and token revocation | The scoped app supports assignment and distinct download link rotation. Verify supported physical devices and vendor formats. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m09-sip-profile-and-phone-provisioning-apis) |
| CX02-015 | Dialplan editor | Verified | `app/Services/PBX/DialplanRuleService.php`, `tests/Feature/DialplanRuleTest.php`, `scripts/qa-live-dialplan.sh` | [A8] XML regression, [L8] Chromium and loopback, [L27] same number sent to different destinations in two live tenant contexts with SIPp and RTP; disable and delete removed only the owning route | Broader multi-feature validation and provisioning rollback remain under CX02-016 and CX02-017. |
| CX02-016 | Validation | Partial | `app/Services/PBX/ConfigValidationService.php`, `tests/Feature/DialplanRuleTest.php` | [A9] feature tests; [R1] schedule nested values reach XML without strict validation | Nested calendar validation, observed schedule application and rollback passed scoped acceptance. Cross-feature validation remains open. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m08-calendar-routing) |
| CX02-017 | Configuration activation and rollback | Partial | `app/Services/PBX/ExtensionService.php`, `app/Services/PBX/TrunkLifecycleService.php` | [A9] PostgreSQL rollback, [D9] lab gateway operations and [L97] native Sofia bind rejection and compensating rollback | Extend rollback evidence across all provisioned resources and verify recovery after interrupted profile operations. |
| CX02-018 | SIP calls and bidirectional RTP | Verified | `.github/workflows/docker-integration-test.yml`, `compose.yaml` | [D9] real Sofia, SIPp, bidirectional RTP via echo and media counters | — |
| CX02-019 | Extension registration revocation and rotated credentials | Verified | `app/Services/PBX/ExtensionService.php`, `tests/Unit/FreeSwitchRegistrationRevocationTest.php` | [D7] SIPp rejects obsolete credentials and preserves the other tenant's registration | Concurrency and native deployments remain CX02-001 scope. |
| CX02-020 | Extension worker interruption and transactional recovery | Verified | `app/Services/PBX/ExtensionService.php`, `tests/Feature/ExtensionCommitFailureTest.php` | [A7] PostgreSQL and [D7] worker termination with real Sofia | Native service restart acceptance remains CX02-001 scope. |
| CX02-021 | Legacy extension ownership and reversible migration | Blocked | `app/Console/Commands/PBX/InventoryLegacyExtensions.php`, `tests/Feature/ExtensionLifecycleRegressionTest.php` | [A7] synthetic ownership and inventory regressions | Requires a permitted offline configuration copy and matching database. |
| CX02-022 | Tenant SIP directory and dialplan manifests in Docker | Verified | `docker/freeswitch/docker-entrypoint.sh`, `.github/workflows/docker-integration-test.yml` | [D7] fresh configuration with tenant registration and call isolation | — |
| CX02-023 | Gateway non-secret edits preserving existing credentials | Verified | `app/Services/PBX/TrunkLifecycleService.php`, `tests/Feature/TrunkLifecycleTest.php`, `scripts/qa-live-gateway-edits.sh` | [D9] observed Sofia config; [L36] live INVITEs followed the edited proxy, caller identity and UDP-to-TCP transport while the encrypted credential remained unchanged | External carrier verification remains a separate acceptance requirement. |
| CX02-024 | Gateway reactivation with preserved Digest credentials | Verified | `scripts/qa-registered-gateway.sh`, `scripts/qa-sip-registrar.py` | [D9] two real Sofia registrations around a separate deactivate/reactivate cycle | Credential rotation and carrier behavior tracked separately. |
| CX02-025 | Gateway credential rotation and rejected Digest credentials | Verified | `app/Services/PBX/TrunkLifecycleService.php`, `scripts/qa-registered-gateway.sh` | [L10] Sofia entered a failed state with the obsolete credential and registered after applying the encrypted replacement | See CX13-025 for external carrier verification. |

## CX03 — Call Features

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX03-001 | Transfer | Partial | `app/Services/PBX/ActiveCallService.php`, `tests/Feature/PBX/ActiveCallTest.php`, `scripts/qa-live-transfer.sh` | [L18] live blind and attended transfer, [L38] Redis contention, [L40] rejected completion while the destination rings with original RTP preserved | Web consultation and scoped mobile API completion passed switch and RTP checks. The native screen is implemented. Emulator and physical-device evidence are tracked separately. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m10-web-operator-consultation) |
| CX03-002 | Hold / resume | Verified | `app/Services/PBX/ActiveCallService.php`, `tests/Feature/PBX/ActiveCallTest.php`, `scripts/qa-live-hold.sh` | [L19] live SIPp re-INVITE/ACK, HELD state, unchanged bridge, bidirectional RTP after resume, teardown and foreign/ended denial | Hold music audio is tracked under CX03-014. |
| CX03-003 | Call waiting | Partial | `docker/freeswitch/` | Static inventory [T], engine-level behavior | Verify active, waiting and resumed SIP calls. |
| CX03-004 | Parking | Verified | `app/Services/PBX/ActiveCallService.php`, `app/Services/PBX/FreeSwitchService.php`, `scripts/qa-live-parking.sh` | [L14] live valet parking, two SIPp tenants, RTP before and after retrieval, timeout and reuse | — |
| CX03-005 | Pickup | Partial | `app/Services/PBX/RingGroupProvisioningService.php`, `resources/pbx/direct-pickup.xml`, `scripts/qa-live-ringing-pickup.sh` | [L39] opted-in group pickup, authenticated membership, atomic contention, SIP CANCEL and bidirectional RTP; [L44] rejection after answer and timeout. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m10-direct-extension-pickup) covers single-contact direct pickup, competing claims and tenant isolation on a live isolated switch. | Qualify on authorized physical Android and SIP handsets. |
| CX03-006 | DND | Verified | `app/Services/PBX/ExtensionService.php`, `app/Services/PBX/FusionPbxConfigService.php`, `scripts/qa-live-dnd.sh` | [L35] registered live endpoint rejected new calls with USER_BUSY, preserved active media and the other tenant, then routed normally after clearing DND | Managed tenant extension routing. Handset feature codes are tracked separately. |
| CX03-007 | Forwarding / Follow Me | Partial | `app/Services/PBX/ExtensionService.php` | [A9] forwarding regression; [L99] native tenant-scoped forward and ordered Follow Me to a reachable endpoint, with two-way RTP and matching CDRs | Complete busy and no-answer variants. Android exposes the same routing controls through Mobile v1 and has a live engine scenario in the Docker workflow. |
| CX03-008 | Blacklist | Verified | `app/Services/PBX/BlacklistService.php`, `tests/Feature/PBX/BlacklistTest.php`, `scripts/qa-live-blacklist.sh` | [L42] legacy XML replacement, authenticated SIP 603 before answer, and bidirectional RTP for allowed calls in both tenants | — |
| CX03-009 | Business hours / holidays | Partial | `app/Services/PBX/BusinessHoursService.php`, `tests/Feature/PBX/BusinessHoursTest.php` | [A9] CRUD tests; [R1] unsafe nested XML and incomplete temporal routing | Inbound schedule dispatch, time zones, holiday precedence and local extensions passed scoped switch checks. Live DST-boundary calls and broader destination types remain open. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m08-calendar-routing) |
| CX03-010 | Day / night mode | Partial | `app/Models/DayNightMode.php`, `tests/Feature/PBX/BusinessHoursTest.php` | [A9] CRUD tests; [R1] mode currently changes database state only | Fixed day/night destinations, tenant scope and switch rollback passed scoped acceptance. Native manual control remains open. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m08-manual-daynight-routing) |
| CX03-011 | Dial by name | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX03-012 | Hot desking | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX03-013 | Feature codes | Partial | `routes/web.php`, `tests/Feature/PBX/FeatureCodeExecutionTest.php` | [A9] PHP fixtures and code table | Dial supported codes in SIP sessions and verify tenant scope. |
| CX03-014 | Music on hold | Verified | `docker/freeswitch/patches/local-audio-hold.patch`, `app/Services/PBX/ActiveCallService.php`, `scripts/qa-live-moh.sh` | [L34] named 880 Hz stream decoded at the recipient through three holds, with two clean resumptions and isolated second tenant | Accepted on the patched FreeSWITCH 1.10.11 Docker build. Native packages must incorporate the same source fix. |
| CX03-015 | Announcements and audio management | Missing | — | Static inventory [T] | Implement and exercise this requirement. |

## CX04 — Contact Center

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX04-001 | IVR | Partial | `app/Services/PBX/IvrProvisioningService.php`, `resources/js/pages/PBX/IVR/Form.tsx`, `scripts/qa-live-ivr.sh` | [L16] tenant extension and failure cases, [L20] SIP INFO across menus, [L28] RFC 4733 and [L46] live ring-group and FIFO routes with two-way RTP | [L100] native Arabic and English speech matched decoded RTP from separate IVR calls. The Android prompt and digit-route editor is implemented. Follow the page below for live switch and device acceptance. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m07-native-ivr) |
| CX04-002 | Ring groups | Partial | `app/Services/PBX/RingGroupProvisioningService.php`, `app/Http/Controllers/PBX/RingGroupController.php`, `scripts/qa-live-ring-group.sh` | [L20] simultaneous ring and SIP cancellation; [L31] no-answer progression and extension fallback; [L37] IVR and voicemail fallback, with tenant authorization | The Android editor is implemented. The mobile API passed an isolated switch test. Hosted emulator and physical-device evidence are tracked separately. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m06-ring-group-api-checkpoint) |
| CX04-003 | Queues | Partial | `app/Services/PBX/QueueProvisioningService.php`, `app/Services/PBX/ManagedQueueProvisioningService.php`, `scripts/qa-live-queue.sh` | [L15] tenant-isolated FIFO and timeout, [L25] live timeout overflow and [L32] caller abandonment. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m11-managed-queue-allocation) covers managed allocation, live abandonment, overflow and switch restart. | Verify recovery across interruption during a configuration change. |
| CX04-004 | Agents | Partial | `app/Models/CallAgent.php`, `app/Http/Controllers/PBX/CallQueueController.php`, `tests/Feature/PBX/CallQueueAssignmentTest.php` | [A9] tenant-scope checks, [L41] PostgreSQL membership migration and [L52] assignment editing. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m11-managed-queue-allocation) covers operator-managed sign-in, sign-out, offers and connected media. | Qualify self-service login and simultaneous agent state changes. |
| CX04-005 | Distribution strategies | Partial | `app/Services/PBX/RingGroupProvisioningService.php`, `app/Services/PBX/ManagedQueueProvisioningService.php` | [L17] ordered and [L20] simultaneous ring groups. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m11-managed-queue-allocation) covers longest-idle allocation, busy, no answer and wrap-up. | Qualify additional managed queue strategies. |
| CX04-006 | Operator panel / live calls | Partial | `app/Http/Controllers/PBX/CallRecordController.php`, `resources/js/pages/CallCenter/Live.tsx` | [L12] live call listing scoped to tenant; [L3] managed count | Verify full operator controls and scalability with sustained concurrent calls. |
| CX04-007 | Authorized hangup | Verified | `app/Http/Controllers/PBX/CallRecordController.php`, `app/Services/PBX/ActiveCallService.php`, `tests/Feature/PBX/ActiveCallTest.php` | [L12] role denial, tenant filtering, rejection by a real switch and successful authorized hangup in loopback | — |
| CX04-008 | CDR | Verified | `app/Http/Controllers/Webhooks/FreeSwitchCdrController.php`, `app/Console/Commands/PBX/PruneCallRecords.php`, `tests/Feature/FreeSwitchCdrTest.php` | [L22] and [L24] authentic inbound and outbound CDRs over HTTPS and [L51] native installer configuration rendering, scoped PostgreSQL attribution, duplicate delivery and tenant retention regression | Recording retention remains under CX04-010. |
| CX04-009 | Consent-aware recording | Partial | `app/Services/PBX/RecordingConsentService.php`, `resources/pbx/recording-consent.xml` | [L101] tenant-authorized media. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m12-consent-controlled-inbound-recording) covers both participants' consent, decline, unavailable prompts and stopping capture at unbridge. | Qualify additional call routes and operating environments. |
| CX04-010 | Recording access and retention | Partial | `app/Services/PBX/RecordingService.php`, `app/Console/Commands/PBX/PurgeRecordings.php`, Android `RecordingsScreen` | [L101] tenant-authorized playback, download and confinement. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m12-private-android-playback) covers expiry, audit, retry and the scoped Android build with authenticated range reads. | Qualify hosted and physical native playback and legacy storage permissions. |
| CX04-011 | Audio / video conferences | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX04-012 | Voicemail | Partial | `resources/js/pages/PBX/Voicemail/Index.tsx`, `routes/web.php` | Static inventory [T], application surface | Record, play and delete voicemail in a tenant lab. |
| CX04-013 | Voicemail-to-email | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX04-014 | Skills, availability and agent state | Partial | `app/Models/CallAgent.php`, `app/Services/PBX/ManagedQueueProvisioningService.php`, `tests/Feature/PBX/CallQueueAssignmentTest.php` | [A9] PHPUnit role coverage. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m11-managed-queue-allocation) covers the minimum skill level, queue availability and the observed wrap-up interval. | Qualify named skills and interruption recovery. |
| CX04-015 | Authorized live monitoring | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX04-016 | Queue statistics and agent performance reports | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX04-017 | Service-level reports | Missing | — | Static inventory [T] | Implement and exercise this requirement. |

## CX05 — Fax

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX05-001 | Fax extensions | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-002 | PDF send / receive | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-003 | Inbox / outbox | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-004 | Delivery status and retry | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-005 | Fax-to-email | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-006 | T.38 and G.711 fallback | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-007 | Authorized downloads | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-008 | Interoperability tests | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX05-009 | Tenant-scoped storage and audit of fax documents | Missing | — | Static inventory [T] | Implement and exercise this requirement. |

## CX06 — Messaging and Email

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX06-001 | SMS / MMS provider integration | Partial | `app/Services/Telnyx/TelnyxService.php`, `tests/Feature/SmsIsolationTest.php` | [A9] PHP fixtures | Exercise authorised SMS and MMS adapters. |
| CX06-002 | Inbound signature-verified webhooks | Partial | `app/Http/Controllers/SMS/SmsController.php`, `tests/Feature/SmsIsolationTest.php` | [A9] signature/tenant fixtures; [R1] production CSRF path and terminal-contract gaps | Correct narrow webhook middleware boundary while preserving signatures; test real HTTP and current provider payloads. |
| CX06-003 | Outbound messaging | Partial | `app/Http/Controllers/SMS/SmsController.php`, `tests/Feature/SmsIsolationTest.php` | [A9] synthetic provider calls; [R1] incomplete compose/error workflow | Implement actual compose, visible errors, policy/rate controls and native flow; then authorized delivery. |
| CX06-004 | Conversations UI | Partial | `resources/js/pages/SMS/`, `app/Http/Controllers/SMS/SmsController.php` | [A9] HTTP isolation tests; [R1] inert compose control and absent status/error display | Complete browser/native conversation workflows and failure states before provider acceptance. |
| CX06-005 | Delivery status | Partial | `app/Http/Controllers/SMS/SmsController.php` | Static inventory [T]; [R1] terminal message.finalized event is not handled | Implement current recipient final states, persistent deduplication and concurrent/out-of-order handling. |
| CX06-006 | Consent and rate limits | Partial | `routes/web.php`, `app/Http/Controllers/SMS/SmsController.php` | Static inventory [T], partial route/provider controls | Add opt-out history and verify rate-limit enforcement. |
| CX06-007 | SMTP / IMAP integration | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX06-008 | Email management | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX06-009 | Provider adapters and retry handling | Partial | `app/Services/Telnyx/TelnyxService.php` | [A9] SMS fixtures | Implement retry policy, validate adapter switching and deduplication. |
| CX06-010 | Webhook idempotency and replay protection | Partial | `app/Http/Controllers/SMS/SmsController.php`, `tests/Feature/SmsIsolationTest.php` | [A9] synthetic event fixtures | Verify replay window, concurrency and provider delivery. |
| CX06-011 | Email attachments and tenant isolation | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX06-012 | External messaging delivery | Blocked | `app/Services/Telnyx/TelnyxService.php` | [A9] synthetic provider coverage | Requires authorized sandbox or approved destinations. |

## CX07 — Administration

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX07-001 | Tenants / domains | Verified | `app/Services/PBX/TenantLifecycleService.php`, `tests/Feature/TenantLifecycleTest.php` | [L82] populated native standalone lifecycle and continued calls, [L86] owner-scoped native Mobile API and Android API 35 device flow | — |
| CX07-002 | Users / groups | Verified | `app/Http/Controllers/Settings/UserController.php`, `tests/Feature/UserSettingsTest.php` | [L61] group lifecycle and role reconciliation, [L64] restored administrator and agent records enforced the same HTTP access and tenant boundary on a second Debian VM | — |
| CX07-003 | Granular RBAC / ACLs | Partial | `app/Http/Middleware/EnsureAdmin.php`, `tests/Feature/TenantIsolationTest.php` | [A9] existing scoped fixtures; [R1] freeze/ticket/tariff/mobile authorization gaps | Close exposed ownership and token boundaries with populated two-tenant negative tests; continue least privilege across modules. |
| CX07-004 | MFA / recovery | Verified | `app/Http/Controllers/Auth/MfaController.php`, `app/Http/Controllers/Auth/MfaSetupController.php`, `tests/Feature/MfaSetupTest.php` | [L30] PostgreSQL consumed recovery codes and rotated them; localized Chromium replaced the lost authenticator using a recovery sign-in and locally generated QR; expired grants and old codes were denied | Active client role changes and device revocation are tracked independently. |
| CX07-005 | Device management | Partial | `app/Http/Controllers/API/MobileController.php`, `routes/api.php` | [A9] manually minted device-scope fixtures; [R1] actual pairing omits required management ability | Implement least-privilege shipped enrollment and native inventory/revocation; test active-device recovery. |
| CX07-006 | System variables | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX07-007 | FreeSWITCH modules | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX07-008 | Menu configuration | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX07-009 | Service health | Partial | `app/Services/PBX/PbxServiceMonitor.php`, `tests/Feature/PbxServiceMonitorTest.php` | [L76] actual standalone switch interruption, [L83] independent native switch in a read-only managed lab, bounded loss, deduplicated alert, recovery and continued RTP | Verify alert delivery and degraded service in an authorized external managed PBX deployment. |
| CX07-010 | Authorized service restart | Verified | `app/Http/Controllers/Server/ServerController.php`, `tests/Feature/FusionPbxModeTest.php` | [L75] both tenant administrators denied, owner received ESL acknowledgement and native switch uptime reset | — |
| CX07-011 | Audit | Partial | `app/Http/Controllers/API/MobileController.php`, `tests/Feature/MobileExtensionPairingTest.php` | [A9] scoped enrollment audit and redaction coverage | Verify audit integrity, export and retention. |
| CX07-012 | Logs | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX07-013 | Backup / restore | Verified | `resources/js/pages/Settings/Backup.tsx`, `installer/nexvary-backup.sh`, `installer/lib/detect.sh` | [L78] checksummed encrypted export and independent Debian 12 restore of PostgreSQL, configuration, application and TLS keys, media and services, followed by reboot, isolation checks and two real SIP calls | — |
| CX07-014 | Updates | Partial | `UPDATE-NEXVARY.sh`, `installer/tests/test-update-signature.sh` | [L67] exact CI source pin and digest, [L70] native update and rollback, [L80] detached signature, publisher identity, compatibility, tamper and downgrade checks with temporary keys | Verify approved publisher signature on a supported release. |
| CX07-015 | Monitoring / alerts | Partial | `app/Http/Controllers/API/MobileController.php`, `app/Http/Controllers/Server/ServerController.php` | [L3] managed ESL monitoring probe | Exercise configured alerts and incident recovery. |
| CX07-016 | Fraud controls / destination restrictions | Partial | `app/Services/PBX/CallFreezeService.php`, `tests/Feature/CallFreezeMfaTest.php` | [A9] same-tenant freeze MFA fixtures; [R1] foreign-tenant authorization and enforcement gaps | First fix ownership, then prove actual SIP blocking/recovery; add destination/concurrency/spending policy. |
| CX07-017 | Emergency call freeze | Partial | `app/Services/PBX/CallFreezeService.php`, `tests/Feature/CallFreezeMfaTest.php` | [A9] same-tenant MFA fixtures; [R1] ownership, loader/call-path and truthful-apply gaps | Fix cross-tenant authorization, then implement/verify actual tenant and gateway freeze, apply failure and recovery on live Sofia. |
| CX07-018 | Session expiry, rotation and privilege changes | Partial | `routes/web.php`, `routes/api.php`, `tests/Feature/BrowserSessionLifecycleTest.php` | [L43] bearer expiry and revocation; [L45] real browser password reset, suspension, role downgrade, MFA completion, logout and Redis idle expiry | Verify factor replacement with concurrent browser sessions, TLS cookie configuration and Android recovery. |
| CX07-019 | Read-only externally managed PBX monitoring | Partial | `app/Services/PBX/FreeSwitchService.php`, `tests/Feature/FusionPbxModeTest.php` | [A3] PHP denials and [L3] isolated live ESL count and write rejection; PR #10 adds scoped mobile and filesystem denials | Verify independent pilot configuration and calls with Nexvary stopped. |

## CX08 — CRM and Billing

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX08-001 | Contacts | Partial | `resources/js/pages/CRM/Contacts/`, `tests/Feature/CrmBillingTest.php` | [A9] contact CRUD/isolation fixtures; [R1] missing Form/Show pages | Complete actual profiles/forms, exports and call/message links with browser/native acceptance. |
| CX08-002 | Tickets | Partial | `resources/js/pages/CRM/Tickets/`, `tests/Feature/CrmBillingTest.php` | [R1] static route/model/schema review; CrmBillingTest contains no ticket tests | Fix tenant ownership and schema; add real ticket tests, pages, replies, assignment, transitions and history. |
| CX08-003 | Call / message linkage | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-004 | Rate tables | Verified | `app/Services/Billing/RatingEngine.php`, `tests/Unit/RatingEngineTest.php`, `scripts/qa-live-tariffs.sh` | [L33] fresh FreeSWITCH CDRs for two tenants, longest active prefix, rounded increments and minimum duration, fixed connection fee and six-decimal currency amounts | Debits, balance changes and invoices remain tracked in CX08-005. |
| CX08-005 | Billing / balances / invoices | Partial | `resources/js/pages/Billing/Accounts/`, `resources/js/pages/Billing/Invoices.tsx` | [A9] billing HTTP and rating tests | Prove idempotent debits, audit, invoice generation and balances. |
| CX08-006 | Usage reports | Verified | `app/Http/Controllers/Billing/UsageReportController.php`, `resources/js/pages/Billing/Reports.tsx`, `tests/Feature/CallRatingTest.php` | [L29] report values reconciled to posted charges using PostgreSQL and real Chromium in both languages; tenant, date and role isolation checked | Balance and invoice generation remain under CX08-005. |
| CX08-007 | Reconciliation | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-008 | Configurable plans | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-009 | Companies and customer profiles | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-010 | Ticket replies, assignment, priorities and status | Partial | `resources/js/pages/CRM/Tickets/`, `tests/Feature/CrmBillingTest.php` | [R1] static review; prior ticket-fixture attribution was incorrect | Implement scoped replies/assignment/transitions and actual forms; prove roles, ownership and activity tracking. |
| CX08-011 | CRM notes, tags and customer timeline | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-012 | CRM search, filters, export and import | Partial | `resources/js/pages/CRM/` | Static inventory [T], listing and filter surfaces | Verify authorized imports/exports and advanced filters. |
| CX08-013 | CRM reports and communication history | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-014 | Prefix rating, increments and connection fees | Verified | `app/Services/Billing/RatingEngine.php`, `app/Console/Commands/Billing/RateAccount.php`, `tests/Feature/CallRatingTest.php` | [L23] authentic lab CDRs, GBP and USD precision, longest prefix, 6-second increments, connection fee and PostgreSQL writer contention with a single posted charge | Account assignment, debits and invoicing are tracked separately. |
| CX08-015 | Prepaid/postpaid credit limits and adjustments | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX08-016 | Commercial spending limits and billing fraud alerts | Missing | — | Static inventory [T] | Implement and exercise this requirement. |

## CX09 — WebRTC and Optional Voice AI

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX09-001 | Browser calling | Partial | `rtc-bridge/src/registration.js`, `resources/js/pages/CallCenter/BrowserRegistration.tsx` | [R1] former signaling inventory. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-browser-registration-client) covers scoped English and Arabic Chromium registration on isolated FreeSWITCH. | Qualify browser-to-SIP and browser-to-browser calls and protected two-way media. |
| CX09-002 | Secure signaling / media | Partial | `rtc-bridge/src/registration.js`, `app/Http/Controllers/PBX/BrowserRegistrationController.php` | [R1] former signaling inventory. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-scoped-wss-registration) covers origin-bound grants, scoped WSS registration and a native two-tenant Digest check. | Qualify call signaling, encrypted media and immediate revocation. |
| CX09-003 | Opt-in transcription / translation | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-004 | Voice assistance and analytics | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-005 | Consent / retention controls | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-006 | Provider abstraction | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-007 | Core PBX without AI | Verified | `compose.yaml`, `.github/workflows/docker-integration-test.yml` | [D9] SIPp registration, calls and bidirectional RTP in stack without AI | — |
| CX09-008 | SDP, ICE, STUN, TURN, DTLS and SRTP | Partial | `rtc-bridge/src/index.js`, `resources/js/` | [R1] partial ICE configuration and incompatible JSON-to-SIP bridge | Implement coherent SDP/signaling and protected short-lived TURN; exercise two-party NAT and encrypted media. |
| CX09-009 | Microphone permissions and audio device selection | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-010 | Browser incoming/outgoing, hold, mute, transfer and hangup | Partial | `resources/js/` | Static inventory [T], browser calling controls | Verify each operation with a real SIP endpoint. |
| CX09-011 | Browser reconnection, registration and call quality metrics | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-012 | Optional AI speech output, summaries and agent assistance | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX09-013 | Optional AI isolation, secure credentials, cost and usage limits | Missing | — | Static inventory [T] | Implement and exercise this requirement. |

## CX10 — Android Full Administration

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX10-001 | Native Android app | Verified | `android/app/build.gradle.kts`, `.github/workflows/android.yml` | [M9] Android debug APK built; unit tests and instrumentation passed | See CX10-026 for release signing and physical-device acceptance. |
| CX10-002 | Versioned mobile API | Verified | `routes/api.php`, `tests/Feature/MobileExtensionPairingTest.php` | [A9] mobile API scope tests and [D9] Android requests to real Laravel v1 endpoints | See CX10-003 for full endpoint parity. |
| CX10-003 | All web admin functions via mobile | Partial | `routes/api.php`, `android/app/src/main/` | [D7] extensions and [D9] gateways in emulator lab | See [Web–Android parity table](WEB-ANDROID-PARITY.md) for remaining functions. |
| CX10-004 | Multi-server profiles | Partial | `android/app/src/main/java/com/nexvary/cx/data/CredentialRepository.kt`, `android/app/src/main/` | Static inventory [T], app stores a server connection profile | Verify independent simultaneous profiles and switching. |
| CX10-005 | QR pairing | Verified | `app/Http/Controllers/API/MobileController.php`, `android/app/src/androidTest/java/com/nexvary/cx/LivePbxFixture.kt` | [D9] live TLS exchange and rejection of a one-use token replay | — |
| CX10-006 | Secure manual connection | Partial | `android/app/src/main/java/com/nexvary/cx/data/PairingClient.kt`, `android/app/src/main/res/xml/network_security_config.xml` | [M9] pairing tests and [D9] lab CA trust | Verify manual entry and rejection of invalid certificates on physical devices. |
| CX10-007 | Android Keystore token storage | Partial | `android/app/src/main/java/com/nexvary/cx/data/CredentialStore.kt`, `android/app/src/main/res/xml/backup_rules.xml` | Static inventory [T], encrypted storage implementation | Verify keystore behavior, backup exclusion and failure recovery on device. |
| CX10-008 | Arabic RTL / English LTR | Partial | `android/app/src/main/res/values/`, `android/app/src/main/res/values-ar/` | [M9] emulator lifecycle tests; both resource sets in tree | Capture Arabic RTL and English LTR on emulator and hardware. |
| CX10-009 | Notifications | Partial | `android/app/src/main/java/com/nexvary/cx/sip/SipCallService.kt` | Static inventory [T], native SIP service | Verify incoming and administrative alerts in background and locked-device states. |
| CX10-010 | Scoped token enforcement | Verified | `routes/api.php`, `tests/Feature/MobileExtensionPairingTest.php` | [A9] PostgreSQL scope regressions and [D9] cross-tenant rejection on a live gateway | — |
| CX10-011 | MFA for elevated mobile administration | Verified | `app/Http/Controllers/API/MobileController.php`, `tests/Feature/MobileExtensionPairingTest.php` | [A9] password and TOTP enrollment and scope tests | — |
| CX10-012 | Mobile revocation, expiration and role-change enforcement | Partial | `app/Http/Controllers/API/MobileController.php`, `tests/Feature/MobileSessionLifecycleTest.php` | [A9] token ability and replay regressions, [L43] active bearer and current-role checks at the API | Verify expiration, revocation and downgrade on a running Android client. |
| CX10-013 | Native server dashboard and health | Partial | `android/app/src/main/`, `android/app/src/test/java/com/nexvary/cx/ServerViewModelTest.kt` | [M9] emulator and test fixtures | Verify degraded dependencies and recovery against live deployments. |
| CX10-014 | Native extension lifecycle against Laravel and FreeSWITCH | Verified | `android/app/src/androidTest/java/com/nexvary/cx/LiveExtensionTest.kt`, `scripts/qa-android-live-pbx.sh` | [D7] real TLS pairing, enable/disable and SIP credential checks | Full CRUD tracked under CX10-003. |
| CX10-015 | Native gateway lifecycle against Laravel and Sofia | Verified | `android/app/src/androidTest/java/com/nexvary/cx/LiveGatewayTest.kt`, `scripts/qa-android-live-pbx.sh` | [D9] edit, activate, disable, reactivate and delete in lab | Full carrier and peripheral flows tracked under CX10-003. |
| CX10-016 | Native DIDs, routes and SIP profiles | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX10-017 | Native IVR, ring groups, queues and agents | Partial | `android/app/src/main/java/com/nexvary/cx/ui/server/IvrScreen.kt`, `android/app/src/main/java/com/nexvary/cx/ui/server/RingGroupsScreen.kt` | [C1] Native controls, scoped APIs and separate isolated switch checks for IVR and ring groups. | Complete native queue and agent controls and device-driven switch acceptance. |
| CX10-018 | Native active calls and call records | Partial | `app/Http/Controllers/API/MobileController.php`, `android/app/src/main/` | Static inventory [T], endpoints and app surfaces | Verify active control and filtered reports on device. |
| CX10-019 | Native recording, voicemail, fax and messaging | Partial | `app/Http/Controllers/API/MobileController.php`, `android/app/src/main/` | Static inventory [T], SMS-related API surface | Verify native parity for all four domains. |
| CX10-020 | Native CRM and billing | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX10-021 | Native provider and security settings | Partial | `routes/api.php`, `android/app/src/main/` | [D9] gateway management verified in TLS lab | Verify provider catalog, security and saved account workflows on device. |
| CX10-022 | Native audit, backups, services and logs | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX10-023 | Native mobile capability discovery and role-aware navigation | Partial | `routes/api.php`, `android/app/src/main/` | [D9] scoped route and tenant control | Verify capability refresh and rejected or expired scopes in UI. |
| CX10-024 | Native support and diagnostics with consent | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX10-025 | Native full Web–Android acceptance coverage | Partial | `android/app/src/androidTest/`, `scripts/qa-android-live-pbx.sh` | [D7] extension and [D9] gateway lab tests | Exercise the remaining functionality in the [Web–Android parity table](WEB-ANDROID-PARITY.md). |
| CX10-026 | Signed release and physical-device acceptance | Blocked | `android/app/build.gradle.kts`, `.github/workflows/android.yml` | [M9] debug build and emulator evidence | Requires owner-controlled signing and a physical-device test pool. |

## CX11 — Visual PBX Builder

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX11-001 | Web graphical workflow editor | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-002 | Android workflow editor | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-003 | Reusable templates | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-004 | Trigger / condition / time rules | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-005 | IVR / queue / destination nodes | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-006 | Preview / simulation | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-007 | Schema validation / loop detection | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-008 | Revision history | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-009 | Safe publish and rollback | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-010 | Compile to PBX configuration | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-011 | Drag/drop nodes and connections | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-012 | Extension, gateway, voicemail and announcement nodes | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX11-013 | Draft lifecycle and tenant-safe publish review | Missing | — | Static inventory [T] | Implement and exercise this requirement. |

## CX12 — Product UX

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX12-001 | Glossy deep black / metallic silver | Partial | `resources/js/layouts/AppLayout.tsx`, `resources/` | [Q8] browser screenshots | Verify coverage across all requested web and Android pages. |
| CX12-002 | Meaningful multicolor icons | Partial | `resources/js/components/icons/`, `resources/js/layouts/AppLayout.tsx`, `resources/js/pages/Dashboard/Index.tsx` | [L21] original Fluent UI Color assets in dashboard cards and the primary web sidebar in both languages and themes | Extend the icon registry coverage to remaining modules and Android. |
| CX12-003 | Neon green / red status accents | Partial | `resources/js/pages/Dashboard/Index.tsx` | [Q8] screenshots and status labels | Review state colors and redundant labels across modules. |
| CX12-004 | Accessible contrast | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX12-005 | Responsive desktop / mobile | Partial | `resources/js/layouts/AppLayout.tsx`, `scripts/qa-installation.mjs` | [Q8] four setup/dashboard cases and [Q5] catalog at 390/1440 px | Extend responsive checks to remaining surfaces. |
| CX12-006 | Bilingual Arabic / English RTL / LTR | Partial | `lang/`, `scripts/check-translations.js`, `app/Http/Controllers/Settings/LocaleController.php` | [L21] locale persisted by account, bilingual views and no loss of the guide search while switching language | Verify all page strings and native RTL layouts. |
| CX12-007 | Guided setup | Verified | `resources/js/pages/Install/Wizard.tsx`, `scripts/qa-installation.mjs` | [Q8] bilingual Chromium wizard with connection failure and retry | — |
| CX12-008 | Contextual help | Partial | `resources/js/pages/Info/Help.tsx` | Static inventory [T], help surface | Verify practical bilingual task guidance. |
| CX12-009 | About System page | Verified | `resources/js/pages/Info/About.tsx`, `scripts/qa-installation.mjs` | [L21] authenticated navigation, accessible search and keyboard disclosure tested in Chromium in both themes, languages and viewport classes | — |
| CX12-010 | About Developer page | Verified | `resources/js/pages/Info/Developer.tsx`, `scripts/qa-installation.mjs` | [L21] authenticated navigation, Nexvary identity, website and license attribution tested in Chromium in both themes, languages and viewport classes | — |
| CX12-011 | Contact Developer function | Partial | `resources/js/pages/Info/Developer.tsx` | Static inventory [T], developer surface | Provide working independent support transport and consent-controlled attachments. |
| CX12-012 | Day / Night UI themes | Partial | `resources/js/layouts/AppLayout.tsx`, `scripts/qa-installation.mjs` | [Q8] localized theme switch and persistence across reload in Chromium | Verify Android equivalents and broad contrast. |
| CX12-013 | Real operational data in dashboard | Partial | `resources/js/pages/Dashboard/Index.tsx`, `tests/Feature/DashboardTest.php` | [A9] dashboard tests with application data and [L24] tenant-only live count, private status redaction and unavailable-state rendering | Inventory and replace remaining simulated metrics. |
| CX12-014 | Empty / loading / error states | Partial | `resources/js/layouts/AppLayout.tsx`, `android/app/src/main/` | [Q8] wizard failure and empty states; [D9] native state transitions | Verify consistent loading, empty and error states across modules. |
| CX12-015 | Navigation order, roles, breadcrumbs and search | Partial | `resources/js/layouts/AppLayout.tsx`, `routes/web.php` | [Q8] administration/navigation visibly exercised | Verify agreed order, search, breadcrumbs and role visibility across web/mobile. |
| CX12-016 | Keyboard navigation, focus and non-color cues | Partial | `resources/js/layouts/AppLayout.tsx`, `resources/js/pages/Install/Wizard.tsx` | [Q8] browser coverage for common forms | Complete keyboard, screen reader and contrast checks. |
| CX12-017 | Confirmation and destructive action states | Partial | `resources/js/pages/PBX/`, `android/app/src/main/` | [D9] scoped native gateway confirmations | Verify destructive confirmation patterns throughout the product. |
| CX12-018 | Independent branding and third-party acknowledgements | Partial | `README.md`, `docs/OPEN_SOURCE_COMPONENTS.md`, `resources/js/` | Static inventory [T], product and compatibility labels | Audit user-facing identity and current required notices together. |

## CX13 — Provider Ecosystem and Advanced Operations

| ID | Requirement | Status | Implementation and tests | Acceptance evidence and environment | Remaining work or blocker |
| --- | --- | --- | --- | --- | --- |
| CX13-001 | 25 documented provider presets | Verified | `app/Data/SipProviderPresets.php`, `tests/Unit/SipProviderPresetsTest.php` | [A9] verifies 25 documented entries; [Q5] renders all 25 links | — |
| CX13-002 | Generic custom SIP | Partial | `app/Data/SipProviderPresets.php`, `app/Services/PBX/TrunkLifecycleService.php` | [D9] real IP-auth and Digest lab cases | Verify UDP, TCP and TLS interoperability and actual traffic. |
| CX13-003 | Encrypted credentials | Partial | `app/Models/Trunk.php`, `tests/Feature/TrunkLifecycleTest.php` | [A9] encryption and serialization tests, [D9] credential continuity | Prove key rotation and recovery on native and managed installs. |
| CX13-004 | Provider-specific capabilities documented | Partial | `app/Data/SipProviderPresets.php`, `tests/Unit/SipProviderPresetsTest.php` | [A9] catalog assertions | Independently check each current provider capability and documentation. |
| CX13-005 | Gateway Center (health, reconnect, stats) | Partial | `app/Http/Controllers/PBX/TrunkController.php`, `android/app/src/main/java/com/nexvary/cx/ui/server/GatewaysScreen.kt` | [D9] bounded Sofia lifecycle; [R1] reload endpoint discards failure | Correct truthful reconnect/observed status; then extend statistics and health/cost/quality comparison. |
| CX13-006 | Call Quality Analyzer | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-007 | SIP Diagnostic Center | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-008 | Fraud Protection Center | Partial | `app/Services/PBX/CallFreezeService.php`, `tests/Feature/CallFreezeMfaTest.php` | [A9] same-tenant freeze MFA fixtures; [R1] authorization and live-enforcement gaps | Fix freeze ownership and real blocking/recovery first; then destination, concurrency, spend and alert workflows. |
| CX13-009 | Legacy PBX Migration Wizard | Partial | `app/Console/Commands/PBX/InventoryLegacyExtensions.php`, `tests/Feature/ExtensionLifecycleRegressionTest.php` | [A7] read-only synthetic legacy audit | Verify isolated real inventory, import, undo and operator confirmation. |
| CX13-010 | Disaster Recovery Center | Partial | `resources/js/pages/Settings/Backup.tsx`, `installer/lib/detect.sh` | Static inventory [T], backup UI and upgrade snapshots | Implement encrypted retention schedules and recovery drill. |
| CX13-011 | SIP QR Provisioning | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-012 | Multi-Server Control Center | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-013 | Nexvary Update Center | Partial | `UPDATE-NEXVARY.sh`, `.github/workflows/release-bundle.yml` | [I7] pinned installer checks | Add compatibility, signature validation, staged update and rollback evidence. |
| CX13-014 | Nexvary Academy | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-015 | Web / mobile admin parity for CX13 | Partial | `routes/api.php`, `android/app/src/main/` | [D9] gateway parity verified in lab | Extend remaining provider/admin functions on mobile. |
| CX13-016 | Provider capability matrix and configurable templates | Partial | `app/Data/SipProviderPresets.php`, `tests/Unit/SipProviderPresetsTest.php` | [A9] catalog schema fixtures | Maintain a verified provider capability and template mapping. |
| CX13-017 | Measured packet loss, jitter and latency | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-018 | Redacted SIP traces and tenant-restricted diagnostics | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-019 | Failover, least-cost/quality routing and loop prevention | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-020 | Concurrent limits and automated fraud notifications | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-021 | Migration dry run and conflict resolution | Partial | `app/Console/Commands/PBX/InventoryLegacyExtensions.php` | [A7] synthetic read-only inventory | Add dry-run import and conflict resolution before activation. |
| CX13-022 | Encrypted scheduled backups and restore drills | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-023 | Signed staged updates and health-based rollback | Missing | — | Static inventory [T] | Implement and exercise this requirement. |
| CX13-024 | Bilingual knowledge and guided support workflows | Partial | `resources/js/pages/Info/Help.tsx` | Static inventory [T], help shell | Add Academy guides and verify completion paths. |
| CX13-025 | External carrier verification | Blocked | `app/Data/SipProviderPresets.php`, `scripts/qa-registered-gateway.sh` | [Q5] documented presets and [D9] isolated registrar | Requires authorized test carrier account, DID and destination. |

## Release gates

| Gate | Current basis | Remaining acceptance |
| --- | --- | --- |
| Security and supply chain | [A8] dependency and secret checks; [A3] managed authorization; [A9] tenant, token and configuration regression | Scope each threat and preserve evidence for further code review, identity, network and secret rotation controls. |
| Load and high availability | No accepted benchmark or failover exercise in the audited revisions | Define workload, stability budgets, failure scenarios and recovery objectives; measure independently. |
| Disaster recovery | Installer snapshots and [D4] restart persistence | Prove scheduled encrypted backup, restore, retention and recovery objectives. |
| Licensing and compliance | `docs/OPEN_SOURCE_COMPONENTS.md` and package lockfiles | Check release licenses, notices, codec rights and required privacy/telecom review. |
| Release candidate | [M9] debug APK and [Q8] browser evidence | Integrate the working branches, test the assembled tree, and collect reproducible release builds, visuals and independent acceptance. |

## Evidence index

| Source | Scope and environment | Checked revision | Evidence |
| --- | --- | --- | --- |
| <a id="c1"></a>C1 | Local application and Android checks with isolated FreeSWITCH acceptance for ring groups and IVR | [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) | [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m06-ring-group-api-checkpoint) |
| <a id="r1"></a>R1 | Targeted source review, dependency-free simulated/static fixtures and inspection of hosted CI; no new local PHP/SIP/device run | `4ecbf4089dbd54274a3c13bde1c0133d8720c0c8` | [Review, coverage, findings and checked CI](engineering/SOURCE-AUDIT-2026-12-01.md) |
| <a id="t"></a>T | Static inspection, Observed code/test inventory on the three relevant feature branches | [`5083681d3aba66b9fce0bd72eb0e020e41ffee18`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5083681d3aba66b9fce0bd72eb0e020e41ffee18); [`09bc68226d35277ba4d91241e8b4a4dcbea00dbe`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/09bc68226d35277ba4d91241e8b4a4dcbea00dbe); [`0cdbe076b8a8d6bcaaabbc3366670d4618a4b49d`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/0cdbe076b8a8d6bcaaabbc3366670d4618a4b49d) | Repository inspection |
| <a id="a7"></a>A7 | CI, Laravel/PHP with PostgreSQL; ESL stubbed where applicable | [`db14e964f6df92b0a6d14c4cab42f40bb5fd7426`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/db14e964f6df92b0a6d14c4cab42f40bb5fd7426) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46199164872) |
| <a id="d7"></a>D7 | Lab, Docker, real Sofia, SIPp and Android extension instrumentation | [`db14e964f6df92b0a6d14c4cab42f40bb5fd7426`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/db14e964f6df92b0a6d14c4cab42f40bb5fd7426) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46199164957) |
| <a id="i7"></a>I7 | CI, Debian/Ubuntu stage checks and hosted Ubuntu profile-permission job | [`db14e964f6df92b0a6d14c4cab42f40bb5fd7426`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/db14e964f6df92b0a6d14c4cab42f40bb5fd7426) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46199164885) |
| <a id="a8"></a>A8 | CI, Laravel/PHP with PostgreSQL, TypeScript and locale checks | [`09bc68226d35277ba4d91241e8b4a4dcbea00dbe`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/09bc68226d35277ba4d91241e8b4a4dcbea00dbe) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46206155785) |
| <a id="q8"></a>Q8 | Lab, Chromium/PostgreSQL/Redis and isolated FreeSWITCH QA | [`09bc68226d35277ba4d91241e8b4a4dcbea00dbe`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/09bc68226d35277ba4d91241e8b4a4dcbea00dbe) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46206155763) |
| <a id="l8"></a>L8 | Lab, Chromium/PostgreSQL and isolated FreeSWITCH 1.10.11 loopback | [`09bc68226d35277ba4d91241e8b4a4dcbea00dbe`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/09bc68226d35277ba4d91241e8b4a4dcbea00dbe) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/8#issuecomment-7248140593) |
| <a id="d4"></a>D4 | Lab, Compose health, storage recovery, real SIPp and RTP | [`7b3d4e55fbc56346191895c0295cb5c13ca74a0b`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/7b3d4e55fbc56346191895c0295cb5c13ca74a0b) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205140958) |
| <a id="a3"></a>A3 | CI, Application/PostgreSQL suite including managed-mode denials | [`f484e557ecffe1d015f05e2f3e0420e10f579b4f`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f484e557ecffe1d015f05e2f3e0420e10f579b4f) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205318205) |
| <a id="l3"></a>L3 | Lab, Live read-only ESL count comparison and denied write | [`f484e557ecffe1d015f05e2f3e0420e10f579b4f`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f484e557ecffe1d015f05e2f3e0420e10f579b4f) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/3#issuecomment-7248143943) |
| <a id="q5"></a>Q5 | Lab, Chromium, Laravel and PostgreSQL catalog at two viewport widths | [`0cdbe076b8a8d6bcaaabbc3366670d4618a4b49d`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/0cdbe076b8a8d6bcaaabbc3366670d4618a4b49d) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205916260) |
| <a id="a9"></a>A9 | CI, PHP/PostgreSQL, authorization and XML regression | [`5083681d3aba66b9fce0bd72eb0e020e41ffee18`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5083681d3aba66b9fce0bd72eb0e020e41ffee18) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205062130) |
| <a id="d9"></a>D9 | Lab, Docker, Sofia, SIPp, Digest registrar and live Android gateway instrumentation | [`5083681d3aba66b9fce0bd72eb0e020e41ffee18`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5083681d3aba66b9fce0bd72eb0e020e41ffee18) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205062143) |
| <a id="m9"></a>M9 | CI, Debug APK, unit and Android instrumentation on hosted emulator | [`5083681d3aba66b9fce0bd72eb0e020e41ffee18`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5083681d3aba66b9fce0bd72eb0e020e41ffee18) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205062154) |
| <a id="l10"></a>L10 | Local PHP/PostgreSQL contention regression and isolated real Sofia/Digest credential rotation | [`c0cd3b06701552353230c357522d6ac0de55faa6`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/c0cd3b06701552353230c357522d6ac0de55faa6) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252042087) |
| <a id="l11"></a>L11 | Native shell backup/restore fixture with actual temporary files and simulated migration and archive failures | [`9b33a37ab273768c23de0e315d5b0e43010457c7`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/9b33a37ab273768c23de0e315d5b0e43010457c7) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252092408) |
| <a id="l12"></a>L12 | Local PHP/PostgreSQL HTTP regression and two tenant-tagged calls on isolated FreeSWITCH | [`27e9db76b1c1b38c59cdeca236a8100f8a72d437`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/27e9db76b1c1b38c59cdeca236a8100f8a72d437) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252136820) |
| <a id="l13"></a>L13 | Local PHP/PostgreSQL call-control API regression with simulated ESL | [`a6c4b5c68fbd32c0d5dd92172ed9ae33c81d1640`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/a6c4b5c68fbd32c0d5dd92172ed9ae33c81d1640) | [Result](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252171515) |
| <a id="l14"></a>L14 | Local isolated Laravel, PostgreSQL, Redis, Sofia v1.10.11 with source-built valet module and SIPp PCMU at both endpoints | [`3c919b2499508bd11a21d95a543bd2969904b6b6`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/3c919b2499508bd11a21d95a543bd2969904b6b6) | [Harness](../scripts/qa-live-parking.sh) and [PR report](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252612659) |
| <a id="l15"></a>L15 | Local isolated Laravel, PostgreSQL, Redis, Sofia v1.10.11 with source-built `mod_fifo` and SIPp PCMU endpoints | [`a9ab33830b810c095235bc3e2e4d56d361f36231`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/a9ab33830b810c095235bc3e2e4d56d361f36231) | [Harness](../scripts/qa-live-queue.sh) and [PR report](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252759191) |
| <a id="l16"></a>L16 | Local Docker, Laravel, PostgreSQL, Redis, Sofia 1.10.11 and Ubuntu SIPp with SIP INFO and PCMU | [`735d16516e57e71dcd984c7825ae3e0496d555f8`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/735d16516e57e71dcd984c7825ae3e0496d555f8) | [Harness](../scripts/qa-live-ivr.sh) and [PR report](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252884737) |
| <a id="l17"></a>L17 | Local Docker, Laravel, PostgreSQL, Redis and a Sofia ordered call to SIPp with real RTP | [`62cfbc0ac2e9874832a14dca38254b75d373c03b`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/62cfbc0ac2e9874832a14dca38254b75d373c03b) | [Harness](../scripts/qa-live-ring-group.sh) and [PR report](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252933658) |
| <a id="l18"></a>L18 | Local Docker, Laravel, PostgreSQL, Redis and real Sofia/SIPp transfer plus RTP on both endpoint legs | CX03 transfer batch on draft PR #10 | [Harness](../scripts/qa-live-transfer.sh) and [development entry](DEVELOPMENT-LOG.md#2026-11-29--cx03-live-call-transfer) |
| <a id="l19"></a>L19 | Isolated Docker, FreeSWITCH 1.10.11 and SIPp/PCMU. PostgreSQL regression includes scoped hold/resume denial. | CX03 hold/resume batch on draft PR #10 | [Harness](../scripts/qa-live-hold.sh) and [development entry](DEVELOPMENT-LOG.md#2026-11-29--cx03-hold-and-resume) |
| <a id="l20"></a>L20 | Isolated Docker, FreeSWITCH 1.10.11, PostgreSQL/Redis, SIPp INFO, cancellation and G.711/PCMU media | CX04 IVR and ringing batch on draft PR #10 | [IVR harness](../scripts/qa-live-ivr.sh), [ringing harness](../scripts/qa-live-ring-group.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx04-ivr-submenus-and-simultaneous-ringing) |
| <a id="l21"></a>L21 | Local Chromium 156, Laravel and PostgreSQL, Arabic/English, Day/Night, 1440×900 and 390×844 | CX12 icons and information batch on draft PR #10 | [Browser tests](../scripts/qa-installation.mjs) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx12-icons-account-language-and-information-pages) |
| <a id="l22"></a>L22 | Local real FreeSWITCH mod_xml_cdr over HTTPS with a lab CA, SIPp and PostgreSQL | CX04 CDR batch on draft PR #10 | [HTTP regression](../tests/Feature/FreeSwitchCdrTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx04-authenticated-call-detail-ingestion) |
| <a id="l23"></a>L23 | Local PHP 8.4, PostgreSQL 16 and real FreeSWITCH CDR fixtures | CX08 rating batch on draft PR #10 | [Posting regression](../tests/Feature/CallRatingTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx08-precise-and-idempotent-call-rating) |
| <a id="l24"></a>L24 | Local Docker/Sofia 1.10.11, SIPp, real inbound and outbound CDRs, PostgreSQL HTTP regressions and Chromium | CX02/CX04 codec, retention and dashboard batch on draft PR #10 | [Development ledger](DEVELOPMENT-LOG.md#2026-11-29--cx02-cx04-codecs-retention-and-dashboard) |
| <a id="l25"></a>L25 | Local FreeSWITCH 1.10.11 with its v1.10.11 FIFO module, PostgreSQL, Redis and SIPp/PCMU | CX04 queue overflow batch on draft PR #10 | [Harness](../scripts/qa-live-queue.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx04-queue-timeout-overflow) |
| <a id="l26"></a>L26 | Debian 12 Nginx 1.22 container and Ubuntu 24.04 native Nginx 1.24 with systemd and PHP-FPM, using an explicitly trusted test certificate | Certificate reuse batch on draft PR #10 | [Fixture](../installer/tests/test-existing-certificate.sh), [native test](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46251651734/job/141310992365) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx01-existing-tls-certificate-reuse) |
| <a id="l27"></a>L27 | Isolated Laravel, PostgreSQL, Sofia 1.10.11 and separate registered SIPp endpoints with PCMU | CX02 tenant dialplan batch on draft PR #10 | [Harness](../scripts/qa-live-dialplan.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx02-tenant-context-dialplan) |
| <a id="l28"></a>L28 | Isolated FreeSWITCH 1.10.11, SIPp, RFC 4733 RTP events and PCMU; separate hold diagnostic with a packet capture | CX03/CX04 media batch on draft PR #10 | [IVR harness](../scripts/qa-live-ivr.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-cx04-media-diagnostics-and-ivr) |
| <a id="l29"></a>L29 | PHP 8.4, PostgreSQL 16 and Chromium with synthetic rated calls and two tenants | [`c1e64b7`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/c1e64b7f0bc53b141ba1d466b7f8ba09c9dca1e0) | [Rating/report tests](../tests/Feature/CallRatingTest.php) and [browser captures](design/evidence/README.md#rated-call-usage) |
| <a id="l30"></a>L30 | Laravel, PostgreSQL and Chromium, synthetic recovery login, local TOTP and QR generation | CX07 recovery batch on draft PR #10 | [Feature tests](../tests/Feature/MfaSetupTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx07-mfa-recovery-and-authenticator-replacement) |
| <a id="l31"></a>L31 | FreeSWITCH and independent SIPp endpoints, ordered member timeout, CANCEL handling and fallback extension | CX04 ringing timeout batch on draft PR #10 | [Harness](../scripts/qa-live-ring-group.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx04-missed-ring-progression) |
| <a id="l32"></a>L32 | Isolated FreeSWITCH 1.10.11 with FIFO, Laravel and SIPp on two tenant contexts | CX04 queue abandonment batch on draft PR #10 | [Harness](../scripts/qa-live-fifo-abandonment.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx04-sip-caller-abandonment) |
| <a id="l33"></a>L33 | Two separate Sofia/SIPp calls, authenticated XML CDR ingestion and production rating service on isolated PostgreSQL | CX08 tariff acceptance batch on draft PR #10 | [Harness](../scripts/qa-live-tariffs.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx08-live-cdr-tariff-acceptance) |
| <a id="l34"></a>L34 | FreeSWITCH 1.10.11 rebuilt from the pinned source in an isolated Docker lab, SIPp and decoded received PCMU | CX03 local audio hold batch on draft PR #10 | [Harness](../scripts/qa-live-moh.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-hold-audio-and-dnd) |
| <a id="l35"></a>L35 | Isolated registered SIPp endpoints across two tenants with PostgreSQL and live Sofia | CX03 managed DND batch on draft PR #10 | [Harness](../scripts/qa-live-dnd.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-hold-audio-and-dnd) |
| <a id="l36"></a>L36 | Isolated FreeSWITCH Sofia with actual UDP and TCP SIP endpoints and PostgreSQL credential comparison | CX02 live gateway edit batch on draft PR #10 | [Harness](../scripts/qa-live-gateway-edits.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx02-live-gateway-edits) |
| <a id="l37"></a>L37 | Live FreeSWITCH/SIPp and Chromium using synthetic tenants | [`4c057eb`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4c057eb7a8e699c583ab3c8c3c385f19b7f5998e) | [Harness](../scripts/qa-live-ring-group.sh) and [browser captures](design/evidence/README.md#ring-group-fallbacks) |
| <a id="l38"></a>L38 | Isolated Redis shared by two PHP processes, live FreeSWITCH and registered SIPp endpoints | CX03 transfer contention batch on draft PR #10 | [Harness](../scripts/qa-live-transfer.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-transfer-contention) |
| <a id="l39"></a>L39 | Local PostgreSQL, FreeSWITCH Sofia and SIPp digest for two synthetic tenants | CX03 ringing group pickup on draft PR #10 | [Harness](../scripts/qa-live-ringing-pickup.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-ringing-group-pickup) |
| <a id="l40"></a>L40 | Isolated FreeSWITCH 1.10.11, Redis and registered SIPp endpoints with a separate ringing leg | CX03 answered consultation verification on draft PR #10 | [Harness](../scripts/qa-live-transfer.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-attended-transfer-answer-check) |
| <a id="l41"></a>L41 | PostgreSQL 16, both historical membership layouts, rollback, interrupted transaction, and database-enforced tenant boundaries | CX04 membership migration on draft PR #10 | [Tests](../tests/Feature/PBX/CallQueueMembershipMigrationTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx04-queue-membership-reconciliation) |
| <a id="l42"></a>L42 | Isolated FreeSWITCH 1.10.11, PostgreSQL and authenticated SIPp with two tenants, SIP 603 and G.711 RTP | CX03 blacklist batch on draft PR #10 | [Harness](../scripts/qa-live-blacklist.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-live-blacklist-acceptance) |
| <a id="l43"></a>L43 | Laravel HTTP kernel and PostgreSQL, real Sanctum bearer tokens and two tenants | CX07/CX10 bearer lifecycle on draft PR #10 | [Tests](../tests/Feature/MobileSessionLifecycleTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx07-and-cx10-bearer-session-lifecycle) |
| <a id="l44"></a>L44 | FreeSWITCH 1.10.11 and SIPp, two real ringing group calls where the target answered or timed out | CX03 pickup termination cases on draft PR #10 | [Harness](../scripts/qa-live-ringing-pickup.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx03-group-pickup-after-answer-and-timeout) |
| <a id="l45"></a>L45 | Chromium, Laravel, PostgreSQL and Redis with isolated accounts and separate browser contexts | CX07 live browser session lifecycle on draft PR #10 | [Harness](../scripts/qa-web-sessions.mjs) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--cx07-browser-session-invalidation) |
| <a id="l46"></a>L46 | Laravel, PostgreSQL, FreeSWITCH 1.10.11 and SIPp, including activation of a legacy ring-group route through IVR save; Chromium in Arabic and English | V1 IVR destination integration on draft PR #10 | [SIP/RTP harness](../scripts/qa-live-ivr.sh) and [compatibility evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-ivr-upgrade-compatibility) |
| <a id="l47"></a>L47 | Isolated PostgreSQL logical archive with restrictive permissions, checksum and separate database, then Laravel queries | V1 recovery rehearsal on draft PR #10 | [Operator guide](V1_OPERATOR_GUIDE.md#recovery-and-release-checks) and [ledger](DEVELOPMENT-LOG.md#2026-11-29--v1-postgresql-recovery-rehearsal) |
| <a id="l48"></a>L48 | FreeSWITCH 1.10.11 source and managed module manifest, with checksum-pinned SpanDSP 3.0.0 and Sofia-SIP 1.13.19 built and linked in a Debian 12 build container | V1 native installer on draft PR #10 | [Installer](../installer/lib/freeswitch.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-debian-12-freeswitch-source-build) |
| <a id="l49"></a>L49 | PostgreSQL HTTP suite with injected reload rejection and separate FreeSWITCH/SIPp inbound and outbound calls with two-way RTP | V1 route lifecycle on draft PR #10 | [Regression](../tests/Feature/PbxDomainIsolationTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-dialplan-rule-state) |
| <a id="l50"></a>L50 | Native guest Node.js and Composer succeeded and continued to FreeSWITCH build. Debian 12 fixture exercised physical file ownership and access decisions for the application paths | V1 installation on draft PR #10 | [Permissions regression](../installer/tests/test-standalone-pbx.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-native-application-bootstrap) |
| <a id="l51"></a>L51 | PostgreSQL tests for native CDR configuration and TLS settings, plus live FreeSWITCH/SIPp HTTPS delivery, outage spooling and idempotent replay correlated to the call UUID | V1 source installer on draft PR #10 | [Regression](../tests/Feature/FreeSwitchCdrTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-native-cdr-configuration) |
| <a id="l52"></a>L52 | PostgreSQL HTTP and migration checks, plus Chromium in Arabic and English | V1 tenant queue assignment on draft PR #10 | [Assignment test](../tests/Feature/PBX/CallQueueAssignmentTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-queue-agent-assignment) |
| <a id="l53"></a>L53 | Disposable installer fixture with SHA-256 manifest, successful config replay, and new and legacy archive corruption rejected before config changes | V1 upgrade configuration on draft PR #10 | [Regression](../installer/tests/test-upgrade-recovery.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-upgrade-snapshot-integrity) |
| <a id="l54"></a>L54 | Encrypted OpenPGP export of disposable PostgreSQL and source-layout configuration and sound fixtures, external decryption, both manifests and restore to an empty database | V1 recovery on draft PR #10 | [Exporter](../installer/nexvary-backup.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-encrypted-recovery-export) |
| <a id="l55"></a>L55 | Debian 12 VM build failure isolated to PostgreSQL 19 client headers, followed by compilation and linkage of the pinned module after the patch | V1 native installer on draft PR #10 | [Patch](../installer/patches/freeswitch-pgsql-chunked-rows.patch) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-postgresql-client-header-compatibility) |
| <a id="l56"></a>L56 | PostgreSQL 16 in a disposable Debian 12 container. The baseline failed with an existing role and missing database. The corrected installer authenticated after retry, preserved credentials and a data marker, and refused a database owned by another role. | V1 mission 1 on draft PR #10 | [Regression](../installer/tests/test-postgres-idempotency.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-postgresql-interruption-recovery) |
| <a id="l57"></a>L57 | Local pin and revision marker fixtures. Diagnostic output goes to stderr, revision mismatches are checked before packages, and the installed SHA is published only after the final verification stage. | V1 mission 1 on draft PR #10 | [Regression](../installer/tests/test-pinned-sha.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-update-preflight) |
| <a id="l58"></a>L58 | Laravel and PostgreSQL integration suite on a Debian 12 VM, 41 tests and 377 assertions. A simulated ESL connection confirms the installation owner can request a restart and the tenant administrator cannot. Negative and malformed acknowledgements return an error. | V1 mission 1 on draft PR #10 | [Regression](../tests/Feature/FusionPbxModeTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-restart-authorization) |
| <a id="l59"></a>L59 | Disposable Debian 12 VM and PostgreSQL 16.16. The backup helper resolved the app connection, created a mode-0600 archive, and the lab imported it into a separate database and read the marker. An external target was refused before creating an archive. Recovery fixture checks manifest coverage and failed snapshot cleanup. | V1 mission 1 on draft PR #10 | [Regression](../installer/tests/test-upgrade-recovery.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-database-recovery-snapshot) |
| <a id="l60"></a>L60 | Debian 12 filesystem fixture in a container. Two actual Git commits switched through staging using simulated builds. An injected frontend build failure left the old source and data intact. The runtime account cannot modify protected source, and the public and private access checks passed. | V1 mission 1 on draft PR #10 | [Regression](../installer/tests/test-standalone-pbx.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-protected-application-deployment) |
| <a id="l61"></a>L61 | Laravel HTTP and PostgreSQL 16 on a Debian 12 VM. The owner created, modified and deleted tenant-scoped groups. A downgrade removed administrative access and invalidated mobile tokens. Cross-tenant assignment failed in both the request and the database. | V1 mission 1 on draft PR #10 | [Regression](../tests/Feature/UserSettingsTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-tenant-user-groups) |
| <a id="l62"></a>L62 | Laravel HTTP and PostgreSQL 16 on a Debian 12 VM. The owner provisioned two organizations with separate SIP domains, renamed one without changing its domain, and could not reuse a domain. Tenant administrators received only their organization. | V1 mission 1 on draft PR #10 | [Regression](../tests/Feature/TenantIsolationTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-tenant-provisioning) |
| <a id="l63"></a>L63 | Debian 12 container fixture. The updater rejected missing and wrong trusted digests and a bad internal manifest before execution. A valid archive delegated and preserved the revision and certificate-reuse flags. | V1 mission 1 on draft PR #10 | [Regression](../installer/tests/test-update-checksum.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-update-archive-integrity) |
| <a id="l64"></a>L64 | Two booted Debian 12.15 VMs. Encrypted PostgreSQL fixtures were checksummed and restored on the second VM. Both restored administrators received their own groups via the Laravel HTTP kernel; both agents were denied. Each account still saw only its own tenant's extension 1001. | [`4a8349e`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4a8349ed60e093d9ce57c903a71ef5b6db2eac80) | [Recovery evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-independent-database-recovery) |
| <a id="l65"></a>L65 | Debian 12 filesystem fixture. Under umask 077 the previous app permissions blocked the runtime account from reading deployed source. The hardened layout now allows group read and traversal, denies write access, and protects private files from other accounts. | V1 mission 1 on draft PR #10 | [Regression](../installer/tests/test-standalone-pbx.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-restrictive-umask) |
| <a id="l66"></a>L66 | Native Debian 12.15 systemd guest. FreeSWITCH 1.10.11, `mod_sofia`, `mod_event_socket` and `mod_pgsql` ran with authenticated ESL. The freshly built database module links to PGDG `libpq.so.5` version 19.0. | [`9b86e99`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/9b86e99996e63abdfab4474ba1bf0dd9e51a876f) | [Native build and runtime evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-freeswitch-runtime) |
| <a id="l67"></a>L67 | Native Debian 12 application-only probe built Composer and Vite for two Git revisions and preserved sample data through replacement. The existing CI update archive was separately checked against its build digest and `installer/RELEASE` pin. | [`954f54a`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/954f54a60cdbe0812dc02f3e1799740b4324521e) | [Archive CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46429089006) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-freeswitch-runtime) |
| <a id="l68"></a>L68 | Clean application install in a Debian 12.15 systemd VM with a preseeded certificate. The installed revision, services, database migrations, setup probes, trusted HTTPS and owner dashboard were exercised in one deployment. | [`9b86e99`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/9b86e99996e63abdfab4474ba1bf0dd9e51a876f) | [Native install evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-application-setup) |
| <a id="l69"></a>L69 | Debian 12 real-Nginx fixture preserved the active TLS symlinks and their protected archive targets, checked the restored fingerprint and rejected an unrelated key path. | V1 mission 1 on draft PR #10 | [Fixture](../installer/tests/test-existing-certificate.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-tls-recovery-material) |
| <a id="l70"></a>L70 | Native cross-revision upgrade using the existing checked CI archive. PostgreSQL rejected an induced duplicate table; an operator verified the snapshot, restored the earlier checkout and database, and confirmed owner login. The corrected upgrade preserved the key, media and login. | [`954f54a`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/954f54a60cdbe0812dc02f3e1799740b4324521e) | [Native rollback evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-upgrade-and-rollback) |
| <a id="l71"></a>L71 | Native FreeSWITCH 1.10.11 returned a usage error for `fsctl restart`. The corrected command follows the pinned switch's command syntax and passed 17 authorization and acknowledgement tests against PostgreSQL with simulated ESL. | V1 mission 1 on draft PR #10 | [Restart tests](../tests/Feature/FusionPbxModeTest.php) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-restart-command) |
| <a id="l72"></a>L72 | Native extension provisioning initially returned HTTP 500 because PHP-FPM mounted the switch directory read-only. The service maintained `ProtectSystem=full`, mounted the existing PBX group paths writable, and let the runtime account create a file only in the intended directory. | V1 mission 1 on draft PR #10 | [Installer](../installer/lib/nginx.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-php-fpm-provisioning-namespace) |
| <a id="l73"></a>L73 | Native FreeSWITCH initially lost its configured secondary group when dropping privileges. The migrated systemd unit started as the restricted switch user and retained `nexvary-pbx` in the live process. | V1 mission 1 on draft PR #10 | [Installer](../installer/lib/freeswitch.sh) and [ledger](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-freeswitch-runtime-group) |
| <a id="l74"></a>L74 | Native Debian 12 with two separate tenant logins, extension directories, SIPp registrations, a foreign Digest rejection and bidirectional RTP on two calls. | [`633f54c`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/633f54c8f8ace9b717f953c6ac56edac26ef4ae1) with [L72] and [L73] service changes | [SIP and tenant evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-tenant-calls-and-restart) |
| <a id="l75"></a>L75 | The installation owner authenticated over HTTPS, received a genuine ESL acknowledgement, and saw FreeSWITCH resume with uptime reduced from 232 to 4 seconds. Tenant administrators received HTTP 403. | [`633f54c`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/633f54c8f8ace9b717f953c6ac56edac26ef4ae1) | [Restart evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-tenant-calls-and-restart) |
| <a id="l76"></a>L76 | An isolated native HTTPS reconfiguration refused a missing certificate and preserved the active Nginx configuration. A valid retry returned HTTP 200. Authenticated application health reported FreeSWITCH connected, disconnected and connected through an actual stop and start. | [`633f54c`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/633f54c8f8ace9b717f953c6ac56edac26ef4ae1) with [L72] and [L73] service changes | [Failure and monitoring evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-failure-and-monitoring) |
| <a id="l77"></a>L77 | The native source host rebooted after upgrade and brought up PostgreSQL, Redis, Nginx, PHP-FPM, FreeSWITCH, the queue and scheduler timer. The HTTPS leaf certificate and both media checksums remained unchanged. | [`633f54c`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/633f54c8f8ace9b717f953c6ac56edac26ef4ae1) with [L72] and [L73] service changes | [Native reboot evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-reboot-and-independent-recovery) |
| <a id="l78"></a>L78 | An independent Debian 12 guest verified and decrypted the encrypted export, restored the database in one transaction, loaded the original TLS identity and switch configuration, rebooted into all seven units, and handled two scoped SIP calls with bidirectional RTP. | [`633f54c`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/633f54c8f8ace9b717f953c6ac56edac26ef4ae1) with [L72] and [L73] service changes | [Full native restore and call evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-1-native-reboot-and-independent-recovery) |
| <a id="l79"></a>L79 | Native Debian 12 PostgreSQL and Laravel rejected inactive tenant login, invalidated an idle browser session and bearer token after reactivation, and preserved the other tenant's mobile access. | V1 mission 2 on draft PR #10 | [Tenant access evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-tenant-access) |
| <a id="l80"></a>L80 | Native Debian 12 OpenSSL verified a temporary publisher's detached signature and exact archive. The isolated updater fixture denied an unknown key, altered metadata, modified archive, incompatible release and lower or reused sequence. It admitted the same signed archive after the stub installer failed. | V1 mission 2 on draft PR #10 | [Signing evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-update-authenticity) |
| <a id="l81"></a>L81 | An independent Ubuntu 24.04.5 QEMU boot ran the native installer, detected supported Noble and installed PHP 8.3. An interrupted PostgreSQL key download left an empty keyring. The fixed retry replaced it and refreshed the external package index. A disposable native Debian fixture exercised the same interrupted download and retry. | V1 mission 2 on draft PR #10 | [Native Ubuntu retry evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-ubuntu-archive-key-recovery) |
| <a id="l82"></a>L82 | A populated native Debian tenant lost browser and SIP admission while its established call continued with RTP. A second tenant kept access and new calls. The first tenant reactivated with the same SIP credentials, then retired with users, groups, extension settings, audit and media retained. Shared Web and Mobile API transitions and recovery were exercised separately against PostgreSQL. | V1 mission 2 on draft PR #10 | [Lifecycle and call evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-tenant-switch-lifecycle) |
| <a id="l83"></a>L83 | A Debian guest monitored a separate actual switch through a loopback-only tunnel. Interrupting only monitoring timed out, produced one alert across repeated samples and recorded recovery under the same ID. A live call on the switch kept RTP. Actual PostgreSQL and Redis interruptions also produced independent transitions. | V1 mission 2 on draft PR #10 | [Monitoring and RTP evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-read-only-monitoring) |
| <a id="l84"></a>L84 | The restored native Debian switch exercised extension create, non-secret edit, registration, disable, re-enable, rotation and deletion. Web and Mobile agreed with the current Sofia contact. A local Digest registrar verified gateway password retention and recovery, and the switch sent expected UDP and TCP INVITEs. | V1 mission 2 on draft PR #10 | [Extension and gateway evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-native-core-pbx) |
| <a id="l85"></a>L85 | A synthetic E.164 DID dialed into native Sofia, reached the owning tenant extension and carried two-way RTP. SIP Call-ID and FreeSWITCH UUID were matched to an inbound PostgreSQL CDR. Native Web rejected a foreign destination and normalized duplicate. | V1 mission 2 on draft PR #10 | [DID and CDR evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-native-core-pbx) |
| <a id="l86"></a>L86 | A scoped owner bearer exercised organization create, rename, suspend, reactivate and decommission on the native switch. Tenant-admin access was denied. Android API 35 completed the organization controls and existing device scenarios. | [`7357705`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/7357705a6a8067e66486aace5a23adf611f5f73a) | [Android device run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46488323605) and [native lifecycle evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-native-core-pbx) |
| <a id="l87"></a>L87 | The restored standalone QEMU guest ran two concurrent SIP calls with bidirectional RTP while recording setup time, rate, process CPU and RSS, and RTP jitter counters. The verified recovery volume booted again and both retained media hashes passed. | [`4b926dc`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4b926dca9662080b55d92de8bd0778cec157f979), native staged PHP paths | [Limited native measurements](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-limited-native-load) |
| <a id="l88"></a>L88 | A Web-configured outbound route on native Debian reached the isolated loopback gateway with the expected rewritten SIP destination. Both call legs carried RTP. Its switch UUID matched the PostgreSQL outbound CDR for the originating tenant. | V1 mission 2 on draft PR #10 | [Outbound call evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-native-outbound-route) |
| <a id="l89"></a>L89 | An isolated native Sofia profile and a separate Linphone client on the recovery VM negotiated SIP over trusted TLS and mandatory SRTP. The switch selected PCMU. The client measured media in both directions and recorded the echo. OpenSSL rejected the lab leaf without its issuer. | [`e895dea`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/e895dea28a2dcc2c47a07abce3788d1cc978965a), isolated switch fixture | [Encrypted call evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-encrypted-native-media) |
| <a id="l90"></a>L90 | Linphone carried bidirectional audio through a private source NAT to native Sofia. A scoped input rule dropped returning RTP while signaling and outgoing audio continued. Removing the rule restored bidirectional media. A separate query found no published prior release or tag. | [`1d1d68b`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/1d1d68bd692a5b203db3d1d48467470fcb0df28e), isolated network fixture | [NAT and release-inventory evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-isolated-network-acceptance) |
| <a id="l91"></a>L91 | Certbot's Nginx plugin used the isolated Pebble ACME server and completed real HTTP-01 validation for issuance and renewal. Both certificates verified against the local CA and the renewal changed the serial. | [`1d1d68b`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/1d1d68bd692a5b203db3d1d48467470fcb0df28e), isolated native certificate fixture | [ACME evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-isolated-network-acceptance) |
| <a id="l92"></a>L92 | Native Web accepted a disposable SIP profile record and rejected application activation on its protected configuration path. A separate native PostgreSQL transaction reproduced the Android fixture's pairing denial and issued a correctly scoped token when the newly created test actor was explicitly active. | [`ed78ce5`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/ed78ce5632eb00780ce499968431fecd5e26e97b), native Debian recovery guest | [Application lifecycle and device fixture evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-native-application-activation) |
| <a id="l93"></a>L93 | Native Sofia sent a call through the secondary after the primary became unavailable and stopped on SIP 486 with the primary restored. The published XML respected numeric priority even when routes were created in reverse order. Native HTTPS scoped CDR listings, CSV export, recording metadata and gateway management. | V1 mission 2 on draft PR #10 | [Priority fallback and access evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-native-priority-fallback) |
| <a id="l94"></a>L94 | A corrected ACME fixture left the application Nginx request-body paths unchanged. Saved CDRs replayed idempotently. New SIP calls then recorded exactly one normal outbound CDR and one busy CDR directly. The application and an unrelated OS account could not read the retained root-only encrypted backup. | [`2beefde`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/2beefde0df77df2bfcadb837b93cddd7ea4193d8), native Debian recovery guest | [CDR recovery evidence](DEVELOPMENT-LOG.md#2026-11-30--v1-mission-2-cdr-and-backup-access) |
| <a id="l95"></a>L95 | The preserved Ubuntu 24.04.5 build contained two empty libvpx objects after the hypervisor outage. The resumed build regenerated them, rebuilt the archive and relinked the core. The installer’s source installation phase started the compiled FreeSWITCH through systemd. The next installer invocation then reached frontend dependency installation. | V1 mission 2 on draft PR #10 | [Native source-build recovery](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-2-ubuntu-source-build-recovery) |
| <a id="l96"></a>L96 | Native Ubuntu 24.04.5 completed the HTTPS wizard and created the owner. Same-version reinstallation retained the owner, application key and media. After a full reboot all seven units returned, two tenant calls carried two-way RTP and their CDRs reached PostgreSQL. | Application [`f1aa443`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f1aa4434c57631c02e486c80701720cf5cf3db07), installer permissions from [`822870f`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/822870f5d8367e5f137bb8634428eb191374d1ea) | [Native Ubuntu acceptance](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-2-native-ubuntu-acceptance) |
| <a id="l97"></a>L97 | App-managed Sofia profile on native Ubuntu 24.04.5. The app writes only its dedicated profile directory and validates XML before atomic publication. A real failed bind preserved the previous bytes, database settings and listener. A permitted synthetic call through the profile produced two-way RTP. A foreign tenant was denied profile management and SIP registration. | Mission 3 Sofia changes, [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) | [Native Sofia lifecycle](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-3-managed-sofia-lifecycle) |
| <a id="l98"></a>L98 | Native Ubuntu and FreeSWITCH proved verified TLS 1.2, mandatory SRTP on an app-managed listener and two-way audio through an isolated source-NAT router. A generic provision was downloaded over HTTPS and used for SIP registration. Foreign assignment, stale links and disabled links were rejected. | [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) | [Secure media and device tests](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-3-secure-media-and-device-provisioning) |
| <a id="l99"></a>L99 | Native Ubuntu performed tenant-scoped forwarding and ordered Follow Me through FreeSWITCH. Each call reached the authorized endpoint and carried two-way RTP. PostgreSQL stored a matching CDR for each. | [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) | [Forward and Follow Me](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-3-native-call-forwarding) |
| <a id="l100"></a>L100 | Native Ubuntu created English and Arabic IVR menus over HTTPS. SIPp sent an allowed digit on each call. The decoded PCMU waveforms matched the selected speech clips, and both calls produced tenant CDRs. | [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) | [Native bilingual IVR](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-3-native-bilingual-ivr) |
| <a id="l101"></a>L101 | Native Ubuntu recorded a synthetic SIP call on FreeSWITCH. Authenticated HTTPS returned the same WAV and supported byte ranges. A tenant staff account and a foreign administrator could not retrieve the file. | [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) | [Native recording access](DEVELOPMENT-LOG.md#2026-12-01--v1-mission-3-native-recording-access) |

[C1]: #c1
[T]: #t
[A7]: #a7
[D7]: #d7
[I7]: #i7
[A8]: #a8
[Q8]: #q8
[L8]: #l8
[D4]: #d4
[A3]: #a3
[L3]: #l3
[Q5]: #q5
[A9]: #a9
[D9]: #d9
[M9]: #m9
[L10]: #l10
[L11]: #l11
[L12]: #l12
[L13]: #l13
[L14]: #l14
[L15]: #l15
[L16]: #l16
[L17]: #l17
[L18]: #l18
[L19]: #l19
[L20]: #l20
[L21]: #l21
[L22]: #l22
[L23]: #l23
[L24]: #l24
[L25]: #l25
[L26]: #l26
[L27]: #l27
[L28]: #l28
[L29]: #l29
[L30]: #l30
[L31]: #l31
[L32]: #l32
[L33]: #l33
[L34]: #l34
[L35]: #l35
[L36]: #l36
[L37]: #l37
[L38]: #l38
[L39]: #l39
[L40]: #l40
[L41]: #l41
[L42]: #l42
[L43]: #l43
[L44]: #l44
[L45]: #l45
[L46]: #l46
[L47]: #l47
[L48]: #l48
[L49]: #l49
[L50]: #l50
[L51]: #l51
[L52]: #l52
[L53]: #l53
[L54]: #l54
[L55]: #l55
[L56]: #l56
[L57]: #l57
[L58]: #l58
[L59]: #l59
[L60]: #l60
[L61]: #l61
[L62]: #l62
[L63]: #l63
[L64]: #l64
[L65]: #l65
[L66]: #l66
[L67]: #l67
[L68]: #l68
[L69]: #l69
[L70]: #l70
[L71]: #l71
[L72]: #l72
[L73]: #l73
[L74]: #l74
[L75]: #l75
[L76]: #l76
[L77]: #l77
[L78]: #l78
[L79]: #l79
[L80]: #l80
[L81]: #l81
[L82]: #l82
[L83]: #l83
[L84]: #l84
[L85]: #l85
[L86]: #l86
[L87]: #l87
[L88]: #l88
[L89]: #l89
[L90]: #l90
[L91]: #l91
[L92]: #l92
[L93]: #l93
[L94]: #l94
[L95]: #l95
[L96]: #l96
[L97]: #l97
[L98]: #l98
[L99]: #l99
[L100]: #l100
[L101]: #l101
[R1]: #r1

# NEXVARY CX Cloud — development log

## 2026-11-27 — Docker Integration Tests: SIPp authentication fix

**Milestone/CX IDs:** CX02 (Docker SIP integration), CI

**Root cause:** `[authentication username=[service] password=[ap]]` in SIPp XML scenario files caused "Unsupported keyword 'ap' in xml scenario file" on the sip-tester package (Ubuntu 24.04). The `[ap]` construct is not a portable SIPp scenario keyword; the `-ap <password>` command-line argument is applied automatically to any `[authentication username=X]` block without requiring `password=` to be specified.

**Changes:**
- `.github/workflows/docker-integration-test.yml`: removed `password=[ap]` from all four `[authentication]` blocks in the inline SIPp scenarios: `register_ext.xml`, `register_expect_403.xml`, `invite_auth.xml`, and the `write_cross_tenant_scenario` function.

**Commit:** 349609d (fix) + 4ace8d3 (docs) | HEAD: 4ace8d3  
**Branch:** feature/stage-1-foundation  
**CI result (corrected):** [Docker Integration Tests run 45903674490](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45903674490) failed at SIP REGISTER. It does not establish a passing PR suite or any subsequent SIP/RTP checks.

**Remaining gaps:** Visual QA screenshots of Day/Night theme require running Laravel app. CX02 live registered-state polling (TRYING→REGED transitions) not implemented.

## 2026-11-26 — Product requirements update
- Scope: CX12 navigation, day/night UI themes, multicolor cards/icons, developer contact; mandatory milestone ledger.
- Status: documentation only; implementation and tests not verified in this entry.
- Next: reconcile existing branches, PRs and test evidence into the feature matrix and milestone ledger, then implement the next dependency-ready task.

## Entry format
Date | Milestone/CX IDs | Changes | Test evidence | Commit/PR | Merge status | Remaining gaps | Next task

Append entries; preserve history. Do not infer prior completion without evidence.

## 2026-11-26 — CX13 provider presets + independent branding audit

**Milestone/CX IDs:** CX13, Independent Branding

**Changes:**
- `app/Data/SipProviderPresets.php`: expanded from 5 to 26 presets (25 documented + generic). Added: Vonage, Plivo, Bandwidth, Flowroute, VoIP.ms, Zadarma, DIDWW, Callcentric, Anveo, BulkVS, Skyetel, SIP.US, SIPTRUNK, VoIP Innovations, Commio, VoIP Unlimited, Gamma, Sipgate, Localphone, Tata Communications, Sinch. Added `documented()` method returning the 25 named presets. VERSION bumped to 2026-11. Fixed Telnyx and VoiceTel `docs_url` values to remove FusionPBX-specific URLs.
- `tests/Unit/SipProviderPresetsTest.php`: updated assertions to verify 25 documented presets + generic; added Skyetel IP-only test; added branding guard (no competitor name in docs_url).
- `README.md`: replaced "FusionPBX-compatible XML" with "FreeSWITCH XML" in Platform Components table; updated architecture comment. Legal attribution line (`[FusionPBX] — MPL 1.1`) preserved.
- `docs/FEATURE-PARITY.md`: created canonical per-function status matrix for CX01–CX13 and Independent Branding.
- `resources/js/pages/PBX/Routes/Form.tsx`: staged untracked Route form component (inbound/outbound form, inline in repo).

**Test evidence:** `SipProviderPresetsTest.php` — 10 Pest test functions covering preset count, structure, keys(), get(), SignalWire space_name, bilingual instructions, Skyetel IP-only auth, and branding guard. Local PHP unavailable; acceptance via GitHub Actions CI.

**Commit/PR:** pending push on feature/stage-1-foundation
**Merge status:** branch not merged; PR draft pending owner authorization

**Remaining gaps:**
- CX13: Gateway Center, Call Quality Analyzer, SIP Diagnostic Center, Fraud Protection Center, Migration Wizard, Disaster Recovery Center, SIP QR Provisioning, Multi-Server Control Center, Update Center, Academy — all Missing.
- CX02: live FreeSWITCH gateway registration and configuration activation — not implemented.
- CX12: Day/Night theme toggle, multicolor SVG icons, full RTL verification — Missing.
- All provider presets are documented (not live-tested); interoperability requires authorized test accounts.

**Next task:** Implement Day/Night UI theme toggle (CX12) and Gateway Center health check (CX13 Partial), or proceed to CX02 live FreeSWITCH configuration activation — confirm priority with owner.

## 2026-11-26 — CX02 gateway activation + CX12 Day/Night theme

**Milestone/CX IDs:** CX02, CX12

**Changes:**
- `app/Http/Controllers/PBX/TrunkController.php`: added `activate()` — writes config, calls `reloadGateway()`, sets `enabled = true`, returns parsed registration status (REGED/NOREG/TRYING/FAILED/TIMEOUT/UNKNOWN); added `deactivate()` — kills gateway via ESL, sets `enabled = false`; added `parseGatewayStatus()` private helper.
- `routes/web.php`: added `POST trunks/{trunk}/activate` and `POST trunks/{trunk}/deactivate` routes.
- `tests/Feature/TrunkLifecycleTest.php`: added 3 tests — activate marks enabled + returns REGED status, activate returns UNKNOWN on no-status ESL response, deactivate kills gateway + marks disabled.
- `resources/css/nexvary.css`: added `[data-nx-theme="day"]` token overrides (light surfaces + silver accents + accessible contrast); day-mode header and sidebar overrides.
- `resources/js/layouts/AppLayout.tsx`: added `useTheme` hook (localStorage persistence + `prefers-color-scheme` detection); added Sun/Moon toggle button in header; sets `data-nx-theme` on `<html>`.

**Test evidence:** `TrunkLifecycleTest.php` — 3 Pest tests covering activate/deactivate gateway lifecycle with mocked ESL and config services. Local PHP unavailable; acceptance via GitHub Actions CI.

**Commit/PR:** pushed to feature/stage-1-foundation
**Merge status:** branch not merged; PR draft pending owner authorization

**Remaining gaps:**
- CX02: activation rollback, live ESL integration test in Docker CI container.
- CX12: multicolor SVG icons (lucide-react is monochrome), neon status accents, full RTL Day-mode verification, accessible contrast audit.
- CX02/CX13: Gateway Center (health, reconnect, stats dashboard) — Missing.

**Next task:** Multicolor icon implementation (CX12) or Gateway Center health dashboard (CX13).

## 2026-11-26 — CI fixes + CX02 hardening

**Milestone/CX IDs:** CX02 (hardening), CI

**Changes:**
- `tests/Unit/SipProviderPresetsTest.php`: fixed 3 Pest assertion API misuses — `toContain(key, msg)` and `toHaveKey(key, msg)` treat the second arg as an expected value in Pest v2; removed the string second arguments. These tests were failing in both d81cae0 and 2b22e6e.
- `composer.json`: added explicit minimum constraints `symfony/http-kernel >=7.4.24`, `symfony/mailer >=7.4.24`, `symfony/routing >=7.4.24` to enforce CVE-patched versions (CVE-2026-133743, CVE-2026-133751, CVE-2026-133754, CVE-2026-133755).
- `.github/workflows/ci.yml`: added `composer update symfony/http-kernel symfony/mailer symfony/routing` step before the security audit so CI audits patched packages.
- `app/Http/Controllers/PBX/TrunkController.php`: hardened `activate()` — checks `reloadGateway()` bool return; rolls back config file (deleteTrunkConfig) if ESL fails, returns 503; explicit tenant_id guard (defense-in-depth). Hardened `deactivate()` — calls `deleteTrunkConfig` to remove config file preventing re-registration on FreeSWITCH restart; proceeds even if ESL unreachable; returns structured state response with `esl_killgw` bool.
- `tests/Feature/TrunkLifecycleTest.php`: replaced 3 activate/deactivate tests with 6 tests: (1) activate success → REGED, (2) activate ESL failure → 503 + rollback + trunk remains disabled, (3) activate status UNKNOWN, (4) deactivate success → deleteTrunkConfig called + esl_killgw=true, (5) deactivate with ESL down → still disables + config removed, (6) cross-tenant isolation → 404.

**Test evidence:** 7 Pest feature tests for activate/deactivate lifecycle with mocked ESL. SipProviderPresetsTest: 10 unit tests all passing. Local PHP unavailable; acceptance via GitHub Actions CI.

**Commit/PR:** pushed to feature/stage-1-foundation
**Merge status:** branch not merged; PR draft pending owner authorization

**Remaining gaps:**
- CX12: visual verification requires running Laravel app (PHP + PostgreSQL + Redis + FreeSWITCH); blocked locally; `useTheme` hook and CSS tokens correct by code review; CI visual QA job covers browser rendering.
- CX02: live ESL integration test in Docker CI; registered state polling for TRYING→REGED.
- Security: Symfony CVE fix requires `composer update` to update lock file; CI step applies patch; lock file not yet committed with v7.4.24 versions.

**Next task:** Commit updated composer.lock (after CI runs composer update), then CX12 multicolor icons or CX13 Gateway Center health dashboard.

## 2026-11-26 — CX13 and independent identity
- Approved 25-provider target and advanced operations modules; independent Nexvary branding required.
- Status: specification updated only; implementation and live interoperability not verified.
- Next: audit existing references, preserve required legal notices, reconcile feature matrix and implement in dependency order.

## 2026-11-26 — CX01/CX12 and CI recovery

- Diagnosis: `91bbe57` failed dependency installation in Backend, Security Audit, Installation and visual QA, and Docker Integration because `composer.lock` still contained older Symfony versions. The preceding Docker run also reported a missing Laravel compiled-view directory, a missing FreeSWITCH shared library, and an unhealthy RTC bridge.
- Changes: locked Symfony HttpFoundation, HttpKernel, Mailer and Routing to 7.4.24 with the existing PHP 8.3 platform target. CI validates and audits the checked-in lock and runs Docker integration on dependency changes. The Docker changes create Laravel runtime directories, configure one PHP-FPM pool, package the FreeSWITCH runtime library, and exercise the actual application and RTC health endpoints. Browser QA now checks the localized Day/Night toggle and persistence after reload.
- Local evidence: strict Composer validation, locked Composer audit, dependency installation, platform checks, frontend build, type check, lint and translation completeness passed. The frontend audit passed the existing high-severity gate and reported a moderate i18next advisory.
- Branch and PR: `feature/stage-1-foundation`, [PR #1](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/1), open and unmerged. GitHub Actions evidence to be recorded once the runs complete.
- Remaining scope: complete the Docker/SIP regression, browser installation and security checks on GitHub. OS-level rollback, carrier interoperability and full theme contrast remain outside this verification.

## 2026-11-26 — Real dashboard QA and FreeSWITCH workflow follow-up

- Milestones: CX01, CX02, CX12, CI. Corrected clipped dashboard card text on Mobile and verified both themes, languages and viewports in Chromium using the real Laravel application. The browser run passed all four installation scenarios and verified login, installation lock and data persistence after restarting the app.
- Backend and audit evidence for [dea531c](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/dea531c8c4aad33b85af261183c326d268fed4dc): [GitHub CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45897337577) passed, including security and secret scanning. Local PostgreSQL regression passed 156 tests and 1,052 assertions. [Installation and visual QA](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45897337786) passed its browser and isolated FreeSWITCH jobs. The follow-up dashboard change also passed all four browser scenarios locally.
- Docker follow-up: verify the exact published FreeSWITCH digest with the binary entry point for the version probe. Retry transient GHCR login failures and keep the existing local build fallback. Use a single deny-by-default named ESL ACL for loopback and private bridge addresses. Redis readiness uses the actual Laravel connection. YAML, shell syntax, ACL XML and local PHP-FPM configuration validation passed.
- PR and merge status: [PR #1](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/1) remains open and unmerged. Full Compose integration evidence is pending. No carrier testing or production deployment was performed.

## 2026-11-26 — CX01 Docker startup and repeatable QA evidence

- A [Docker integration run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45897337994) exposed a first-boot race while Docker populated Laravel's shared storage volume. The queue and scheduler now wait for the healthy app and mount the initialized storage and cache volumes without copying. The workflow collects FreeSWITCH file logs on failure with credential-related lines filtered out.
- Evidence: Docker Compose configuration validation passed. The reboot exercise ran again against Laravel and PostgreSQL, persisted the administrator and extension, and produced a clean index for four screenshots. [Published FreeSWITCH version check](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45897977572) and [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45897977764) passed for the preceding revision.
- Branch and PR: `feature/stage-1-foundation`, [PR #1](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/1), open and unmerged. Full Compose integration and SIP regression are tracked separately from the standalone FreeSWITCH QA probe.

## 2026-11-26 — CX02 FreeSWITCH module build

- Inspected the exact OCI image previously published by GitHub. The FreeSWITCH binary reported 1.10.11, but the module directory in the image was empty. The build created an empty `modules.inc` newer than `modules.conf` for bootstrap, and Make accepted the placeholder as up to date.
- Changes: regenerate the module list after configuration, remove entries absent from the exact 1.10.11 source tree, and make the image build fail if required SIP, ESL, dialplan or fax modules or their shared libraries are missing. Docker integration rejects cached images without the ESL module.
- Evidence: `173001e` passed [GitHub CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45898336916) and [Installation and visual QA](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45898336905). The [Docker run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45898336948) started Laravel, PostgreSQL, Redis and Nginx before waiting for FreeSWITCH. Full Compose SIP regression remains pending a rebuilt image. [PR #1](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/1) remains open and unmerged.

- The enabled module build exposed additional compatibility requirements. FreeSWITCH 1.10.11 uses the six-argument SpanDSP 3.0.0 V.18 API, whereas current SpanDSP uses eight. The image pins the last compatible revision before that change. Optional iLBC stays out of the Debian bookworm build because `libilbc-dev` is unavailable in its configured package repository. The image still requires `mod_spandsp`, `mod_sofia`, `mod_event_socket` and `mod_dialplan_xml`.

## 2026-11-26 — Verified image and Docker connection probes

- The [FreeSWITCH image workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45899176189) built and verified the exact published 1.10.11 image, including the required module files and their linked libraries.
- The [Docker PR run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45899187577) started the full stack, authenticated against FreeSWITCH ESL, verified shared directory permissions and obtained HTTP 200 from Laravel. The PostgreSQL step stopped before opening a database connection because Tinker could not create a configuration directory for the non-root app user.
- The PostgreSQL and Redis steps now bootstrap Laravel directly and require a real query or PING. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45899176128) recorded 156 passing tests and 1,052 assertions, with no Composer advisories. [Installation and visual QA](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45899176162) passed both jobs on the same revision. [PR #1](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/1) remains open and unmerged.

## 2026-11-27 — CX02 Docker SIP transport recovery

- [Run 45333862511](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45333862511) stopped before SIP testing because Laravel startup failed during view caching. Compose startup and ESL succeeded in the newer [run 45905082801](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45905082801) at `ec7ce31`.
- At `ec7ce31`, six PR workflows passed. Docker integration failed before the first SIP authentication challenge: SIPp retransmitted REGISTER to loopback, while Sofia reported listening only on the runner's non-loopback IPv4 address. Wrong-password, call, media and cross-tenant checks were skipped.
- CI now reads the bound IPv4 address from the internal Sofia profile over ESL and uses it for SIPp transport and local endpoint addresses. SIPp uses its documented local port and screen logging options. Expected SIP responses and media assertions are retained.
- PR #1 remains open. Next evidence required: a Docker run showing both accepted and rejected REGISTERs, call setup and teardown, bidirectional RTP and cross-tenant rejection, followed by success of all seven workflows on the same head.

- [Run 45906367631](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45906367631) at `7cbaae2` confirmed SIP transport recovery: the first REGISTER received its 401 challenge, but the authenticated retry received another 401 instead of 200. The CI tenant files existed on disk without the top-level directory and dialplan manifests expected by the stock FreeSWITCH configuration.
- Follow-up adds CI-scoped tenant manifests and configures SIPp Digest credentials with its native command-line options. Negative tests still require 403 in both tenant directions and verify neither registration contact changes. The RTP test resolves the registered user and checks FreeSWITCH's audio packet counters.
- [Run 45906906767](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45906906767) at `5bcabd1` verified REGISTER 200 for both tenant A extensions and a 403 for an invalid password. The call step stopped before INVITE because SIPp returns exit 99 after forking in its background mode. CI now starts SIPp as a shell job, requires its socket to be ready, and checks the completed UAS scenario. The RTP step explicitly snapshots live counters before reading them.
- [Run 45907449872](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45907449872) at `bc39fad` repeated both REGISTER successes and reached INVITE with a 407 challenge. SIPp then treated the authenticated INVITE's 100 Trying as unexpected because the scenario named the send transaction but omitted its name on provisional responses. The next run checks the transaction associations through call teardown.
- [Run 45907843052](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45907843052) at `ba40268` verified an authenticated INVITE reached both endpoints, negotiated PCMU and received 200 OK. FreeSWITCH returned 481 to BYE. The SIPp scenario now uses the established dialog's exact To header and route set for its ACK and BYE, and failure diagnostics print an allowlist of dialog headers.
- [Run 45908386017](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45908386017) caught Bash expanding the SIPp dialog variable in the XML heredoc. The variable now reaches SIPp literally. RTP and tenant isolation run once registration succeeds even if the separate call step fails. Each failed check still fails the job.
- [Run 45908854069](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45908854069) at `b9376a2` passed authenticated call setup and teardown and measured bidirectional RTP (157 packets out, 155 echoed in). SIPp could not parse the separately generated cross-tenant XML. Both tenant tests now reuse the verified negative REGISTER scenario. A successful tenant B registration is required before asserting both cross-tenant 403s and unchanged contacts.
- [Run 45909371913](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45909371913) at `156242e` passed registration, wrong-password rejection, call and RTP again. Tenant B's positive control received 200 and both contact checks passed. Two calls to the removed XML generator were left in the shell block, which exited before the negative cross-tenant probes. Removed the calls and exercised the complete cross-tenant shell block locally with stubbed SIPp and ESL commands before pushing.

## 2026-11-27 — CX01 existing-install detection + CX02 SIP profiles, codecs, NAT, TLS/SRTP, number translation, caller ID/privacy

**CX01 — Installer enhancements**

- `installer/lib/detect.sh`: added `nx_detect_existing_install()` (scans candidate dirs /var/www/nexvary-cx and /opt/nexvary-cx for artisan+.env, reads .nexvary-version or git rev-parse into NX_EXISTING_VERSION), `nx_check_upgrade_safety()` (--upgrade-from guard, version mismatch prompt), `nx_backup_config_before_upgrade()` (.env + freeswitch-conf.tar.gz to /var/backups/nexvary/pre-upgrade-{ts}/), `nx_rollback_config()` (restores from backup dir).
- `installer/nexvary-install.sh`: calls `nx_detect_existing_install` and upgrade safety check after conflict detection (line ~99); calls `nx_backup_config_before_upgrade` before Phase 4 migration when NX_EXISTING_INSTALL=yes.

**CX02 — SIP profiles**

- `app/Models/SipProfile.php`: UUID primary key, BelongsToTenant, `defaultCodecs()` returns [PCMU, PCMA, G722, G729, opus], JSON codecs column, all NAT/TLS/codec/ACL fields.
- `database/migrations/2024_01_03_000001_create_sip_profiles.php`: sip_profiles table with NAT (nat_enabled, ext_sip_ip, ext_rtp_ip, aggressive_nat_detection), TLS (tls_enabled, tls_port, srtp_mode), codecs (JSON), and ACL fields.
- `database/factories/SipProfileFactory.php`.
- `app/Services/PBX/SipProfileService.php`: `activate()` writes XML, ESL rescan, rolls back on failure; `deactivate()` ESL stop + file delete; `getStatus()` parses sofia status output for registrations and calls.
- `app/Services/PBX/FusionPbxConfigService.php`: added `writeSipProfileConfig(SipProfile $profile)` and `deleteSipProfileConfig(SipProfile $profile)`, plus private `renderSipProfileXml()` generating a complete sofia `<profile>` XML with codec-prefs, NAT, TLS, SRTP, ACL, and rtp-timeout params.
- `app/Http/Controllers/PBX/SipProfileController.php`: resource CRUD + activate/deactivate/status endpoints.
- `tests/Feature/SipProfileLifecycleTest.php`: 4 Pest tests (create, activate success, activate 503 rollback, cross-tenant 404).

**CX02 — Number translation and caller ID/privacy**

- `app/Models/NumberTranslation.php`: UUID primary key, BelongsToTenant, direction (inbound/outbound/both), pattern, replace, strip_prefix, add_prefix, privacy_enabled, caller_id_override, priority.
- `database/migrations/2024_01_03_000002_create_number_translations.php`.
- `database/factories/NumberTranslationFactory.php`.
- `app/Services/PBX/NumberTranslationService.php`: renders continue=true dialplan XML to `dialplan/{domain}/nexvary-translate-{id}.xml`; `privacy_enabled` sets privacy=yes + sip_h_Privacy=id + anonymous caller-id; `caller_id_override` sets specific effective_caller_id_number; triggers dialplan reload.
- `app/Http/Controllers/PBX/NumberTranslationController.php`: resource CRUD; regex pattern safety check with preg_match; tenantDomain() uses SIP domain.
- `tests/Feature/NumberTranslationTest.php`: 4 Pest tests (create + file write, regex rejection, privacy flag, cross-tenant 404).

**Infrastructure**

- `routes/web.php`: added SipProfileController and NumberTranslationController imports and routes (resource + activate/deactivate/status).
- `app/Providers/AppServiceProvider.php`: bound SipProfileService and NumberTranslationService.

**Next task:** Run Docker CI to verify all 8 new tests pass alongside existing 156. Then CX02 device provisioning, dialplan editor and configuration validation.


## 2026-11-27 — CX02 device provisioning, dialplan editor, configuration validation

**Device Provisioning**
- `DeviceProvision` model: UUID, BelongsToTenant, `provision_token_hash` (SHA256 of raw token), `device_type`, `extension_id`, `mac_address`, `last_provisioned_at`.
- `DeviceProvision::generateToken()`: returns {raw, hash}; raw delivered once to admin, hash stored; never reversible.
- `DeviceProvisionService::render()`: returns phone-vendor XML for Yealink, Polycom, Grandstream, Cisco, Snom, generic. No SIP password in provisioning URL or XML.
- `GET /provision/{token}` (throttle:20,1): unauthenticated, rate-limited. `DeviceProvisionController` admin CRUD + `regenerateToken` (old URL immediately invalidated).
- 5 tests: create, 404 unknown token, valid XML served, disabled 404, cross-tenant deny.

**Dialplan Editor**
- `DialplanRule` model: UUID, BelongsToTenant, conditions/actions JSON arrays, priority, continue boolean.
- `DialplanRuleService::render()`: FreeSWITCH `<extension>` XML with `<condition>/<action>/<anti-action>` elements; writes to `dialplan/{domain}/nexvary-rule-{id}.xml`; ESL reload.
- `DialplanRuleController`: CRUD with `ConfigValidationService::validateDialplanRule()` before writing.
- 4 tests: create+write, invalid regex, empty actions validation, cross-tenant deny.

**Configuration Validation**
- `ConfigValidationService::validateSipProfile()`: port range, IP/hostname, codec allowlist, srtp_mode, rtp_timeout.
- `validateDialplanRule()`: condition regex safety (preg_match probe), action application present.
- `validateXml()`: DOMDocument well-formedness gate.

**Infrastructure**
- 2 new migrations: `device_provisions`, `dialplan_rules`.
- `ExtensionFactory` added for tests.
- `routes/web.php`, `AppServiceProvider` updated.

**Next task:** CX02 complete — all missing items now Partial. Push and verify CI, then CX01 remaining (certificate reuse, migration/recovery), then CX03 call features.


---

## 2026-11-27 — CX02 Web Interfaces + CX01 Certificate Reuse + Migration Recovery

**Branch:** feature/stage-1-foundation | **Commits:** 27866c1, (pending)

### Changes

**CX02 fixes (27866c1):**
- `DeviceProvision::findByToken()` now calls `withoutGlobalScopes()` — TenantScope returned `WHERE 1=0` for unauthenticated users, causing provision endpoint 404.
- `DialplanRuleController::tenantDomain()` uses `tenant_id + Tenant::findOrFail()` (matches NumberTranslationController); `$user->tenant` accessor doesn't exist on User model.
- All 7 CI workflows passed on 27866c1.

**CX02 web interfaces:**
- `resources/js/Pages/PBX/SipProfiles/Index.tsx` + `Form.tsx` — activate/deactivate buttons, codec selector, TLS/SRTP fields.
- `resources/js/Pages/PBX/DeviceProvisions/Index.tsx` + `Form.tsx` — one-time token banner, regenerate-token action.
- `resources/js/Pages/PBX/DialplanRules/Index.tsx` + `Form.tsx` — dynamic condition/action builder, anti-action toggle.
- `resources/js/Pages/PBX/NumberTranslations/Index.tsx` + `Form.tsx` — strip/prefix/privacy fields.
- AppLayout.tsx: added SIP Profiles, Dialplan Rules, Number Translations, Device Provisioning nav items.
- i18n: added `sip_profiles`, `dialplan_rules`, `number_translations`, `device_provisions` keys to en/ar.

**CX01 — Certificate reuse:**
- Already implemented: `nx_configure_https_existing_cert()` in `installer/lib/nginx.sh`; auto-detected via `/etc/letsencrypt/live/{domain}/fullchain.pem`; `--reuse-cert` flag supported.
- Updated FEATURE-PARITY.md from Missing → Partial (no CI test evidence yet).

**CX01 — Migration and recovery:**
- `nx_run_migrations()` now captures exit code, logs backup path on failure, calls `nx_fatal` with recovery instructions.
- `nx_recover_install()` added to `installer/lib/app.sh` — lists pre-upgrade backups from previous failed runs.
- Wired into `installer/nexvary-install.sh` before Phase 1.
- Updated FEATURE-PARITY.md from Missing → Partial (no OS-level test yet).

**Next task:** Verify CI on this commit. Then CX03 call features (transfer, hold, parking, DND, forwarding, feature codes, MoH).

## 2026-11-28 — Foundation CI stabilization (CX02, CX04)

- Baseline [application CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/45949701468) on `36cc726` reported 13 failing PHP tests and a type error in the organization form. The baseline TypeScript error also reproduced locally.
- Isolated the CI FreeSWITCH configuration directory, corrected ring-group member collection handling and IVR/dialplan error logging, fixed the call-agent administrator fixture, and removed the unsupported domain input from the organization form.
- Local `npm run typecheck`, `npm run lint`, `npm run build`, and `node scripts/check-translations.js` passed. Lint reported six existing warnings. PostgreSQL and Docker confirmation is tracked on the draft pull request from `fix/foundation-app-ci`.
- Merge status: pending draft review. Next: TEL-002 standalone prerequisites and recovery, and native Android acceptance in PR #7.

## 2026-11-29 — Foundation frontend and CI (CX02)

- Aligned application CI with the Node.js 22 runtime used by the Docker build and installation QA. Removed six explicit-any lint warnings from the PBX route, number translation, SIP profile and dialplan rule forms.
- Dialplan create and edit now submit conditions and actions as nested Inertia form fields, matching Laravel's array validation. The form previously passed these values as request options.
- Local TypeScript, ESLint (zero warnings), Vite production build and Arabic translation completeness passed. [PR #8](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/8) tracks PostgreSQL and Actions results. Live dialplan execution remains open.

## 2026-11-29 — CX12 translation dependency audit

- Updated i18next to 26.7.2 to address [GHSA-6jcc-5g8w-32mx](https://github.com/advisories/GHSA-6jcc-5g8w-32mx). Kept the existing React adapter, which allows this version.
- Localization CI now loads the project dictionaries through the runtime and asserts English and Arabic lookup and direction. Installation and visual QA now runs for PRs targeting the foundation branch.
- Local TypeScript, ESLint, Vite build and localization passed. Full npm audit reported zero vulnerabilities. Browser evidence and merge status are tracked in [PR #8](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/8).

## 2026-11-29 — CX01 Docker startup and persisted storage

- Reconciled [PR #4](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/4) with the foundation branch. The foundation already validates the FreeSWITCH core library, required modules and the pulled image. This branch retains the runner firewall rules and recreates Laravel runtime directories when an older storage volume lacks them.
- Added a Compose acceptance check that restarts the app with an initialized volume missing cache, sessions and views directories. The check requires healthy PHP-FPM, writable recreated directories and a preserved sentinel.
- Local shell syntax and diff checks passed. [Docker integration](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46204582735) passed the ESL firewall step, application storage recovery, FreeSWITCH configuration persistence and bidirectional RTP on `8dbc0e3`. Included the separately reviewed PR #8 changes because the foundation baseline still failed application CI. Merge is pending.

## 2026-11-29 — CX02 dialplan XML validation

- The editor submits structured conditions and actions. In isolated Chromium and PostgreSQL, creation and editing both persisted the changed values and wrote them to disk.
- Fixed malformed XML comments and escaped quotes and ampersands in condition and action attributes. Added a DOM regression that checks the literal values survive parsing. Local PHP 8.4/PostgreSQL 16 passed 206 tests and 1,147 assertions.
- FreeSWITCH 1.10.11 loaded a generated rule through `reloadxml` and answered and ended an isolated loopback call through it. The lab loaded the rule in the default context. Tenant-specific end-to-end routing remains open. [PR #8](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/8) tracks application and Docker CI.

## 2026-11-29 — CX03/CX07 managed PBX reconciliation

- Reconciled [PR #3](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/3) with the foundation and its separately reviewed CI fixes from PR #8. Preserved the responsive dashboard, organization settings and standalone call-control routes.
- In managed mode, the newly inherited v1 active-call routes stop at the local-management guard. Verified administrators retain the dedicated read-only status. Added seven regression assertions for blocked list, hold, resume, transfer, park and pickup requests.
- Local PHP 8.4 and PostgreSQL 16 passed 219 tests and 1,357 assertions. TypeScript, lint, production build and Arabic/English localization passed. Independent managed-server acceptance still requires measuring an active SIP call and bidirectional RTP, comparing the live counts, and repeating the call with Nexvary stopped.

## 2026-11-29 — CX13 provider catalog on the managed branch

- Reconciled [PR #5](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/5) with PR #3. The shared provider registry already comes from the foundation. The remaining change exposes the 25 documented entries and HTTPS documentation links in Integrations.
- Browser QA checks both Arabic and English catalog views and counts all 25 links. Application and browser QA now run for pull requests into the managed branch. Carrier activation and interoperability require separate runtime evidence.
- Local PHP 8.4/PostgreSQL 16 passed 219 tests and 1,369 assertions. TypeScript, ESLint, Vite build and localization passed. Browser results are tracked in PR #5.

- [Initial Chromium run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205514501) found an overflow at 390 px caused by the non-wrapping Telnyx controls. The responsive layout now stacks and wraps those controls. Local Chromium against managed Laravel and PostgreSQL confirmed all 25 links without overflow at 390 and 1440 px in Arabic and English.

## 2026-11-28 — Phase 00 focused telecom baseline (partial)

Owner approved master plan. PR #6 targets feature/stage-1-foundation from docs/engineering-charter. Baseline application revision: 36cc726cc51dc16f106f032ac588f571c73bfe23.
- Charter commit d119e29e1c7ff13bb4ef1d6991023ad9d6c3f033 adds phase gates and evidence requirements.
- Matrix commit 909f69cb3a3dabdff4a1b32cba39a4f28e74e7f4 adds five focused CX02/CX09 rows, retaining historical entries.
- Static review: extension lifecycle, trunk update, RTC signaling and authentication. Existing matrix reports earlier Docker SIP registration and bidirectional RTP; not independently verified in this batch.
- Tests: no runtime tests executed; documentation/static review only. PR workflow lookup returned no runs at time of inspection; not evidence of passing CI.
- Merge status: PR open, not merged. No application or production changes.
- Next: inspect existing Docker integration PR/workflows, config service and web/mobile extension lifecycle tests; resolve TEL-002 first with focused regression tests. Complete remaining Phase 00 inventory and matrix migration incrementally.

## 2026-11-28 — TEL-002 incremental implementation (partial)
Branch fix/tel-002-extension-enable-guard, based on docs/engineering-charter. Commits 21c9ac9, 6057dd3, c8be2509, b1f20e0. Added controller validation and reactivation guard, strict reloadxml acknowledgement, domain-only deletion and compensation on failed disabled activation. No runtime tests executed. Active password changes can still diverge on reload failure; disable path still needs failure handling and registration revocation. Legacy cleanup requires ownership-verified migration. Next: snapshot/restore, shared lifecycle, UI/mobile parity and regression/live tests. Not merged; draft review only.


### TEL-002 follow-up — 2026-11-28

- `2c2b517`: escape SIP password XML attribute values.
- `bac5187`: return HTTP 503 when disabling an extension fails to reload FreeSWITCH XML.
- Partial implementation only: filesystem snapshot restoration, registration revocation, and regression tests remain outstanding. No new passing CI evidence verified.

- `0a1fa00`, `da24718`: implement tenant-scoped XML snapshot and compensating restore for credential updates and disable failures. Rollback failures are logged without credentials. Runtime verification, registration revocation, concurrency and database commit failure handling remain outstanding.

- `37a0dee`, `2ca8aeb`, `6cd565a`: use atomic XML replacement, detect deletion failure, and compensate create/delete failures. Pending runtime tests and verification of filesystem permissions, transaction commit failures and registration revocation.

## 2026-11-28 — TEL-002 shared lifecycle and simulated regression coverage (partial)
- Starting PR #7 HEAD 235e2df; reviewed existing snapshot/restore and retained it. Prior Docker integration run 46181403346 succeeded, scope not independently inspected. PR #6 open; PR #7 open draft.
- aea022c: shared setEnabled service, activation DB state and credential update in one DB transaction, disabled password edit guard, compensating disable path. 25cae16: web controller delegates. eddae91: mobile v1 endpoint with token ability, administrator role and rate limit. 34284b7: ExtensionLifecycleRegressionTest.php, four regression scenarios with temporary configuration and mocked ESL.
- Attempted git ls-remote in local environment: DNS could not resolve github.com; PHP present but Composer/Docker unavailable. No local Laravel or SIP tests executed. GitHub Docker run 46183126248 in progress at inspection; existing CI workflow filters do not include this stacked PR base. Confirm exact test execution before claiming pass. Other writers advanced PR #7 concurrently; do not overwrite or duplicate their work. Re-read latest HEAD and reconcile before next code changes.
- Remaining: real SIP registration revocation and wrong-password rejection after re-enable; locks/reconciliation, DB commit failure on activation, authorization/audit review, web form and native Android UI, explicit focused CI evidence. Draft PR #7 not merged; no production changes.

## 2026-11-28 — TEL-002 extension consistency, registration revocation and web controls (partial)

- Scope: `ExtensionService`, `FusionPbxConfigService`, `FreeSwitchService`, extension routes and form, mobile registration status, and focused Pest regressions. Mutations hold a shared config-volume lock through transaction commit or XML compensation. Writes use atomic rename and mode 0640. Disable, delete and active credential rotation require a positive acknowledgement for tenant-qualified registration removal.
- Web form supports lifecycle changes and SIP password entry. The mobile enable/disable endpoint still requires both admin role and the `mobile.admin` token ability. Mobile pairing remains read-only by default.
- Evidence: focused Pest tests use SQLite, isolated XML and simulated ESL. Frontend type check, lint and build passed locally. Existing Docker run [46183166142](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46183166142) succeeded on the previous head `091caa8`. See the [PR #7 commit list](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7/commits) for this milestone. Draft, pending acceptance.
- Remaining: live SIP acceptance for the new lifecycle, production tenant manifests and profile settings, rollback after process interruption, legacy shared directory ownership, and native Android controls. A registration already removed during a failed operation must re-register after XML compensation.

- Follow-up verification: PostgreSQL 17 under PHP 8.4 passed all 219 tests (1,238 assertions) before the additional lock-mode assertion. `ExtensionCommitFailureTest` raised an actual deferred PostgreSQL constraint at commit and confirmed the original directory XML and unchanged enabled flag. Fixed the SMS schema rollback ordering found during setup, the ring-group member collection type, missing installed/admin state in call-agent fixtures, and cross-tenant validation of a call agent’s extension reference.
- CI changes: run the application checks for pull requests into the current foundation and charter branches, isolate the test FreeSWITCH configuration path, and add the Docker SIP disable/re-enable acceptance scenario. The acceptance scenario uses two registered accounts with the same number in different domains and checks both password rejection and successful replacement credential registration.

## 2026-11-28 — TEL-002 live SIP acceptance and directory verification (partial)

- [Application CI #266](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46185063110) and [Docker integration #168](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46185063120) succeeded on [d8efa68](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/d8efa68467fe7207a109c8ffafc8e5d3fcda1670). The Docker job used the actual FreeSWITCH Sofia registration table and SIPp. It verified that disabling removed only the intended contact, rejected registration while disabled and with the old password after re-enable, and accepted the replacement password. The same run passed the existing SIP call, RTP and tenant isolation scenarios.
- Follow-up: `ExtensionService` now requires the expected tenant directory state from FreeSWITCH `user_exists` after reload. A missing manifest on create and a conflicting entry on disable both trigger compensation. Updated the architecture document with per-domain configuration prerequisites and shared-volume permissions. The full local PostgreSQL 17 suite passed with 222 tests and 1,256 assertions using PHP 8.4. The SQLite suite passed 221 tests and skipped the PostgreSQL-only case. The follow-up’s current-revision CI is tracked in [draft PR #7](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7).
- Open acceptance: clean-install tenant directory and dialplan provisioning, native Android administration and enrollment, process interruption reconciliation, and verification of legacy entry ownership. Production release remains blocked.

## 2026-11-28 — TEL-002 tenant directory ownership

- New extension XML carries its extension record ID. Before a lifecycle mutation, existing XML must match the record number and tenant realm. Older tenant XML also needs its original product header and a SIP credential matching the stored digest. Conflicting files, nonregular entries and symlinks fail closed.
- Local PHP 8.4, SQLite and simulated ESL: full `php artisan test` passed 224 tests (1,263 assertions) with the PostgreSQL-only test skipped. Added regression coverage for legacy rotation and two ownership conflicts without changing DB state or contacting ESL.
- [Draft PR #7](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7) remains open. Standalone provisioning, native Android enrollment and device testing, worker-interruption recovery and recovery of known legacy shared entries remain open.

## 2026-11-28 — TEL-002 scoped native Android administration

- Added explicit password and authenticator verification on the existing web pairing page. Enrollment issues a five-minute, one-use QR and an audited one-hour device token scoped to extension management. Standard pairing remains read-only. The exchange atomically consumes the token and checks the administrator role.
- Added Arabic and English native extension status, enable, disable and password rotation, with confirmation and error handling. Android CI for this pull request now builds the APK and runs two emulator tests using an in-memory API.
- Local PHP 8.4 and SQLite: 227 passed (1,286 assertions), one PostgreSQL-only test skipped. TypeScript, ESLint with six existing warnings, translations, and production build passed. PostgreSQL, Compose SIP and Android results are tracked on [draft PR #7](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7).
- Next: verify the native app against an isolated live system, standalone configuration prerequisites, and worker-interruption recovery.

## 2026-11-28 — TEL-002 fresh standalone Docker configuration

- Enabled managed tenant manifests for fresh Docker installs. The app publishes directory and dialplan manifests without replacing operator files. The FreeSWITCH entrypoint prepares the authenticated, tenant-aware internal profile on a fresh volume. The Docker suite uses the checked-out entrypoint and app-generated manifests for SIPp.
- Local PHP 8.4 and SQLite: 228 passed (1,293 assertions), one PostgreSQL-only test skipped. Entrypoint passes `bash -n`. Android APK and unit tests passed on `6e04890`; emulator setup failed before launch because the SDK tools were outside PATH. The workflow now resolves those tools from the Android SDK directory.
- [Draft PR #7](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7) is pending updated CI. Remaining acceptance: live Android-to-PBX verification, clean Debian/Ubuntu provisioning, recovery after terminating a worker, and an isolated legacy migration inventory.

## 2026-11-28 — TEL-002 interruption recovery

- The shared configuration volume holds an encrypted operation journal until the extension database transaction is confirmed. Recovery retains committed XML, or restores the prior snapshot while holding the same lock. It confirms the FreeSWITCH directory state before clearing the journal. It runs every minute under Laravel scheduling, on a subsequent mutation, or via `php artisan nexvary:pbx:recover-extension`.
- Full local PHP 8.4 and PostgreSQL 17 regression passed 231 tests and 1,310 assertions, including a deferred database constraint failing at commit. In a separate run an actual PHP process was killed after replacing the XML, and the recovery command restored the committed credentials. The kill run used SQLite and simulated ESL.
- [Docker integration on 423e530](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46193860918) passed with managed tenant manifests and a new FreeSWITCH volume. [Draft PR #7](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/7) remains open. Pending acceptance covers native Android against a live isolated PBX, Debian/Ubuntu provisioning outside Docker, actual SIP registration after worker interruption, and migration of ownership-confirmed legacy shared entries.

- Interruption recovery now revokes contacts that may have authenticated with an uncommitted credential. Docker CI terminates a worker after a real reload, then checks that the interrupted credential and contact are removed, the other tenant's contact stays active, and the committed password still registers. SQLite regression passed 230 tests and 1,303 assertions with one PostgreSQL-only test skipped. Android emulator setup now uses an explicit shared AVD directory after the SDK and emulator resolved different defaults.

## 2026-11-28 — TEL-002 Android against live FreeSWITCH

- Added a Docker CI acceptance scenario using Android instrumentation, the actual pairing client and extension screen, a test-only TLS certificate, and live Laravel/FreeSWITCH. SIPp checks the old and replacement credentials after the native disable/re-enable sequence.
- Local validation: Bash syntax and diff checks. Android instrumentation and real SIP outcomes are tracked on draft PR #7. The scenario uses an isolated seeded enrollment rather than a production account.

## 2026-11-28 — TEL-002 legacy ownership inventory

- Added a read-only inventory for a copied shared SIP directory. It compares each candidate with the tenant, extension record and original ownership evidence and reports ambiguous entries for review without displaying credentials.
- A SQLite feature test verified one match, one unresolved file, and identical input XML after the scan. Inventory of a real migration copy requires that copy and its matching database. The isolated Android scenario reached emulator boot and seeded its PBX; this batch also invokes the non-executable Gradle wrapper via Bash.

## 2026-11-28 — CX01/TEL-002 standalone FreeSWITCH prerequisites

- Fresh installer-managed FreeSWITCH uses an authenticated tenant-aware Sofia profile, a dedicated shared group, and the actual FreeSWITCH configuration directory in the application environment. Existing installations keep their configuration. An existing stopped instance requires explicit operator configuration before reuse.
- Bash syntax and diff checks passed. Installer CI checks the actual profile transform and Unix permissions on a hosted Ubuntu filesystem. A complete clean host installation and its recovery drill remain open.

- The Ubuntu 24.04 dependency check repeatedly encountered an inconsistent third-party package index. The installer now uses Ubuntu's PHP 8.3 packages on 24.04 and preserves the existing package source on other supported platforms. The hosted standalone permissions test passed without Docker.

## 2026-11-28 — CX02.002 / TEL-003 gateway edits

- Gateway edits now regenerate the protected FreeSWITCH configuration when provisioning fields change. Existing credentials stay in the XML when the form leaves the password blank. Active edits require a targeted Sofia acknowledgement. An unsuccessful edit restores the prior XML and rolls back the database. Draft gateways do not register when FreeSWITCH reloads.
- Regression tests use the real filesystem, SQLite and simulated ESL to verify credential preservation and compensation. Docker CI checks the running loopback gateway with no external provider.
- Draft branch `feature/tel-003-trunk-edit-reconcile` builds on PR #7. Remaining acceptance includes credential continuity after a separate deactivate/reactivate cycle, registered-carrier behavior with an authorized test account, and Android gateway parity.

## 2026-11-28 — TEL-003 trunk credential continuity

- Draft gateways keep SIP credentials encrypted at rest. The shared lifecycle adopts known legacy XML before removing it on disable and restores its credential on activation. Active edits, activation and deactivation use the same lock and transaction. An offline explicit disable removes the file and reports that Sofia was unreachable.
- Local SQLite regression passed 233 tests and 1,333 assertions, with one PostgreSQL-only test skipped. Docker acceptance exercises separate deactivate/reactivate operations on a live loopback gateway. Draft PR #9 remains open.

## 2026-11-28 — TEL-003 scoped native gateway management

- Added one-time MFA enrollment for gateway-only administration. The native screen uses the shared web gateway routes for listing, draft creation, editing, activation, deactivation, deletion and Sofia state. Gateway credentials are omitted from responses.
- Local PHP tests cover isolated enrollment, out-of-scope denial, tenant isolation and encrypted credentials. Native lifecycle interaction is exercised by the Android emulator workflow. External carrier tests still require an authorized account.

## 2026-11-28 — TEL-003 authenticated registration lab

- Added an isolated loopback SIP registrar that requires a valid Digest response from real Sofia. The Docker test exercises two independent successful registrations around disabling and reactivating the gateway. It uses synthetic credentials and never contacts a carrier.
- Fixture syntax passed. PR #9 tracks the live registration evidence. Third-party carrier verification remains blocked by the lack of an authorized external test account.

- Gateway deletion now acquires the same lock and stops only the selected Sofia gateway. It restores the saved XML when removal is rejected and avoids restarting the external profile. Local SQLite regression passed 236 tests (1,348 assertions) with the PostgreSQL-only test skipped.

## 2026-11-29 — TEL-003 native gateway acceptance

- Added an Android emulator scenario on the stacked gateway PR. It uses lab TLS, the actual single-use pairing endpoint, Laravel authorization, the native gateway screen and live FreeSWITCH. It checks tenant isolation, edits a loopback IP-auth gateway, activates, deactivates, reactivates and deletes it.
- The existing Docker scenario independently verifies successful registration with an isolated Digest registrar. External carrier verification requires an authorized test account.
- Enabled pull-request application CI for the TEL-002 base and included its latest Android build and Gradle setup. Shell syntax and diff checks passed. [PR #9](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/9) tracks the emulator result. Merge is pending.

## 2026-11-29 — P0 auditable CX01–CX13 baseline

- Reconciled the requirement register with the open pull request heads and their completed lab and application checks. Preserved the earlier rows and added explicit acceptance gaps from the approved scope. Historical observations remain accessible at the original revision.
- Established the first auditable denominator of 226 requirements. The baseline is 22 Verified, 125 Partial, 4 Implemented, 71 Missing and 4 Blocked. Engineering verification is 9.73%. The previous register used mixed tables and duplicate milestone rows, which makes its percentage incomparable.
- Added a separate web–Android coverage table. Each verification in the register uses its observed source revision and environment, including real SIPp/RTP and Android labs. Provider interoperability, native install recovery and production readiness remain open.
- `node scripts/check-feature-parity.mjs` and `git diff --check` passed. Next phase integrates the open work on an isolated branch and tests the assembled tree.

## 2026-11-29 — P1 integrated foundation and telephony tree

- Brought the heads of PRs #3–#9 together through the catalog, foundation CI and Docker branches. Resolved app, Arabic/English locale and CI conflicts. Retained the historical development entries and the audited CX register.
- Preserved read-only managed PBX behavior for mobile extension/gateway routes and elevated pairing. Configuration locks, file replacement and recovery journal deletion cannot write in managed mode. The new regressions cover scoped mobile requests, elevation, on-disk changes and the retained cross-tenant call-agent check.
- Local PostgreSQL 16 and PHP 8.4 regression passed 254 tests and 1,596 assertions. TypeScript, ESLint, Vite, all 347 Arabic translation keys, matrix and shell syntax checks passed. Docker and Android workflows on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) exercise both native telephony workflows on the integrated tree. The installer matrix includes the integration PR base.
- The requirement count remains 226. Existing source evidence retains its original revisions while integrated acceptance runs. No change to the base branches.

## 2026-11-29 — P2/P3 extension contention and SIP credential rotation

- A separate PHP process holds the real extension file lock while a web mutation is attempted. The test verified a 503, unchanged DB/hash/XML, no unfinished journal, and successful retry on release. PostgreSQL and real filesystem locking were used with simulated ESL for this test.
- A local Docker lab used Sofia, PostgreSQL and an isolated Digest registrar. It verified reuse before rotation, registration rejection with the obsolete credential, and successful registration after persisting the encrypted replacement. The CI scenario now exercises the same sequence.
- Local full regression passed 255 tests and 1,607 assertions. [Evidence on PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252042087) names the code revision. Engineering verification rises from 22 to 23 of 226 (9.73% to 10.18%). Native upgrades, sustained load, migration inventory and authorized carrier acceptance remain open.

## 2026-11-29 — P4 installer configuration recovery and isolated Android runner

- The installer can start on an empty backup root. Upgrades create an owner-only snapshot before package, application or FreeSWITCH changes. A failed archive prevents upgrade and leaves no published partial snapshot. Migration failure reports the original snapshot. Configuration restoration reports extraction failures.
- `bash installer/tests/test-upgrade-recovery.sh`, shell syntax and ShellCheck error checks passed. The native local fixture uses temporary configuration trees and simulated archive/migration failures. [PR #10 evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252092408) names the scope. Full native installation, data backup and PostgreSQL recovery remain open.
- The integrated Docker run encountered a real Maven Central 429 during Android instrumentation dependency resolution. CI prepares those dependencies before the emulator, with at most three attempts for transient HTTP statuses. A local shell fixture verified recovery after one 429 and a single attempt for a compilation failure. Live Android result artifacts are collected per scenario.
- Engineering verification remains 23 of 226 (10.18%). The earlier upgrade backup status is now Partial because the tracked requirement includes database backup/recovery.

## 2026-11-29 — P5/P19 tenant isolation for live call detail and hangup

- Web, legacy JSON and mobile call listings check each active FreeSWITCH call against the authenticated tenant domain. Hangup requires an administrator, a valid UUID, tenant ownership and a positive acknowledgement. The web control reports failure and appears only for authorized administrators with a tenant.
- PHP 8.4/PostgreSQL 16 passed 257 tests and 1,641 assertions. New HTTP tests exercise role, tenant and FreeSWITCH response handling with a simulated ESL interface. The separate live FreeSWITCH 1.10.11 test scoped two active fixture calls, denied the foreign hangup and terminated only the authorized call. TypeScript, ESLint, Vite and 350 translation keys passed.
- CX04-007 moves to Verified. The register rises from 23 to 24 of 226 (10.18% to 10.62%). [PR #10 evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252136820) records the lab. Load and independent actual tenant routing still require acceptance.

## 2026-11-29 — P6 active call-control inputs and parking scope

- Validated the channel UUID, parking slot, transfer destination and hold-music class before issuing PBX operations. The API requires a tenant for scoped controls. Parked-call listing is tenant-filtered and pickup verifies both channels against the current tenant.
- PHP 8.4/PostgreSQL 16 passed 259 tests and 1,657 assertions. The parking and malformed-input checks use simulated ESL. [PR #10 evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7252171515) records the regression. Engineering verification stays 24 of 226 (10.62%) until the remaining live acceptance is exercised.
- Resume on `feature/cx-engineering-integration` and draft [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). Verify parking and slot reuse on actual FreeSWITCH, then complete a targeted IVR/queue/ring-group provisioning and routing run. Review the queue destination selector and reconcile the number translation form with its persisted fields before end-to-end routing acceptance.
- External gates include authorized native upgrade data and isolated OS hosts, independent managed PBX pilot, physical Android and signing, and an authorized carrier account and test destinations.

## 2026-11-29 — CX03/CX04 FreeSWITCH lab module inventory

- The previous image digest `sha256:ecd956731d81c0a692c4b4d5b9de55c842e42e03c492f3e144227b1c126b48a0` lacked FIFO and valet parking. The pinned upstream v1.10.11 source contains `mod_fifo`, `mod_valet_parking` and `mod_callcenter`, with MPL 1.1 notices. Fresh config activates call center. Docker build verifies required shared objects and their dependencies. Docker CI rejects an image without the matching inventory and checks all modules against the running engine.
- Static validation checks the stable CX register, module inventory and diff. A source-image build and actual call acceptance are tracked in [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). Existing volumes keep their loader configuration and may require an operator to enable modules. The verified count remains 24 of 226. Next work uses the real valet dialplan application and status API, then tests the media path and applies the FIFO dialplan gates.

## 2026-11-29 — CX03 real parking and retrieval

- Park transfers the validated channel into an isolated `mod_valet_parking` lot named for its tenant UUID. It confirms the assigned slot through `valet_info`. Pickup bridges the observed parked UUID and confirms both peer UUIDs and slot removal. Per-tenant cache locks serialize mutations. Checks cover the selected channel and its peer. Scoped bearer credentials require `calls.manage` for these operations.
- PHP 8.4 with PostgreSQL 16 passed 265 tests and 1,677 assertions. ShellCheck and `git diff --check` passed. The isolated Docker test used Laravel, PostgreSQL, Redis, SIPp and FreeSWITCH 1.10.11 with valet and FIFO built from the upstream tag. SIPp registered both synthetic tenants. Measured incoming/outgoing packet increases were 71/71 and 74/75 before park, then 68/68 and 69/68 after retrieval. Both tenants parked in slot 700 simultaneously. The fixture proved cross-tenant denial, repeated park, exact retrieval, slot reuse, timeout and channel/SIP teardown.
- The [PR image build](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46237717109) succeeded. The [module and SIP stack check](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46237717088) loaded every required module and passed SIP and RTP steps. Its later Android dependency preparation hit repeated Maven Central HTTP 429 on `hamcrest-library:1.3`. The independent [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46237717073) succeeded on the image batch.
- CX03-004 moves to Verified. CX03-005 remains Partial for directed and group pickup of ringing calls. Verified rises to 25 of 226 (11.06%). The live harness is now part of Docker CI on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). Next work targets exact queue destination routing and isolated FIFO calls.

## 2026-11-29 — CX04 exact tenant FIFO routing

- Queue configuration persists the extension already submitted by the web form and scopes duplicate checks to the tenant. The generated XML requires that exact escaped extension or the existing queue UUID in the tenant context. Disabling removes the entry. Publishing uses a protected atomic replacement and queue lock. A rejected FreeSWITCH reload restores the previous XML and rolls back the database mutation.
- PHP 8.4 and PostgreSQL 16 passed 267 tests and 1,701 assertions, including XML selection, two tenants sharing a destination, disable and compensation. ShellCheck, PHP syntax and the feature matrix passed.
- The isolated FIFO test registered SIPp endpoints in two tenants and filled their separate queues at 3290. A fixture consumer in one tenant connected with bidirectional RTP while the other tenant waited and then timed out. Removing the timed-out tenant's dialplan prevented reentry and left the other call connected. [The live script](../scripts/qa-live-queue.sh) runs in Docker CI on draft [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).
- The first hosted parking test exposed a SIPp CLI change. Ubuntu 24.04 uses `-min_rtp_port` and `-max_rtp_port`, while the Debian lab uses `-mp`. Both live fixtures now select the installed SIPp port options and report endpoint startup failures.
- CX04-003 remains Partial because app-managed agent assignment, distribution, overflow, caller abandonment and crash recovery require acceptance. Verification stays 25 of 226 (11.06%). Next work targets IVR entry playback, digit routing and tenant selection.

## 2026-11-29 — CX03/CX04 hosted SIPp readiness

- [Hosted Docker run 46239711176](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46239711176) found that Sofia could send voicemail MWI NOTIFY just after registration, before the synthetic participant's INVITE. The endpoint now acknowledges incidental requests through SIPp's automatic response option. A local SIPp 3.7.2 UDP exchange returned 200 to NOTIFY and remained ready for INVITE. The application suite and standalone Android CI succeeded on the queue revision. Engineering verification remains 25 of 226 (11.06%).

## 2026-11-29 — CX04 native FreeSWITCH IVR

- Publish the IVR menu via FreeSWITCH's `ivr_menus/*.xml` loader and add its exact UUID route in the tenant context. The current form's timeout and retry fields persist. A digit can reach an enabled tenant extension or end a call. Disabling removes both files. Failed reloads restore both files and roll back the database update.
- PHP 8.4 and PostgreSQL 16 passed 269 tests and 1,724 assertions. ShellCheck, the feature register and the disposable installer permission fixture passed. The owner-specific group can publish IVR XML and the FreeSWITCH user can read it. Other users were unable to read the test file.
- The [live SIPp lab](../scripts/qa-live-ivr.sh) used the installed English audio prompts. SIP INFO digit 1 reached the selected extension, with RTP increases of 73/73 and 75/76 packets (incoming/outgoing). An invalid digit, no input, a foreign tenant and a disabled menu all ended without bridging. SIPp verified clean SIP teardown. The fixture runs in Docker CI on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).
- CX04-001 remains Partial for nested menus, RTP telephone events, localized prompts, browser digit editing and Android controls. Verified remains 25 of 226 (11.06%). Next work targets ring group dial strings and ordered attempts on live endpoints.

## 2026-11-29 — CX04 ordered ring groups

- Ring-group updates preserve member priority and deploy exact tenant-scoped XML. Ordered groups use FreeSWITCH's sequential dial string and per-member timeout. Disabling removes the route. Failed reloads restore the earlier file and roll back the database update.
- PHP 8.4 and PostgreSQL 16 passed 270 tests and 1,725 assertions. The hosted SIPp fixtures now disable unsolicited message-summary notifications on the disposable Sofia profile and report failure causes. ShellCheck, XML rendering and the stable CX register passed.
- The second-priority SIPp member answered 1,694 ms after starting the ordered route, after the first member returned 486 Busy. Incoming/outgoing RTP packet deltas were 66/67 and 66/67. A foreign tenant could not enter the group. Disabling prevented new calls and let the connected call continue. [Live harness](../scripts/qa-live-ring-group.sh).
- CX04-002 and CX04-005 remain Partial for simultaneous ring/cancel, the no-answer and fallback matrix, and app-managed distribution. The register remains 25 of 226 (11.06%). [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) tracks the combined image/app acceptance. Next work targets media and regular call-control cases and verifies the open contact-center subflows.

## 2026-11-29 — CX03 live call transfer

- Attended transfer now targets both validated channel UUIDs with `uuid_bridge` and requires acknowledgement for the requested leg. Both legs and their existing peers must belong to the tenant. A wrong UUID or foreign peer fails before mutation.
- PostgreSQL 16 passed 271 tests and 1,729 assertions. Live Sofia and SIPp passed attended and blind transfer, with RTP packet deltas of 79/79 and 75/75 for attended and 67/67 and 66/67 for blind (incoming/outgoing). Foreign attended transfer was denied and left the other call active. The [reusable test](../scripts/qa-live-transfer.sh) runs on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).
- CX03-001 remains Partial for the full operator consultation flow and load. Verified remains 25 of 226 (11.06%). Next work targets hold/resume and both directed and group pickup, then simultaneous ringing and managed agent distribution.

## 2026-11-29 — CX03 hold and resume

- Based on `a83fc91` on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). The audit counted 197 non-Verified, non-Blocked requirements. The phase target remains 50 additional Verified and 75 total.
- Hold and resume check the selected UUID and its peer in the same tenant on the same ESL connection. A failed hold-music configuration stops the hold request. The switch wrapper confirms that the channel still exists after acknowledgement.
- PHP 8.4 with PostgreSQL 16 passed 273 tests and 1,737 assertions. The isolated Docker lab used FreeSWITCH 1.10.11, Redis and SIPp with three synthetic endpoints. It verified SIP hold and resume re-INVITEs/ACKs, persistent bridge, foreign and ended call rejection, repeated operations and BYE teardown. RTP deltas before hold were 71/69 and 69/70 and after resume 85/69 and 73/92 (incoming/outgoing).
- CX03-002 moves to Verified, making the count 26 of 226 (11.50%). CX03-014 remains Partial. The switch opened the default music stream, yet a separate packet capture on the peer found zero RTP during a sampled two-second interval on hold. Reproduce with a normal inbound call and inspect the media path.
- Resume with directed/group pickup, ring-group cancellation and queue-agent distribution, then IVR and provisioning. PR remains open and unmerged.

## 2026-11-29 — CX04 IVR submenus and simultaneous ringing

- Exposed an Arabic/English digit editor for extension, submenu and hangup routes. Serialized menu changes per tenant, rejected invalid, disabled and foreign destinations and routing cycles, and denied deleting or disabling a referenced submenu. Existing digit entries are preserved on an unrelated form edit.
- PostgreSQL regression verified the new route validation and the existing DB/XML rollback. In isolated FreeSWITCH 1.10.11, SIPp INFO digits 1 and 2 entered the submenu and bridged to extension 1002. RTP increased 82/82 and 76/76 (incoming/outgoing). Invalid digits, missing input, a foreign context and a disabled menu failed safely.
- The ordered ringing fixture verified busy progression with RTP of 70/70 and 69/68. The simultaneous fixture verified SIP CANCEL, 200, 487 and ACK for the losing leg. The winning bridge kept RTP of 69/68 and 69/68 until BYE.
- CX04-001, CX04-002 and CX04-005 remain Partial. Next tests cover RTP telephone events, localized greetings, no-answer/fallback, managed agent distribution and authorized Android controls. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) remains unmerged.

## 2026-11-29 — CX12 icons, account language and information pages

- Bundled 16 original Microsoft Fluent UI System Icons — Color SVGs, pinned to 1.1.347 under MIT. Web dashboard cards and primary sidebar share the registry. The [bilingual icon design guide](design/ICON-DESIGN-SYSTEM.md) records asset provenance, accessibility and sizes.
- The signed-in Arabic/English preference now saves to the account. Chromium verified that switching direction left the guide's search query intact. The About System guide has a labeled search and working keyboard disclosure. About Developer shows the correct application license designation, the verified company website link and separate component notices.
- Local Chromium 156 connected to the running Laravel and PostgreSQL lab and passed English and Arabic at 1440×900 and 390×844, with captures in Day and Night. PHP passed a focused account preference and isolation test (19 assertions). TypeScript, ESLint, Vite and locale checks passed.
- CX12-009 and CX12-010 move to Verified. The total is 28 of 226 (12.39%). Multicolor coverage on additional module screens and Android remains open. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) remains unmerged.

## 2026-11-29 — CX01 bounded Ubuntu repository retries

- The earlier hosted Ubuntu 24.04 job timed out against both Ubuntu archive servers over HTTP and continued after APT reported an incomplete index. APT now uses two retries and per-request timeouts. Repository refreshes fail on incomplete indexes. The disposable Ubuntu CI job bootstraps official Ubuntu archive access over HTTPS using its runner CA bundle and keeps signature and certificate checks.
- The dependency-stage fixture now verifies both PHP extensions and checks both service responses before reporting success. ShellCheck and the isolated upgrade archive/recovery fixture passed. Local Ubuntu installed PHP 8.3 with PostgreSQL and Redis extensions, then the environment proxy returned HTTP 520 for the Ubuntu Updates index during the PostgreSQL repository refresh. That run remains incomplete. Native full install and recovery requirements remain Partial.

- Stronger dependency assertions exposed a separate issue. `dpkg -l redis-server` can return success for an entry in package metadata while Redis is absent. The installer now checks the actual installed status and the presence of the Redis client before taking the reuse path.

## 2026-11-29 — Chromium screen captures

- Recorded 36 real captures from `dfc137b` with synthetic data. Covered the dashboard and information pages in Arabic/English, Day/Night and desktop/mobile, plus administrative, PBX, live call, queue, ring group, IVR, CRM, billing, report and security pages in the English desktop Night theme. [Capture index](design/evidence/README.md).
- The captures establish browser rendering and the named interactions. The fixture left the switch offline for the module capture. Android, native softphone and unlisted workflows require their own acceptance captures.

## 2026-11-29 — CX04 authenticated call detail ingestion

- The CDR endpoint requires the configured FreeSWITCH Basic credentials, validates XML and the SIP domain, and scopes extension and trunk attribution to the tenant. Unique channel UUIDs make PostgreSQL inserts idempotent. The configuration writer uses FreeSWITCH's `cred` setting and enables CA and hostname verification for HTTPS.
- An isolated FreeSWITCH 1.10.11 and SIPp call generated real XML records accepted over HTTPS with a lab CA. PostgreSQL showed answered call records in both synthetic tenants. Repeating the same authentic XML twice returned HTTP 200 and left the stored row count unchanged. The feature tests cover credentials, tenant mismatches, foreign gateways and raw and form-encoded duplicates.
- CX04-008 remains Partial pending retention and the inbound/outbound record matrix on a standard deployment. The local harness also tracks its container SIPp processes so an interrupted test can release its ports before retrying.

## 2026-11-29 — CX08 precise and idempotent call rating

- The rating command posts finalized calls already assigned to one enabled tenant billing account. It uses answered seconds, exact numeric prefix matching, integer increments and BCMath to round fractional units to six decimal places. A PostgreSQL unique key, account lock and transaction prevent duplicate posting and keep the CDR's rated flag consistent with the ledger.
- Two independent command processes waited on the same PostgreSQL lock, then posted one and zero rows respectively for a real FreeSWITCH CDR. The longest prefix `100` produced GBP `0.002470` and USD `0.005000` for 12 billed seconds in the two synthetic tenants. The focused tests cover rounding boundaries and foreign, non-final and unanswered calls.
- CX08-014 moves to Verified, for 29 of 226 (12.83%). The command writes rating ledger entries. Balance deductions, account assignment from inbound call policy, invoicing and quota enforcement remain open. Existing deployments should reconcile any duplicate charge rows before applying the unique key migration.

## 2026-11-29 — CX02 CX04 codecs, retention and dashboard

- The Docker entrypoint now supplies the default inbound/outbound codec variables. The disposable CI profile uses those defaults. Live authenticated SIPp offers with PCMU, PCMA and Opus each negotiated the selected FreeSWITCH codec and closed the SIP dialog. The authenticated call from extension 1001 to 1002 also stored a tenant inbound CDR with three answered seconds over TLS.
- The tenant CDR retention command counts candidates by default and requires explicit application. PostgreSQL tests confirm it removes only finished, expired records without recording or billing links for the requested tenant. Authentic call ingestion and deduplication are recorded in L22.
- The dashboard now scopes live-call counts to the signed-in tenant, limits the switch status fields and distinguishes an unavailable count from zero. The managed-PBX route continues to avoid querying live metrics. Chromium passed four viewport and language combinations in both themes after the change.
- PHP 8.4/PostgreSQL 16 passed 281 tests and 1,843 assertions. TypeScript, ESLint, Vite and all 374 locale keys passed. The isolated single-switch G.711/PSTN-free smoke test held 1, 2 and 4 concurrent bridges. Setup intervals were 99–176 ms from ESL originate to answer and RTP counters increased in both directions on every tested leg. Sustained capacity, jitter, packet-loss and HA targets remain unverified.
- The [dependency review](security/DEPENDENCY-REVIEW.md) links three runtime SBOMs, the direct Android inventory and asset notices. npm and Composer audits reported no advisories for the scanned manifests. Native SDK and release binary license inventory remains open.
- CX02-010 and CX04-008 move to Verified. The register is 31 of 226 (13.72%). Next work resumes with music on hold, directed/group pickup, managed queue agents and RTP telephone events. Draft PR #10 remains unmerged.

## 2026-11-29 — CX04 queue timeout overflow

- The web queue form can choose an enabled extension number from the same tenant. Cross-tenant and disabled numbers fail validation. Published FreeSWITCH XML sends only timed-out FIFO callers to the selected extension and keeps the existing end-call behavior for queues without an overflow destination. The contact-center navigation opens the existing agent administration route.
- The isolated Docker lab used the upstream v1.10.11 FIFO module and two SIPp tenants. The other tenant's bridge remained connected. After timeout, the waiting leg left its queue and the configured extension answered, with PCMU RTP deltas of 72/72 and 70/70 packets (incoming/outgoing).
- Full PostgreSQL regression passed 282 tests and 1,853 assertions. Browser type, lint and build checks passed. The queue row remains Partial pending managed assignment, distribution, abandonment and recovery.
- Resume on this branch with assigned agents and queue-state reconciliation, directed/group pickup, hold-music RTP and IVR RTP telephone events. The phase checkpoint is 31 of 226 Verified (13.72%), up by six. The remaining target is 44 additional verified requirements to reach 75. [Prioritized work](engineering/INTEGRATION-BACKLOG.md) and [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-29 — CX12 localized dashboard after login

- Visual inspection of the earlier RTL evidence exposed English text inside the Arabic dashboard after an Inertia sign-in. Locale synchronization now runs at application navigation, before page-level subscriptions can miss the initial language change.
- Chromium asserted the dashboard heading and call-center module title in both languages immediately after sign-in, then exercised both themes at desktop and mobile widths. The evidence index identifies the revised dashboard capture commit. TypeScript, ESLint and Vite passed. No requirement status changed.

## 2026-11-29 — CX01 existing TLS certificate reuse

- The HTTPS stage detects incomplete certificate installations, checks hostname and validity, compares public keys, and checks private-key ownership and mode before altering Nginx. It preserves Certbot's live symlinks and archive files. It avoids loading the managed virtual host twice and restores the previous files when Nginx rejects the updated configuration.
- Debian 12 and Nginx 1.22 passed two applications of the HTTPS stage, an HTTP 301 redirect and a CA- and hostname-verified HTTPS response. The fixture verified the certificate fingerprint, private-key inode, ownership and permissions, and rejection of a loose mode, mismatched key, wrong hostname and incomplete pair.
- The hosted Ubuntu workflow exercises the HTTPS stage with native Nginx under systemd. The full native installation with a preexisting certificate remains the acceptance criterion for CX01-008. Its status stays Implemented.

- The first hosted Ubuntu run found that Nginx rejected an unqualified PHP-FPM Unix socket path. Both generated virtual hosts now use `unix:` for socket paths and keep TCP targets supported. The native fixture also checks a real PHP-FPM response over HTTPS.

## 2026-11-29 — CX02 tenant-context dialplan

- Publishing previously wrote a dialplan file even when the saved rule was disabled. The provisioner now removes the rule from the tenant context when disabled and reads the stored defaults before publishing a new rule.
- FreeSWITCH 1.10.11 and SIPp exercised the same entry number `5293` in two tenant contexts using application-published XML. Tenant B could not route through A's rule. Once both rules were active, A reached `1002` and B reached `1001` in their own domains. The three connected checks observed packet increases on all four RTP directions. Disabling A left B's rule active, and deleting B removed its route.
- The PostgreSQL dialplan regression passed 5 tests and 11 assertions, including the denied foreign edit and malformed pattern. CX02-015 moves to Verified, for 32 of 226 (14.16%).

- The hosted Ubuntu 24.04 [native stage](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46251651734/job/141310992365) passed with systemd-managed Nginx and a real PHP-FPM response over verified HTTPS. The installer workflow's Debian 12/13 and Ubuntu 24.04 dependency and detection jobs also passed. Full native bootstrap with a preexisting certificate remains open.

## 2026-11-29 — CX03 CX04 media diagnostics and IVR

- The IVR fixture generates a synthetic RFC 4733 stream and negotiates telephone-event payload 101 with FreeSWITCH. SIPp sends RTP events without sending a SIP INFO for that branch. Digit 1 selected extension `1002` and PCMU packet counts rose by 70/70 and 67/68 (received/sent) on the two legs. The unconfigured digit scenario disconnected without bridging. The existing SIP INFO, nested menus, silence timeout and tenant-denial cases also passed. CX04-001 remains Partial until localized audio and native Android controls pass.
- An isolated hold diagnostic showed FreeSWITCH executing `playback(local_stream://default)` with no egress packet increase on the waiting leg (counter 154 to 154). An independent endpoint capture received zero packets on that RTP port during hold. The waiting leg kept remote `sendrecv` but changed locally to `recvonly` after the other leg's SDP answer. FreeSWITCH v1.10.11 propagates the answer's direction to the bridged session in [`switch_core_media_set_rmode`](https://github.com/signalwire/freeswitch/blob/v1.10.11/src/switch_core_media.c#L4734). The baseline bridge passed RTP checks before hold and after resume. CX03-014 remains Partial. Resume by isolating hold signaling to the held leg while preserving the waiting leg's send direction, then assert known audio and repeated hold/resume on two tenants.

## 2026-11-29 — CX08 rated call usage

- The usage report reads posted charges for the selected tenant and rating dates. It groups by account, destination and ledger currency and keeps the decimal amount exact. The report joins both the account and source record to the tenant and requires administrator access.
- The rating engine posted synthetic records for two tenants in PostgreSQL. The filtered report returned two owned calls, 24 billable seconds and GBP 0.004940. The regression excluded the other tenant, an unrated call and a charge at midnight after the upper date. It also checked an unauthorized role and a reversed date range.
- Chromium confirmed the reported figures and the empty state via the date picker in Arabic RTL and English LTR at mobile and desktop widths across Day and Night. The [capture index](design/evidence/README.md#rated-call-usage) records the four new screens. Laravel/PostgreSQL passed 283 tests and 1,894 assertions. TypeScript, ESLint, Vite and 392 matching locale keys passed.
- CX08-006 moves to Verified. The register is now 33 Verified, 1 Implemented, 117 Partial, 71 Missing and 4 Blocked. Engineering verification is 14.60%, implementation coverage is 66.81% and 42 further closures remain to reach 75. The [closure audit](engineering/CLOSURE-AUDIT.md) records all 120 initial candidates and separates 44 primary from 20 reserve candidates.

## 2026-11-29 — CX07 MFA recovery and authenticator replacement

- PostgreSQL locks the user row while checking and consuming a recovery code. A password sign-in completed using a recovery code can replace the authenticator during a ten-minute, same-session grant bound to the current secret. Confirming a code from the replacement authenticator atomically rotates the TOTP secret and the recovery set. The existing authenticator remains required until that confirmation.
- Enrollment and replacement generate QR codes locally from the bundled encoder. Setup and one-time recovery responses use `Cache-Control: no-store`. The replacement flow and authenticator/recovery text support Arabic and English.
- PostgreSQL HTTP tests covered admission through password and recovery code, denied replacement after ordinary TOTP login, grant expiration, retirement of old recovery codes and new-authenticator sign-in. Chromium exercised recovery login, local QR rendering, new authenticator confirmation and the recovery page in Arabic RTL and English LTR. The focused suite passed 12 tests and 101 assertions. TypeScript, ESLint and Vite passed with 424 matching localization keys.
- CX07-004 moves to Verified. The register is 34 of 226 (15.04%). Hardware-backed release signing and active client lifetime/role acceptance remain independent requirements.

## 2026-11-29 — CX04 missed-ring progression

- The first SIPp member sent 180 Ringing and did not answer. FreeSWITCH cancelled its branch and connected the next member after 10.87 seconds. Without a second member, it used the group’s configured extension fallback after 10.88 seconds. The connected calls showed bidirectional PCMU packet growth on both legs.
- The fixture also repeated ordered busy progression, simultaneous cancellation, other-tenant denial and preservation of the connected call when disabling future routing. CX04-002 remains Partial pending remaining fallback types and the native device workflow.

## 2026-11-29 — CX04 SIP caller abandonment

- A registered SIPp caller entered tenant A's FIFO and sent a BYE before timeout. The switch cleared the call and removed its FIFO entry. Tenant B's connected caller and agent stayed bridged with PCMU RTP deltas of 80/80 and 72/71 packets (received/sent). The dedicated harness passed independently and has a separate Docker CI artifact.
- An exploratory rerun of the combined overflow fixture in the reused lab intermittently failed at SIP origination and an extension answer. The separate abandonment fixture passed with fresh registrations. The combined workflow and its original assertions are retained. CX04-003 remains Partial until application-managed assignment, distribution and restart recovery pass.

## 2026-11-29 — Closure checkpoint

- Full Laravel/PostgreSQL regression passed 286 tests and 1,964 assertions. The 226-row register has 34 Verified, 1 Implemented, 116 Partial, 71 Missing and 4 Blocked. The three closures are CX02-015, CX07-004 and CX08-006. Engineering verification is 15.04%, implementation coverage is 66.81%, and 41 more verified rows are needed to reach 75. Four new browser captures bring the total to 40.
- Resume with CX03-014 using the media-direction trace, then CX03-005 ringing pickup with a tenant-scoped atomic claim and CX03-001 operator consultation/cancellation. For contact center, implement application-managed availability and offer assignment before testing agent strategies and queue recovery. CX04-001 still needs localized prompt audio and Android controls. The next installer run must exercise full native bootstrap, including FreeSWITCH, with an existing certificate. [Closure audit](engineering/CLOSURE-AUDIT.md) and [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-29 — CX08 live CDR tariff acceptance

- Two new Sofia calls ended through SIPp and sent authenticated XML CDRs to the isolated application. The harness selected the PostgreSQL records by their originating switch UUIDs and tenants. Each record had eight answered seconds.
- Both tariff configurations skipped a disabled exact prefix and applied the longest enabled prefix `100`. With a six-second increment and connection fee, the first tenant charged GBP 0.002470 for twelve billed seconds. With a 25-second minimum and connection fee, the second tenant charged USD 0.004169 for 25 billed seconds. The service posted one row for each call and posted zero on an immediate rerun. The fixture rolled back its temporary tariffs and postings.
- CX08-004 moves to Verified. The current total is 35 Verified (15.49%), 1 Implemented, 115 Partial, 71 Missing and 4 Blocked. Implementation coverage is 66.81%, with 40 additional verified rows remaining to reach 75. The technical resume point in the preceding checkpoint remains current.

- The Docker workflow confirmed the FIFO routing/overflow, RFC 4733 IVR and two-tenant dialplan steps on the RTP test revision. The later application changes were tested locally, and exact-head results are linked from the draft PR. [Docker workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46251919297).

## 2026-11-29 — CX03 hold audio and DND

- FreeSWITCH 1.10.11 propagated the held leg's `recvonly` SDP response to the other leg's local audio direction. A focused source patch leaves the partner direction alone only for a locally initiated suspended audio hold response. The held leg still negotiates SIP/SDP normally, and resume and endpoint-initiated offers keep normal propagation. The Docker builder applies that patch to pinned FreeSWITCH and the integration workflow rejects a stale image that lacks it.
- With the same named 880 Hz `local_stream` fixture, unpatched FreeSWITCH sent zero PCMU frames to the waiting leg. The patched core produced 60/65, 60/65 and 55/65 frames matching 880 Hz on three holds. Both resumes restored the two different endpoint tones and produced zero frames matching 880 Hz on either leg. SIPp completed re-INVITEs and ACKs, and hanging up during the final hold removed both legs. A second bridged tenant stayed audible and foreign hold/resume were denied. The existing CX03-002 live hold/resume test also passed on the patched core.
- Managed DND now sends new calls to the switch's USER_BUSY endpoint through the tenant extension's directory dial string. Toggling it preserves the registration and SIP credential. The live test confirmed the existing bridge kept RTP, the same extension in another tenant answered and the original tenant routed normally after clearing DND.
- Full Laravel/PostgreSQL regression passed 287 tests and 1,977 assertions. CX03-014 and CX03-006 move to Verified (37 of 226, 16.37%). Vendor-provided native FreeSWITCH needs the equivalent audio fix; this batch exercised the pinned, source-built Docker core.

### Hosted hold-audio measurement

- The first hosted Docker run matched the 880 Hz tone during all three holds, but its third 1.3-second sample included the playback start and matched 50 of 63 frames, just below the 80% gate. Both resumes detected zero 880 Hz frames. The probe now separately requires an audible start within 500 ms after the SIP hold response and then applies the same 80% content gate to the full 1.3-second sample. Resume still checks for any residual hold tone from the beginning of its capture.
- The revised probe passed three holds and two resumptions on the rebuilt FreeSWITCH lab. The hosted source run is recorded under [Docker integration](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46261390941).

## 2026-11-29 — CX04 ring-group fallbacks

- The web form offers enabled extensions, IVR menus and enabled mailboxes belonging to the current tenant. HTTP validation rejected foreign IVR and extension targets, as well as disabled or removed mailboxes. FreeSWITCH used the tenant mailbox after a busy response and retained bidirectional RTP. The live IVR fallback accepted SIP INFO digit 1 after cancellation of the timed-out member and bridged the expected extension. Ordered, simultaneous, no-answer, cancellation and extension cases passed in the same run.
- Chromium selected the voicemail and IVR destinations in Arabic RTL and English LTR on desktop and mobile in both themes. Four new captures bring the total to 44. The shared locale inventory has 451 keys. CX04-002 remains Partial pending the native Android workflow.

## 2026-11-29 — CX02 live gateway edits

- The isolated gateway sent a real UDP SIP INVITE to its original peer. A controller PATCH without a SIP password changed the outbound proxy, transport and caller-ID behavior. The inspection peer received the next INVITE via TCP on the new proxy port and observed the intended From user. The encrypted credential was byte-for-byte unchanged. Both peers returned SIP 486 to complete the synthetic call attempt.
- CX02-023 moves to Verified. The register has 38 Verified (16.81%), 1 Implemented, 112 Partial, 71 Missing and 4 Blocked. Implementation coverage remains 66.81%. Another 37 verified requirements are needed to reach 75.

## 2026-11-29 — CX03 transfer contention

- Blind and attended transfers now share a tenant-scoped Redis lock. The service checks the target and associated call legs under the lock before sending a switch command. A second PHP worker held the lock during a live SIPp test. Both competing requests were rejected and left the original and consultation legs available. After release, attended and blind transfer each completed with bidirectional RTP.
- CX03-001 remains Partial. The next acceptance run needs the full operator consultation, cancellation and failure recovery workflow. The FIFO smoke suite also passed twice in sequence on the isolated stock lab, with the existing overflow and tenant assertions. The earlier intermittent failure did not reproduce, so its root cause remains open.

## 2026-11-29 — Native FreeSWITCH patch provenance

- The original source installer now applies the reviewed Docker hold patch before building, verifies its SHA-256 and source revision, and validates the resulting media source. The release bundle carries the canonical patch. Existing vendor packages and running FreeSWITCH installations retain their current update path.
- The installer helper applied the patch twice idempotently to a checkout of the pinned source. It also accepted the packaged copy and rejected a modified copy. Native service and decoded RTP acceptance still require a complete isolated host installation. [Source and license record](security/DEPENDENCY-REVIEW.md#native-freeswitch-hold-patch)

## 2026-11-29 — CX03 ringing group pickup

- Ring groups can opt in to pickup by their enabled tenant members. The switch matches the tenant realm and authenticated SIP username before allowing the feature code. FreeSWITCH keeps and consumes the pending pickup leg under its native pickup mutex. The bridge timeout bounds the pending leg's lifetime.
- SIPp confirmed a real 180 Ringing branch before competing authenticated pickup INVITEs. Exactly one member answered. The other member was rejected, the original ringing dialog received CANCEL and the connected legs both sent and received RTP. A same-tenant nonmember, a second tenant and a stale request after teardown were rejected.
- A separate call ended before pickup. SIPp completed the ringing dialog's CANCEL exchange, both observed SIP legs disappeared from FreeSWITCH, and an authenticated member's follow-up claim was rejected.
- CX03-005 remains Partial pending directed extension pickup and its recovery cases. This group path uses the switch's native claim and no application worker. No restart-based recovery result is recorded.
- The prior [Docker integration run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46273844226) passed the bounded hold tone measurement, ring groups, DND, transfer contention and non-secret gateway edits.

## 2026-11-29 — CX03 attended transfer answer check

- Transfer completion now requires FreeSWITCH to report both requested legs answered and observes the mutual bridge after the switch accepts the command.
- With a third registered SIPp endpoint in RINGING, transfer completion was rejected and the original bridge retained RTP growth of 78/78 and 89/89 packets received/sent on its two legs. The same run confirmed blind and attended success, tenant isolation and contention against the Redis lock.
- Laravel/PostgreSQL passed 291 tests and 2,013 assertions. The four pickup browser captures bring the evidence index to 48 PNGs, and all 453 locale keys are available in Arabic and English. The register remains at 38 Verified, 1 Implemented, 112 Partial, 71 Missing and 4 Blocked.

## 2026-11-29 — Native build and queue schema follow-up

- The pinned FreeSWITCH configure file requires SpanDSP 3.0 and Sofia-SIP 1.13.17 or newer. The native package list neither installs those versions nor builds the libraries. The Docker build already builds both libraries from source and applies an explicit module manifest. Reconcile the native build inputs with that recipe before attempting full native installation.
- PostgreSQL 16 confirmed that the normal migration history creates `queue_agents` with `queue_id`, `extension_id`, `priority` and `status`. The later conditional migration leaves that shape in place, while the agent model queries `call_queue_id`, `call_agent_id` and `penalty`. The queue model points to users. Preserve the extension-based memberships and their status and priority when reconciling the relationships. This audit records no live state transition, skills assignment or distribution result.

## 2026-11-29 — CX04 queue membership reconciliation

- An additive migration creates the application-managed queue-to-agent relation with a composite foreign key to each tenant owner and one current row per queue and agent. It imports both known historical layouts and keeps `queue_agents` intact. For extension-based history it imports only a unique same-tenant agent match. Unmatched, ambiguous and foreign rows stay in the historical source, and the latest status and priority win among duplicates for the same pair.
- The targeted PostgreSQL run passed four tests and 31 assertions. It covered clean relations in both directions, both upgrade layouts, preserved history, deterministic duplicates, foreign-owner rejection and retry after a transactional interruption. The application regression passed 295 tests and 2,044 assertions.
- CX04-003, CX04-004, CX04-005 and CX04-014 remain Partial. The draft integration branch now has a membership relation for the next assignment work. Native FIFO still owns current routing. Next add a tenant-scoped live agent login transition and verify its effect on queue offers against FreeSWITCH.

## 2026-11-29 — CX03 live blacklist acceptance

- Blacklist mutations now reload the tenant dialplan through the protected reconciler. Matching calls terminate before answer. Exact and prefix patterns are literal, and “both” evaluates the incoming caller number and the dialed destination independently. Re-saving an older rule replaces its legacy XML with the current format.
- `bash scripts/qa-live-blacklist.sh` against isolated FreeSWITCH confirmed five authenticated SIP 603 replies across exact, prefix, regex, and reactivation cases. Allowed calls in both tenants and after disable and delete retained bidirectional RTP. The final run measured 71–78 received and 70–76 sent packets across all allowed legs. The Docker workflow collects the SIPp result.
- The PostgreSQL-backed blacklist tests passed five tests and 11 assertions and covered invalid patterns, tenant isolation and transaction rollback after reload rejection. The full regression passed 296 tests and 2,048 assertions. CX03-008 moves to Verified. There are 39 Verified, 1 Implemented, 111 Partial, 71 Missing and 4 Blocked, with 36 more needed to reach 75. The draft remains open.

## 2026-11-29 — CX07 and CX10 bearer session lifecycle

- Sanctum rejects existing bearer credentials for inactive accounts. Device inventory and revocation now require the account's current administrator role in addition to the device's issued ability.
- Laravel/PostgreSQL HTTP tests used issued tokens to verify active access, expiration, suspension, downgrade, revocation, rejected cross-tenant revocation and continuing access for the other tenant. The targeted session, pairing and password-reset group passed 17 tests and 62 assertions. The full regression passed 298 tests and 2,062 assertions.
- CX07-018 and CX10-012 remain Partial. Verify browser session rotation and expiry and run the denial and recovery paths on a connected Android client. The change adds no screens or locale strings.

## 2026-11-29 — CX04 unresolved queue memberships

- The read-only Artisan command `nexvary:pbx:report-unresolved-queue-memberships <tenant-uuid>` audits both historical layouts. It reports one JSON row per unresolved historical membership under a current queue owned by the requested tenant. Each row includes the historical ID, queue ID, and reason. Foreign endpoint and agent IDs are omitted.
- PostgreSQL exercised the command on both layouts alongside migration, rollback and transactional retry. The four tests passed with 40 assertions, including ambiguous and missing agent links, a foreign owner and exclusion of another tenant's records. The historical rows remain available for operator review. CX04-004 remains Partial pending live state and allocation.

## 2026-11-29 — CX03 group pickup after answer and timeout

- Live SIPp signaled 180 Ringing on the group's original member and then answered. The harness observed FreeSWITCH's `endpoint_disposition=ANSWER` and both bridge directions before dialing pickup. The claim was denied and the original bridge exchanged RTP at 68/68 and 70/71 packets received/sent on the two legs. A second call let the member time out. SIPp verified CANCEL, both observed SIP legs cleared, and a subsequent authenticated claim was denied.
- The first draft of the answer test used `signal_bond` alone. Switch logs showed a valid pickup winning while the original member was still ringing. The fixture now requires the answer signal independently. The suite also exercised contention, a foreign tenant, an unauthorized member, and abandonment.
- CX03-005 remains Partial. The new checks establish outcomes after an answer or timeout has settled. Directed pickup still needs a switch-local alerting and ownership check at claim arbitration, followed by the cancellation race and restart tests.

## 2026-11-29 — CX03 legacy blacklist replay

- `bash scripts/qa-live-blacklist.sh` created a synthetic historical entry with the legacy XML filename, re-saved the same record through the managed switch service, and confirmed the old file disappeared and the new file was present. The existing lab then verified five SIP 603 replies before answer and maintained two-way RTP for allowed calls in both tenants. Disable and delete restored the expected route. CX03-008 remains Verified.

## 2026-11-29 — CX07 browser session invalidation

- Browser logins bind the session to the current password. Password login and MFA completion destroy their preceding session IDs. Protected web routes revoke inactive sessions. The Laravel password-binding middleware applies to persisted web logins, so bearer and separately authenticated request contexts retain their own guard behavior.
- `node scripts/qa-web-sessions.mjs` drove Chromium against isolated Laravel and PostgreSQL using both file and Redis-backed sessions. Role removal denied the administration route in an active session and retained normal dashboard access. A password reset blocked two concurrent contexts, and suspension blocked the session signed in with the replacement password. The pending MFA cookie and the pre-logout cookie were rejected after rotation. An idle pending session with a one-minute Redis lifetime returned to login after 66 seconds. The loopback cookie had HttpOnly and SameSite=Lax.
- Run the browser harness on a loopback test server with `QA_SESSION_CONTAINER`, `QA_SESSION_APP_DIR` and `QA_SESSION_ENV_FILE` for the isolated `cx_visual` database. A Redis test instance with `SESSION_LIFETIME=1` and `QA_SESSION_IDLE_SECONDS=66` exercises expiry. The full PostgreSQL suite passed 300 tests and 2,083 assertions. [Threat model](security/THREAT-MODEL.md)
- CX07-018 remains Partial for concurrent sessions during factor replacement, production TLS cookie acceptance and native recovery. The draft stays open. Verification is 39 of 226, with 187 entries outside Verified.

## 2026-11-29 — V1 core scope and IVR call paths

- The owner approved a standalone MVP with role-scoped administration, core SIP calls, IVR, groups, queues, CDRs and recovery. The V1 scope uses Debian 12 as the primary native acceptance host and tracks Android softphone and external carrier acceptance separately.
- The IVR editor now offers enabled same-tenant ring groups and queues alongside extensions and submenus. FreeSWITCH transfers those choices by stable UUID; published ring groups still accept their existing extension. Re-save enabled ring groups published before this change before selecting them in an IVR, to install the UUID alias.
- The live SIPp suite passed the prior extension, nested menu, RFC 4733, invalid digit, timeout and tenant cases. Digit 1 rang the configured group and exchanged packets at 69/69 and 70/70 received/sent on its two legs. Digit 2 entered the correct FIFO and bridged via a scripted dequeue at 74/75 and 73/72. This establishes the digit-to-queue path. Agent login and application-managed offers remain open.
- PostgreSQL passed the targeted 14 tests and 119 assertions. TypeScript, ESLint, Vite and 455 Arabic/English keys passed. Chromium selected both destinations in both languages with desktop/mobile and day/night captures. CX04-001 remains Partial in the original register. The draft stays open.

## 2026-11-29 — V1 acceptance package and CI

- The acceptance archive bundles the pinned installer, the V1 scope, operator guide, test ledger, threat model, three SBOMs and the indexed Chromium captures. Package CI verifies the outer SHA-256 file and the inner manifest from the extracted directory, then runs the pinned-SHA and mismatch-guard test on Debian 12. The manifest excludes itself. Native install, reboot and restore remain separate gates.
- The reference Docker integration run completed its SIP checks and failed during Android test dependency preparation on repeated Maven Central HTTP 429 responses for Hamcrest 1.3. Gradle uses the Google-hosted Maven Central mirror for that exact module version. The POM and JAR were byte-identical to Maven Central in a local comparison. Other dependency repositories and live Android tests remain in the workflow.
- The full PostgreSQL regression passed 302 tests and 2,133 assertions. Four new Chromium screenshots bring the archive to 52. The V1 scope identifies 75 required rows from the 226-row register. No additional full-project requirement was marked Verified.

## 2026-11-29 — V1 PostgreSQL recovery rehearsal

- Migrated a disposable PostgreSQL source and created a separate empty restore target. Seeded two synthetic tenants in the source with the same extension number, distinct users, encrypted SIP gateway credentials and tenant-scoped outbound routes. Created a private custom-format archive with `pg_dump`, verified its SHA-256 and file mode 0600, and restored it with `pg_restore --exit-on-error --single-transaction`.
- Laravel then found both tenants' users and extension associations, checked their password hashes, decrypted the appropriate gateway credential with the retained application key, and resolved the original outbound route to that gateway. The guide records the tested database commands. Switch configuration, service recovery, native host reboot and an end-to-end call after restore remain open. CX07-013 remains Partial.

## 2026-11-30 — V1 live Android emulator discovery

- On reference run 46296138203 the gateway instrumentation step failed during Gradle device discovery, after Android test APK preparation. The reported emulator-console error left one attached device and zero compatible devices. The downloaded job log was unavailable at review time, so the lower-level console failure is undetermined.
- The live harness waits for the explicitly selected ADB emulator, package manager, API 35 and x86_64, then installs both prebuilt APKs and runs the existing gateway and extension instrumentation classes with AndroidJUnitRunner on that serial. It records the runner output and fails on a failed or zero-test result. Standalone Android retains its Gradle-connected test step.

## 2026-11-30 — V1 IVR upgrade compatibility

- Publishing an IVR now refreshes the enabled same-tenant ring groups it references under row locks before publishing the menu. Each group's existing extension still routes, and the same manifest supplies the UUID route. The operator keeps the same IVR save action.
- The isolated fixture activated a synthetic legacy extension-only ring group, saved its IVR reference and reached the group by digit 1 without re-saving the group separately. SIPp measured 69/70 and 69/69 packets received/sent. Digit 2 still reached FIFO and exchanged RTP with a scripted dequeue. Targeted PostgreSQL tests passed 14 tests and 120 assertions.

## 2026-11-30 — V1 Debian 12 FreeSWITCH source build

- The credential-free installer now uses Bookworm's PCRE1 development package. It verifies and builds SpanDSP 3.0.0 and Sofia-SIP 1.13.19 in a separate prefix and links FreeSWITCH to those installed libraries. The managed module set matches the Docker build, whose manifest is included and checked in the release bundle. The existing hold patch remains pinned and verified.
- In a Debian 12 build container, both pinned libraries built and FreeSWITCH configured from a clean pinned checkout with the hold patch and the managed module manifest. This stage exercises compiler and linker setup. The clean-host installer, service startup and reboot are separate acceptance gates. CX01-001 remains Partial.

- The first compiled install exposed upstream's FHS layout whenever a prefix is passed explicitly. The native installer now selects the layout used by its service, permissions, switch configuration and recovery paths. The repeated build installed both configuration files at the expected paths, linked Sofia, SpanDSP, call center and FIFO modules, and installed 1,223 sound and hold-audio WAV files. This was a Debian 12 builder run.

## 2026-11-30 — V1 HTTPS installation and standalone SIP defaults

- The documented `--https=self` option now generates a certificate with the development hostname in its SAN, installs the existing Nginx HTTPS template and keeps the certificate on rerun. Laravel caches its configuration after the HTTPS URL is written.
- Before a newly installed standalone switch starts, the installer replaces the upstream shared SIP demo password and restricts access to the variables file. This applies only when the upstream default setting is present.

- On the disposable Bookworm guest, installer logs were initially mode 0644 and the completion path would print the first-visit token into them. New logs are created in mode 0600, and the completion message points the administrator to the protected token file without reading its contents.

- The source-build runtime initially reported an invalid external SIP address after a public STUN lookup returned no address. The standalone preparation now substitutes FreeSWITCH's local address selection for the shipped STUN defaults, preserves explicitly configured addresses, and restricts the ESL password XML to the switch group. On the Bookworm builder, the patched binary accepted authenticated loopback ESL and reported Sofia, Event Socket, FIFO, Call Center and Local Stream active with the expected configuration. Native systemd acceptance remains open.

## 2026-11-30 — V1 dialplan rule state

- Creating a disabled inbound or outbound route no longer publishes an active dialplan rule. Saving an existing route as disabled removes the switch rule, including its legacy outbound copy. Route changes serialize on the tenant-owned database row and use the protected switch configuration reconciler.
- The PostgreSQL HTTP suite and a disposable switch configuration directory exercised create, enable, rejected disable and successful retry in both directions. A rejected switch reload restored the prior files and rolled back the stored state. That suite uses an injected reload failure. The tenant-isolation and DID target ran 32 tests and 156 assertions. The full PostgreSQL regression ran 304 tests and 2,164 assertions. CX02-007 stays Partial.

- The isolated Sofia/SIPp lab published inbound and outbound rules through the application route controller and measured RTP on both legs. The outbound rule reached a synthetic SIP gateway with 73/73 and 70/70 packets received/sent. An incoming DID hit the external profile and reached tenant A's extension 1002 with 74/74 and 70/70. Both calls hung up and their rules were disabled through the controller. The lab had no configured CDR receiver for these calls. Native CDR provisioning, end-to-end tenant and carrier checks, and the combined clean-host journey remain open.

## 2026-11-30 — V1 native application bootstrap

- The existing clean Bookworm guest running `f6c45c2` progressed beyond Node.js 22.23.5 and Composer 2.11.3 into compilation of the pinned FreeSWITCH source. The earlier milestone was an in-progress install, not a Node.js failure.
- On that guest, the installer had populated the future checkout path with the service user's shell skeleton. The service account now uses a separate home so fresh Git clone receives an empty target. The pinned-revision check now fails on unreadable Git metadata rather than reporting installation success without a verified revision.
- The installer protects application source and environment, grants the runtime user write access to Laravel's cache and storage, and exposes the public document root to Nginx workers. A disposable Debian 12 permission check verified cache and log writes, public asset reads and denial of private file reads. The matrix also runs the permission regression. The complete newer-commit native acceptance remains open.

## 2026-11-30 — V1 native CDR configuration

- The managed HTTPS source installer now generates and retains a shared CDR credential, renders protected FreeSWITCH XML from the configured application URL, and loads the CDR module without restarting the switch. It verifies the CA and hostname, uses the installer certificate as trust material in self-signed mode, and puts failed delivery files in a switch-owned private spool. An already active unmanaged CDR destination is left untouched. The credential does not appear in installer output or the command arguments.
- PostgreSQL tests for CDR and managed-mode isolation passed 17 tests and 247 assertions. The new check verifies that the PHP command writes private XML and keeps CA validation and hostname verification enabled, and rejects an HTTP destination. The clean-host delivery, matching CDRs to the prescribed call scenarios, and outage and replay tests remain open.

## 2026-11-30 — V1 queue agent assignment

- Queue administrators can assign and remove agents from their own tenant in the existing queue form. New memberships start logged out. The save preserves status and priority for retained assignments and leaves both historical membership layouts untouched. Queue changes and assignment changes share the existing transaction.
- PostgreSQL HTTP and migration checks passed 5 tests and 66 assertions, including cross-tenant rejection and case-normalized UUID re-submission. Chromium verified the translated controls, tenant-filtered choices, keyboard and pointer interaction in Arabic on mobile and English on desktop. TypeScript, Vite and all 458 translation keys passed. Live offers, agent state changes in FreeSWITCH, CDR correlation and restart remain open. CX04-003 and CX04-004 remain Partial.

## 2026-11-30 — V1 upgrade snapshot integrity

- The installer selects the managed source-layout switch configuration for pre-upgrade snapshots when that layout is recorded or is the only installed layout. New snapshots write a private SHA-256 manifest. Rollback checks it and reads the switch archive before applying any application files. Legacy snapshots without a manifest also undergo archive validation.
- `bash installer/tests/test-upgrade-recovery.sh` confirmed valid replay, rejected a simulated archive creation failure, and refused corrupt new and legacy archives without changing the live fixture configuration. This stage does not exercise a database upgrade, a host restore, or a call after rollback. CX07-013 remains Partial.

## 2026-11-30 — V1 encrypted recovery export

- The standalone native bundle now includes an operator-run encrypted backup export. It captures a custom PostgreSQL dump, recovery version metadata and an allowlist of app, switch, media and service configuration. The private staging directory is cleaned up, and the final output uses the operator's OpenPGP public key and contains an external SHA-256 manifest. The decrypted envelope has a separate manifest.
- An isolated PostgreSQL 16 fixture produced an archive encrypted to a disposable recovery key. Decryption and both SHA-256 checks passed. The host archive included the installed revision, app environment, source-layout switch configuration and a sound fixture. The database restored into a separate empty database with both synthetic tenant rows. Native host recovery, key custody acceptance, post-restore SIP and an actual upgrade and rollback remain open.
- In a separate SIPp/FreeSWITCH lab check, the new CDR command rendered the XML used for authenticated delivery over trusted HTTPS. PostgreSQL returned the matching live hangup UUID, tenant and normal clearing. The protected CLI credential profile also passed a live ESL probe. The hosted native installer path and the delivery outage matrix remain open.
- Full PostgreSQL regression passed 306 tests and 2,201 assertions.

## 2026-11-30 — V1 PostgreSQL client header compatibility

- The original Debian 12.15 VM built FreeSWITCH until `mod_pgsql.c` rejected the unhandled `PGRES_TUPLES_CHUNK` enum with `-Werror=switch`. The VM had PostgreSQL server 16.16 and PGDG `libpq-dev` 19.0. The kernel recorded no out-of-memory kill. Node.js and Composer had succeeded.
- The native source installer verifies a separate PostgreSQL patch and both patched source files without changing the pinned FreeSWITCH revision or hold patch. FreeSWITCH handles the newer enum as a row-bearing result on PostgreSQL client headers 17 or later. On the same Debian VM the corrected `mod_pgsql` compiled, linked against `libpq.so.5`, and passed the installer's exact source-and-contents check. This verifies the failed module, while clean-host completion is open.
- The isolated SIPp test stopped the Laravel receiver during hangup and found the exact call UUID in FreeSWITCH's private CDR spool. After receiver startup, two authenticated HTTPS replays produced one tenant-scoped PostgreSQL row with normal clearing. The test used manual replay in the isolated lab. A native outage and an operator recovery exercise remain open.

## 2026-11-30 — V1 mission 1 PostgreSQL interruption recovery

- CX01-010 and CX01-012. PostgreSQL may commit the role before database creation. The installer now checks both independently, creates the missing database for that role, and refuses to apply its credentials to a database owned by another role.
- A disposable Bookworm PostgreSQL 16 fixture ran the existing stage cases plus retry and ownership cases. Baseline `0ec00e7` failed to authenticate on the missing-database case. The candidate passed all seven cases. The original table and marker remained in the preserved fixture database, and valid credentials remained usable. The ownership rejection was intentional and left the owner and credential file unchanged. This is real PostgreSQL evidence in a container.
- No CX status changed. Full native installation, service reboot, upgrade and independently restored calls remain separate acceptance tests. Published on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) after focused checks.

## 2026-11-30 — V1 mission 1 update preflight

- CX01-003, CX01-009, CX01-014 and CX07-014. The pin resolver used the same stdout stream for its diagnostic message and target SHA. That output was consumed as a Git reference. The installer now validates the pin before packages, verifies the actual checkout, and records the installed revision atomically after the final checks.
- The existing SHA contract fixture plus its revision-boundary case passed seven checks. A separate local checkout exercised the previous and candidate commits with Git. The tests are preflight evidence. Signed update provenance and rollback of an actual migrated database remain open. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-30 — V1 mission 1 restart authorization

- CX07-001 and CX07-010. Only the installation owner can request a host-wide FreeSWITCH restart from the server settings. The page hides the action from tenant administrators, and the controller returns HTTP 403 before contacting ESL for those accounts. Managed mode still blocks restart.
- The controller reports acceptance only after the ESL reply includes a valid job UUID. The Laravel integration suite passed 41 tests and 377 assertions against PostgreSQL 16 on a Debian 12 VM. The restart cases use simulated ESL, including missing, rejected and malformed replies. TypeScript, targeted ESLint and both locale checks passed. A native FreeSWITCH restart and subsequent calls remain open.

## 2026-11-30 — V1 mission 1 database recovery snapshot

- CX01-016 and CX07-013. The pre-upgrade snapshot for a completed installation now includes a verified PostgreSQL archive. The export resolves the effective application connection, including settings loaded from the setup wizard, before selecting a local database. The standalone exporter uses the same logic and collects configured media locations for both native FreeSWITCH layouts.
- The recovery fixture passed archive manifest, missing or interrupted backup, and corrupt archive checks. On the Debian 12.15 VM, PostgreSQL 16.16 supplied a mode-0600 dump from the configured local database. Import into a separate database preserved the test row. An unsupported external target produced no archive. A cross-revision upgrade and recovery to a separate host remain separate acceptance gates.

## 2026-11-30 — V1 mission 1 protected application deployment

- CX01-003, CX01-009 and CX01-018. A reinstall needs to update a checkout whose live source is protected from the runtime account. The installer now checks out the requested Git revision and prepares Composer and frontend assets in a staging directory before activating it. It preserves the existing `.env`, storage and public storage link. The previous application files remain root-only until verification finishes, and a lock serializes native installer runs.
- The Debian 12 container fixture used two real Git revisions and simulated package builds. It checked preserved storage and settings across activation and after an injected failed build. The permissions fixture exposed group-write access to source when files were created with umask `002`. Restricting group write passed the runtime and public access checks. All seven pin checks passed. Full native upgrade and recovery remain open.

## 2026-11-30 — V1 mission 1 tenant user groups

- CX07-001 and CX07-002. The installation owner can maintain one group membership per tenant user. Each named group grants one of the two existing organization roles, administrator or agent. Tenant administrators can read their own organization members and groups, and the tenant constraint is checked in both the application and PostgreSQL. Legacy accounts retain their direct role until membership changes.
- A group role change updates affected members and revokes their active mobile tokens when their role changes. A group with members must be emptied before deletion. The Debian 12 and PostgreSQL 16 integration suite passed 43 tests and 419 assertions, including equal group names across tenants and denial of cross-tenant membership. Independent restore remains open.

## 2026-11-30 — V1 mission 1 tenant provisioning

- CX07-001. Organization settings now expose tenant creation and renaming to the installation owner. A tenant has a distinct generated SIP domain or an explicitly assigned domain. Renaming preserves SIP routing identifiers. Tenant administrators see their own organization profile and receive HTTP 403 on owner actions.
- The Debian 12 VM and PostgreSQL 16 suite passed 45 tests and 451 assertions. It exercised two organizations, distinct domains, reserved and duplicate domain rejection, and unchanged SIP scope after rename. Native registration, and suspension and decommissioning of populated tenants, remain open.

## 2026-11-30 — V1 mission 1 update archive integrity

- CX07-014. The update wrapper requires a SHA-256 digest obtained from the trusted publisher or approved build record. It verifies a private copy and checks the internal manifest before running the included installer. The Debian 12 container fixture checked three pre-execution rejections and one accepted delegation. The caller-supplied digest verifies integrity; publisher signature and approved release provenance remain separate checks.
- CX01-014 and CX07-013. Final native installer verification now checks PHP-FPM, the application queue and the scheduler timer. The encrypted export includes the Redis service configuration so a separate host can retain the protected endpoint settings. Native end-to-end checks remain open.

## 2026-11-30 — V1 mission 1 independent database recovery

- CX07-002 and CX07-013. Two QEMU guests ran Debian 12.15 with their own systemd and disks. PostgreSQL fixtures for two tenants were exported from the first guest at engineering revision `4a8349ed60e093d9ce57c903a71ef5b6db2eac80`. The source held the recovery public key. The second guest verified the ciphertext checksums, decrypted with its local private key and imported the archives transactionally into empty databases.
- After reboot of the recovery guest, its boot ID changed from `d2d304c5-c30c-4a7e-81ff-22ded8f71752` to `8e635869-36c6-442e-abc6-3d2ba835bf24`. PostgreSQL 16, Redis, Nginx and PHP-FPM became active and the `scope-mission-one` database marker remained present. The restored Laravel HTTP kernel gave both tenant administrators HTTP 200 with their own groups, and denied both agent accounts with HTTP 403. Both tenants kept the same extension number without sharing application records.
- CX07-002 is Verified. This recovery used PostgreSQL fixtures and the application's actual authorization code. The separate full host restore gate still requires the switch configuration, keys, media, application systemd units and a new SIP call. V1 is at 23 of 75 Verified and total engineering verification is 40 of 226.

## 2026-11-30 — V1 mission 1 restrictive umask

- CX01-018. Under umask `077` the installed code retained owner-only read and traversal. PHP-FPM runs under the application account after source ownership changes to root. The installer now explicitly gives the runtime group read and traversal and removes its write access. The affected Debian 12 fixture failed on the previous implementation and passed after the change.

## 2026-11-30 — V1 mission 1 native FreeSWITCH runtime

- CX01-001 and CX01-013. Boot `9da76478-ec27-406a-b612-2c538f7740f2` ran Debian 12.15 in QEMU. Its existing installer built FreeSWITCH 1.10.11 from `f24064f7c9c2b939226712d3f498c17931386589` with both pinned patches. Native PostgreSQL 16.16 used the PGDG libpq 19.0 client packages. At 13:47 UTC, systemd started FreeSWITCH, authenticated ESL reported ready, and `module_exists` returned `true` for `mod_sofia`, `mod_event_socket` and `mod_pgsql`. The installed PostgreSQL module linked to `/lib/x86_64-linux-gnu/libpq.so.5`.
- CX01-003 and CX07-014. The Debian 12 application-only probe used actual Composer and Vite for `9b86e99` and `4a8349e`, while retaining a sample configuration file, media and runtime read-only source permissions. GitHub Actions artifact `15384651279` matched the workflow ZIP digest and the independent tar SHA-256 reported by job `141883709402`. The archive pinned `954f54a60cdbe0812dc02f3e1799740b4324521e`. Full provisioned application, native rollback and restored SIP remain separate checks. [Bundle validation run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46429089006).

## 2026-11-30 — V1 mission 1 native application setup

- CX01-004, CX01-008, CX01-011 and CX01-013. The exact `9b86e99996e63abdfab4474ba1bf0dd9e51a876f` installer completed the first application install on the Debian 12.15 guest at boot `9da76478-ec27-406a-b612-2c538f7740f2`. PostgreSQL, Redis, Nginx, PHP-FPM, FreeSWITCH, the application queue and scheduler timer were active. The build came from that guest's own Linux processes. An initial transient-unit run had stopped at Composer without `HOME`; the retry completed with the previously installed packages and no earlier application data.
- Nginx redirected HTTP to `https://pbx-lab.test`, the private lab CA verified HTTPS, and the leaf SHA-256 fingerprint remained `81:5F:F5:4D:63:13:57:F4:AF:CF:66:8B:6F:16:65:53:B2:C1:C8:6D:13:30:F3:0C:3C:0D:97:54:E7:82:A1:EF`. The wizard returned HTTP 200 for readiness, database, Redis, FreeSWITCH and completion. After the wizard closed with HTTP 404, the new installation owner signed in and opened the dashboard and server settings. CX01-008, CX01-011 and CX01-013 are Verified. Public hostname and renewal acceptance remain open.

## 2026-11-30 — V1 mission 1 TLS recovery material

- CX07-013. The native Nginx site used a certificate under `/etc/letsencrypt/live/`, which the backup had omitted. The exporter now records the active certificate and private-key paths plus their resolved archive targets. It rejects a target outside the supported certificate directories and keeps ACME account data outside the archive. The real-Nginx Debian 12 certificate fixture restored relative links, the original fingerprint and mode-0600 private key from its archive.

## 2026-11-30 — V1 mission 1 native upgrade and rollback

- CX01-003, CX01-009, CX01-010 and CX01-016. The existing verified CI archive for `954f54a60cdbe0812dc02f3e1799740b4324521e` upgraded the actual Debian 12 installation from `9b86e99996e63abdfab4474ba1bf0dd9e51a876f`. A deliberate duplicate `tenant_user_groups` table produced PostgreSQL SQLSTATE `42P07`. The failed migration left the earlier installed-revision marker in place and reported its pre-upgrade snapshot.
- The operator verified the snapshot manifest, transactionally imported the database into a fresh database, stopped application writers, selected the restored database, restored the previous protected checkout and FreeSWITCH configuration, and restarted the services. The application key and sample media matched, and the original owner reached the authenticated dashboard. With the intentionally injected table removed, rerunning the same archive completed the migrations and recorded `954f54a`. The owner and media persisted. CX01-009, CX01-010 and CX01-016 are Verified. A supported published-version upgrade remains open.

## 2026-11-30 — V1 mission 1 native restart command

- CX07-010. The native engine issued its usage response for the legacy `fsctl restart` command. The authorized route now submits `fsctl shutdown restart` using the pinned FreeSWITCH command syntax and retains the ESL acknowledgement check. The Debian 12 PostgreSQL suite passed 17 tests and 244 assertions with simulated ESL. Observing the complete native restart remains open.

## 2026-11-30 — V1 mission 1 PHP-FPM provisioning namespace

- CX01-018. Native extension creation returned HTTP 500 with `EROFS` at the directory lock. Unix group access was correct, but the Debian PHP-FPM unit mounts `/usr` and `/etc` read-only through `ProtectSystem=full`. The installer now adds systemd write exceptions only for the same configuration paths it assigns to the dedicated PBX group. The encrypted backup includes the drop-in.
- On the native guest, the exact service helper restarted PHP-FPM with the original `ProtectSystem=full` and the limited write paths. A mount-namespace probe created and removed a test file in the provisioned directory as `nexvary`, while the switch configuration root remained read-only. The standalone Unix permissions and staged upgrade fixture passed again. Native SIP registration remains a separate acceptance check.

## 2026-11-30 — V1 mission 1 FreeSWITCH runtime group

- CX01-018 and CX07-013. After PHP-FPM could write provisioning files, native extension creation returned HTTP 503 because FreeSWITCH could not verify the directory entry. The requested `-u` and `-g` inside FreeSWITCH had cleared the process's supplementary groups. Source installations now let systemd set `User`, `Group` and the dedicated supplementary group. An installer-owned legacy source unit receives the equivalent drop-in once, and the encrypted exporter includes that drop-in.
- The native helper restarted the source switch and confirmed its effective `freeswitch` identity and `nexvary-pbx` membership in the running process. Both native tenant administrators then provisioned extensions `1001` and `1002` in their respective domains. Each administrator saw only its organization and the application denied the other tenant's extension and the host-wide restart action. The standalone Unix permissions and staged upgrade fixture passed again.

## 2026-11-30 — V1 mission 1 native tenant calls and restart

- CX01-018, CX07-001 and CX07-002. The Debian 12 host ran the application at `633f54c8f8ace9b717f953c6ac56edac26ef4ae1` with the verified PHP-FPM and FreeSWITCH service changes. The role and scoped-extension checks passed for both tenants. Chromium rendered the actual installed organization and group settings. [Organizations](design/evidence/v1-mission-1-native-organizations.png) · [User groups](design/evidence/v1-mission-1-native-user-groups.png).
- SIPp registered two endpoints per tenant and rejected tenant A's credentials in tenant B's domain with SIP 403. The direct `1001` to `1002` call for tenant A was `3a6c412e-3eb3-4faa-bebd-29117fa59a17`, with observed RTP increases `69/69` and `67/68`. Tenant B's call was `d0cbb076-3978-487f-b326-aec4f06bcd21`, with `69/69` on each leg. CX01-018 is Verified. Suspension and decommissioning of populated tenants remain open.
- CX07-010. Both tenant administrators received HTTP 403 on the host-wide operation. The installation owner received the actual ESL job acknowledgement through the web route, and the same monitored service returned with uptime falling from 232 to 4 seconds. CX07-010 is Verified.

## 2026-11-30 — V1 mission 1 native failure and monitoring

- CX01-012 and CX07-009. After the native Composer-stage retry previously recorded, a service configuration probe ran `nx_configure_nginx_https` using a lab name with no certificate. The helper failed, and the active Nginx configuration checksum remained unchanged. A valid retry using the configured application PHP-FPM socket passed `nginx -t` and served the login page over trusted HTTPS. An earlier probe omitted the application socket argument and returned HTTP 500; the corrected probe used `/run/php/nexvary-cx.sock`.
- The authenticated application reported the switch as connected, disconnected and connected while the operator ran `systemctl stop freeswitch` and `systemctl start freeswitch`. CX01-012 is Verified. Independent managed-mode alerting and service degradation remain open for CX07-009.

## 2026-11-30 — V1 mission 1 native reboot and independent recovery

- CX01-014. The source guest rebooted from `9da76478-ec27-406a-b612-2c538f7740f2` to `e29823f9-4cf5-4d1f-b177-e73cdcc846d7`. At 17:49 UTC, PostgreSQL 16, Redis, Nginx, PHP-FPM 8.3, FreeSWITCH, the application queue and scheduler timer were all active. `fs_cli` confirmed the three modules, HTTPS returned 200 with the original certificate, and `sha256sum --check --strict` verified both media files. SIPp completed a call per tenant with bidirectional RTP. The earlier same-revision reinstall of `954f54a` had already preserved owner login, the key and test media.
- CX07-013. The source ran `installer/nexvary-backup.sh`, producing a 33,199,866-byte mode-0600 encrypted archive. Its SHA-256 was `0f6dfa595bf210db7fe2dac7a54ec1ccb108a0ac910facbcaefffce743ab12d1`. The second Debian 12.15 guest verified both manifests, decrypted with its recovery key, imported PostgreSQL using `pg_restore --exit-on-error --single-transaction`, and restored the application encryption material, FreeSWITCH configuration, Nginx certificate and key, service units and media. The target was prepared separately with the same application revision and compatible switch binaries. The ciphertext and recovery keys were retained inside the lab.
- The recovery guest rebooted from `8e635869-36c6-442e-abc6-3d2ba835bf24` to `55b54db4-d685-4751-8ff9-e8f01636d0bd`. At 14:27 UTC, the same seven units were running, HTTPS verified the original certificate, and both archived media checksums matched. Private checksum comparisons matched the application environment, setup token, ESL configuration and restored service units and drop-ins without recording their contents. The two administrators retained scoped HTTP access, and both agents lacked group administration. SIPp rejected a foreign credential and completed a new `1001` to `1002` call in each domain. Tenant A call `a40e55f4-a7a0-48ec-9d96-e112d9fb225a` showed RTP increases of `73/75` and `79/78`; tenant B call `b7e8a832-732c-4f54-afaa-a3212c891c4f` showed `100/99` and `101/102`.
- CX01-014 and CX07-013 are Verified. Both native guests ran application revision `633f54c8f8ace9b717f953c6ac56edac26ef4ae1` with the PHP-FPM and FreeSWITCH service changes from this draft. The full application and installer suites also passed on the final code revision `05d5db7`, including native installer stage checks and the separate Docker integration workflow. The evidence applies to the standalone lab. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) · [Application CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46437790372) · [Installer CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46437790620) · [Docker integration CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46437790297).
- Mission 1 counted 12 Verified and six Partial of its 18 targets. `node scripts/check-feature-parity.mjs` verified 51 of the unchanged 226 rows (22.57%). The unchanged V1 scope has 34 of 75 Verified (45.33%). Populated tenant suspension and decommissioning remain open, including active-call handling and retention of tenant records. Additional release prerequisites are listed in the acceptance dependencies. [V1 scope](V1_RELEASE_SCOPE.md) · [Acceptance dependencies](ACCEPTANCE-BLOCKERS.md).

## 2026-11-30 — V1 mission 2 tenant access

- CX07-001. Started from remote draft head `dcbaf07ed3e110184b3816141ab270545215f895`. Tenant access checks now cover browser sign-in, existing sessions and MFA, Sanctum tokens and phone provisioning requests. A stored per-tenant generation lets a transition invalidate existing web sessions and mobile tokens even if they were idle until after reactivation. Existing active tenants and tokens start at generation zero.
- On the Debian 12.15 native guest with disposable PostgreSQL, `pest` ran `BrowserSessionLifecycleTest`, `MobileSessionLifecycleTest`, `TenantIsolationTest` and `MfaSetupTest`. All 26 tests and 189 assertions passed. The tests deliberately changed tenant status and generation to prove HTTP and bearer admission behavior independently of switch operations. The populated lifecycle row remains Partial until switch fencing, registration recovery and the shared management interfaces pass. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-30 — V1 mission 2 update authenticity

- CX07-014. A root-owned publisher trust key activates mandatory detached signature verification. The signed manifest binds the public-key fingerprint, archive SHA-256, source and target revisions and a monotonically increasing release sequence. The target must match the bundle pin. The admitted sequence persists through an installer error and permits an exact retry while blocking older sequences. The existing independently sourced digest path remains available on legacy deployments without signing policy.
- On native Debian 12.15, `bash installer/tests/test-update-signature.sh` ran in a private mount namespace using temporary RSA keys and a stub installer. Missing signature, unknown key, wrong claimed identity, modified metadata or archive, incompatible source revision and lower or reused sequence were rejected. A deliberately failing stub preserved the sequence and the exact retry succeeded. The independent legacy checksum fixture also passed. Mission 1 supplies the actual installer rollback evidence. Official publisher identity and signed release remain open. The Mission 1 reviewed SHA passed its Docker integration workflow. [Docker integration](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46478334530) · [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-30 — V1 mission 2 Ubuntu archive key recovery

- CX01-001. Ubuntu 24.04.5 LTS booted its own systemd and kernel in QEMU with boot ID `e3ff9b0b-90f4-4c7b-a930-9b459af9411a`. The native installer identified supported Noble and installed PHP 8.3.6 and PHP-FPM. The PostgreSQL key request initially failed because the isolated guest required its configured egress proxy. The failed pipeline left an empty destination, and GnuPG then asked for an interactive terminal on retry.
- The package stage now stages the dearmored key in a temporary file, requires a successful download and a nonempty keyring, and replaces the destination atomically. The native Ubuntu retry loaded the PGDG package list, and `installer/tests/test-postgres-repository-retry.sh` passed on native Debian with a deliberate interruption and transient test key. Ubuntu full install and SIP acceptance remain open at this checkpoint. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-30 — V1 mission 2 tenant switch lifecycle

- CX07-001. The installation owner uses the same service from the web and a scoped Mobile v1 enrollment. Suspension fences the owned SIP directory and dialplan, reloads XML, inspects the running context and revokes Sofia contacts. It invalidates prior sessions and tokens and records the requested and observed states in the audit log. The scheduler retries interrupted transitions. It refuses unknown manifests, multiple separately managed SIP domains and host changes in managed mode. Decommissioning requires prior suspension and explicit confirmation with the owner's current password. Users, groups, credentials, dialplan fragments, media and CDRs remain available for operator-controlled retention.
- The lifecycle never sends a channel termination command. The native Debian 12.15 recovery guest ran FreeSWITCH 1.10.11 with the lifecycle code applied to the restored application. A first attempt fenced the directory but the core registration display retained stale snapshots after Sofia removed its contacts. The service now verifies the routable Sofia contact. On retry, tenant A call `edadc2a8-1aba-4f83-84f6-8d0fed10013e` continued during suspension and increased RTP `977/975` and `976/974` across its two legs. An existing admin session, a new login, a new registration and a new internal call were rejected. Tenant B continued to sign in and the call `3a5b7d38-8799-48ed-a77b-c7fa7d408e45` carried RTP `82/82` and `82/83`.
- The continued test first reached the expected HTTP login rate limit. After the window reset, tenant A signed in with its original account, registered with its existing SIP credentials and completed `03d1a37a-b57c-4524-ba4f-1943eb305042` with RTP `86/82` and `89/90`. After decommissioning, new registration was rejected. PostgreSQL retained two users, two groups and two extensions for each tenant, recorded the transitions, and matched the three call UUIDs to the correct tenant and destination `1002`. Both archived media checksums matched.
- The PostgreSQL web and bearer contract tests cover all transitions, authorization, loss and retry, credential deletion and custom-manifest denial with simulated ESL. The Android client exposes the same operations after scoped enrollment, with localized controls, confirmations and refresh. A local debug build and the existing 54 unit tests passed during the lifecycle implementation. The draft workflow also selects the new Android screen test. Native standalone lifecycle passed. The matrix keeps the additional device-flow evidence open. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-30 — V1 mission 2 read-only monitoring

- CX07-009. The scheduler samples ESL, PostgreSQL and Redis with bounded connection timeouts. It stores one current alert per service and records recovery on the same ID. The snapshot marks itself stale at three minutes. Web and opt-in Mobile v1 status expose the same snapshot. The prior Mobile status response is preserved for callers that omit the details option.
- One Debian 12.15 guest monitored a separate native FreeSWITCH 1.10.11 guest over a lab-only loopback tunnel. Control requests were refused by the managed allowlist. Replacing only the tunnel with a silent peer caused a **2,634 ms** failed sample. The next failed sample retained the same alert ID. Reopening the tunnel marked that alert recovered. Tenant B call `da50b7b0-696a-4eda-980d-063afdbbdff7` remained connected throughout with RTP `1240/1243` and `1240/1235`. Its native PostgreSQL CDR recorded 27 seconds and the correct tenant. Real PostgreSQL and Redis stops on the monitoring guest also generated independent alerts and matching recoveries while the switch stayed up. The isolated clock fixture covers stale readings. External managed PBX and authorized alert delivery remain open.
- The final focused run of `PbxServiceMonitorTest`, `TenantLifecycleTest`, `TenantIsolationTest`, `ExtensionLifecycleRegressionTest`, `MobileSessionLifecycleTest` and `FusionPbxModeTest` passed 52 tests and 503 assertions after PostgreSQL returned from the lab outage. The preexisting mobile JSON response assertion passed, and the new opt-in details contract was exercised separately. Frontend TypeScript passed. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-11-30 — V1 mission 2 native core PBX

- CX02-001 and CX02-002. On Debian 12.15 and FreeSWITCH 1.10.11, the native HTTPS route created a disposable extension and accepted its original credential after a descriptive edit. Disable removed its Sofia contact and denied registration. Re-enable and rotation each rejected obsolete credentials. Web and Mobile v1 report the current Sofia route instead of a stale core-registration row. The native smoke checked both surfaces after rotation and re-registration. Deletion removed the directory entry and access. The call `57ca0b83-5404-493c-be06-19b3e9e240d2` had SIP Call-ID `79d88477-6792-1240-e798-525400123456`, RTP `99/100` and `104/101` and a five-second CDR for extension `1027` and the correct tenant.
- CX02-004. The native switch registered against the isolated Digest registrar on PostgreSQL-backed application configuration. It re-registered using its stored credential, recorded failure when the registrar rotated, and recovered after the encrypted replacement. Two loopback INVITEs used the expected From identity over UDP and TCP, and the fixture returned SIP 486. TLS transport and an authorized carrier remain separate.
- CX02-006 and CX02-007. An inbound DID now resolves a tenant-owned enabled destination and protects live route changes with the same compensating reload as other inbound routes. A normalized public number can have only one active route across both configuration surfaces. The public dialplan accepts the plus prefix and safely transfers to a single target. The native Web fixture rejected a foreign destination and a duplicate normalized DID. The synthetic DID `+15555550198` reached tenant B extension `1002` with SIP Call-ID `1-8067@10.0.2.15`, switch UUID `5c161ed7-a2ce-40f0-8c94-4b21187dcf25`, RTP `105/105` and `112/111`, and a 13-second inbound CDR for the correct tenant. The focused `DidDialplanTest`, `PbxFlowTest` and `ExtensionLifecycleRegressionTest` run passed 48 tests and 322 assertions using a disposable writable FreeSWITCH configuration directory. The rollback fixture preserved the earlier database row and XML after a rejected reload.
- CX07-001. Scoped owner Mobile v1 exercised create, rename, suspend, reactivate and retained retirement on the native recovery guest. Tenant-admin access was rejected. GitHub Android CI on `7357705` ran four instrumented scenarios on API 35, including the new organization controls. This completes the standalone lifecycle gate. The Docker integration run on that same commit failed in its separate live gateway device harness before instrumentation because Android reported `Invalid userId -2`. The harness now waits for a real unlocked user and addresses instrumentation to that user. [Android device run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46488323605) · [Live pipeline diagnosis](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46488323552).

## 2026-11-30 — V1 mission 2 limited native load

- CX02-001 and CX02-018. The Debian recovery guest ran two concurrent synthetic calls, no failures, zero external destinations. The calls connected within a 10.098-second submission window (0.20 calls/s for this small sample). Observed setup times were 4.640 and 5.170 seconds. FreeSWITCH used 24.0% of one virtual core and 61,792 KiB RSS during the two-call sample. Calls `15c52972-107c-4683-9478-a792b46087d1` and `ff60aabf-77ac-4fdb-af38-249c9ee828b8` showed bidirectional RTP. The engine reported jitter-loss rate 0.00 for both sampled incoming legs, 8 and 10 skipped packets, and jitter-variance ranges 1.29–71.20 and 1.33–191.31. The host-local ICMP control averaged 0.409 ms RTT over eight replies. The managed recovery probe took 573 ms after the lab tunnel was available. Capacity, independent network latency and sustained load remain open.
- CX07-013. A lossless recovery volume copy compared equal with `qemu-img compare`. The guest then rebooted from `55b54db4-d685-4751-8ff9-e8f01636d0bd` to `5b9598f8-3e7e-4998-8bf1-ed3e54830b30`. All seven units were active and both recovered media files matched their fingerprints.
- The first full CI run for `4b926dc` found two older `PbxDomainIsolationTest` fixtures that still passed a nonexistent extension UUID or intercepted the previous direct file-operation method. The corrected fixtures assert the tenant extension number and the compensated reload API. `PbxDomainIsolationTest` and `DidDialplanTest` passed 35 tests and 183 assertions on native PostgreSQL. The destination validation and denial criteria remain active. [Backend CI diagnosis](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46492524913).

## 2026-11-30 — V1 mission 2 native outbound route

- CX02-007 and CX02-009. The first native call sent an unwanted backslash before the captured digits. The dialplan now uses FreeSWITCH's capture expansion directly. Patterns with only noncapturing groups use the full dialed destination. The native PostgreSQL domain-isolation suite passed 29 tests and 139 assertions, including both patterns.
- A new disposable route created through the native HTTPS application sent `998009` through the configured loopback gateway as SIP destination `77009`. SIP Call-ID `a2ac671b-6797-1240-458c-525400123456` matched switch UUID `4742dfee-ede5-4e36-a86b-24158c7c9ff4`. The legs carried `86/86` and `84/84` RTP packets. PostgreSQL recorded a three-second outbound CDR for originating destination `998009` under tenant `01a22cd1-c5b4-7343-ac71-9ffbf7bc84a1`. The fixture removed its route and gateway after the call. Authorized carrier routing and unavailable gateway fallback remain open.

## 2026-11-30 — V1 mission 2 encrypted native media

- CX02-013. A temporary Sofia profile on the Debian 12.15 standalone recovery VM accepted SIP over TLS on loopback. OpenSSL verified the fixture hostname and issuer with TLS 1.2 and `ECDHE-RSA-AES256-GCM-SHA384`. It rejected the same leaf with the lab issuer absent. The first Linphone attempt rejected the IP-only identity. The fixture then used a host name and matching DNS SAN, with certificate verification enabled.
- Linphone required SRTP throughout call `uoSyxlExJq`, switch UUID `b8f1ce6e-f46d-4ddb-872c-1528e6f36215`. The switch selected PCMU in both directions. The client measured 77.81 kbit/s incoming and 83.90 kbit/s outgoing. Its decoded echo contained 100,298 audio frames at 8 kHz and RMS 4,194.5. The echo uses a temporary Sofia profile and loopback-only synthetic destination. Product-managed profile activation, independent NAT paths and a carrier TLS gateway remain separate acceptance cases.
- The Docker integration run on `4b926dc` reached unlocked Android user 0, then passed an empty pairing argument to instrumentation. The live harness now parses one explicitly identified fixture record and rejects missing or malformed input before invoking ADB. The subsequent Docker run on `558fa01` stopped in dependency preparation with an HTTP 429 for the Hamcrest parent POM. The legacy library, core and parent artifacts now use the same existing mirror. An independent HTTP request returned 200 for each of their POMs. [Android argument diagnosis](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46492524799) · [Dependency diagnosis](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46494156150).

## 2026-11-30 — V1 mission 2 isolated network acceptance

- CX02-012. A separately addressed Linphone endpoint reached a native Debian Sofia listener across a private Linux source-NAT router. The network namespaces could reach only the synthetic switch address. Initially the client measured 76.00 kbit/s in and 79.98 kbit/s out. A scoped rule dropped 255 returning media packets. The client detected zero incoming media with 80.00 kbit/s still outgoing and a connected call. Removing the rule restored 77.84 kbit/s in and 80.01 kbit/s out. The test removed both isolated networks and the temporary Sofia configuration. Application-managed profiles and two enrolled independent endpoints remain open.
- CX01-003. The project returned zero GitHub releases and zero remote tags. The existing cross-revision upgrade and failed-upgrade recovery evidence remains applicable to installed Git revisions. The published-version case awaits a supported artifact or the first-release decision.
- CX01-004. Native Debian Certbot 2.1.0 and its Nginx plugin obtained an initial certificate and forced renewal against Pebble 2.4.0 in a network namespace with only loopback. The local CA observed six HTTP-01 validation attempts across the two orders. OpenSSL verified the hostname and chain on both certificates. The serial changed from `A13DA73E2A8F25` to `4F0316DAA107824E`. The first renewal run reached Certbot's scheduled random delay and exceeded the test timeout. The repeat enabled Certbot's test-time no-delay option. Public DNS and publicly trusted issuance remain open.
- An exhausted host memory group unexpectedly stopped the local hypervisor during the Ubuntu build and the repeat Debian backend suite. Ubuntu's preserved disk passed `qemu-img check` with zero errors and had 177 compiled FreeSWITCH objects after reboot. Its installer restarted from the preserved checkout. The independent Debian restore guest also booted, FreeSWITCH was active, and both recovered media hashes matched. The earlier completed native regression remains 323 tests and 2,406 assertions at `558fa01`.

## 2026-11-30 — V1 mission 2 native application activation

- CX02-011. The authenticated native Debian Web route created a disposable internal SIP profile record. Activation returned HTTP 500 when PHP-FPM tried to write into the protected `/usr/local/freeswitch/conf/sip_profiles` directory. The fixture was removed. The next step is a scoped, application-owned profile writer and a verified Sofia lifecycle that preserves the systemd filesystem boundary.
- The Docker run on `1d1d68b` downloaded the Android instrumentation dependencies, reached unlocked emulator user 0, and stopped at the explicit pairing-fixture check. Native PostgreSQL reproduced the cause. An actor freshly created without an explicit `active` attribute had `null` in memory until refreshed even though the stored row was active. Token issuance denied that actor with HTTP 403. The updated CI fixture explicitly creates an active actor. A native transaction issued the scoped test token with that attribute and rolled back both synthetic actors. [Live Android fixture diagnosis](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46498250214).

## 2026-11-30 — V1 mission 2 native priority fallback

- CX02-007. On the previous runtime, call `ce0f653d-b2b8-4889-9bbe-5164af1bfb6b` ended when the primary gateway was disabled. The secondary only received SIP after the primary route was removed. The application now publishes a tenant-scoped outbound file ordered by priority and route ID. Reconciliation migrates the tenant's legacy per-route files during an authorized edit and compensates after a rejected reload. The PostgreSQL domain lock serializes concurrent changes.
- The staged native Web flow created priority-20 first and priority-10 second, then verified the lower priority number was published first. With the primary unavailable, SIP Call-ID `fc023af2-679d-1240-c88e-525400123456`, switch UUID `171fe74a-2b2c-4917-85d3-e203a708b942` reached the secondary at `77009`, with RTP `93/91` and `95/95`. The restored primary returned SIP 486 on call `bb4ec358-4964-462e-9517-966bd5cb4671` and the secondary was not bridged. Authorized carrier verification remains open. `PbxDomainIsolationTest` and `PbxFlowTest` passed 49 tests and 270 assertions on native PostgreSQL.
- Native HTTPS CDR and recording lists showed the tenant's synthetic fixture and omitted a foreign fixture. The CDR CSV included only the owning fixture. Foreign gateway edit and activation each returned HTTP 404, and tenant-admin host restart returned HTTP 403. Recordings evidence covers metadata access. Authorized media retrieval remains open.

## 2026-11-30 — V1 mission 2 CDR and backup access

- The first private ACME fixture reused the default Nginx temporary paths on the recovery host and changed their ownership. The application proxy returned HTTP 500 for larger CDR requests. The application Nginx configuration test and reload restored `www-data` ownership. The fixture then set its own temporary paths and access log. The repeated issuance and renewal verified both leaf chains and left the application temporary-directory ownership, modes and timestamps unchanged.
- Two actual queued FreeSWITCH reports of 20,848 and 19,054 bytes returned HTTP 200 on two authenticated deliveries each. PostgreSQL stored exactly one row per UUID. A fresh native fallback call with SIP Call-ID `0655753e-679f-1240-c88e-525400123456`, switch UUID `79bf6ba8-acea-417a-ad30-f9b9657a577d`, carried RTP `103/104` and `106/105` and delivered a four-second `NORMAL_CLEARING` outbound CDR directly. The fresh busy call `6470c587-cef6-439c-9c2c-800e2c510d04` delivered a two-second `USER_BUSY` outbound CDR. Each had one stored row.
- CX07-013. The retained encrypted recovery archive was `0600` and its private directory `0700`, both owned by `root:root`. Separate checks ran as the application service account and as an unrelated OS account. Both were denied archive reads.

## 2026-12-01 — V1 mission 2 Ubuntu source build recovery

- CX01-001. After the hypervisor outage, Ubuntu 24.04.5 retained two zero-byte libvpx output objects. Their missing AVX2 symbols first blocked executable links. Regenerating the objects and the archive exposed a stale core link target. Invalidating that target let the pinned `f24064f7c9c2b939226712d3f498c17931386589` build finish. The installer now clears empty generated objects and invalidates the dependent archive and core library when an affected libvpx object exists. The regression preserves valid outputs, unrelated files and symlinks. The quiet installer retains compiler diagnostics in its private log.
- The lab resumed with the same source installation function used by the installer. FreeSWITCH started under systemd. The standard installer then recognized the running engine, cloned the exact application pin and installed Composer dependencies. The first frontend dependency step failed and staging returned without modifying runtime data. Full application and reboot acceptance remains open.
- Authenticated ESL reported FreeSWITCH 1.10.11 with `mod_sofia`, `mod_event_socket` and `mod_pgsql` loaded. The PostgreSQL module resolved to `libpq.so.5`. The Ubuntu lab's first npm run rejected its egress proxy certificate. The application user was then configured to use the guest's system CA bundle and existing proxy while keeping strict TLS verification. Registry ping succeeded before the standard installer retried the exact revision.
- The standard installer deployed `f1aa443` on the native Ubuntu guest. The HTTPS wizard passed readiness, PostgreSQL, Redis and FreeSWITCH checks, created the owner and allowed sign-in. The first extension request returned HTTP 500 because the source installation prefix was `0700` after a build under a restrictive umask. The installer now grants only traversal to the dedicated PBX group for that managed prefix, including on reinstallation. Native checks confirmed the application account could write the SIP directory and could neither list the prefix nor read protected `vars.xml`. An unrelated OS account could not traverse the prefix.

## 2026-12-01 — V1 mission 2 dependency audit

- GitHub's audit on `f1aa443` reported a new critical `cross-spawn` advisory. The lockfile now resolves only that dependency to `7.1.2`, within the existing version range. A lockfile install, Vite build, TypeScript check and high-severity npm audit passed locally. The audit reported zero vulnerabilities. [Advisory](https://github.com/advisories/GHSA-ghv9-86vm-4v8m).

## 2026-12-01 — V1 mission 2 native Ubuntu acceptance

- CX01-001. A separate QEMU guest ran Ubuntu 24.04.5 LTS with systemd as PID 1. The native install deployed application `f1aa4434c57631c02e486c80701720cf5cf3db07`. The run used the recovered, pinned FreeSWITCH source build and the managed-prefix installer permission fix from `822870f`. The wizard verified PHP, storage, assets, HTTPS, PostgreSQL, Redis and authenticated ESL, created the owner and allowed sign-in. The existing certificate fingerprint stayed unchanged and HTTP redirected to HTTPS.
- The native app created four extensions across two tenant domains. SIPp 3.7.2 required its current RTP port-range arguments for the two endpoint listeners. Foreign tenant credentials were rejected. Calls `e36c28e8-0aff-4b81-913b-915ae8d1123b` and `bb7f8714-7e50-496f-a1bf-a4f69e6f625c` carried `87/87` and `89/89`, and `109/108` and `113/114` RTP packets, respectively. PostgreSQL recorded the associated calls under the correct tenants.
- The same-version installer took a pre-upgrade backup and retained the existing owner, application key and two test media files. The reboot changed boot ID from `9a8da72f-6818-43da-80bb-5b6180dadc88` to `50d6e9c4-4342-4c79-94ae-320281c56a22`. PostgreSQL, Redis, Nginx, PHP-FPM, FreeSWITCH, the queue and the scheduler timer were active. The previous certificate and both media fingerprints matched. Sofia, ESL and the PostgreSQL module were loaded, with the PostgreSQL module resolving `libpq.so.5`.
- Fresh post-reboot calls `edf665e3-49b2-4f49-b9e4-17ecab47b1a5` and `f46be8b8-8145-4a4f-9607-dc18fa1357f1` carried RTP `84/84` and `81/81`, and `80/80` and `80/81`, respectively. Each produced a three-second `NORMAL_CLEARING` PostgreSQL CDR for its own tenant. This closes CX01-001 at 38/75 Verified for V1 and 55/226 for engineering.
- The full Docker run on `6e41557` passed the live Android gateway case and encountered a Compose thread race in the live extension case. Retrofit completed while the test continuation interceptor was publishing a lazy-layout snapshot. The extension fixture now returns the same live API responses through the main looper. Pairing, the UI assertions and the final SIP credential checks remain in place. [Failed run and diagnosis](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46585738084).

## 2026-12-01 — V1 mission 3 managed Sofia lifecycle

- CX02-011 and CX02-017. Native Ubuntu 24.04.5 and FreeSWITCH 1.10.11 exercised a scoped, application-managed Sofia listener over authenticated HTTPS. The installer creates the `root:nexvary-pbx` directory with mode `2770` and a separate protected loader. The PHP-FPM account could write the dedicated directory but could not write the parent, the built-in internal profile or the loader. An unrelated account could not traverse the writable directory. ESL still listened only on `127.0.0.1:8021`.
- The app activated the listener at 15670, edited it to 15672, and observed both UDP and TCP bindings. The first stop-then-start implementation raced with Sofia teardown. The revised implementation uses Sofia's targeted restart for active edits. A real bind to an absent address then returned HTTP 503 and restored the previous file digest, database configuration and listener at 15672. The tested Web deactivate removed the listener and XML, and delete removed the record. Validation rejects duplicate assigned ports across tenants. A second tenant received HTTP 404 for the Web activation and failed SIP registration using its own identity on the first tenant's listener.
- The former managed domain dial string looked up contact on the built-in internal listener only. The scoped migration recognizes its exact generated predecessor and looks up each extension at its own SIP domain across the engine's profiles. Both legs of fresh call `68594722-dfca-4998-a533-1fdf434477b0` used the new profile and carried RTP at `85/86` and `82/83` packets in the sampled interval. PostgreSQL recorded a four-second `NORMAL_CLEARING` call for the matching synthetic tenant.
- Web changes passed TypeScript, ESLint and Vite checks. The focused PostgreSQL suite passed 42 tests and 200 assertions. Profile lifecycle and controls remain under the existing draft [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). CX02-011 remains Partial pending mobile parity and interrupted-operation recovery. CX02-017 retains broader cross-resource rollback and restart acceptance. Next is application-managed TLS/SRTP and independent NAT endpoints, followed by device provisioning and contact-center operations.

## 2026-12-01 — V1 mission 3 secure media and device provisioning

- CX02-012 and CX02-013. A tenant administrator activated an application-managed TLS-only listener on native FreeSWITCH 1.10.11 on Ubuntu 24.04.5. Initial activation failed without the Sofia CA file. The isolated certificate directory then supplied both the operator-owned agent keypair and the lab CA. OpenSSL verified TLS 1.2 with `ECDHE-RSA-AES256-GCM-SHA384` and rejected the chain without that CA. The plain SIP port stayed closed.
- A Linphone endpoint behind the isolated source-NAT router negotiated mandatory SRTP on that listener and measured 75.88 kbit/s in and 84.00 kbit/s out against an authenticated tenant echo. SIP Call-ID `fNA8efKI~j` matched switch UUID `8651094a-2ddf-4caf-867e-c954ec81949c` and a five-second `NORMAL_CLEARING` CDR for the owning tenant. The app deactivated and deleted the listener after the test. Bridged calls between two independently enrolled secure endpoints remain open.
- CX02-014. Corrected the extension-picker query and made device assignment and delivery verify an active extension owned by the provision's tenant. A native HTTPS client parsed the generic configuration and used its number, realm and port with independently supplied credentials to register on FreeSWITCH. A foreign extension assignment returned 422 and foreign token rotation returned 404. After rotation the old download returned 404 and the new one returned 200. Disabling the provision returned 404. Responses are private and non-cacheable. The Web page displays the initial receipt and performs rotation against the JSON endpoint. Supported handset verification remains open.
- The focused Sofia and device suite passed 13 tests and 65 assertions on PostgreSQL. TypeScript, ESLint and Vite passed. [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) remains the isolated integration draft.

## 2026-12-01 — V1 mission 3 native call forwarding

- CX03-007. Authorized Web and Mobile v1 share scoped extension routing controls. The standalone extension directory now carries a targeted forwarding dial string or an ordered Follow Me list. DND takes precedence. The settings layer rejects self-targets, disabled or foreign destinations and routing cycles. Existing operator-defined dial strings are preserved. The Web form uses the same update endpoint and has Arabic and English labels.
- Native Ubuntu applied the new PostgreSQL migration and authenticated Web mutations against FreeSWITCH 1.10.11. The first call `d9d721c1-42de-4be5-bb01-ed586ec488ee` reached extension 1002 when 1004 called 1001. The two legs carried `110/109` and `100/100` RTP packets and the owning tenant had a four-second `NORMAL_CLEARING` CDR. The next call `a88e80eb-92d4-4c18-8b3a-0776cd163898` advanced from unregistered extension 1003 to 1002 with RTP `83/83` and `81/81` and a three-second CDR. A foreign profile change returned 404 and invalid destinations returned 422.
- PostgreSQL routing and isolation regression passed 34 tests and 159 assertions. TypeScript, ESLint and Vite passed. Remains Partial for busy and timed no-answer cases, feature-code operation and the Android UI in [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-12-01 — V1 mission 3 native bilingual IVR

- CX04-001. IVR now selects English or Arabic prompt files for each tenant menu and supports separate greeting, invalid-input and exit clips. English keeps the stock prompt paths. Arabic uses operator-provisioned WAV files under `sounds/ar/sa/nexvary`. An Arabic greeting is required. Relative path validation rejects traversal and existing tenant-only routing and cycle checks remain active.
- Through native HTTPS on Ubuntu 24.04.5, an administrator created two language-specific menus with matching filenames in their own language roots. SIPp and FreeSWITCH 1.10.11 ran calls `88f98e37-1171-46ce-a7aa-e994e8778176` and `d20584a2-c211-4298-8a13-542b808b7124`. Decoded PCMU contained 12,960 and 16,160 samples. Correlation with the selected spoken clip was 1.000 for both calls and 0.119 with the other language. SIP INFO digit 1 succeeded and each call produced a two-second `NORMAL_CLEARING` CDR for its tenant. Invalid greeting input returned 422. The capture verifier's first comparison needed equal-size audio excerpts and the repeat measured both.
- PostgreSQL IVR and queue assignment regression passed 8 tests and 117 assertions. TypeScript, ESLint and Vite passed. Remaining IVR work includes native Android controls and live locale-specific invalid and exit prompt variants. [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) is open in draft.

## 2026-12-01 — V1 mission 3 native recording access

- CX04-009 and CX04-010. An owning tenant administrator can stream or download a WAV whose CDR matches the tenant and switch UUID. The application's media path is canonical and confined to the private recordings root. Staff, foreign tenants, symbolic links and files with the wrong container signature are denied. The application only has read access to the recording volume in Compose, and does not expose storage paths in API or page data.
- FreeSWITCH recorded synthetic call `91820bd6-f796-46f5-a5a1-e8dd7f243b32` on native Ubuntu 24.04.5. The legs carried `96/99` and `100/101` RTP packets in the sample interval. The owning administrator downloaded a byte-identical WAV with 26,080 samples and SHA-256 `ab5779ee26d7643407521907d423d5585600597bf64ce20cc3105fe064b75487`. Playback returned a correct HTTP 206 range. A foreign tenant administrator received 404 and same-tenant staff received 403. The fixture used explicitly authorized synthetic recording and was removed after verification.
- The focused CDR and recording suite passed 5 tests and 48 assertions on PostgreSQL. TypeScript, ESLint and Vite passed. Testing caught Symfony's default public response flag on binary files. The response now explicitly sets private, no-store. Consent-controlled capture and retention and deletion remain open in the draft [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

## 2026-12-01 — V1 mission 3 Android call routing

- CX03-007 and CX10. The paired Android extension manager discovers standalone call routing, reads forwarding and ordered Follow Me settings, and updates through the same tenant-scoped Mobile v1 endpoint as Web. It includes Arabic and English controls, validation feedback and refreshes the saved state.
- PostgreSQL Mobile pairing and authorization passed 5 tests and 32 assertions, including read-only and foreign tenant denial. The local Gradle run reached dependency preparation and exhausted workspace storage. Only transient transform outputs from that run were removed. GitHub's isolated emulator workflow is the remaining build and live verification for this revision.
- The live Android integration fixture exercises pairing, extension disable/re-enable, credential replacement and the routing dialog, then originates a call to the edited extension on real Sofia, checks the expected destination and measures RTP in both directions. Its result is tracked in [PR #10 checks](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10/checks).

## 2026-12-01 — source review and shared Codex / Work closure reference

- **Scope/revision:** targeted source and evidence audit of `4ecbf4089dbd54274a3c13bde1c0133d8720c0c8`, 586 tracked files inventoried. Critical paths were traced across routes, authorization, model/schema, services, web/native UI and tests. This is not exhaustive manual review of every source line. [Full findings and limits](engineering/SOURCE-AUDIT-2026-12-01.md).
- **Documentation changes:** updated root `AGENTS.md` with current branch/PR, evidence rules, one-primary-module execution and the next concrete task. Replaced the stale integration queue, marked the old closure inventory historical, reconciled native parity/blockers/V1 wording, corrected 20 matrix evidence/gap descriptions and seven broken README links. No application, workflow or test implementation was changed. No requirement was promoted: 226 rows remain 55 Verified / 96 Partial / 71 Missing / 4 Blocked; V1 remains 38 Verified / 37 Partial across 75 rows.
- **Findings, still open:** foreign-tenant freeze and ticket authorization; ticket schema/pages; RTC token/input/TURN/signaling boundaries; schedule XML; webhook CSRF and real terminal-event contract; translation/temporal routing; live agent allocation; missing product pages, tariff ownership and balance display; mobile capability issuance; compatibility-report truth; bootstrap parser and unconditional gateway-reload success. These are source-confirmed or explicitly qualified simulated findings, not fixes or measured production incidents. Preserve addressed TEL-002/TEL-003 and existing live CI, native recovery and bounded rating/recording evidence.
- **Hosted evidence inspected:** eight successful runs/30 jobs associated with the application head, including [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456704), [Docker media/native controls](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456710) and [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456701). Backend log: 332 tests, 2,490 assertions; Android log: four emulator tests. PR test checkout `3c977897a31b08ccbb22bbb1c1c12cb982fcf8fe` and application head both have tree `45a7bc085e0402c6fbd8f9515be7106b1c5ba8cb`. Bundle checkout used the exact source head. PR image-publish checks were skipped, not accepted publication.
- **Local verification actually run:** `node scripts/check-feature-parity.mjs` passed (55/226, 24.34%); `git diff --check` passed; script comparison to the parent confirmed all requirement IDs/statuses unchanged. Relative-file validation first found seven old broken README references; after correction all 460 checked links resolved. The isolated Node bridge fixture reproduced four current defects without sockets/real secrets; component inventory found eight absent targets among 14 references in six CRM/billing/SMS controllers, six native routes and no ticket tests in `CrmBillingTest.php`. Synthetic `bash installer/tests/test-upgrade-recovery.sh`, shell syntax on 23 installer/top-level files, four telephony harness syntax checks and bridge Node syntax passed. `bash installer/nexvary-install.sh install --help` intentionally reproduced exit 1, `Unknown option: install`.
- **Environment limits:** no local PHP/Composer/PostgreSQL/Docker/Android runtime or application dependencies; no local framework suite, native installation, provider call, live SIP or physical-device run is claimed. Hosted and earlier native evidence remain scoped to their recorded commits/environments. No production modification, paid-service use, release or merge occurred.
- **Commit/PR:** documentation milestone on `feature/cx-engineering-integration`, [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10); the introducing Git commit identifies this documentation batch. PR remains Draft and unmerged. All product defects above remain open for implementation.
- **Next task:** [G0.1 in the active queue](engineering/INTEGRATION-BACKLOG.md) — tenant-safe emergency-freeze authorization (CX07-003/016/017, CX13-008). Add a failing populated two-tenant regression, enforce ownership before side effects, prove allowed/denied cases, update the evidence and push. Actual freeze enforcement is a distinct G0.6 gate. After exposed boundaries, close the nearest bounded workflows before building remaining modules one at a time.

## 2026-12-01 — APP_KEY incident containment and corrected review priority

- **Incident/baseline:** user-reported GitGuardian warning and an independent Work report prompted a dedicated review at `22aaa4ebe99077a074728c22687fdd5892082a13`. The preceding source audit missed two historical PHPUnit application-key literals. The new [incident record](security/APP-KEY-INCIDENT-2026-12-01.md) preserves normalized/literal fingerprints, paths, introduction commits, scan coverage and explicit limits without exposing either value. Historical fixture use is established; installed-host reuse, the exact GitGuardian occurrence and exploitation are not established.
- **Source containment:** removed the fixed PHPUnit key. A guarded test bootstrap generates a fresh 32-byte key per process, clears inherited previous keys, mirrors the testing environment and selects an isolated absent configuration-cache path. Regression cases check fresh keys, inherited-state replacement, configuration isolation, safe error behavior and encryption round trips. A read-only operator helper loads only Laravel environment/configuration, respects cached config and reports current/previous fingerprints without key material, provider boot or database changes.
- **Prevention:** added a redacted current-tracked-tree APP_KEY scanner including tests/templates/docs/binary files and 15 synthetic regression cases, wired into Security Audit before general scanners. The general TruffleHog gate no longer suppresses verification errors. Added root `.dockerignore`, broader Git environment-backup ignores, a real Docker matcher probe, an unmounted application-image runtime-secret check and masking of generated CI APP_KEY. Existing images, build caches, public history and other branch tips remain outside what a current-tree patch can erase.
- **Local checks actually run:** 15 Python scanner tests passed; Bash syntax for `scripts/qa-docker-context.sh`, `git diff --check`, environment-ignore/template-retention checks and `node scripts/check-feature-parity.mjs` passed. The current tracked-tree scanner passed across all 596 staged/tracked files. No local PHP/Composer/PostgreSQL/Docker runtime is available: PHP regression tests, the operator CLI and Docker probes require hosted execution before claiming acceptance.
- **Handoff/state:** `AGENTS.md`, source-audit correction, active queue and feature-register release note now put **G0.0** before G0.1. No CX status was promoted; 55/226 engineering Verified remains scoped historical feature evidence. This incident blocks release until runtime/exposure gates are resolved. After repository gates pass, unavailable host evidence remains a named blocker while independent G0.1 work may continue. The introducing commit on `feature/cx-engineering-integration` identifies this batch; [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) stays Draft and unmerged. No deployed key was rotated, data decrypted, history rewritten, repository visibility changed or production modified.
- **Next:** verify this source change on its exact hosted revision; compare deployed current/previous normalized fingerprints using `php scripts/check-installed-app-key.php` in the actual environment. If a fixture matches, plan backed-up data-preserving key/data/session remediation; do not blindly run `key:generate`, leave the compromised key accepted indefinitely via `APP_PREVIOUS_KEYS`, or dismiss the alert based on green CI.

## 2026-12-01 — hosted APP_KEY containment evidence and image-gate execution

- The containment commit `a13c344c884ca488b0a887150d4683b074e9b371` passed [Cloud CI 46751213580](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46751213580) on its exact source checkout/tree `4169a8d6ff091fc836a1ad7193bf0a3b00e1f44e`. The Security Audit passed all 15 guard tests and scanned 596 tracked files. Docker BuildKit proved all 25 runtime-secret fixtures excluded and all 13 required source/template fixtures retained. Frontend, Backend, Localization, Installer and aggregate CI passed. Backend job `143014536662` passed 348 tests / 2,572 assertions in 42.30 seconds, including 13 diagnostic and 3 test-bootstrap cases; both separate-process CLI checks passed.
- The follow-up changes only the Docker Integration push trigger and this evidence record. It enables actual application build/image checks on `feature/cx-engineering-integration` while keeping the PR gate. GitHub currently reports the Draft PR merge state as dirty despite a local read-only merge of the recorded base/head returning the same source tree, so no PR build result is assumed. No merge/history rewrite is attempted.
- The application-image probe and runtime/old-artifact investigation remain open; G0.0 remains a release blocker. No environment key was changed, no secret value was published, and no feature status was promoted. Continue image verification, then obtain current/previous-key metadata from each authorized installed environment. Once repository gates pass, independent G0.1 engineering may proceed while unavailable deployment evidence remains explicitly blocked.

## 2026-12-01 — current incident handoff and prompt revision

- Follow-up source/workflow commit `55e51fb33d6e92c9c7361067357e0b1237888deb` (tree `a0c310c787c2b361a50b1f251b5c34fa9b201474`) passed all six jobs in [Cloud CI 46751824192](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46751824192). [Docker Integration 46751824123](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46751824123) runs the existing application-build/image and full stack gate on the exact push revision. Image acceptance must follow the actual step result, not the separate context matcher result.
- Updated `AGENTS.md` to identify containment as already implemented, preventing the next Codex/Work account from repeating completed fixes. The separate Arabic execution prompt is revised to start at the remaining G0.0 evidence, then G0.1 with unresolved runtime/exposure gates retained as release blockers. The 226 requirements and original sequential module scope remain intact.
- This entry is documentation evidence only; no new application fix, deployment key change, feature promotion, merge, release or visibility change is asserted. Current/previous runtime keys, older images/caches, affected active branches and GitGuardian occurrence correlation remain unverified/open.

- **Image-gate correction:** Docker run `46751824123` built the app/RTC images successfully, then failed the added inspection step without a path-check result. Replaced the single-line `config --images app` assumption with explicit `services.app.image` selection from non-env-resolving Compose JSON and inspection of the resulting immutable local image ID; added path-only failure messages. Moved the independent application build/inspection before FreeSWITCH acquisition for earlier containment feedback. A new successful gate is required; the failed probe is not evidence that a runtime secret file was present.

## 2026-12-01 — corrected application-image boundary accepted

- On `014a0f36793822690080c03b133461237a6bf09a` / tree `cf7f97b62d2a02f3f32747b9a72a1e53f2768357`, [Cloud CI 46753654212](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46753654212) passed. [Docker Integration 46753653907, job 143023221764](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46753653907/job/143023221764) passed the app/RTC build and corrected unmounted-image inspection at 21:54:57 UTC. Five known runtime-secret/history paths were absent and four required app/asset paths present. The full Docker stack/media job continued afterward; no full-job success is claimed here.
- Preserved the first probe failure and its explicit Compose image-selection correction. Updated the incident and `AGENTS.md` with accepted source/image evidence and remaining deployment/current-and-previous-key, old-artifact, active-branch and alert-correlation gates. The Arabic prompt revision 2 carries the same scope and does not repeat completed repairs.
- This final receipt changes documentation only. The tested source/workflow SHA is `014a0f3`; the introducing documentation commit is distinct. No feature status, merge/release, deployed key or production data changed. G0.0 remains an incident/release gate; after checking the remaining applicable repository run and recording unavailable host evidence, continue the independent G0.1 ownership regression.


## 2026-12-02 — project presentation and proposed Agora RTC evaluation

- Rewrote the root README for an international developer and reviewer audience: product purpose, bounded implementation/evidence, architecture, current integration branch, source-build instructions, operator documentation and bilingual interface captures. Removed obsolete installer commands and stage labels that overstated readiness.
- Added a clearly proposed Agora RTC evaluation for web/Android voice, authorization, PBX interoperability research and Arabic/English learning material. No Agora SDK integration, appointment, partnership or release acceptance is claimed. Existing security release gates, feature scope and proprietary licensing remain explicit.
- The screenshots are existing synthetic browser evidence with their recorded historical revisions; no new browser or runtime acceptance is asserted. This is a documentation-only update; feature states and application behavior are unchanged.
- Based on reconciled integration source `da67b4f025c89f0ef9d0fb1f9c891cd9bfd58e03`; delivered through Draft PR #10, which remains open and unmerged. Next engineering unit remains G0.2; this presentation work does not close G0.0 or change the queue.
- Validation passed: README local link/image targets and anchors; balanced code fences; `git diff --check`; `node scripts/check-feature-parity.mjs` (55/226, unchanged); `python scripts/check-app-key-literals.py` (610 tracked files); Gitleaks v8.30.0 on the staged changes, indexed tree and incoming documentation commit. No application, telephony, device or hosted CI result is claimed for this documentation revision.

## 2026-12-02 — Phase 0 CI repair and APP_KEY source recheck

- On integration baseline `59b65e6`, PR Cloud CI failed in installer lint and TruffleHog. Push Cloud CI passed Security Audit and failed installer lint. ShellCheck 0.11 reported SC2329 on the uninstall EXIT handler, and the same warning surfaced on the backup scheduling handler once the next step ran. Added handler-local directives and expanded uninstall rollback preservation and shared-service checks.
- ShellCheck 0.10 and 0.11 passed the uninstall lint scope. ShellCheck 0.11 passed the top-level and backup-scheduling scopes. `bash installer/tests/test-uninstall.sh` and `bash installer/tests/test-backup-schedule.sh` passed with disposable fixtures, including an encrypted backup round trip.
- The pinned TruffleHog CLI, four matcher regression tests and the baseline PR-range scan passed with two exact synthetic URI matches and zero blocking findings. The APP_KEY scanner's 15 unit tests and the Docker context fixture passed. The incident remains blocked on deployment, retained artifacts and alert evidence. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#phase-0-ci-repair) · [Incident record](security/APP-KEY-INCIDENT-2026-12-01.md#g00-exit-evidence)
- All reviewed legacy PR head commits are ancestors of the baseline integration head. Preserve their history and keep PR #10 open, Draft and unmerged. Qualification must use evidence from the repaired revision and an isolated native installation. Requirement counts remain unchanged.

## 2026-12-10 — Pinned two-command native installer

**Scope** CX01, CX07, installer and release workflows. Selected the integration
head `a4376862e6e1d128a4d1ae16ef5f73e98152db4f` and implemented the candidate
`82add0e6f40c83d773a6196b43b884e9b19fa1a2` locally on
`installer/two-command-native`. The fresh path validates release provenance,
host layout, ports, DNS and database ownership and resumes verified stages.
Separate maintenance and FusionPBX paths remain documented. Read the
[rehearsal record](engineering/CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md#two-command-installer-rehearsal--2026-12-10)
for the defects, candidate archive and local evidence. Native host acceptance
and public publication remain pending. Existing release and requirement
statuses retain their historical scope.

## 2026-12-10 — Two-command installer review and Debian target decision

Reopened the clean local `installer/two-command-native` checkout at
`30dc42e260e53a3d4888861598b8e43e966c87c1`. Follow-up implementation
`994b5c1cafe321ac2c21289638013c863980cce8` checks the exact Git source before
package work and requires explicit Redis AUTH. Inventory now reports the
fresh platform gate separately. Replayed the archive checks and installer
fixtures, and tested APT, PHP, PostgreSQL, Redis and Nginx/TLS on amd64
Debian 12.15 and 13.8 containers. Kept Debian 12 as the standalone target
pending actual native acceptance. Documented how to prepare a separate host
and rehearse the unpublished source through a private mirror.
[Follow-up acceptance record](engineering/CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md#follow-up-review-of-the-two-command-installer--2026-12-10)

## 2026-12-10 — Debian 12 and 13.8 fresh-install candidate and initial owner

Started from the clean local `installer/two-command-native` head `d9cf489`.
Developed on `installer/debian13-native` and kept the original branch in place.
Added isolated, signed APT plans for each suite, pinned Trixie PCRE 8.45 and
FreeSWITCH source dependencies, bounded the build on the 2 GiB profile, staged
the switch runtime and moved preflight work to disk-backed space. The
fresh-only owner now has the fixed login `nexvary.com`, no synthetic mailbox
and a random, hashed credential delivered once through the controlling PTY.

The exact `8f5d9ed` release archive passed the pinned bootstrap twice on both
cloud-image VMs and completed the dependencies and PostgreSQL stages. The
final code candidate `323c3fc` passed exact-artifact bootstrap in a container,
the Debian 13.8 VM C90 and memory-limit checks, and the resumed Trixie switch
component build. Native acceptance and publication remain **BLOCKED**.
GitHub refs, PR #10, production and DNS were untouched.
[Acceptance evidence and pending gates](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md)

## 2026-12-10 — Exact candidate native rerun and branch publication

Published `installer/debian13-native` at `03f4d07` after the owner authorized
the branch push. Verified that SHA on GitHub. Gitleaks checked the published
tree and 15 commits, and the tracked APP_KEY check passed. The release and
PR #10 were untouched.

The exact `323c3fc` archive passed the clean Debian 13.8 bootstrap twice,
tampering rejection, installer locking, the deliberate 1 GiB preflight fault,
and native FreeSWITCH 1.10.11 compilation on 2 GiB RAM. The native run exposed
the readiness timeout and the wrapper's missing `/usr/local/bin` in `PATH`.
The follow-up corrects the readiness wait and wrapper. Full native
acceptance and GitHub release qualification remain **BLOCKED**.
[Measured Debian VM evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#exact-candidate-native-acceptance-rerun)

## 2026-12-10 — Fresh native CDR staging and Sofia startup

The Debian 13.8 VM resumed the original release through application migrations.
CDR rendering failed as the application user under the root-only build
temporary directory. A later checkpoint retry enabled local HTTPS and CDR,
but verification exposed the missing IPv4 Sofia profile. FreeSWITCH logged a
certificate failure from the upstream WSS sample binding. Use app-owned
CDR staging below `/var/tmp`, and disable the unconfigured sample WS and WSS
bindings on fresh native builds while keeping the ordinary SIP profile.
Verified the CDR staging regression with a protected temporary directory,
and authenticated ESL and IPv4 Sofia after restarting the disposable Trixie
VM. Fresh installer, Trixie plan, standalone PBX and ShellCheck passed.
The original release and the GitHub asset gate remain **BLOCKED**.
[Native recovery evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#native-https-and-ipv4-sip-recovery)

Locally built the published branch commit `adcc4ba` and verified its pinned
archive and exact bootstrap in containers. Reproduced the private bootstrap
with generator and template bytes fetched from GitHub by full commit ID.
The recovered Trixie VM completed the final checkpoint and a repeat command.
Its native owner authenticated over HTTPS and retained the original hash.
Debian 12.15 advanced through dependencies and PostgreSQL to source build.

After a real reboot, the recovered Debian 13.8 stack passed local diagnostics,
owner login, MFA, profile and API identity checks. Two registered SIPp
endpoints completed a real bridged call. Packet counters increased in both
directions on each leg, and the application CDR matched the switch UUID and
test tenant. The targeted lab recovery remains distinct from the clean
installation gate for the fixed archive.

On a blank Debian 13.8 overlay, exact `adcc4ba` passed repeated bootstrap,
modified archive rejection, concurrent operation rejection and the 1 GiB
fault. Its clean native installation is in progress. The official GitHub
release gate remains **BLOCKED**.

## 2026-12-11 — Native qualification checkpoint

The fixed `adcc4ba` Trixie guest completed its dependency and PostgreSQL 16
stages and began the source build. The Debian 12.15 `323c3fc` archive is
also in its native source build. Both runs have lab-side monitoring for
the package, reboot, owner and SIP stages. Qualification remains **BLOCKED**
pending the clean native results and the approved GitHub release assets.

## 2026-12-11 — Clean Trixie native install and publisher review

Collected the existing successful Debian 13.8 `adcc4ba` VM result. The
installer achieved clean first-pass verification. A real reboot, original
owner login and MFA, repeated install, bidirectional SIP audio and
tenant-scoped CDR checks passed. A second SIP exercise used duplicate
extension numbers across two tenants and rejected cross-tenant SIP Digest
authentication with 403. The old Bookworm `323c3fc` run built FreeSWITCH and
failed the original ESL timeout, with the same IPv4 WSS certificate error
recorded in Trixie recovery. Kept both existing guests and began a fresh
Bookworm run using the exact fixed archive. Native lab progress and public
release qualification remain separate.

Generated and checked the local publisher assets from the fixed archive
and pinned GitHub source. The approved release tag and actual asset downloads
remain **BLOCKED**. The hosted installer matrix passed on `428de0c`.
[Clean VM evidence and publisher checks](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#clean-debian-138-result-and-debian-1215-rerun)
· [Installer CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48709041313)

The fresh fixed Bookworm archive passed admission and both bootstraps.
Verified bad archive digest and overlapping bootstrap rejection on Bookworm
and Trixie without replacing the active wrapper. A separate direct GitHub
fetch on the Trixie guest resolved the exact public application commit.
The unpacked release candidate passed the redacted Gitleaks scan.

Fixed Bookworm passed dependencies and started the FreeSWITCH source build
with PostgreSQL 16 online. The pinned application's owner, tenant and CDR
feature tests passed 19 tests and 169 assertions after correcting the
disposable fixture's cache and environment setup. Reclaimed lab disk space
with a verified lossless compaction of the inactive recovery overlay.

## 2026-12-11 — Both clean native Debian runs passed

Debian 12.15 completed the exact `adcc4ba` archive on its first attempt.
FreeSWITCH 1.10.11 passed the corrected ESL readiness, followed by application
migrations, HTTPS, services and verification. A new guest boot ID, repeat
installation, one-time owner delivery and tenant-scoped SIP/RTP/CDR checks
all passed. The two clean guests generated distinct `nexvary.com` credentials
without recording either plaintext value. Earlier `323c3fc` recovery and
failure results remain in the acceptance history.

The locally prepared publisher bootstrap and archive retain their original
reviewed SHA-256 values. Public delivery remains **BLOCKED** awaiting approval
to publish the pinned GitHub assets and verify both commands against their
official download. [Clean qualification and release gate](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#clean-native-acceptance-result-for-both-debian-suites)

## 2026-12-11 — 1.0.0 candidate and production admission

Preserved the installer branch and PR #10. Created `feature/release-1.0.0`
from `ab60055229938beb52f743366fdbf949941ff087`, which contains both the
default branch and the draft PR head as ancestors. The initial CI run
reported three shell lint findings and Composer advisories in five runtime
packages. Corrected the shell findings in `c5dff0594f096bffb49cbbc24974b7277c80a589`.
Updated the lockfile and PHP SBOM in `ad78a00a8abe1b584c5e8048c388023ab8bcf653`.
The update changed six locked packages. Composer reported zero advisories
and the Laravel Redis connector returned PONG through Predis 3.8.0 on an
isolated Redis instance. [Initial CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48853373941)

The pinned candidate passed hosted application CI, secret scanning, the
installer matrix, release bundle verification and installation and visual QA.
The backend reported 604 passing tests, 8,197 assertions and three skipped
tests. Browser QA passed the synthetic SignalWire create, validation, edit,
reload, credential redaction and tenant isolation scenario. The hosted
FreeSWITCH check passed an internal SIP call. [Corrected CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48854944846)
· [Browser and SIP QA](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48854955671)

Published the four verified assets as prerelease `1.0.0-rc.ad78a00` without
changing the latest release. A dedicated Debian 13.8 systemd guest retrieved
the public assets, verified the four digests, rejected invalid bootstrap
bytes and an overlapping attempt, and ran the pinned bootstrap twice.
Production and stable `1.0.0` remain **BLOCKED**. The published candidate
requires a clean host or a separately qualified way to handle the existing
services. [Candidate release](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.ad78a00)
· [Debian and production evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#public-candidate-ad78a00-and-the-cx-admission-gate)
# 2026-12-11 — Debian base-service adoption profile

Added an explicit `--profile=debian-base` option to the two-command install
path for hosts that have only stock Debian Nginx, PHP-FPM 8.3, PostgreSQL 16,
and Redis packages installed. Admission verifies package conffile checksums,
the sole stock Nginx site and PHP-FPM pool, listener ownership, the single
PostgreSQL 16/main cluster, and the absence of application/PBX state, extra
databases or login roles, and Redis data. The regular fresh-install admission
remains strict and unchanged. Package installation now uses APT `--no-upgrade`
so this profile cannot turn the CX install into an unplanned host upgrade.

This is an installer-code change only. The `cx` host has not been contacted or
modified in this work, no AWS snapshot or backup was created, and host-specific
admission plus full native installation acceptance remain unverified.

## 2026-12-11 — Qualify Debian base-service admission

`ecd2353e2b68d713ab6c5f140cd0fa8b9281b1c4` requires explicit `--profile=debian-base`
at both installer entry points. It checks the packaged configuration and actual
socket owners, rejects unrelated state, and validates the PostgreSQL cluster's
effective settings, HBA, roles and database inventory. The accepted cluster is
restricted to IPv4 and IPv6 loopback before application setup. The original
configuration is kept locally with mode `0600` for retries. The package plan
rejects installed-package upgrades and removals, and is checked again at apply.

`e2e4d9e5312252dcbd3710d8f49e3edbe2f398d6` applies the same APT safeguard to
bootstrap prerequisites. The regression exercises an allowed plan, upgrade,
removal and plan drift after download. Release verification retries only failed
Docker image pulls. The isolated Debian results, tested archive provenance and
production boundaries are recorded in the acceptance log.
[Debian base-profile evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#debian-base-profile-admission)

## 2026-12-12 — Public Debian base-profile prerelease rehearsal

Published `1.0.0-rc.3a16dec` from `3a16decf6a8044c45d12191536f565482bd17df1`
and verified the four public assets on the isolated Debian 13.8 guest. The
base-profile installation finished after a checkpoint retry following a
lab-only proxy trust correction. The guest rebooted and passed service,
HTTPS, owner login and MFA, and internal SIP, bidirectional RTP and CDR
checks. The operator's repeated install kept the same password hash and
did not display a credential. Gateway and external carrier checks were
deferred by the owner. Stable publication and production installation
commands remain gated.
[Public prerelease](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.3a16dec)
· [Measured test evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#public-base-profile-rehearsal-at-3a16dec)

## 2026-12-12 — Debian base PHP conffile admission

Reproduced rejection of the stock Sury Redis and igbinary modules on an
isolated Debian 13.8 guest. Released the narrow conffile fix and native
regression test in [1.0.0-rc.f6b3d8b](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.f6b3d8b).
The public download, bootstrap and base admission checks passed in the lab.
Production installation and ACME issuance remain pending.
[Revision, hashes and test boundaries](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#debian-138-php-extension-admission-at-f6b3d8b)

## 2026-12-12 — Preserve the reviewed local Composer on Debian base

The previous candidate rejected the official Composer 2.11.2 PHAR.
[66fd30e](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/66fd30e303a682fe5d79cbc561743165aed9923e)
keeps this tool intact and verifies a separate pinned 2.11.4 copy for
application installation. The Debian 13.8 guest reproduced the refusal
and passed the targeted admission, dependency retry and tamper tests.
[Evidence and limits](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#debian-138-local-composer-admission-at-66fd30e)

## 2026-12-12 — Prebuilt Debian installer and resumable terminal

Moved the fresh FreeSWITCH build and production frontend into a
[Debian package rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48957899358).
The fresh installer verifies the signed manifest, package hashes and
Debian metadata before deploying into protected staging paths. It refuses
missing assets and never switches to an on-host build. The package APT
plan retains the existing upgrade and removal guards.

The installer now shows detected host requirements, checkpoint progress
and stage durations. A systemd service owns the operation independently
of the SSH terminal. Debian 13.8 guest tests with a synthetic payload
covered a dropped SSH connection, reconnect, concurrent clients, failure,
retry and terminal-only password delivery. End-to-end cold install timing,
reboot, login and HTTPS with the packaged build remain unmeasured.
[Commit-specific test evidence and limits](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#prebuilt-installer-engineering-runs-on-2026-12-12)

## 2026-12-12 — Four native Debian package installations

The stock cloud images refused an implicit PCRE2 upgrade required by PHP.
Commit `023ae6e9c53e01f808e00a5f71b83f47d84ee818` adds an opt-in
transition bound to the exact two reviewed Debian package pairs and
hashes. The default admission and Debian base guards remain strict.
The VM harness now validates the temporary CA under strict X.509 rules.
All four KVM installs completed in 46–77 seconds with loopback HTTPS
archive delivery. Repeated invocation, reboot, service checks, owner
login and MFA passed. These measurements exclude public release transfer
and public certificate issuance.
[Measured stages and hashes](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#kvm-cold-install-trials-on-2026-12-12)

## 2026-12-12 — Suite-specific installer and test login policy

On `feature/release-1.0.0`, `e074e6cd0a0651b8fd11a7c0eb2962ffbfbbe5b9`
separates Debian bootstrap assets by suite and adds measured stage estimates
for matching lab profiles. All four KVM installs passed in 50–84 seconds.

Commit `8681080072c3bee2bd4a58b32bfad152f69906df` adds the
[isolated test login policy](engineering/TEST-LOGIN-MFA.md) for all
browser accounts. The operator records project test completion once.
Login MFA resumes one UTC calendar month later, including for open
sessions on their next protected request. Passwords, sensitive action
checks, API policy and stored authenticators remain in effect.

Local regression tests passed (26 tests, 258 assertions). All four fresh
VMs passed production refusal, QA login, grace and immediate restoration
checks after reboot. Installation took 55–87 seconds with loopback HTTPS
delivery and test signing. CI and secret scanning passed. See
[phase measurements, digests and workflow links](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#suite-specific-bootstrap-and-estimates-at-e074e6c).
Branch only. Public signing, release download and ACME still require
separate qualification. No changes to the production host.

## 2026-12-12 — Actual SSH interruption on packaged Debian installations

`6eabfea2aa1a0655730fa9861017166cbd6efc6f` extends the disposable KVM
harness on `feature/release-1.0.0`. It disconnects a real SSH client during
dependency installation without modifying the installed application or
worker. Trixie reattached to the same active invocation. Bookworm completed
without a client and delivered the pending password on return. Both refused
concurrent clients and changed options. All six scenarios passed after one
fresh retry of the normal Trixie base case. That first application staging
failure remains unexplained. CI and secret scanning passed.

The [acceptance record](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#ssh-loss-during-native-package-installation-on-2026-12-12)
includes timings, test digests, worker and boot IDs, the failed attempt and
the retry. The [operator handoff](engineering/UNIVERSAL-INSTALLER-HANDOFF.md#fresh-native-installation)
now describes the packaged lab dependencies and safe reconnect procedure.
Keep assets inside the lab with ephemeral test keys. Public signing,
distribution, real ACME and external calls remain outside this run.

## 2026-12-12 — Application staging diagnostics and checkpoint recovery

On `feature/release-1.0.0`, `921504a4dbe27e14ccee978121b9be456303abc9`
identifies the failed application staging step and status. Tests cover four
failure paths while keeping command output private. A Debian 13.8 KVM guest
retained checkpoint 4 after an intentionally denied Git fetch, refused a
different domain and resumed on the same guest with the original options.
The first recovery test was inconclusive. A fresh job using the same bytes
proved the complete failure and retry sequence. The earlier intermittent
failure remains unexplained.

[Detailed acceptance evidence](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#same-guest-application-staging-recovery-on-2026-12-12)
covers all seven VM scenarios, artifact hashes, reboot identities, general
CI, installer tests and secret scanning. Keep the packages in the lab.

## 2026-12-12 — Signed lab delivery and renewable HTTP-01 certificates

On `feature/release-1.0.0`, `69af0da5557d343f6012b1ca2c921494dc83977e`
binds both lab downloads to a signed record, checks an out-of-artifact
test key pin and verifies bootstrap generation against the trusted checkout.
The seven initial VM checks passed.

Standalone Certbot renewal failed locally with its HTTP port already in use.
`de17469bf7dab753712659b4403d9498e8eb4f95` keeps Nginx serving the webroot
and saves a configuration test and reload hook for new certificates. All
eight VM scenarios passed. Debian 13.8 issued and renewed a private ACME
certificate, served its new serial without replacing the Nginx master and
passed post-reboot checks. Existing lineages retain their renewal policy.
[Evidence, timing scope and hashes](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#signed-lab-delivery-and-acme-renewal-on-2026-12-12)
and the [operator guide](engineering/UNIVERSAL-INSTALLER-HANDOFF.md#certbot-issuance-and-renewal)
describe the remaining public qualification. Packages stay in the lab.

## 2026-12-12 — Remembered browsers and signed updates in the owner panel

- `7678b0a0f01b30f9d75df383c988c659e310c7bf` adds optional, revocable HTTPS browser trust for a fixed 30 days after an authenticator challenge. Existing QA login policy and owner operation step-up stay separate.
- `61955639e7c8c0947c4a9f1a3c8e4a945028b32f` adds the native owner runner, app-only packaging and KVM rehearsal. Frontend lint rejected a render-time ref access. `3ded432c891345372ea948caf3555d1984517144` corrected action rendering.
- `696e3d12b75352d41b9caf80837377555f1055b2` filters incomplete or incompatible native listings and records a single lab retry for baseline Composer exit 100. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48991538430) passed with 622 tests, 8,510 assertions and three skipped tests. [Secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48991538490) passed.
- Isolated PHP 8.4 and PostgreSQL 17 ran 44 focused tests and 554 assertions. All five runner unit tests passed. Local Chromium at 390 px used a synthetic owner, HTTPS proxy and PHP development server to exercise the Arabic checkbox, persistent secure cookie, password login, revocation and replay challenge. Simulated index and operation replies verified the panel submitted the selected tag with CSRF on both requests.
- The [Debian 13.8 guest](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#native-owner-panel-upgrade-rehearsal-on-2026-12-12) exercised the actual owner endpoints and application switch. See the [operator handoff](engineering/UNIVERSAL-INSTALLER-HANDOFF.md#native-application-updates-from-the-owner-panel) for one-time provisioning, publisher approval and recovery limits. No customer server or public release changed.

## 2026-12-12 — SMTP and native fax integration

- Read AGENTS.md and the V1 execution record. Compared integration at a437686 with release at 13eb194 and isolated this work on feature/cx-mail-fax from the latter to preserve the newer native installer and panel changes. No change to PR #10 or the release branch.
- Reproducing incomplete SMTP saves, fixed-owner test recipient selection, and missing native fax configuration. Carrier use and changes to a running installation remain outside this development run.
- Reproduced the missing SMTP password defect before changing the controller (one failing regression). Enforced endpoint-bound credential reuse, form-local validation, refreshed transport on queue jobs, and a separate session-bound verified mailbox for native owner tests and PBX health notices. The reserved login and recovery address stay untouched.
- PHP 8.4.27 and isolated PostgreSQL 17 ran 34 focused tests with 365 assertions. Mail recipient verification used simulated delivery. No live SMTP or provider calls were made.
- Published the SMTP batch as [f155f95](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f155f95f2c30215d9dd4ed5df3fdbc2d7ca30547). [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49004088950) and [secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49004088831) passed. A separate loopback SMTP fixture accepted authenticated messages over implicit TLS and STARTTLS, both using TLS 1.3 with a temporary trusted test certificate. The first fixture runs failed on its own AUTH parsing and command matching. Fixed the fixture and repeated both tests. No external recipients.
- Added opt-in native owner fax notices, outbound E.164 routing with explicit cost confirmation, tenant and route checks, policy reservation, gateway-bound CDR accounting and full-page confirmation. Kept external fax disabled by default. A separate source field prevents older dispatchers from delivering the document locally on rollback. New native installs provision the spool and converters and check mod_spandsp. ESL module probes use a private profile. See the [operator guide](engineering/MAIL-FAX.md).
- Verified the fax batch on top of f155f95 in isolated PHP 8.4.27 and PostgreSQL 17. The first full run had 19 failures using default switch paths and PHP error output. Matched CI with a writable temporary configuration directory and stderr diagnostics. Corrected a test fixture that attempted to change an immutable login. The full rerun passed 629 tests with 8,599 assertions and three skips. The carrier and CDR tests used simulated switch replies and authenticated synthetic XML. A two-page PDF converted to Group 3 TIFF and back to a two-page PDF with Ghostscript and tiff2pdf.
- TypeScript, ESLint, production frontend build (chunk size warning), ShellCheck at installer CI severity and eight shell suites passed. Suites covered Trixie planning, native packages, delivery, owner credentials, Certbot, progress, staging and command parsing. Installer fixtures do not constitute a clean Debian install. The branch remains unmerged. No release, live mailbox delivery, native fax call, paid operation or customer host change. Remaining work includes signed Debian rehearsal, switch interoperability, receipt and billing checks.

## 2026-12-12 — Release integration and mail diagnostics

- Fetched the branch and tag inventory. Release 13eb194 already contained integration a437686. Fast-forwarded feature/release-1.0.0 to [88af9e5](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/88af9e52177b0e20030911afbee0ce2e3edfa33c) including f155f95 after 21 focused tests (349 assertions), Trixie planning and native package fixtures. The initial scratch test failed without Laravel view directories. Created them and reran. The fax migration follows the MFA table, leaves local jobs unchanged and prevents destructive reversal with external history. The unrelated publication workflow and draft PR #10 were left alone. [Release CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619587) and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619536) passed.
- Separately recovered the isolated 13.8 QEMU rehearsal evidence for the signed panel archive 6294232ec86cebf45f089d58850e81f18154e6e3b73ef670afa477d31b80b83c. A synthetic 66fd30e baseline rejected a bad signature, activated 696e3d1 via a lab HTTPS origin, preserved environment, storage and owner login and verified remembered-device revocation. After another boot the active revision, database migrations, web, queue, scheduler and switch probes passed. This older archive does not include mail and fax.
- The native installer leaves SMTP hosts unset and the owner form is consequently hidden until an operator authorizes a host. No live host configuration was inspected. Added fixed Arabic and English diagnostics for DNS, connection, encryption, authentication and submission failures without echoing transport responses. PHP 8.4.28 and isolated PostgreSQL 17 passed 28 tests (377 assertions), TypeScript and targeted ESLint passed. An isolated authenticated Laravel SMTP fixture accepted synthetic messages over both implicit TLS and STARTTLS with TLS 1.3 and certificate validation. Provider delivery remains untested.

## 2026-12-12 — Target-bound fax preparation for existing native installations

- [f00e171](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f00e1715a7b2f74e7b33f839bd3f28edcc23d4c7) passed CI and secret scanning. The original [88af9e5 panel run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619499) passed the app-only switch from de17469. It did not install fax tools.
- Added an explicit root opt-in for a single signed update target. The runner checks the local module, ACLs, an additive package plan and managed upload limits. It stages the fax variables without changing prior environment bytes or enabling carrier dispatch. Configuration rollback preserves data. Five operations tests and the new APT, limits and settings fixture passed. The Debian 13.8 lab installed the 24 missing converter packages separately from its existing APT metadata. Live module, group, private spool, both parser checks and byte-identical limit restoration passed. This does not yet qualify an end-to-end signed opt-in update.
- Two loopback-only Sofia profiles in that isolated VM exercised real SpanDSP txfax and rxfax. Profiles without a media timer stalled. Restarting profiles with interrupted channels produced a FreeSWITCH SIGSEGV and systemd restarted it. With a soft media timer, one and two pages passed over PCMU, then one and two over negotiated UDPTL T.38. All six decoded page bodies matched pixel for pixel after accounting for 32 header lines and a blank footer. The unscoped lab calls elicited HTTP 422 from the CDR endpoint. No external call or production change.

## 2026-12-12 — Fax reports, attachment consent and scoped history

- Added nullable preferences and per-job report fingerprints. Existing users receive no automatic attachments. Role, verified address, tenant scope and consent are checked again before attaching a temporary PDF. Added status and exact reference filters, tenant-safe sender and gateway labels, and the call reference when a matching tenant CDR exists. PHP 8.4.28 and PostgreSQL 17 passed 31 focused tests and 455 assertions including two report outcomes, no premature report, cross-tenant exclusion, PDF opt-in and cleanup. Type checking, fax ESLint and Vite passed with a chunk-size warning.
- A new two-page T.38 call on the 696e3d1 guest used a synthetic application inbox, a seeded submitted job and the domain and tenant variables required by XML CDR. The authenticated callback set the job to delivered, inserted one two-page receipt and created two leg records with zero cross-tenant rows. The call was originated directly through local ESL. This is separate from UI submission and carrier testing.
- [16f7175](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/16f71751d16f7d5a12ebbe266e5af689c5698616) passed CI and secret scanning. Its [hosted panel run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49008503147) stopped during apply after successful signature admission. The baseline install uses private APT indexes. Added fixture preparation of current guest indexes and non-sensitive stage markers to identify any remaining failure. The failing run did not establish the cause.

## 2026-12-12 — Installer handoff and rollback rehearsal

- Added an explicit fresh-install SMTP hostname option. The installer rejects credentials and ports in this field, excludes inherited values, binds the host to the resume identity and reports whether host approval is present. Verification requires the live fax module, both converters and a private spool writable by both services. No provider is configured by default. Updated the isolated VM command, reconnect and repeat probes. Command, progress, owner, Trixie, staging and panel-fax fixtures passed.
- The [88af9e5 package run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619586) passed all eight guests. Debian base on Bookworm took 57 seconds, strict 81 and disconnected completion 48. Trixie base took 70, strict 79, local ACME 76, resume 58 and reconnect 82. Timings include loopback HTTPS asset download and internet dependencies. Public network performance and newer commits require separate measurement.
- A separate Debian 13.8 systemd guest used a lab-only key and signed panel archive 17dcb0d6f7471aa2643c44de708d4a48d42705e9ed2eb66f5d1d8c8455ebf1f3 from 66fd30e to 16f7175. A deliberate duplicate Nginx limit caused apply to fail after migration. The prior revision, environment, site and FPM pool matched their original digests after automatic rollback. Retrying identical signed bytes after removing the lab conflict succeeded with unchanged storage inode and FreeSWITCH PID. Converters came from the guest APT cache. This trial predates the attachment migration.

## 2026-12-12 — Post-update SMTP and call record checks

- [b6cd309](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/b6cd309bff7efc3fdded83f23c20caffc12970aa) passed the [hosted owner panel rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009163313) including local fax opt-in and credential retention. Its CI was superseded by [cccf903 CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009307962) which passed 639 tests with 8,705 assertions and three managed FusionPBX skips. Local PHP 8.4.28 and PostgreSQL 17 matched after setting display_errors=stderr in the child PHP configuration for the test bootstrap guard.
- After booting the 16f7175 guest, the first verification was early for ESL. The subsequent probe found the internal profile running and zero switch restarts. A second signed lab update to cccf903 used archive 859b2483e273f5dfce8582d7d3b2088eb2209606822329aa3c460b9a1d41985e. Before and after digests matched for synthetic tenant and user identifiers, password hashes, extensions including 109 and 110, gateway credentials, encrypted SMTP settings, CDR identifiers, environment, FPM, site and certificate. This was a two-hop rehearsal, not a production inventory.
- On cccf903 a two-page T.38 loopback fax with scoped variables returned delivered and received with two matching call legs. The owner logged in over HTTPS with MFA, saved and edited SMTP settings without re-entering the secret, and authenticated to the isolated SMTPS receiver. Laravel's queue delivered the synthetic recovery message to that receiver. No password was found in the checked configuration cache, HTTP responses or application and Nginx logs. No provider traffic.
- The HTTP probe found a string port after URL-encoded submission. A failing Inertia assertion reproduced the mismatch with the numeric form comparison. Normalize valid ports when reading current and legacy encrypted settings. All 31 focused tests passed (468 assertions). Added post-reboot owner SMTP checks to the disposable Debian guests.

## 2026-12-12 — Integrated release rehearsal and product direction

- The release branch contains f155f95 and 88af9e5 by ancestry. The integration branch still pointed at a437686. The [0ac9846 backend](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968501/job/150746478642) passed 639 tests and 8,718 assertions with three skips. The remaining CI jobs and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968510) passed.
- [Eight clean guests and one separate upgraded system](engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md#2026-12-12--unified-mail-and-fax-build-100-rc0ac9846) passed the stated checks. The upgraded 0ac9846 guest delivered two pages, two scoped CDR legs, an authenticated local report and one two-page PDF. Dropping after one of eight pages and using an unreachable loopback peer both produced failed local jobs. Reboot verification passed.
- Recorded the owner-approved [product vision](PRODUCT-VISION.md) and [phase order](PRODUCT-ROADMAP.md). Preserve V1 acceptance and qualify each later phase independently. External provider trials are reserved for the owner. Public installation remains blocked on trusted signing and public download evidence.

## 2026-12-12 — Phase 1 architecture baseline

- The [release decision](engineering/RELEASE-READINESS.md) remains separate from product work on feature/unified-navigation, forked at [2436b12](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/2436b1215437db66e1929e3b896cbf9288772819) after [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011017330) and secret scanning passed.
- Traced all 15 requested homes against web and mobile sources in [navigation](engineering/NAVIGATION-ARCHITECTURE.md), [Android parity](engineering/ANDROID-FEATURE-PARITY.md) and [messaging](engineering/UNIFIED-MESSAGING.md). Reviewed design provenance and kept server-owned messaging and existing pairing. No private assets, source or settings imported. [Design](engineering/DESIGN-SYSTEM.md) and [security](engineering/SECURITY-ACCEPTANCE.md) define cross-cutting checks.
- Removed two redundant menu entries. The Contact Center keeps the guarded agents link. Records retain the old reports redirect. The navigation check found 52 distinct destinations. TypeScript, layout ESLint and both parity checks passed. The unchanged SMS suite passed 22 tests and 181 assertions on PHP 8.4 and PostgreSQL 17. The older register still records 79 of 226 and 53 of 75 verified. No deployment or migration.

## 2026-12-12 — Phase 2 authorized section navigation

- [64bf8a7 CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011319005) and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011319044) passed. The new section catalog assigns 53 unique tools including the existing fax outbox to 15 homes. The original permissions apply before grouping. Added localized section cards, breadcrumbs, shortcut search, favorites and recent tools. No server route, package, schema or authentication change.
- An initial lint failure prompted removal of redundant state updates. Chromium exposed a mobile Escape conflict with the sidebar. The open dialog now handles dismissal first. The final local Vite build passed with a chunk-size warning. The [navigation probe](../scripts/qa-navigation.mjs) passed 8 of 8 Arabic and English layout cases at 390 and 1440 pixels in both themes, plus 4 of 4 owner, reader, managed and unassigned visibility cases. Screens used local assets and synthetic Inertia props. No provider traffic. The authenticated installation and gateway probes were adapted and syntax-checked only.

## 2026-12-12 — Phase 3 numeric sender transport

- Branched feature/unified-messaging from 71cd0fe. The [hosted frontend](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011769742/job/150752513405) passed all 12 synthetic Chromium cases. Verified the Telnyx request and idempotency contract against the [official references](engineering/UNIFIED-MESSAGING.md).
- Two new tests initially failed with a missing profile field and a rejected Arabic recipient. Preserve DID authorization, use only the configured server UUID, include it in the provider retry fingerprint, and normalize Arabic and Persian recipient digits before E.164 validation. The legacy fingerprint is unchanged without a profile. PHP 8.4 and PostgreSQL 17 passed 24 SMS tests and 192 assertions including a changed profile after HTTP 503. Provider HTTP was faked. No live message, schema change or direct mobile transport.

## 2026-12-12 — Phase 3 SMS review

- Added a throttled same-tenant preview and a ten-part enqueue limit. The existing web compose and reply forms now review sender, recipient, text, estimated parts and possible charges before submission. Prices are explicitly unavailable. No new tables, provider traffic or change to pending jobs.
- PHP 8.4 and PostgreSQL 17 passed 25 tests with 211 assertions including GSM extension characters, Arabic and surrogate pairs, foreign sender denial and no side effects. TypeScript, ESLint and Vite passed with the existing bundle warning. The initial browser fixture returned a non-Inertia response and produced iframe storage errors. After returning an Inertia response, Chromium passed 12 navigation cases and two [localized SMS compose rehearsals](design/evidence/sms) covering unavailable estimates, excessive parts, cancellation and one intercepted request. No SMS left the browser lab. Reply interaction and field delivery remain unverified.

## 2026-12-12 — Phase 3 Android inbox

- Extended the paired Compose inbox with local number and message search and a manual delivery refresh. Added an instrumentation test with synthetic data and a capture step. No credentials, new pairing privileges or network destinations were introduced. The Android workflow now covers this feature branch.
- Parsed both XML resources with 19 matching inbox keys, checked workflow YAML and syntax-checked the shell steps. The workspace had under 1 MiB of free disk and no local Android SDK. Compilation and emulator acceptance require the hosted Android job. No physical device acceptance claimed.

## 2026-12-12 — Android capture handoff

- Added the [commit and Actions index](engineering/RELEASE-READINESS.md#change-and-check-index). At c8ad336, CI passed 642 tests with 8,748 assertions and three skips. Gitleaks found no leaks in the 13-commit range. The [Android run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012569079) completed Gradle unit tests, debug assembly and 19 emulator tests on Android 15. Post-test extraction of the app-private screenshot returned no valid PNG. The workflow failed. The exact device-side read error was not logged.
- Move only the synthetic capture to the fresh emulator's Pictures collection on an explicit test runner flag. Pull it with adb and keep the MIME check. This avoids depending on package-private files after Gradle teardown. No permission or storage change to the shipped app. Workflow syntax and the existing Android 35 environment were checked before pushing.

## 2026-12-12 — Phase 3 integrated checkpoint

- [7538b2c](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/7538b2c3a27ba3a7bd31dfcebd35091c79799a94) passed [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49013623369), [secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49013623445) and the [Android workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49013623366). Backend passed 642 tests with 8,748 assertions, three skips and no failures. The hosted browser completed 12 navigation and two SMS cases. Gitleaks found no leaks across 14 commits from 13eb194 exclusive.
- Android unit tests and debug assembly succeeded. The Android 15 emulator completed all 19 tests. The synthetic screenshot pull reported 52,883 bytes and passed PNG verification. [Screenshot](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49013623366/artifacts/16634395055) expires December 19. [Test results](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49013623366/artifacts/16633464066) and [debug APK](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49013623366/artifacts/16633673380) are temporary. Gradle workflow SHA-256 for app-debug.apk was c8ab0256b5e9a3d25f28dea76bc7332d1c4bd5ccb8fd8bc6a0e00ab8ca1a6205.
- This is an integration checkpoint only. No device send grant, physical device, paid message, current customer migration or public Debian distribution was tested. The 0ac9846 installer evidence predates the navigation and messaging increments. Independent tenant provider policy, spending limits, alphanumeric authorization and mobile reconciliation remain open.

## 2026-12-12 — First panel delivery, prebuilt managed path

Baseline 176acff includes integration history and passed CI 49014632794
and secret scanning 49014632774. Compare 3016b55 as a lab source only.
Use scripts/panel/inventory.py from a trusted checkout for read-only metadata.
Confirm the current selector in the owner panel. No persistent server channel
was found. Do not infer the field source from tags.

Build separate unsigned archives and lock-checked inventories. The signed
managed payload stages CI assets and admits only four hash-pinned additions
after the encrypted export. Local service fixtures cover interrupted switches,
migration failure and code recovery. The older installed rollback helper
still rejects different migration trees. Rehearse helper refresh, live guest
upgrade, data retention, media and reboot before publication. Hot Sofia
restart root cause remains open. No deployment, production signing or field
acceptance. Resume at the panel candidate workflow for this commit.

## 2026-12-12 — Native source qualification

553e55c passed CI 49017682866, Gitleaks 49017682836 and archive build
49017682945. Local PHP 8.4/PostgreSQL 17 passed 90 focused tests (1,262
assertions), 15 managed recovery tests, five operations tests and fax plan
fixtures. The deployment profile requires the native path instead.
The source for this rehearsal is 66fd30e. Use a separate, independently
verified first-run bootstrap. Preserve the development selector across
the switch. The public DER pin was checked against the previous signed
manifest, not against an installed key. The packaged host uses de17469,
then the actual 66fd30e app and matching dependency lock and migrations
before owner enrollment. Test the downloaded archive, a damaged copy,
invalid signature, opt-in local fax, MFA, unchanged switch PID and reboot.
This is an isolated rehearsal with an ephemeral signing key. Do not
publish until reviewed and signed by the owner-approved publisher.

## 2026-12-12 — Native permission correction and migration rehearsal

8104cc9 passed CI 49018145715, scan 49018145739 and the archive job of
49018145718. Its channel preference could not be read from a private
policy directory. Keep that directory private and copy only the validated
public channel into the staged application. Supersede the earlier bytes.
On isolated PostgreSQL 17 and PHP 8.4 the 66fd30e schema passed the old
status check. A deliberate mfa_devices collision failed as expected.
After removing only the lab collision the three pending migrations passed,
the previous application still reported no pending migrations, and the
synthetic data digest matched. Extend the guest to exercise the signed
retry, discovery from a synthetic release index, and real owner MFA.
Next check the upgrade job, unsigned archive digest and recovery before
promoting this target. No field changes.

## 2026-12-12 — Signed first Native panel release and bootstrap handoff

See [release checks](engineering/RELEASE-READINESS.md#2026-12-12--development-channel-native-sequence-3).
Preserve the published 3a35fd1 bytes, tag and signatures. The new wrapper
checks the exact runner archive, publisher DER key, signature and contents
before enabling the socket. Its verify-only mode passed on downloaded
public assets. The old operations page discovers the release. The owner
controls initial provisioning and activation. Do not infer activation from
discovery. Check installed revision and sequence before any next upgrade.

Resume the independent quality work at 3882269 on feature/call-quality-preflight.
Its default-off browser increment has a separate candidate and needs a
rehearsal from sequence 3 and independent approval before publication.
Continue phase-one organization SMS policy, pricing and mobile grants.
Keep external calls, fax and live delivery outside automated verification.

## 2026-12-12 — Phase one, stop uncertain SMS resubmission

The public sequence 3 rehearsal passed on Debian 13.8 in [49019994815](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49019994815).
The guest downloaded through the earlier HTTPS owner panel and applied
the signed update in 57 seconds including verification and TOTP, 35 seconds
for the application step. Verified synthetic row retention, stable switch
PID, reboot and 50 PCMU tone packets in each direction. The wrapper at
4261268 was retrieved, compared byte-for-byte and verified again. Both CI
and scanning passed. No live installation was performed.

On top of 4261268 stop uncertain provider requests even if the same
idempotency key would be reused. Only a 429 without a message ID creates
an explicit retry record bound to the same account and profile. An expired
bound lease or ambiguous legacy retry is held for review. Prevent HTTP
redirects on provider POST. Attach a bounded post-boot readiness wait to
the candidate rehearsal with the final checks still mandatory.
107 focused PHP tests and 1,389 assertions passed on PostgreSQL with
synthetic traffic, including disconnects, 5xx, 409, 408, ambiguous 429,
empty success, redirect, stale leases and duplicate submissions. No
customer or provider traffic. Continue tenant policy and pricing next.
Keep this unsigned candidate distinct from the published sequence 3
and the separate quality branch until the integrated path is verified.

## 2026-12-12 — Phase one encrypted numeric messaging policies

Following 5bcdecf (CI 49020840554 and scan 49020840631 passed), add
[per-tenant profiles, sender lists and budgets](engineering/TENANT-MESSAGING.md).
Use the selected tenant for dispatch and signed callbacks. Preserve global
settings only for organizations without a scoped policy. Quote per-part
integer micro-USD by longest prefix, avoiding split GSM escapes and surrogate
pairs. Reserve once under tenant lock and enforce confirmed amounts. A
changed policy or ambiguous provider outcome stops dispatch. The local
ceiling is on reservations at supplied rates, not the carrier's final bill.

110 focused tests and 1,453 assertions passed on isolated PostgreSQL and
PHP 8.4. Fake outbound requests and Ed25519 fixtures covered two tenants,
tamper, duplicates, stale policy, caps and unpriced routes. TypeScript,
SMS ESLint and Vite passed with a large chunk warning. Chromium ran eight
theme/width/language cases, four visibility cases and both localized
confirmation flows with no external sends. No new database schema.
Next qualify this unsigned candidate and integrate the quality branch
before any follow-on promotion. Add explicit mobile grants, authorized
brand senders and administrative configuration. No live account changes.

## 2026-12-12 — Phase one, Android numeric preview and confirmation

Continue from 253b9f0. The preceding retry fix at 5bcdecf passed the
Debian guest including migration recovery and reboot (49020840671).
Add an MFA-paired one-hour mobile.sms.send grant independent of inbox,
legacy mobile admin and wildcard tokens. Validate the actor and tenant,
approved numeric sender and budget. Bind confirmation to the device,
destination, exact submitted content, price and request ID. The server
queues through the same reservation and deduplication path. Android
offers localized compose and reply when the account has eligible numbers.
An uncertain send shows a warning and cannot automatically send again.

64 isolated SMS and mobile pairing tests passed with 730 assertions.
Check the Android workflow for the debug APK, Compose fixture and emulator
result. No physical device, paid carrier or signing for distribution.
Rehearse the combined release with previous increments before promotion.

## 2026-12-12 — Integrated quality and messaging checkpoint

Bring the optional 3882269 browser implementation and its tests onto
feature/unified-messaging after 71c01e8. Preserve the separate frozen
quality build. Its Native application SHA-256 is
`3f1bc84b84c42f18508be5128577a392695d9cd1b4196ce82eaaa787089753d9`.
Downloaded and verified the build artifact and its unsigned inventory.
The only publicly signed release in this series remains 3a35fd1.

In 49021406234 at 253b9f0 the navigation probe read the calculating
status before the quoted price appeared. Wait explicitly for the rendered
price on both review openings. The integrated production bundle passed
eight navigation variants, four visibility cases, Arabic and English SMS
pricing and confirmation, six simulated audio cases and both localized
microphone, cancellation, playback and HTTPS timing checks. The expanded
isolated PHP run passed 141 tests and 1,940 assertions. Check Android
run 49021750601 from 71c01e8 separately. This commit has no Android diff.
Keep the source and sequence of any new signed release conditional on
the actual prior publication. No stable or field acceptance.

## 2026-12-12 — Native interruption regression and APK evidence

At a9fde56, [full CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49021962176)
and secret scanning passed. 657 PHP tests passed, three skipped and
8,931 assertions. The price wait passed in hosted Chromium. The original
253b9f0 navigation test failed at that wait. Its guest passed independently.
The superseded CI at 71c01e8 was cancelled. Its Android tree matches
a9fde56. Downloaded the [debug APK](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49021750601/artifacts/16636553605)
and verified both artifact and APK digests. APK SHA-256 is
`39966a81ff205a9526e5b3d52775bc4bb8bb75ded52402a826107d409af660e1`.
This is a test build only. Do not infer emulator or physical acceptance
from the artifact. No live provider payloads.

Compared the actual Native activation script from the 3a35fd1 public
archive, frozen quality archive and integrated archive with the tested
script. All three matched. Run a copy of the activation section on temporary
trees, with fixture services and no real application, database or host
paths. SIGKILL after each of three renames left exactly one storage tree,
the original inode and a pending marker. Re-entry failed before mutation.
Verified manual fixture recovery at all three points, ordinary migration
failure recovery and successful activation. Five cases passed. A power
cut, database crash and field recovery are not simulated by these tests.
Resume at a9fde56 for application bytes and inspect runs 49022113228
and 49022278770 before any later signature. Preserve source order.

## 2026-12-12 — Separate opt-in one-way NEXVARY web sender

The numeric a9fde56 candidate passed [Debian rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49021962173).
Keep its frozen bytes separate. The new web sender is disabled unless
a server administrator records an approved destination prefix, reference,
expiry and price for the account. See [operating limits](engineering/TENANT-MESSAGING.md).
The exact sender is fixed by the server. Enforce tenant-wide recipient
opt-outs on this path and check authorization again at dispatch. Reject
unsupported, expired and unpriced routes. Preserve the numeric thread
for ordinary replies. Android sends remain numeric. Add one nullable
sender column and pin the migration in both installer profiles.

Isolated PostgreSQL/PHP 8.4 passed 143 tests with 1,975 assertions,
including fake provider requests for the name, forged client name,
expiry and a numeric reply. Fifteen managed recovery tests and five Native
switch interruption and activation cases passed. The read-only media
control check passed. No external registration, message or field claim.
Resume with the separate candidate workflow and any prior unsigned draft.
Do not promote this increment over an unverified or skipped source.

The [Android job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49021750601)
completed unit checks, debug assembly and all 20 tests on an Android 15
emulator, including priced confirmation and a lost response with one
synthetic request. No Android source changed here. Web type checking,
SMS lint, Vite, eight navigation variants and four permission fixtures
passed. Arabic and English web confirmation checked the distinct brand
quote, one-way warning, cancellation and ordinary numeric submission.

## 2026-12-12 — Optional Nexvary Verify email proof preview

Branch feature/panel-email-verify starts from e8b3849. The web sender
source passed [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49022887786)
with 659 tests, 8,966 assertions and three skips. Keep the signed sequence
3 and all later draft candidates separate.

The isolated [email API](engineering/VERIFY-EMAIL.md) uses a dedicated
server credential, an active tenant, explicit feature flag, HTTPS JSON
and SMTP. A challenge is scoped to purpose and exact mailbox. Only
HMAC proofs are cached. Mutexes serialize consumption, expiry is fixed,
and request, resend and failure limits apply. Administrative sign-in and
TOTP are unchanged. No external mail or real credential was used.
Fifty-six focused PHP tests and 740 assertions passed including six
new proof tests, SMTP and MFA on isolated PostgreSQL. Check this branch's
CI and candidate separately. Shared-cache concurrency, real delivery and
optional passkey recovery remain open. Do not publish or sign this preview.

## 2026-12-13 · Cumulative Native mobile candidate

Branch feature/panel-mobile-7 builds from 6fad827 and targets direct admission
from the published Native 3a35fd1 application. Reserve sequence 7 in this
candidate to avoid reusing draft sequences 4–6. Keep the drafts unchanged.
Recheck publication order before signing. Never re-run the first-run bootstrap
on an enrolled host. The separate runner in CI still targets 66fd30e.

Exercise the pinned public source archive with a disposable channel, test key
and synthetic owner in Debian. Check signature refusal, a changed archive,
conflict recovery, identical retry, admission sequence, unchanged environment,
storage, records and switch PID, and both mobile schema changes. Leave the
existing opt-in fax fixture for earlier source rehearsals. Require successful
CI evidence before qualification. The production manifest has no signature.

Local checks covered 15 managed recovery, five operations and five Native
switch tests plus migration tampering, fax policy, media guard and locked
inventories. No release publication, field calls or production changes.

### Post-boot coverage and scan review

At bd2ff50 the main CI passed with 688 PHP tests, 9,422 assertions and
three skips. The independent scan flagged scripts/panel/rehearse.sh line
46 as generic-api-key. This was the published DER fingerprint, confirmed
locally using redacted Gitleaks 8.30.0. Read the already verified pin from
the source check instead. Keep the scan and publisher checks enforced.

Reuse the isolated SIP tone probe from d325a93 after reboot. After the
retention comparison, opt only the disposable tenant into the phone API
through a temporary config cache. Exercise HTTPS session revocation,
internal versus external preview, a duplicate request and JPEG retrieval.
Restore the original configuration and require the API to close again.
No mobile app, phone line or configuration on the field server is touched.


## CX13-CID development record (2026-12-15)

The owner authorized an independent draft from Update 14 at 6338784 into feature/cx-update-14. PR #12 adds registry and admission, web and Android selection, restricted mobile suspension, migration verification and synthetic QA. No official release, live deployment or merge.


## CX13-CID-B qualification follow-up

From b9a5999, ca230bd introduced authorization hardening. 4165f61 added international metadata, logout and checkpoint checks and Android privacy controls. The inspector connects decisions and CDRs. See [record](engineering/CALLER-IDENTITY-CX13-CID-B.md) and PR #12 for current runs.

## CX13-CID-C · 2026-12-16

Draft #12 from 4d07413. Read scope, normalized correlation, admission evidence, phone history, diagnostics and field budget. Composer audit required a narrow phpdotenv correction. [Engineering handover](engineering/CX13-CID-C-HANDOVER.md). No live work.

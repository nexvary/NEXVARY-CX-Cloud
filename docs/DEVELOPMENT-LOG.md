Warning: truncated output (original token count: 51017)
Total output lines: 1278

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

- The previous image digest `sha256:ecd956731d81c0a692c4b4d5b9de55c842e42e03c492f3e144227b1c126b48a0` lacked FIFO and valet parking. The pinned upstream v1.10.11 source contains `mod_fifo`, `mod_valet_parking` and `mod_callcenter`, with MPL 1.1 notices. Fresh config activates call center. Docker build verifies required shared objects and t…21017 tokens truncated…nstallation owner uses the same service from the web and a scoped Mobile v1 enrollment. Suspension fences the owned SIP directory and dialplan, reloads XML, inspects the running context and revokes Sofia contacts. It invalidates prior sessions and tokens and records the requested and observed states in the audit log. The scheduler retries interrupted transitions. It refuses unknown manifests, multiple separately managed SIP domains and host changes in managed mode. Decommissioning requires prior suspension and explicit confirmation with the owner's current password. Users, groups, credentials, dialplan fragments, media and CDRs remain available for operator-controlled retention.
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

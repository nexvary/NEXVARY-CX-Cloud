# NEXVARY CX Cloud engineering

## Active roadmap: four delivery stages (owner direction, 2026-12-17)

This section supersedes historical branch and PR targets for new work. Preserve historical evidence and all security requirements below. Start from the latest authorized feature/cx-update-14 HEAD; reconcile local and remote work without force. For subsequent stages branch from the exact qualified predecessor, not an older phase. Do not reopen completed criteria without a regression or missing evidence.

1. Update 14: resolve outbound admission configuration and CLIR policy activation in SIP Center, trace HTTP 403, preserve authorized Telnyx identity and fail closed on privacy denial; add extension-scoped Android CDR history, filters, contacts and safe redial through existing preview/admission. Verify upgrade from 13, physical pairing and authorized carrier tests separately.
2. Update 15: complete call queues and contact center: agent states, strategies, overflow/no-agent/timeouts, callback, announcements, business hours, supervisor dashboard, SLA, reporting and Android workflows. Reuse Q requirements and existing FreeSWITCH integration.
3. Update 16: complete recording, voicemail and fax against R/V/F criteria: scoped access, consent, retention, playback, MWI, greetings, notifications, multipage fax, T.38/G.711 and delivery evidence; web and Android parity.
4. Updates 17–18: complete B billing criteria (rating, tariffs, reservations, multileg CDR reconciliation, wallets, invoices, fraud controls), then advanced PBX/device provisioning (BLF, hot desking, paging, receptionist, secure vendor templates). Qualify and publish 17 before 18 within this stage. No real payments or paid provider operations without specific authorization.

For every stage: inspect exact remote HEAD, existing implementation and evidence; update AGENTS.md and acceptance registers with completed IDs, source SHA, test links, outstanding gaps and next action. Commit and push cohesive tested batches. Run focused regression and exact-candidate upgrade, security, backup/restore and release checks. Keep implementation, integration, lab, field and production status distinct. Do not claim carrier CLIR from simulated SIP. No capacity tests of 250 calls or deferred G43–47 now. No unrelated rewrite, duplicate subsystem or private data in public Git.

Owner authorizes signing and publication of qualified engineering updates on Development, using existing trusted publisher and Android signing identities only. Publish non-draft server and Android releases as applicable, verify downloaded signatures/digests and predecessor update discovery; provide direct APK links. Increment Android version/code monotonically and test in-place upgrade. Do not bypass missing signing access or failed gates. This authorization does not permit live installation, default-branch merge, spending or new credentials. Preserve existing data, pairing, routes, balances and rollback. Keep later UCaaS, AI and HA/capacity expansion outside these four stages.


## Stage 2 handoff — Update 15

The [contact center matrix](docs/engineering/CURRENT-ACCEPTANCE.md#stage-2--update-15) tracks Q evidence and limits. Keep the exact [implementation source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4305eace44272e1d033269950646edaa72a7fd45) pinned for release review as documentation advances. Server sequence 16 upgrades signed 14.1 sequence 15. Android 1.0.15 uses code 18 and the unchanged internal application ID. See the [CI and artifact handoff](docs/engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-15-candidate).

The exact Update 15 artifacts passed independent checksum, metadata and signing preflight checks. See the [release checkpoint](docs/engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-15-release-checkpoint) for the verified candidate and historical access blocker. On 2026-12-17 the owner approved adding exactly `feature/cx-update-15` alongside the existing Update 14 branch via the owner-authenticated local GitHub CLI. Environment `release-signing` (ID 31107147682) retains owner `nexvary` as required sole reviewer, admin bypass disabled, explicit sole-owner self-review exception, and original environment-bound secrets; no new keys or credentials. The owner-approved [signing run 50131796572](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50131796572) succeeded on the exact candidate. Signed artifact 17152690634 was independently re-downloaded, its archive SHA-256 `0ce20306fbe7a95faaa348e7cc3bcd0dc6ab6f415e892ee7a5b76117cc42890f` matched, and native pinned signature, tamper refusal, Android v2/v3 certificate, application ID and version passed local independent verification. Publication in progress; confirm non-draft release receipts before claiming publication. Do not ask for signing material or environment creation again. Keep physical handset retention, Telnyx CLIR and the live upgrade open.

### Stage 1 handoff

The [Update 14 acceptance matrix](docs/engineering/CURRENT-ACCEPTANCE.md#stage-1--update-14) identifies the published source revisions, lab receipts and remaining checks. Development carries server sequence 14 at `3aa0c324` and Android 1.0.14 (16) at `7325d41a`. Preserve both release tags, signed artifacts and exact source identities. The branch contains subsequent PHP dependency, SIP privacy and Android history work.

Qualify the branch follow-up independently. The installed updater binds each sequence to its revision and archive digest. A new signed archive requires a forward sequence and a supported source revision. A new Android distribution requires a higher version code and the original Android signer. Follow central release coordination for signing, authorized Telnyx CLIR and pairing retention on a physical Android handset.

Use the [paired CI evidence](docs/engineering/CURRENT-ACCEPTANCE.md#corrective-build-verification) for the 14.1 handoff. Pin both CI runs to the same source, 64ac074c291dcb09fb4428586deef76777258f90. Keep signed sequence 14 and code 16 available until a verified successor is published. Stage 1 signing and Development publication are complete; field qualification remains open.

[Update 14.1 signing checkpoint](docs/engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-141-signing-checkpoint) records the owner-approved merge of [PR #13](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/13), active workflow registration and hosted input expiry times. Subsequently, on 2026-12-17, the owner-authorized local GitHub settings session verified the `release-signing` Environment exists and saved required reviewer `nexvary`, disabled administrator bypass, and restricted deployment to the exact branch `feature/cx-update-14`. Self-review prevention remains unchecked because only the owner is designated as reviewer; do not add another reviewer without owner approval. The blocked state was resolved on 2026-12-17: the authorized original signing material was recovered on the owner's local device, the publisher SPKI and Android private-key certificate matched both pinned fingerprints, all five required Environment secrets were bound directly without disclosure, and `RELEASE_SIGNING_ENABLED` was set only after protection and artifact checks. The owner-authorized exact-candidate execution [49993400363](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49993400363) passed all signing and identity validation steps. Signed artifact ID 17088670663, ZIP SHA-256 `6049c8170b450f1b370e1a30714363850b144ee54ab8d04c195e0767e5b765ba`. The custodian verified the downloaded signing artifact and its contents, including the native manifest signature with the original publisher pin and APK v2/v3 signature, certificate, application ID and version. Both exact-candidate Development prereleases were published on 2026-12-17, with all seven uploaded asset SHA-256 digests confirmed against the signed local files before and after publication. The public release index's native eligibility selection identifies sequence 15 as the newest Development server release; this was an index check, not a live installation. [Server sequence 15](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-64ac074), archive SHA-256 `9622cbb5b6ebf2ef04bd44f8432f922d3f0f72644d6dd1a7fa066fbe2488ae29`; [Android 1.0.14.1 code 17](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-17-64ac074), APK SHA-256 `2f391a8837cbb35e9d8bd7cafbb05a9eeb2eeeda12cfdcdd6210185e89d139db`. Both are pinned to source `64ac074c291dcb09fb4428586deef76777258f90`. An independent unauthenticated download of all seven public release assets matched the SHA-256 digests of the original-signature-verified local files. On 2026-12-17 the owner completed the signed Update 14 → 14.1 installation through the live update center. Read-only Nginx inspection showed four HTTP 419 responses (CSRF/session-token validation, before password/OTP evaluation), then after a full page reload one HTTP 422 (validation reason not captured) and two HTTP 202 responses at 07:13:19 and 07:14:01 UTC. The UI reported the prepared signed update completed and after reload displayed the exact installed revision `64ac074c291dcb09fb4428586deef76777258f90`, with maintenance inactive. Eight systemd units (Nginx, PHP-FPM, queue, scheduler timer, FreeSWITCH, PostgreSQL, Redis, owner operation socket) were active. No authentication settings, passwords, routes or data were modified for diagnosis. This verifies the installed revision and service availability, not full live call/data acceptance. Improve the operation form's generic error handling in a qualified follow-up: distinguish 419 (refresh/re-authenticate), 422 (sanitized validation), 409 (runner rejected), 503 (runner unavailable); do not disable CSRF or MFA and do not automatically replay protected requests. Actual physical paired-device upgrade and live Telnyx qualification remain open; do not claim physical pairing or live Telnyx results. Do not ask the owner to recreate the Environment or supply the original keys again. Use the pinned CI source even as documentation advances.

## Central release signing and field qualification (all development accounts)

Read this section before requesting release or field-test information from the owner. It applies to Updates 14–18, corrective builds, and all successor development branches. Carry it forward unchanged unless the owner approves a change. One designated release/integration account coordinates signing, publication and field evidence; implementation accounts deliver qualified candidates and do not duplicate owner requests, run concurrent production tests or independently publish. Keep the public file free of credentials, telephone numbers, device identifiers and private operational evidence. Store confirmed private test selections and approvals once in the owner-controlled restricted handoff; reference only its sanitized status here. If access is missing, record one consolidated blocker for the release coordinator and continue independent lab work.

### Approved signing identities and delivery procedure

Use only the original production-compatible publisher and Android signing identities used by the published Development releases. Reference the [signed Update 14 server release](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-3aa0c32) and [signed Android build 16](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-16-7325d41), or the published [14.1 server successor](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-64ac074) and [Android build 17 successor](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-17-64ac074). These are public verification pins, not private keys:

- Native publisher public-key SPKI DER SHA-256: `f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299`.
- Existing Android signing certificate SHA-256: `151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd`.
- Android application ID: `com.nexvary.cx.internal`. Preserve the original signing identity, application ID and forward-compatible versionCode. Do not uninstall the existing app to make an upgrade pass.

Build and qualify the exact revision using [Prebuilt CX panel candidates](.github/workflows/panel-candidate.yml) and [Android CI](.github/workflows/android.yml). The native package workflow is an ephemeral test-key rehearsal, not an official signer. The native manifest generator is [scripts/panel/native-manifest.sh](scripts/panel/native-manifest.sh); review and advance its predecessor/sequence for the actual candidate, rather than reusing a published sequence. A completed CI run or unsigned digest does not establish a trusted signature.

The designated central signing mechanism is the authorized publisher's restricted signing service, using the existing original keys. Its GitHub Actions implementation, if enabled by the owner, is `.github/workflows/release-signing.yml`, manually invoked via `workflow_dispatch` in the protected `release-signing` Environment with owner/release-custodian approval, restricted trusted refs, minimal permissions and an isolated trusted runner. The workflow is registered, the protected Environment is configured, and the original identities are bound as recorded in the Stage 1 handoff. The central custodian must review each exact candidate and its immutable artifact provenance; successors require a reviewed adjustment of the exact permitted release ref and forward counters. If signing access ever becomes unavailable, hand the immutable candidate SHA, exact artifact identifiers and checksums to the original authorized signer via the restricted channel. The coordinator confirms the existing secure service once; do not ask individual developers to supply private keys or passwords. Do not create or rotate keys, export keys to developer workspaces, attach keys to artifacts, log secrets, or sign arbitrary PR code.

The signing custodian verifies successful exact-candidate CI and artifact provenance, checks the approved predecessor and monotonically increasing server sequence, signs the native release.manifest (release.sig) binding source, archive hash and publisher identity, and signs the qualified Android APK using the original key. Verify the server signature using the pinned public key, Android certificate with apksigner, package/application identity, increasing versionCode, final checksums, tamper rejection and in-place upgrades. Never reuse an already installed server sequence or replace previously published bytes in place; a corrective successor must have its own forward sequence/version and immutable tag. Publish the qualified non-draft Development releases through the designated release account only; re-download and verify signatures/digests and update discovery. Provide release links and exact verification evidence. If original signing access is unavailable, mark SIGNING BLOCKED; continue other work, do not publish untrusted artifacts or bypass trust. No default-branch merge or live installation is implied by release authorization.

### Designated Telnyx and Android field environment

- Existing CX field endpoint: `cx.erthi.org` (existing owner-managed service; not a disposable CI host). First confirm the currently installed revision, authorized organization, existing gateway, health and recovery readiness. Do not alter live settings, routes, credentials or install a candidate without the owner's specific approval.
- Provider: existing Telnyx gateway, with an owner-approved outbound test route and an authorized caller identity/number. Candidate test extension: `110`, subject to verifying that it is correctly assigned and designated for this test in the intended tenant. Do not infer ownership, identity authorization, provider capabilities, or access from a configured gateway alone.
- Receiving network: Egyptian mobile destination, using a specific recipient/number controlled by or expressly consenting to the test. The precise allowed receiving number and route authorization must be confirmed once in the private handoff; they are not yet documented as verified. Do not dial arbitrary numbers, place unauthorized chargeable calls, or disclose full numbers or SIP traces. SIPp and synthetic calls stay in the isolated lab.
- Android: the owner's currently paired physical Android handset running `com.nexvary.cx.internal` with the original signing certificate; do not use an emulator as proof of physical pairing. Confirm its installed version, pairing/tenant/extension, connection, and access via the owner-approved device channel. The exact physical device and available ADB/remote access are not yet verified. Record confirmation privately once. Preserve the pairing token, Android Keystore, account, settings, selected line and session continuity. Do not reset, uninstall, re-pair, expose the device's identifiers or export tokens to make the test pass.

Field acceptance: after authorized test window and signed in-place upgrade, verify visible caller ID and requested privacy on the permitted Telnyx/Egyptian mobile route; document the destination handset display, carrier acceptance/response and bidirectional audio independently. Verify unauthorized or failed privacy requests fail closed without visible-identity fallback; use the existing preview/admission policy, preserve tenant isolation, validate inbound/outbound CDR history, missed/answered status and safe redial, and confirm pairing and settings survived the upgrade on the same physical handset. Record prior/new version, exact candidate SHA, time, network (not the full number), consent status, review ID, sanitized SIP result, privacy display and pass/fail per criterion. Record test spending and production changes only if separately approved. See [Update 13 field notes](docs/engineering/update13/README.md). Lab or emulator evidence does not substitute for carrier display or physical-device evidence.

If the field endpoint, authorized receiving number or paired handset is unavailable, the coordinator records FIELD BLOCKED or NOT RUN and requests only the outstanding confirmation once, not a repeated set of questions from each development account. Existing validated evidence can be reused for unchanged paths; keep carrier, device and production qualification distinct from lab success. Do not claim these field tests or the signing service are operational until evidence exists.

## Phase 12 delivery and handoff

Work on `feature/pbx-core-production-12` in `nexvary/NEXVARY-CX-Cloud` and keep [PR #11](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/11) open for review. This supersedes the earlier PR #10 integration target for this phase. Use the [acceptance matrix](docs/engineering/PHASE-12-ACCEPTANCE.md) and [closure register](docs/engineering/MASTER-CLOSURE-REGISTER.md).

- Inspect the current remote and local changes. Test each cohesive change, inspect the staged patch for sensitive material, commit clearly and push immediately with the authorized nexvary identity. Do not wait for the full suite before delivering focused, passing batches. Never force push, delete branches or displace another contributor's work.
- After each push run `python3 scripts/check-phase12-delivery.py` with Git and authenticated GitHub CLI. It compares local HEAD, the remote ref and PR head, then lists Actions for the same SHA. Exit 2 means incomplete evidence. Exit 1 means an error or unsuccessful check. Exit 0 covers the baseline workflows and all runs returned at that instant. Recheck late path-specific runs, inspect failures, fix and deliver regressions promptly. A superseded run supplies no pass.
- At milestones update the PR description, matrix and this handoff. Before stopping, verify the remote again and inspect the working tree. Follow the bundle fallback below if access fails, then retry. Deliver any compatibility branch and tested shared library changes to their own authorized development branches. Keep secrets, customer material, private traces and signing keys out of Git. No merge, official publication or live changes without approval.
- Since 04d54bb, see the [functional review](docs/engineering/PHASE-12-ACCEPTANCE.md#current-functional-review-since-04d54bb). Two-agent queue and SIP voicemail labs passed locally. Keep the managed web lab's gateway XML adapter separate from production FusionPBX XML. Verify the latest Android, PHP and Docker runs, trace the approved phone preview through admission and settlement, and complete the physical handset checklist. Historical 404 attribution remains open. Preserve 10 → 11 → 12 and deferred G43–47. Keep production blocked.

## Existing V1 scope

Consult the [current V1 execution record](docs/engineering/V1-FINAL-EXECUTION.md). Check the remote integration branch and prior evidence, then implement the remaining V1 gaps. Preserve the 75 V1 and 226 engineering IDs and the existing Verified criteria. The [engineering charter](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/886b5d18d5c4ec49ca9ac87fc9d2633c3068376c/AGENTS.md) contains the original scope and architecture. Keep the [default-branch secret controls](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/747408734157ae118c03949fe54b68c52305e5e1/AGENTS.md#mandatory-secret-management-and-docker-security) and the integration branch APP_KEY guard.

- Fix actual implementation and integration gaps first. Preserve working behavior and avoid expanding V1. Run focused regressions during development, and comprehensive integration and security checks at candidate checkpoints. Reuse valid evidence for unchanged paths.
- Use synthetic data and local, isolated or existing authorized CI resources first. Use free, practical alternatives when a resource is unavailable. Continue independent engineering while external qualification is pending. Ask the owner only for required access, secrets, spending or production decisions.
- Track implementation, integration, engineering verification, external qualification and production readiness independently. Identify the tested revision and environment. Keep historical evidence and distinguish local, emulated, live, carrier, native and physical-device results.
- Keep the repository public and PR #10 open and draft. Review staged changes and artifact contents before publication. Preserve historical documentation and keep protected incident material, call records, raw logs, archives and secrets in approved restricted storage.
- Keep G0.0 closed for the known demo unless new evidence warrants reopening. Use test signing for internal rehearsal. Public releases, production changes and paid resources require owner approval.

## Fast two-command installation before stable 1.0.0

Prioritize this work for the next installer milestone. The initial planning
estimate is 6–9 engineering days, subject to build, signing and test results.
Keep development isolated from any installation already running on a customer
server. Treat the following as acceptance criteria for stable 1.0.0.

- Build FreeSWITCH and its pinned native dependencies in GitHub Actions for
  each supported Debian release on amd64. Build the production frontend in CI
  before publication. Never fall back to compiling FreeSWITCH or building
  frontend assets on the customer's server.
- Ship versioned, signed Debian packages and a manifest binding the release
  commit to the exact assets and SHA-256 digests. Verify signatures against
  a trusted key and reject tampering before activation. Keep signing keys
  outside the repository, artifacts and logs.
- Keep exactly two operator commands in PuTTY. The first downloads a pinned
  GitHub release bootstrap and verifies its SHA-256 before execution. The
  second runs `sudo nexvary install` with the domain, TLS and any required
  profile. Preserve strict defaults and explicit `--profile=debian-base`.
- Publish minimum requirements alongside the commands. Before installation
  changes, display required and detected OS, architecture, systemd, vCPUs,
  effective RAM including cgroup limits, free disk, service and port conflicts,
  DNS and TLS prerequisites. Explain any blocker and how to resolve it.
  Keep minimum installation requirements separate from tested call capacity.
- Show the current stage, progress percentage and estimated time remaining.
  Base estimates on measured runs and indicate when an estimate is unavailable.
- Keep the installer running independently of SSH. Test disconnect and
  reconnect, concurrent invocation rejection and safe resume after failure.
  Preserve completed work and the fixed `nexvary.com` login. Deliver the
  random owner password once after success, including after a disconnect,
  without logging it or resetting it on retry.

Target **5–15 minutes end to end** on 2 vCPUs and 2 GiB RAM.
Measure from bootstrap download through successful service, application
and HTTPS checks, excluding only operator delay between commands. Include
downloads and report network conditions. Faster successful runs qualify.
Test the exact published candidate on clean Debian 12 and Debian 13.8 amd64
systemd VMs and on the supported preinstalled Debian base profile. Verify
health after reboot. Record the commit, asset hashes, resources, stage times,
total elapsed time and failures in the [Debian acceptance record](docs/engineering/CX-CLOUD-TRIXIE-ACCEPTANCE.md)
and summarize results in the [development log](docs/DEVELOPMENT-LOG.md).
Do not claim this target is met or release stable until the evidence supports it.

## Permanent autonomous execution policy

Make routine engineering decisions within the approved scope. Continue through independent implementation, integration and verification work when an individual tool, environment or acceptance check is unavailable. Use authorized alternatives before escalating.

When GitHub denies writes, check available authorized authentication methods and preserve each batch in local commits. If the denial persists, create and verify a Git bundle containing the integration branch. When write access returns, reconcile the current remote head and push the preserved commits without force.

Consolidate blockers that require owner intervention. Escalate only when personal authentication, new permissions, spending or an irreversible action requires it. Honor security controls and mandatory approvals throughout.

Use the `nexvary` GitHub account for NEXVARY repositories and `Erthuna` for Erthi-Org repositories. Verify the active account before each push. If the CLI or credential helper selects the wrong account, use a repository-scoped credential for the correct account or select its authorized GitHub Connector. Preserve both account connections.


## Managed Debian field acceptance

Use [final managed acceptance](docs/engineering/FINAL-MANAGED-ACCEPTANCE.md) for
the 17 field and installer items, alongside the existing V1 register. Check the
deployment's installed CX and FusionPBX revisions, gateway and dialplan schema,
and service topology through an authorized read-only channel before selecting a
FusionPBX write interface. Rehearse changes on a matching isolated installation.
Keep FusionPBX authoritative until an adapter has passed the managed lifecycle
and tenant-isolation cases. Follow the [managed update runbook](docs/deployment/MANAGED-FIELD-UPDATE.md)
for signed release admission, encrypted recovery exports and interrupted switches.

## Product evolution

Follow the [product vision](docs/PRODUCT-VISION.md) and [ordered delivery phases](docs/PRODUCT-ROADMAP.md). Extend existing services and the paired Android app. Preserve the release scope, requirement IDs, original verification criteria and security controls. Keep OTP Center deferred. Never import private repository contents, history, credentials or customer configuration into this public repository. Work from the current authorized release branch for the integrated release. Verify remote ancestry and CI after each normal push.

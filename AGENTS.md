# NEXVARY CX Cloud engineering

## Active roadmap: four delivery stages (owner direction, 2026-12-17)

This section supersedes historical branch and PR targets for new work. Preserve historical evidence and all security requirements below. Start from the latest authorized feature/cx-update-14 HEAD; reconcile local and remote work without force. For subsequent stages branch from the exact qualified predecessor, not an older phase. Do not reopen completed criteria without a regression or missing evidence.

1. Update 14: resolve outbound admission configuration and CLIR policy activation in SIP Center, trace HTTP 403, preserve authorized Telnyx identity and fail closed on privacy denial; add extension-scoped Android CDR history, filters, contacts and safe redial through existing preview/admission. Verify upgrade from 13, physical pairing and authorized carrier tests separately.
2. Update 15: complete call queues and contact center: agent states, strategies, overflow/no-agent/timeouts, callback, announcements, business hours, supervisor dashboard, SLA, reporting and Android workflows. Reuse Q requirements and existing FreeSWITCH integration.
3. Update 16: complete recording, voicemail and fax against R/V/F criteria: scoped access, consent, retention, playback, MWI, greetings, notifications, multipage fax, T.38/G.711 and delivery evidence; web and Android parity.
4. Updates 17–18: complete B billing criteria (rating, tariffs, reservations, multileg CDR reconciliation, wallets, invoices, fraud controls), then advanced PBX/device provisioning (BLF, hot desking, paging, receptionist, secure vendor templates). Qualify and publish 17 before 18 within this stage. No real payments or paid provider operations without specific authorization.

For every stage: inspect exact remote HEAD, existing implementation and evidence; update AGENTS.md and acceptance registers with completed IDs, source SHA, test links, outstanding gaps and next action. Commit and push cohesive tested batches. Run focused regression and exact-candidate upgrade, security, backup/restore and release checks. Keep implementation, integration, lab, field and production status distinct. Do not claim carrier CLIR from simulated SIP. No capacity tests of 250 calls or deferred G43–47 now. No unrelated rewrite, duplicate subsystem or private data in public Git.

Owner authorizes signing and publication of qualified engineering updates on Development, using existing trusted publisher and Android signing identities only. Publish non-draft server and Android releases as applicable, verify downloaded signatures/digests and predecessor update discovery; provide direct APK links. Increment Android version/code monotonically and test in-place upgrade. Do not bypass missing signing access or failed gates. This authorization does not permit live installation, default-branch merge, spending or new credentials. Preserve existing data, pairing, routes, balances and rollback. Keep later UCaaS, AI and HA/capacity expansion outside these four stages.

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

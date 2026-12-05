# NEXVARY CX Cloud — source review and closure baseline

Date: 2026-12-01. Reviewed application commit: `4ecbf4089dbd54274a3c13bde1c0133d8720c0c8` on `feature/cx-engineering-integration`, [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10).

This review establishes an execution reference for Codex and Work. It changes documentation and evidence claims; it does **not** fix the application defects below or qualify a production release. Resume from the [active closure queue](INTEGRATION-BACKLOG.md), then the relevant requirement rows and latest ledger entries. Revalidate any finding against a newer application commit before implementing it.

## Scope and method

The tracked inventory contains 586 files. Review covered the architecture and requirement registers, current branch/PR state, installation and update paths, CI workflows, tenant and token boundaries, PBX provisioning and call services, CRM/billing/messaging routes and their models/schema/pages, and Android navigation, APIs and selected device tests. Critical paths were traced from route to authorization, persistence, side effect and acceptance test. The review combines focused line-by-line source reading, repository-wide call-site/component inventories, small isolated reproductions and inspection of existing hosted evidence. It is not a claim that every line of all 586 files received exhaustive manual review.

The local review environment has Node, Python, Bash and Git, but no PHP, Composer, PostgreSQL, Docker, installed PHP dependencies or Android SDK. Framework suites, native installations, SIP calls and Android device tests were not rerun locally. Hosted results and previously recorded native evidence are identified separately. No customer data, production server, paid provider account or physical handset was used.

### Current registers, not a product-completion percentage

| Register | Verified | Partial | Missing | Blocked | Total |
| --- | ---: | ---: | ---: | ---: | ---: |
| Full CX01–CX13 register | 55 | 96 | 71 | 4 | 226 |
| V1 release subset | 38 | 37 | 0 | 0 | 75 |

There are zero rows in the optional `Implemented` state. The four full-register Blocked rows are not the complete list of external release gates: several Partial rows also await DNS, publisher, carrier or device evidence. V1 is a release subset and does not remove the full Android, fax, messaging, CRM, billing, builder, AI or CX13 roadmap. Existing Verified labels apply only to each row's recorded behavior and revision; for example, verified rating math does not verify a tariff-editing page or financial ownership policy.

### Hosted evidence inspected

| Workflow | Run | Observed result and scope |
| --- | --- | --- |
| Cloud CI, PR | [46605456704](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456704) | Six jobs passed. Backend log: 332 tests, 2,490 assertions. Frontend, localization, dependency/secret checks and installer lint passed. |
| Cloud CI, push | [46605447490](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605447490) | Six jobs passed. |
| Docker integration | [46605456710](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456710) | One job passed, including live SIP/RTP, extension lifecycle, gateway edits and registration, and Android extension/gateway steps. |
| Android | [46605456701](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456701) | Debug build, unit task and four hosted emulator tests passed. This is not signed-release or physical-device qualification. |
| Multi-Linux installer | [46605456765](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456765) | Eleven jobs passed; see F11 concerning the report generator's false-positive behavior on future failed runs. |
| Installation/visual QA | [46605456752](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456752) | Two jobs passed: installation/browser path and isolated FreeSWITCH ESL/SIP. |
| Release bundle | [46605456731](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456731) | Two jobs passed, exact source pin and archive/checksum round-trip. No approved publisher signature is established by these jobs. |
| FreeSWITCH image | [46605456810](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456810) | One build job passed. Registry login and published-image verification were skipped for the PR; no image publication is claimed. |

Total: eight completed successful runs, 30 jobs. Logs for backend, Docker, Android and bundle checkout were inspected. PR test jobs checked out merge commit `3c977897a31b08ccbb22bbb1c1c12cb982fcf8fe`; the bundle checked out the exact application head. Git verified that both commits have tree `45a7bc085e0402c6fbd8f9515be7106b1c5ba8cb`. Preserve this distinction in future acceptance reports; do not assume a merge checkout always equals its PR head.

### Focused checks performed during this review

- A Node VM fixture loaded the actual RTC bridge with HTTP/WebSocket stubs and synthetic configuration, without opening sockets. It reproduced an unauthenticated ICE response containing the configured synthetic TURN credential, shared-token authentication with an arbitrary origin/extension, forwarding JSON to a `sip` upstream, and an uncaught error for a JSON `null` message. This is simulated code-path evidence, not an internet attack or a live SIP test.
- A dependency-free component inventory found eight missing Inertia component targets among 14 literal targets in six selected CRM, billing and SMS controllers. Android navigation inventory found six routes. `CrmBillingTest.php` contains no ticket tests.
- `bash installer/tests/test-upgrade-recovery.sh` passed its synthetic snapshot and migration-failure scenarios. `bash -n` passed 23 installer/top-level shell files; separate telephony harness syntax checks and `node --check rtc-bridge/src/index.js` passed. Syntax checks do not validate runtime behavior.
- The requirement-register validator and documentation checks are recorded with this documentation batch in `docs/DEVELOPMENT-LOG.md`.

## Findings that govern the next work

Priorities here are engineering scheduling priorities, not CVSS scores. P0 means an exposed trust boundary must be contained/fixed before release or feature expansion; P1 means a material correctness/integration gate. Static findings identify a source defect; where HTTP, switch or device effects were not executed, that limit is explicit. Source locations refer to the reviewed application commit.

### F01 — P0: ticket tenant ownership and schema contract

`app/Models/Ticket.php:9–17` lacks `BelongsToTenant` and tenant assignment. `app/Http/Controllers/CRM/TicketController.php:14–95` lists unscoped tickets, binds unscoped records and accepts assignment/status without the necessary ownership and enum checks. The CRM routes in `routes/web.php:213–217` use the authenticated session group, without a ticket policy. `MobileController.php:200` also counts this unscoped data. The multi-tenancy migration does add `tickets.tenant_id`; the gap is not absence of that column.

The create contract writes `body`/`channel`, while `2024_01_01_000002_create_communications_tables.php:33–47` requires `description`/`created_by`. The reply model uses `is_internal` against schema `internal`. An exact HTTP/database failure was not reproduced locally. A broken create path does not protect existing or imported ticket records from unscoped reads/mutations. `CrmBillingTest.php` tests contacts/accounts, so its previous ticket evidence claim is incorrect.

Closure: preserve data while reconciling schema, implement tenant-aware list/binding/policies and same-tenant contact/assignee validation, define allowed transitions and reply ownership, and test own/foreign/null-tenant actors and non-admin roles. Add actual ticket HTTP/browser acceptance; keep CX08-002/010 Partial until the full contract passes.

### F02 — P0: emergency freeze accepts a foreign tenant or freeze record

`CallFreezeController.php:33–44` accepts any existing tenant UUID. `:69–89` deactivates an unscoped route-bound freeze. `CallFreeze.php:9–17` has no tenant scope, and `app/Services/PBX/CallFreezeService.php:75–90,119–137` does not authorize the actor against the resource. `EnsureAdmin.php` admits both platform and tenant administrators; MFA verification is not resource authorization. These omissions are confirmed by source; foreign-tenant HTTP and switch impact remain to be reproduced safely.

Freeze enforcement is a separate open gate: the reviewed tree has no caller of `isCallBlocked` outside its service and no identified loader reference for its `nexvary_freezes` directory. Do not claim live outbound blocking from a DB flag or successful reload. First close authorization with two-tenant negative tests; then prove actual allowed/blocked SIP paths, continued unrelated calls, activation failure and recovery. Related rows: CX07-003/016/017 and CX13-008.

### F03 — P0 containment, P1 feature build: RTC trust and protocol boundaries

`rtc-bridge/src/index.js:67–78` returns configured reusable TURN credentials without authentication; `:102–150` uses one environment token and lets the client choose its extension; `:132–144` checks JSON parsing but not object shape; `:171–175,223–226` forwards JSON into a WebSocket negotiated as `sip`. The VM fixture reproduced these paths, including an exception escaping the message handler for a valid non-object JSON value. Runtime process termination and deployed reachability were not tested.

The source inventory found no wired browser SIP/peer-connection client under `resources/js`; a declared `sip.js` dependency is not a softphone. [RFC 7118](https://www.rfc-editor.org/rfc/rfc7118.html#section-4.2) defines transport of actual SIP messages. Choose and document one coherent signaling contract, with short-lived tenant/user/extension-bound authorization, allowed origins, size/rate/connection limits, revocation and protected short-lived TURN access. Contain the exposed incomplete path first; do not present the containment as completed WebRTC. Preserve ordinary SIP service. Later prove browser-to-SIP and browser-to-browser media, NAT/TURN, reconnect and negative authorization. Related rows: CX09-001/002/008 and historical TEL-001/SEC-001.

### F04 — P1: schedule values reach XML without a nested schema

`BusinessHoursController.php:34–40,55–61` accepts an arbitrary schedule array. `BusinessHoursService.php:104–107` interpolates its day/time strings directly into XML attributes. The config writer accepts that generated content. This is a source-confirmed XML validation/escaping boundary; switch command execution was not attempted or established. Validate nested keys/types/ranges, recognized time zones and dates, escape through a safe XML builder, allowlist routing actions, reject malformed output before apply, and test hostile inputs and rollback. Related rows: CX02-016 and CX03-009.

### F05 — P1: messaging middleware and terminal event contract

`routes/web.php:289–293` places the Telnyx webhook in the web middleware group; `bootstrap/app.php:27` exempts only the CDR endpoint from CSRF. A provider request without a browser CSRF token is expected to fail before signature verification. This inference follows the actual middleware configuration and [Laravel 12 CSRF documentation](https://laravel.com/docs/12.x/csrf); a production-mode HTTP reproduction is still required. Framework tests can bypass this middleware and therefore cannot establish delivery.

`SmsController.php:242–247` handles `message.delivered`/`message.failed`, but silently acknowledges `message.finalized`. The [current Telnyx contract](https://developers.telnyx.com/docs/messaging/messages/receiving-webhooks) uses `message.finalized` and recipient `to[].status` for terminal results. Keep the existing fail-closed Ed25519, raw-body and timestamp verification. Add a narrowly scoped webhook middleware boundary, real-contract fixtures, persistent event deduplication and monotonic terminal state handling under replay/concurrency/out-of-order delivery. Preserve CSRF on browser mutations. A real provider account is needed only for the separate delivery gate, not for these fixes. Related rows: CX06-002/003/004/005/010.

### F06 — P1: number translation does not apply its complete saved contract

`NumberTranslationService.php:29–127` does not use `enabled`, `direction` or `priority` to govern rendering. `strip_prefix` only enables an assignment; it is not a stripping transformation. Connection failure or a failed reload does not prevent a returned model from implying success. Controller tests mocking this service do not prove its XML. Existing live captured-digit/trunk-prefix evidence remains valid for the narrower tested path.

Implement deterministic ordering/direction/enablement, explicit transformations and an apply/observe/rollback path using existing provisioning conventions. Exercise overlapping rules, disabled rules, failure and recovery with captured real dialed digits and tenant-separated media. CX02-009 is implementation plus acceptance, not an acceptance-only candidate.

### F07 — P1: business hours and day/night are not operational routing yet

`BusinessHoursService.php:44–64` only changes day/night database values. Its XML generation ignores the holidays data and prepared time-zone value, and the service does not activate changes through ESL. Implement actual tenant destination routing, time-zone/DST/holiday semantics, versioned apply and failure handling before calling CX03-009/010 complete. Existing CRUD tests are insufficient.

### F08 — P1: queue membership is ahead of live agent allocation

`CallAgentController.php:92–98` updates agent status in the database. `QueueProvisioningService.php:43–92` publishes FIFO entry/timeout/overflow, without integrating assigned agent availability, strategies or an offer lifecycle. The V1 scope correctly says prior live dequeue was scripted. Preserve the already-tested FIFO and ring-group paths, then implement login/logout, offers, answer/busy/no-answer, abandonment, concurrency and restart reconciliation with actual switch events. CX04-003/004/005/014 require a functional integration batch, including native controls; membership CRUD cannot close them.

### F09 — P1: reachable product contracts are incomplete

Eight referenced pages are missing: `CRM/Contacts/{Form,Show}`, `CRM/Tickets/{Form,Show}`, `Billing/Accounts/{Form,Show}` and `Billing/Rates/{Form,Show}`. The page resolver in `resources/js/app.tsx` uses real `.tsx` files, and existing index links reach these targets. A frontend build alone does not exercise them.

`Billing/Accounts/Index.tsx:10,61` displays `credit` while the model supplies decimal-string `balance`, producing a zero fallback. Shared `RateTable` records have no tenant ownership and `RateTableController` mutations require only tenant-admin access. Resolve shared owner-only templates versus tenant-owned rates explicitly and test cross-tenant mutation denial. Do not revoke the narrower accepted rating-math evidence. Account deletion also cascades charges in the existing schema: commercial billing needs an archival/immutable financial-history policy before activation.

The SMS New Message control has no action and send/status failures are not rendered by the reviewed inbox. These are implementation defects, not requests for more screenshots. Related rows: CX06-003/004, CX08-001/002/004/005/010/012 and CX12-014.

The generic billing draft path also selects `rate_tables` in `Admin/ConfigurationController.php:71` and unconditionally inserts `tenant_id` at `:77–84`, but that shared table's schema has no such column. Align the draft contract with the chosen ownership model; the resulting HTTP/database error was not executed locally.

### F10 — P1: mobile lifecycle and capabilities need real issued-token tests

`routes/api.php:77–81` requires `mobile.admin` for device inventory/revocation, but `MobileController.php:381–400` only issues `mobile` and optional per-module management abilities. Tests that manually mint `mobile.admin` do not prove a usable shipped enrollment path. Add a least-privilege device-management capability and complete web enrollment, native inventory/revocation and active-device recovery.

Also test generic Sanctum routes with pairing-only, revoked and role-downgraded tokens; those routes do not automatically inherit `EnsureMobileToken`. `MobileController.php:69` checks a configured DB name instead of performing a DB health probe, and the status response includes host-wide PBX counts. Verify role/tenant disclosure policy and actual degraded health rather than assuming it. Related rows: CX07-003/005/018, CX10-012/023 and CX12-013.

### F11 — P1 evidence integrity: installer report can assert success after failure

`.github/workflows/installer-linux.yml:194–230` runs its compatibility report with `if: always()`, omits several relevant jobs from `needs`, and writes hardcoded Verified rows. The reviewed run's jobs actually passed, but the report generator can misrepresent another run. Generate the report from required job results and distinguish failed, skipped and untested environments. A detection/dependency container check must not be described as a complete native installation/reboot.

### F12 — P1 bounded installer defect: documented command is rejected

`installer/nexvary-bootstrap.sh:169–178,190–191` installs a wrapper forwarding all arguments and instructs `nexvary install`. `installer/nexvary-install.sh:48–67` rejects literal `install` as an unknown option. Reconcile the wrapper/parser/help and OS claims; test the actual documented command without provisioning the review host. Existing accepted `INSTALL-NEXVARY.sh` and native installer evidence is a separate path and should not be discarded.

The bounded local reproduction `bash installer/nexvary-install.sh install --help` exited 1 with `Unknown option: install` before initialization or service operations.

### F13 — P1 bounded correction: gateway reload reports success unconditionally

`app/Http/Controllers/PBX/TrunkController.php:167–172` calls `reloadGateway()` and discards its result before returning `ok: true`. Return the actual failure and observed state, preserve tenant authorization and exercise both negative and successful gateway recovery. This finding is separate from the fixed TEL-003 credential-preserving edit path. Related rows: CX13-005 and CX02-017. No live failed reload was executed in this review.

## What is genuinely close, and what remains a build

| Area | Preserve existing evidence | Next bounded closure |
| --- | --- | --- |
| Installation/recovery | Native Debian/Ubuntu setup, certificate reuse, reboot, rollback and independent restore | F11/F12, then external DNS/prior-release/publisher gates when available; uninstall policy remains a separate missing requirement. |
| Forwarding / Follow Me, CX03-007 | Native forwarding and ordered fallback; current Android routing plus hosted live fixture | Busy and timed no-answer cases, DND/loop denial, failure recovery and any remaining feature-code contract in its own row. |
| NAT and TLS/SRTP, CX02-012/013 | App-managed listener, trust rejection, source-NAT endpoint and mandatory-SRTP echo | Bridge two independently enrolled secure endpoints, prove two-way protected media, CDR ownership and negative trust/security cases. |
| SIP profiles, CX02-011 | Native listener lifecycle, failed-bind compensation and tenant/media evidence | Persistent interrupted-operation recovery, shared mobile API/native screen and live device-driven lifecycle. |
| Ring groups, CX04-002 | Server simultaneous/sequential ringing, fallback and cancellation | Native lifecycle/editor through shared authorized APIs, then device-driven live acceptance. |
| IVR, CX04-001 | Actual Arabic/English greeting decoded from RTP, SIP INFO/RFC 4733 and tenant routes | Locale-specific invalid/exit variants and native editor/publish acceptance. |
| Sessions/devices, CX07-005/018, CX10-012 | Existing expiry/revocation/role enforcement and MFA/browser evidence | F10 plus concurrent factor replacement, secure cookies and native re-pair/recovery. |
| Recordings, CX04-009/010 | Confined private WAV playback/download, range requests and own/foreign/staff checks | Consent-controlled capture, retention/deletion and native playback; those require code and policy, not just another download test. |
| Consultation / pickup | Live transfer completion and ringing-group pickup cases | Actual operator consultation start/cancel/failure flow; switch-local pickup arbitration and direct-extension coverage. These are substantive integration work. |
| Queues/agents | FIFO media, timeout/overflow, membership migration | F08: application-managed agent-to-offer path, strategies and recovery. |

Android currently has six navigation routes: dialer, local active call, server, extensions, gateways and organizations. Existing lifecycle/routing work is useful and must be preserved. Browser portal links do not constitute native administration. Missing native DID/routes/SIP-profile/IVR/queue/CRM/billing/fax/email/builder flows remain implementation work. Credential storage has one server record; multi-server support requires a data model and UI. The theme is dark-only and several older screens have hardcoded Arabic; full bilingual Day/Night acceptance needs implementation before screenshots.

All 13 CX11 builder rows and all nine CX05 fax rows remain Missing. Optional AI, email, commercial invoicing/debits and broad CX13 operations require real module development. Existing rating/usage math must be reused. Build reliable shared provisioning and versioned contracts first; build native controls alongside each applicable module. Do not turn an old “Acceptance Only” label into a completion claim.

## Historical hypotheses reconciled

| Old ID | Result at this baseline | Continuation rule |
| --- | --- | --- |
| TEL-001 / SEC-001 | Still open; F03 adds reproduced schema/trust defects | Contain first, then implement one validated browser-signaling design. |
| TEL-002 | Original extension disable/re-enable defect has lifecycle regression and live/Android evidence | Preserve; rerun affected regressions after relevant changes rather than reimplementing the old fix. |
| TEL-003 | Original credential-preserving gateway-edit defect has service, registrar, live-call and Android evidence | Preserve; remaining carrier/field/device coverage is separate. |
| QA-001 | Original absence of live FreeSWITCH CI is superseded by current Docker/installation jobs | Maintain relevant real-media gates; do not create a duplicate harness merely to close the old note. |
| DOC-001 | Framework version is aligned; active queue/parity/README still carried stale claims | This documentation batch reconciles active instructions; historical ledger remains intact. |
| GOV-001 | Visibility/license/release policy remains an owner decision | No visibility, default-branch, licensing or release change is authorized by this audit. |

Documentation validation also found seven broken relative README links, including the absent top-level `LICENSE` and six guide filenames. This batch points readers to existing guides and records the missing owner-approved license text instead of inventing legal terms. The manifest's proprietary declaration and existing third-party notices are preserved.

The repository's default branch is `feature/stage-1-foundation`, not the active integration branch. Open PRs at review were #1, #3–#10; only #3, #7, #9 and #10 were Draft. Do not bulk-merge, close or change their state on the basis of this inventory. Branch/PR state must be fetched again at the next session.

## Post-review correction — APP_KEY incident

The initial targeted review omitted two committed historical PHPUnit application-key literals and did not establish that the existing verified-only secret scan could detect them. This was a gap in the review, not evidence of an incident-free repository. The subsequent [incident investigation](../security/APP-KEY-INCIDENT-2026-12-01.md) records the two values by fingerprints only, complete fetched-history coverage, runtime uncertainty, and the Docker build-context exposure path. G0.0 in the active queue supersedes the former first task. Removing source fixtures and passing CI do not establish that deployed keys were never reused or that exposed ciphertext is safe.

## Next handoff

Use [AGENTS.md](../../AGENTS.md) and the [ordered closure queue](INTEGRATION-BACKLOG.md). One primary module may be in implementation at a time. Start with G0.0 incident containment, then F02 authorization, F01 and the remaining exposed trust boundaries; the queue specifies each bounded exit. An external blocker holds its exact gate, not all independent engineering work. Preserve the 226 IDs and 75-row release subset, record evidence type and exact commit, and never raise Verified counts for documentation edits or test names alone.

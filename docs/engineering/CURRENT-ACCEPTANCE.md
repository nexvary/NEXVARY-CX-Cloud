# Current integration acceptance

This page supplements the [feature matrix](../FEATURE-PARITY.md) with scoped results from draft PR #10. The scoped results below retain the Partial status of the broader requirements.

## G0.1 Emergency freeze authorization

The published [G0.1 code](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/886b5d18d5c4ec49ca9ac87fc9d2633c3068376c) passed [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46767800165). Local PHP passed 351 tests and 2,704 assertions, including 7 freeze tests and 143 focused assertions. Isolated Chromium verified the English and Arabic pages, two-tenant selector and history isolation, and authorized activation and lift. The focused tests exercised roles, sessions, MFA, audit targets, and simulated reload. Type checking, lint, localization and the frontend build passed.

| Requirement | Accepted scope | Remaining acceptance |
| --- | --- | --- |
| CX07-003 | Tenant and platform administration boundaries for emergency freeze | Ticket, tariff and mobile permissions |
| CX07-016 | Authorized freeze records and scoped resource selection | Live enforcement and the broader destination, concurrency and spending policies |
| CX07-017 | Activation, lift, MFA, audit and bilingual web workflow | Live tenant and gateway enforcement, truthful apply, recovery and native controls |
| CX13-008 | Scoped freeze lifecycle and audit | Live blocking, recovery and the broader fraud workflows |

## Security and branch reconciliation

The integration branch retains its testing-only key bootstrap, dedicated key scanner and Docker context probes. The reconciliation incorporates the default branch's Gitleaks workflow, Git hooks, nested Docker exclusions and per-service environment controls. Prior investigation records remain in the two parent histories. G0.0 remains open for the deployed-key and artifact evidence and alert disposition in the [acceptance blockers](../ACCEPTANCE-BLOCKERS.md).

The reconciled tree passed 351 PHP tests, the type, lint, localization and build checks, the dedicated application-key guard, Gitleaks on the tree and incoming revisions, all three Docker context tests, and a Compose configuration check with synthetic inputs.

The [FreeSWITCH context receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/894cca57ab2cd9fe4e5fd5aae3e8b7ada8c61349) restores required tracked build inputs and extends the Docker matcher regression. The hosted branch reconciliation previously failed at these missing inputs. The PR's general secret scanner also reported two unverified URI results. Keep that check and its investigation open.

## G0.2 Ticket tenant isolation and schema

Tenant administrators manage their organization's tickets. Regular members can work on tickets they created or were assigned. Platform administrators select an active organization when multiple are available. The existing schema stores ticket descriptions, creator, status and internal replies. Archive preserves ticket data and replies. Web forms and details now provide authorized assignment, status transitions and replies. The mobile alert count uses the same tenant scope.

Local PHP passed 355 tests and 2,841 assertions. The four ticket cases account for 137 assertions. Isolated Chromium exercised ticket creation, reply and resolution in English and scoped ticket listing in Arabic RTL. Type checking, lint, localization and the frontend build passed.

| Requirement | Accepted scope | Remaining acceptance |
| --- | --- | --- |
| CX07-003 | Ticket authorization and session-selected platform scope | Remaining tariff, RTC and mobile authorization boundaries |
| CX08-002 | Tenant-scoped list, form, detail, assignment, replies, transitions and archive | Native operation and broader CRM workflows |
| CX08-010 | Tenant-scoped references and reply history | Link calls and messages to customer and ticket history |

The [ticket changes](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/d944cc382f83066ccfc62dc77120c5612936a60b) passed [push Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46769896853) and the dedicated secret scan. The [FreeSWITCH image build](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46769905797) also passed at this revision.

## G0.3 Browser RTC containment

The legacy public WebSocket and ICE routes return HTTP 503. The bridge accepts no protocol upgrades, serves only availability health and receives no shared signaling token or TURN settings through Compose. The proposed future provider evaluation remains in the product notes.

The Node test passed, including direct upgrade denial. Nginx syntax and its two HTTP denials passed in an isolated container. The built RTC image started as its service user, passed its health check and returned an empty 503 for ICE with synthetic legacy environment entries present.

CX09-001, CX09-002 and CX09-008 retain their broader acceptance requirements. Full browser calling, scoped session authorization, protected TURN and live media remain M13. [RTC containment](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/e3a34df801b2da698ab00b0607fb76ba0e53a04d) passed its [push Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46770474190), including the new Node test. The PR's general scanner still reports two test-file URI findings. The hosted Docker run reaches the SIP fixture setup and stops before media acceptance. These checks remain open.

## G0.4 Schedule validation and XML

The shared service checks nested list shape, weekday ranges, minute and second time values, calendar dates and recognized time zones before applying a schedule. The server scopes schedule and day/night records to the selected organization. DOM generation uses fixed elements and actions. The protected writer restores the prior file if the switch rejects the reload, and the database transaction restores the previous record. The safe editor uses the normal authenticated web routes.

Local PHP/PostgreSQL passed 358 tests and 2,871 assertions, including 7 schedule cases and 37 focused assertions. The rollback test used a real temporary file and simulated reload outcomes. Chromium displayed the validation error and saved the corrected disabled schedule. Frontend typing, lint, translation checks and build passed.

CX02-016 and CX03-009 remain Partial pending live routing, holidays, time zones and native operation. The [schedule changes](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/daa461568246753b9d9b4285287560f8b2ee215f) passed [push Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46771567211).

## G0.5 Shared tariffs and mobile authorization

Tenant administrators can read the shared tariff catalog. The unbound platform administrator owns catalog writes and drafts. The web list and new form and detail pages exercise the same boundary. Standalone PBX diagnostics require platform authority. Tenant mobile status exposes service availability and withholds shared switch totals and monitoring details.

A successful password and MFA step-up can enroll a token scoped to device administration. Pairing grants only exchange on the pairing route. The required role is rechecked when privileged bearer tokens authenticate. The generated-device case covered unrelated management permissions, role loss and revocation. The existing mobile suite exercised expiry and single-use exchange. Dedicated native inventory and recovery remain M05.

Local PHP/PostgreSQL passed 362 tests and 2,941 assertions. Isolated Chromium exercised platform tariff creation in Arabic RTL and tenant read-only catalog access in English. Typing, lint, translation checks and frontend build passed. CX07-003, CX08-004, CX08-005 and CX10-012 retain broader acceptance and device gates.

Continue with G0.6 live tenant and gateway freeze.

The Compose service environment now forwards the managed-tenant XML flag to FreeSWITCH. Rendering with synthetic inputs confirmed the flag reaches that service while the environment stays explicitly scoped. The hosted SIP fixture setup remains the acceptance gate for this correction.

## G0.6 Managed outbound freeze

The freeze service and route editor now use the same tenant outbound compiler and transaction lock. Enabled managed routes compile a fixed denial when their tenant or selected gateway is frozen. Releasing one record preserves any overlapping active freeze. Previously bridged calls are left to complete. A rejected reload restores the earlier configuration and database state.

Local PHP/PostgreSQL passed 363 tests and 2,947 assertions on `a587d00`. Tests inspected the real temporary outbound file, preserved overlapping freezes, restored the previous file after simulated reload failure, and verified audit and authorization.

An isolated FreeSWITCH 1.10.11 switch with the current managed configuration accepted authenticated outbound SIP calls for two synthetic tenants. Tenant freeze returned SIP 503 for new calls from the selected tenant and preserved both legs of an already bridged call while the other tenant continued. Gateway freeze denied the selected route while the other tenant continued. The gateway restriction persisted across a switch restart. Lifting the restrictions restored outbound calls. Scope is managed outbound signaling. Native freeze controls and real provider acceptance remain separate.

Continue with G0.7 signed messaging callbacks.

## G0.7 Signed messaging callbacks

CX06-002, CX06-005 and CX06-010 gained scoped webhook evidence. The exact Telnyx callback path accepts signed requests without a browser CSRF token. Raw-body Ed25519 verification and the timestamp limit remain in effect. A database receipt and message changes commit together. The addressed recipient's `message.finalized` result advances delivery status without regressing stronger evidence. A terminal callback that arrives before its outbound message can be retried. The inbound handler prevents delivery into a prior tenant's conversation after DID reassignment. M14 still covers conversation lifecycle, native inbox and carrier acceptance.

Local PHP/PostgreSQL passed 366 tests and 2,970 assertions, including 16 messaging tests and 49 assertions. A production-mode HTTP fixture in an isolated lab rejected unsigned, altered and expired callbacks, kept CSRF on browser login, and verified accepted finalized callbacks. Simultaneous signed requests visibly overlapped at PostgreSQL locks. Duplicate inbound requests stored one message and one receipt. Duplicate and competing terminal callbacks preserved delivery and stored one receipt per distinct event. No external messaging provider was called.

Continue with M01 installer entry and compatibility evidence.

## M01 Installer entry and compatibility reporting

The bootstrap wrapper now accepts the documented `nexvary install` syntax. Debian 12, Debian 13 and Ubuntu 24.04 are the primary installer targets. Ubuntu 22.04 is a partial target outside installer CI. The bootstrap rejects distributions in the RHEL family before it changes packages. The CI report waits for all installer jobs and uses their per-platform results. Detection, package installation and native recovery have separate evidence.

The generated wrapper and bundle entry were exercised inside a network-disabled Debian 12 container. Both displayed help, and the wrapper rejected an unknown option. Debian 12 detection, script syntax and the report fixture passed. The report also processed a real GitHub Actions run with a failed Debian 12 dependency job and preserved the distinction between passed, failed and untested rows. All installer jobs and the updated report passed on `0b7c36d`. Existing V1 native installation and recovery evidence remains applicable at its tested revisions. [Hosted installer run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46776402014)

Continue with M02 gateway reconnect and scoped switch recovery. Safe uninstall remains scheduled under M19.

## M02 Observed gateway reconnect

CX13-005 and CX02-017 gained scoped reconnect evidence. Reload shares the gateway lifecycle lock and can report switch acknowledgement, observed registration state and reachability. Disabled gateways return 409. A declined operation or unavailable observation returns 503. The web action displays actual switch feedback and labels saved enablement separately.

Local PHP/PostgreSQL passed 370 tests and 2,994 assertions, including 21 gateway tests and 117 assertions. The frontend build, type checking, lint and localization passed. Chromium confirmed the error feedback against an offline switch. In a two-tenant isolated FreeSWITCH lab, the HTTP route rejected a foreign gateway, reloaded the selected stopped IP-auth gateway, and observed it up without registration. Authenticated outbound SIP calls then succeeded in both tenants. External carrier behavior and broader native management remain separate acceptance scopes.

Continue with M03 forwarding and Follow Me.

## M03 Forwarding and Follow Me

CX03-007 gained live busy and no-answer evidence. Managed Follow Me uses a separate ring timeout per destination and advances after that timeout. Saved forwarding rules recompile when submitted again or when the extension ring timeout changes. DND still takes priority, followed by unconditional forwarding and ordered Follow Me. The shared service rejects disabled, foreign and cyclic destinations.

Local PHP/PostgreSQL passed 371 tests and 3,000 assertions. An isolated FreeSWITCH switch observed busy rejection and timed cancellation before handing each call to the next registered endpoint. It returned a terminal failure when both destinations were unavailable. DND rejected the call with both destinations registered. Independent endpoints exchanged RTP in both directions through the managed dialplan. The switch sent a matching answered tenant CDR over authenticated HTTPS, and the application persisted it in PostgreSQL. Existing Android acceptance remains recorded at its tested revisions. The affected hosted native suite is tracked on the draft PR.

Continue with M04 two-party secure media.

## M04 Managed Sofia startup checkpoint

Docker startup writes the Sofia include in the form FreeSWITCH processes and upgrades its exact earlier generated form. The installer uses the same include layout. A real isolated FreeSWITCH restart replaced the earlier generated loader, and the application activated a TLS-only profile. A separate startup attempt refused to replace an operator-defined loader and preserved the file.

## M04 Two-party secure media

CX02-012 and CX02-013 gained two-party evidence on a managed mandatory-SRTP profile. The profile lifecycle publishes and rolls back a tenant dialplan policy alongside the listener. Calls entering that profile require a secure audio offer and propagate mandatory SRTP to the bridged leg. Reapplying an existing profile generates the policy. Mixed-profile media and broader interrupted-operation recovery remain open.

Local PHP/PostgreSQL passed 372 tests and 3,024 assertions, with 8 profile tests and 61 assertions on the final profile changes. Two Linphone endpoints independently verified TLS and enrolled on the managed switch. One endpoint registered through an isolated Linux source-NAT router. FreeSWITCH confirmed SRTP, and both packet counters advanced on both legs. The application stored the matching answered tenant CDR over authenticated HTTPS. The lab rejected an untrusted certificate, a plaintext listener connection and a clear RTP offer over TLS. Removing the test profile removed both generated configuration files.

Continue with M05 sessions and devices.

## M05 Web device inventory checkpoint

CX07-005 gained account-scoped web inventory and revocation. The pairing page lists device names and usage dates in English and Arabic. Older device records remain visible. Pairing grants are excluded. The API identifies the requesting device without returning bearer credentials or their hashes. Revocation updates the inventory only after the server confirms it and records an audit event.

Local PHP/PostgreSQL passed 373 tests and 3,041 assertions, including 7 pairing and inventory tests and 61 assertions. The frontend build, type checking, lint and localization passed. Chromium over isolated HTTPS verified Secure, HttpOnly and SameSite session cookies, password and MFA enrollment, Arabic RTL account isolation, and revocation of a live bearer credential. The bearer then received HTTP 401. Android inventory and recovery and concurrent MFA replacement remain in progress.

## M05 Concurrent authenticator replacement checkpoint

CX07-018 and CX10-012 gained session continuity evidence. Authenticator changes and pairing operations serialize on the account row. A changed authenticator invalidates other browser sessions and revokes pending grants and elevated mobile credentials. The verified browser performing the change continues with a regenerated session. Ordinary mobile credentials retain their existing scope. The change writes an audit event.

Local PHP/PostgreSQL passed 373 tests and 3,048 assertions. Two independent browser recovery sessions sent competing replacement requests over HTTPS. Both waited on the same PostgreSQL row. One committed and the other was denied. Other browser sessions and the previous elevated bearer and pending grant were rejected. Ordinary mobile access continued. After the rate limit reset, a new pairing grant restored scoped management, and browser logout ended the winning session. Android device recovery remains the next M05 check.

## M05 Android device inventory and recovery

The native server screen shows paired-device inventory only when the current server response grants that capability. Successful revocation refreshes the device's access. An expired or revoked bearer prompts a fresh pairing code. Successful pairing obtains fresh capabilities and keeps the existing protection against carrying a former account's SIP settings into a new pairing.

Local SDK 35 and JDK 17 compiled the debug app and its instrumentation APK. All 57 Android JVM tests passed, including device revocation and the re-pair status. The Android workflow includes an emulator scenario for the new dialog. The hosted Android emulator job passed at the exact [M05 native revision](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46783119826).

## M06 Ring-group API checkpoint

CX04-002 and CX10-017 gained a versioned ring-group API with a dedicated MFA pairing ability. The API shares web validation and switch provisioning. Listing and destination choices are tenant-scoped. Create, edit, publish, disable and delete use that shared path. A sparse publish or disable request preserves existing membership.

Local PHP/PostgreSQL passed 374 tests and 3,070 assertions. Forty-seven focused tests and 349 assertions covered scoped pairing and edits, foreign group and member rejection, fallback choices, unrelated privilege denial and compatibility with the web workflow. These HTTP tests exercised the application with a simulated switch. Frontend build, type checking, lint and localization passed.

The Android editor exposes the scoped list, create, edit, publish, disable and delete actions. It supports ordered membership and fallback selection with English and Arabic labels. All 57 JVM tests passed locally, and the debug app and instrumentation APKs built. The hosted emulator scenario exercises the editor lifecycle. Emulator and live switch evidence are recorded separately.

An isolated FreeSWITCH and two synthetic tenants exercised the published mobile API. The API created a draft, published and edited its route, disabled it and removed it. SIP endpoints observed ordered busy and no-answer progression, simultaneous cancellation, extension fallback and bidirectional RTP. Tenant denial and continuity of an established call after disabling passed. The [M06 Android emulator run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46784459943) passed the separate editor check at the exact native revision. Physical device to switch acceptance remains open. Continue with M07 native IVR.

## M07 Native IVR

CX04-001 and CX10-017 gained an Android IVR editor and dedicated MFA enrollment for the versioned API. Administrators can create and edit menus, configure English and Arabic WAV prompt paths, set digit routes, publish, disable and delete. Validation and provisioning are shared with the web workflow. Sparse updates preserve settings and the stored greeting. Publishing a draft rechecks destination availability. Existing greeting audio evidence remains linked in the feature matrix.

Local PHP/PostgreSQL passed 375 tests and 3,105 assertions. The 47 focused tests and 436 assertions covered the authorization boundary, unrelated privileges, unavailable and foreign destinations and persistence of prompt settings. Frontend typing, lint, localization and build passed. All 57 Android JVM tests passed and both debug APKs built. The [hosted M07 emulator job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46785531295) passed the prompt editor and publish scenario. Switch and physical-device operation have separate evidence.

Isolated FreeSWITCH applied the published mobile API changes and played each locale's configured greeting, invalid-entry and exit WAV files. The WAV files were synthetic test fixtures. Endpoint traffic and switch playback completion verified SIP INFO, RFC 4733, two-way RTP and an unavailable destination edit that preserved the working route. Foreign and disabled menu calls disconnected without routing to a destination. Physical Android operation remains open. Continue with M08 number translation and temporal routing.

## M08 Number translation

CX02-009 gained a tenant dialplan with deterministic priority and the first enabled rule in the applicable direction. A rule matches the complete input number, applies its replacement, strips an exact prefix when present, and can prepend digits. Outbound routing uses the resulting digits in the same tenant context. An inbound route still selects its tenant through the existing public DID match. A rewrite can select a local extension there. If the local target is unavailable, the call follows the original authorized route. Previously published DID routes are supported.

Local PHP/PostgreSQL passed 376 tests and 3,128 assertions, including persistence and XML rollback when reload is declined. Frontend type checking, lint, localization and build passed. A real FreeSWITCH lab sent the expected digits to a synthetic SIP gateway. A higher-priority disabled rule and an inbound-only rule did not change the outbound result. A competing lower-priority rule did not override the selection. A simulated reload decline kept the prior file, record and observed outbound digits while a second tenant's call remained usable. Separate incoming SIP calls confirmed normal and previously published DID routing to the selected tenant extension. Carrier-specific caller identity and privacy remain outside this evidence. Continue with M08 temporal routing.

## M08 Calendar routing

CX02-016 and CX03-009 gained a callable business-hours destination for inbound routes. Administrators choose the open and closed extensions in the same organization. FreeSWITCH confirms the named time zone before publishing. Holidays take precedence over any opening window, and independent windows use an exclusive closing boundary. Removing a destination, disabling or deleting a schedule referenced by an enabled route is rejected. Tenants can retain existing schedules without adding a destination.

Local PHP/PostgreSQL passed 377 tests and 3,150 assertions. The suite covered target scope, reference protection, parsed calendar precedence and rollback of a declined reload. Frontend typing, lint, bilingual translation checks and build passed. The isolated switch accepted calls during an opening window, on a holiday, outside the scheduled interval and under a different configured time zone. Registered endpoints received the corresponding SIP destination. The switch clock conversion also passed both 2026 New York DST boundaries using fixed timestamps. Live calls were placed at the lab's actual clock time. Continue with manual day/night destinations.

## M08 Manual day/night routing

CX03-010 gained a manual day/night destination for inbound routes. A tenant administrator can configure and toggle the profile using localized web controls. The selected extension remains inside the organization. A switch failure preserves the prior mode and configuration. Active route references prevent removing the destination. Older partial profiles retain their records and are marked inactive for routing.

Local PHP/PostgreSQL passed 378 tests and 3,171 assertions. The 51 focused tests and 308 assertions covered route ownership, unavailable destinations, active references and compensation after a rejected reload. Frontend type checking, lint, localization and build passed. In the isolated switch, an incoming call reached the day extension, a declined toggle preserved that destination for the next call, and a successful toggle sent the following call to the night extension. Native manual control remains open. Continue with M09 durable SIP profile recovery and provisioning.

## M09 Interrupted SIP profile recovery

CX02-011 gained a protected, encrypted operation journal and a database operation marker. A fresh process can distinguish a committed change from one that lost its worker before commit. Recovery reconciles the previous configuration and observed listener where needed. Calls in use prevent an unconfirmed listener restart. The existing scheduler invokes recovery, and other profile mutations wait while a journal remains pending.

Twenty-five focused PHP tests and 265 assertions covered profile operations, encrypted journal permissions, recovery of the prior configuration, committed journal cleanup and the active-call guard. In the isolated FreeSWITCH lab, a worker was terminated after the candidate profile file was written. PostgreSQL retained the prior record. A separate recovery process restored the prior listener configuration and cleared the journal after observing the expected listener. Continue with scoped mobile profile administration and device provisioning.

## M09 SIP profile and phone provisioning APIs

CX02-011 and CX02-014 gained separate tenant-admin pairing abilities for SIP profiles and phone provisioning. SIP profiles are saved as drafts. Web controls expose saved enablement and a separate switch observation for the listener. Profile API actions reuse the protected Sofia lifecycle. The phone API lists tenant-scoped assignments, shows eligible extensions and issues download links through non-cacheable responses. Link rotation revokes the previous download. SIP credential rotation remains an extension operation.

Local PHP/PostgreSQL passed 380 tests and 3,244 assertions. Thirty-seven focused tests and 388 assertions covered password and MFA enrollment, unrelated privilege denial, scoped profile operations, provisioning assignment and download revocation. Frontend type checking, lint, bilingual translation checks and build passed. Continue with native Android controls and the isolated switch lifecycle checks. Physical handset support remains a separate acceptance gate.

The Android application now provides separate, capability-gated SIP profile and phone provisioning screens with Arabic and English controls. The profile screen checks the observed listener and offers activation when a saved listener is down. The provisioning screen exposes device assignment and link rotation with confirmation. All 57 JVM tests passed and both debug APKs built. The [exact M09 emulator run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46790676892) passed its listener and provisioning link scenarios.

The isolated mobile API created a profile draft, activated it, observed the matching listener, edited the port, stopped it and deleted it. A provisioning assignment returned generic XML for the selected extension. Rotating the download link invalidated the first link, and disabling the assignment blocked the replacement link. The SIP credential was unchanged through those operations. Physical Android-to-switch operation and vendor handset installation remain open. Continue with M10 operator consultation and pickup.

## M10 Web operator consultation

CX03-001 and CX04-006 gained a bilingual consultation panel and shared server lifecycle. An authorized tenant administrator selects the participating leg and an enabled extension in the same organization. The switch creates the consultation and holds the original call. Completion requires observation of an answered destination and its bridge to the operator. Cancellation waits for observation of the restored bridge. Session and bearer controls retain the existing call permissions.

Local PHP/PostgreSQL passed 381 tests and 3,346 assertions. Thirty-five focused tests and 439 assertions covered foreign destinations, another tenant's status denial, racing starts, premature completion and separate cancel and complete outcomes. Frontend build, typing, lint and localization passed. The isolated HTTP and FreeSWITCH path observed bidirectional RTP before and during consultation, after restoring the original call on cancellation, and between the caller and destination after completion. A busy destination restored the original two-way media. Native operator controls and direct pickup remain open.

## M10 Android operator consultation

The Android operator screen uses a dedicated MFA pairing capability. The API lists tenant-owned reciprocal call legs and eligible extensions with a reduced response. A paired administrator can choose a participating leg and destination, observe the switch state, cancel and complete. Status and unrelated management endpoints retain their separate authorization.

Local PHP/PostgreSQL passed 382 tests and 3,357 assertions. Frontend type checking, lint, localization and build passed. All 57 Android JVM tests passed and both debug APKs built. The hosted Android scenario covers the native consultation controls. A separate isolated mobile API scenario listed both authorized legs and completed the consultation on FreeSWITCH with two-way RTP. Keep physical device acceptance separate. Continue with direct pickup.

## M10 Direct extension pickup

A tenant administrator can allow direct pickup on an active numeric extension. An authenticated SIP extension in that tenant can dial the pickup code shown in the extension editor. The switch checks the alerting destination leg before arbitrating competing requests against the original call. Pickup applies to the latest eligible direct attempt with one registered contact. Forwarding, Follow Me, Do Not Disturb, multi-contact ringing and ring-group pickup retain their existing routes.

Local PHP/PostgreSQL passed 384 tests and 3,375 assertions. Twenty-five focused extension lifecycle tests and 181 assertions covered the opt-in, DND precedence, foreign tenant denial and restoration after a failed reload. Frontend type checking, lint, bilingual translations and build passed. The isolated switch selected one winner from two authenticated claims, cancelled the ringing SIP leg, and carried bidirectional RTP. Calls that were already answered, abandoned or past their ring timeout rejected pickup, as did a request from another tenant. A caller hangup during a claim left no ringing leg or reusable claim. After a switch restart, the stale request was rejected and a fresh call could be picked up. Physical Android and SIP handset qualification remains open. Continue with managed queue allocation in M11.

The [exact M10 Android consultation run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46793165395) passed.

## M11 Managed queue allocation

The opt-in strategy uses tenant-owned queue assignments and operator-managed agent sign-in. The switch offers calls to available signed-in agents and checks the managed SIP directory identity before dialing their extensions. Existing FIFO queues keep their current behavior. The initial acceptance covers one assigned agent on an isolated switch.

Local PHP/PostgreSQL passed 385 tests and 3,382 assertions. Seven focused tests and 46 assertions covered assignment, agent status, foreign and unassigned agents, and rollback after a failed switch update. Frontend type checking, lint, bilingual translation checks and build passed. A waiting caller was offered to the agent after sign-in, and the resulting two-way RTP continued after sign-out. The isolated switch kept callers waiting when the callback returned busy or did not answer. It cancelled the timed-out SIP offer and delayed the next successful offer through the configured wrap-up interval. Continue with multi-agent distribution, skills, abandonment, overflow, restart recovery and agent self-service.

The follow-up added a configurable minimum skill level for managed queues. Among two signed-in agents, the isolated switch offered a call to the agent who met the minimum. Lowering the minimum restored both agents' eligibility, and the longest-idle agent received the next call after the wrap-up interval. Both connected calls carried two-way RTP. Abandonment cancelled an offer that was ringing. A timed-out call reached the same tenant's overflow extension and carried two-way RTP. A switch restart reloaded the queue and agent readiness and routed a fresh call without an application provisioning rerun.

Local PHP/PostgreSQL passed 385 tests and 3,383 assertions. Frontend type checking, lint, bilingual translations and build passed. The accepted path uses operator-managed presence, the existing numeric skill level and the longest-idle strategy. Agent self-service, additional strategies and recovery from a process interruption during a configuration write remain open. Continue with M12 recordings.

## M12 Recording retention and deletion

An administrator can configure a recording retention period for their tenant and request deletion of an individual recording. Expired recordings and recordings pending deletion are excluded immediately from the private media endpoints. The scheduler clears successful deletions and retries failed removals. The audit record keeps the tenant, the requesting actor when applicable, the request reason, the attempt count, failure time and completion time. The web service mounts audio read-only. The scheduler has the writable volume on Docker.

Local PHP/PostgreSQL passed 387 tests and 3,421 assertions. Seven focused tests and 86 assertions verified retention isolation, staff and foreign tenant denial, private range responses, the pending and completed deletion states, symlink refusal, retry and idempotency. The tests removed disposable media on the filesystem and preserved the protected file targeted by the symlink. Frontend type checking, lint, bilingual translations and build passed. The rendered Compose configuration confirmed web read access and the scheduler's writable audio volume. Legacy storage permissions, consent-controlled capture and private native playback remain open.

## M12 Private Android playback

The Arabic and English Android player uses its own MFA-paired reading capability. The recording list and media requests apply the tenant's retention and deletion rules and the same private range response as the web player. The app opens an unlinked private temporary file for decoding and releases playback when the user leaves the app. The capability grants access only to recording reads.

Local PHP/PostgreSQL passed 388 tests and 3,437 assertions. Fifteen focused tests and 224 assertions covered the actual pairing exchange, tenant ownership, expired media, denial for other capabilities and authenticated range reads. Frontend type checking, lint, translation checks and build passed. All 57 Android JVM tests passed and both debug APKs built. The hosted emulator scenario covers playback and unavailable media. Physical Android playback, legacy storage permissions and consent-controlled capture remain open.

## M12 Consent-controlled inbound recording

A tenant administrator can assign the policy to an inbound destination extension and upload the spoken notice. The scheduler activates the policy after preparing private storage and observing a clean switch reload. The switch plays the notice to each participant and requires both to press 1 before recording. An ordinary internal call follows its existing route. Capture stops when the original bridge ends.

Local PHP/PostgreSQL passed 389 tests and 3,460 assertions. Three focused tests and 61 assertions exercised tenant and staff authorization, notice format, storage readiness, reload failure, retries and disabling the policy. Frontend type checking, lint, bilingual translations and build passed. On isolated FreeSWITCH, both participants consented via SIP INFO and the recorded WAV contained both synthetic audio signals. Refusal by either participant and an unavailable notice left calls connected with two-way audio and no recording. An internal call bypassed the policy. Unbridging the original peer closed the WAV and removed the recording media bug. Additional routing types, legacy storage qualification and physical devices remain open. Continue with scoped browser signaling in M13.

The [exact Android recording playback emulator run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46799208437) passed.

## M13 Scoped WSS registration

The opt-in registration path issues a short-lived, origin-bound grant for the signed-in user's assigned extension. The gateway admits a single connection for that grant, checks the extension and tenant realm on SIP REGISTER, and verifies TLS to the configured upstream. The gateway normalizes the top Via transport for the secure Sofia connection. The existing browser calling routes remain contained. The configuration sample and application configuration leave the event-socket credential unset for the installer or operator to supply.

Local PHP/PostgreSQL passed 390 tests and 3,480 assertions, including 20 focused assertions for assignment, tenant scope, cookie protection and expiry. The two Node RTC tests passed with a TLS fixture, including mismatched origin, invalid and expired grants, replay, wrong identity and closure at the deadline. In the isolated switch lab, two distinct tenant identities using the same extension number completed the native SIP Digest challenge and unregistered through the scoped gateway over WSS. Browser media, interactive call controls, ICE/TURN, and immediate connection revocation remain open. Continue with the browser client and protected calling.

## M13 Browser registration client

The opt-in browser screen lists the signed-in user's assigned active extensions. It pairs the selected extension with the scoped WSS grant, clears the SIP password form on submission and stops the session when the user leaves. The registration gateway answers native availability and unsolicited notification requests, leaving call media off on this path.

Local PHP/PostgreSQL passed 390 tests and 3,494 assertions. The two RTC tests passed, including the native notification response and deadline closure. Frontend type checking, lint, bilingual translations and build passed. Separate English and Arabic Chromium contexts registered their assigned identities on isolated FreeSWITCH through the scoped gateway and disconnected from the browser. The Chromium harness used a synthetic grant issuer, and the application grant issuer passed separate tenant and cookie tests. Continue with call signaling, encrypted two-party media and applied-session revocation.

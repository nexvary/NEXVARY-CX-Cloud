# NEXVARY CX Cloud 1.0 release scope

See the [V1 acceptance review](engineering/V1-ACCEPTANCE-CLOSURE.md) for the baseline partial items, current evidence and external test owners.

**Acceptance state:** Open. V1 has **75 required CX rows**. The current matrix counts are 52 Verified and 23 Partial. The engineering register contains 226 rows. The V1 acceptance test exercises the supported portion of each required row and retains its broader criteria. [Pinned candidate evidence](V1_CANDIDATE_QUALIFICATION.md)

**Primary installation target:** Debian 12 (Bookworm), one standalone native source host with an independent restore host for qualification.

**Native Debian qualification for the current candidate: BLOCKED.** The current candidate requires a fresh execution of the complete two-host cycle in the approved [native Debian lab](engineering/NATIVE-DEBIAN-LAB.md). No current-candidate installation, SIP/RTP/CDR, reboot, backup, restore or failed-upgrade rollback has been accepted. Production remains NO-GO. The status of individual rows below reflects revision-specific engineering evidence. The [qualification record](engineering/CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md) tracks the current blocker and historical receipts.

## Single-system acceptance

Use one pinned candidate with two clean, disposable Debian 12 hosts. Save the commit, package checksum, OS version and redacted service logs with the result.

| Gate | Required V1 outcome | Current evidence and remaining work |
| --- | --- | --- |
| Install and operate | Run the supported installer with HTTPS, PostgreSQL, Redis, FreeSWITCH, Nginx and application services. Complete setup, create the administrator, check service health, and repeat after reboot and a safe upgrade. | Current-candidate execution is blocked pending the approved native lab. Public DNS and certificate acceptance, a supported prior published release and signed publisher provenance remain open. |
| Create two isolated workspaces | Create two tenants, administrators, staff and extensions. Register SIP endpoints and verify server-side denial of cross-tenant reads, writes and call control. | Repeat tenant isolation on the current native candidate, including continuity for the other tenant after restoration. |
| Complete calls and trunks | Exercise accepted and rejected registration, real internal calls, synthetic trunk inbound/outbound calls, busy and no answer, DTMF, hold/resume, blind and basic attended transfer. Measure two-way RTP per connected route and match its CDR. | The operator consultation and destination-busy recovery passed the isolated live test. Repeat native SIP/RTP/CDR on the current candidate and verify authorized carrier cases. |
| Route to staff | Configure an IVR greeting and digit routes for extension, ring group and queue. Test invalid input and timeout. Exercise simultaneous/sequential ringing, unavailable destinations and fallback. Add an agent in the app, log the agent in and out, and prove offers, waiting audio, overflow and teardown. | Hosted Docker verified three-agent distribution fairness, caller abandonment, two-way RTP and CDRs, and switch restart. Earlier SIPp receipts include IVR-to-ring-group and IVR-to-FIFO media. Sustained capacity and integrated native acceptance remain open. |
| Back up and recover | Take a protected backup of the database and required configuration. Restore to an isolated host. Verify users, SIP identities, routes, call control and new CDRs after restart. Exercise failed-upgrade rollback. | The current-candidate encrypted backup, independent complete restore, reboot and failed-upgrade rollback are pending. |

## Release and external gates

The acceptance bundle must contain the install package and SHA-256 checksums, installation and upgrade instructions, administrator and user guides, SIP configuration guide, backup and restore guide, deployment checklist, security and test reports, real screenshots, release notes, known limitations and SBOMs. The current test bundle includes the [operator guide](V1_OPERATOR_GUIDE.md), existing installation and upgrade instructions, and the [public engineering evidence ledger](engineering/PUBLIC-QUALIFICATION-LEDGER.md).

Compatible SIP phones and software clients are the V1 acceptance endpoints. Android is an independent deliverable. Its softphone acceptance requires signed builds and appropriate devices to exercise registration, incoming and outgoing audio, hangup, mute, speaker, keypad, history and connection recovery. Public DNS/TLS, an authorized real carrier, and production approval remain independent gates. [Open acceptance dependencies](ACCEPTANCE-BLOCKERS.md) · [Android parity](WEB-ANDROID-PARITY.md)

## Required for V1

The acceptance and remaining-work column carries forward the measured gate or the work needed to satisfy it. Where a whole-project criterion exceeds V1, the gate above identifies the V1 portion, such as basic FIFO distribution within a broader distribution-strategies row.

### Installation, HTTPS and recovery

| CX ID | Requirement | Current status | Acceptance criteria and remaining work | Evidence |
| --- | --- | --- | --- | --- |
| CX01-001 | Reproducible Debian/Ubuntu installer | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [I7](FEATURE-PARITY.md#i7) supported installer stages, [L68](FEATURE-PARITY.md#l68) native Debian 12, [L96](FEATURE-PARITY.md#l96) native Ubuntu setup, same-version reinstall and post-reboot SIP |
| CX01-002 | Existing-install detection | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [I7](FEATURE-PARITY.md#i7) CI, detection checks on Debian 12/13 and Ubuntu 24.04 |
| CX01-003 | Safe upgrades | Partial | Run the supported published-version upgrade path or obtain the owner's first-release decision. | [L70](FEATURE-PARITY.md#l70) two real installed native revisions preserved login, configuration and media, [L90](FEATURE-PARITY.md#l90) no prior published release or tag |
| CX01-004 | HTTPS domain access | Partial | Verify public DNS, publicly trusted renewal and external reachability. | [L68](FEATURE-PARITY.md#l68) native trusted HTTPS and redirect, [L91](FEATURE-PARITY.md#l91) isolated ACME HTTP-01 issuance and renewal |
| CX01-005 | Setup wizard | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [Q8](FEATURE-PARITY.md#q8) Chromium, PostgreSQL and Redis wizard runs in Arabic and English |
| CX01-006 | Initial administrator creation | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [Q8](FEATURE-PARITY.md#q8) Chromium creates the administrator, signs in and reopens the authenticated dashboard |
| CX01-007 | Database / Redis / ESL connectivity checks | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [Q8](FEATURE-PARITY.md#q8) PostgreSQL, Redis and isolated authenticated FreeSWITCH ESL probes in separate jobs |
| CX01-008 | Certificate reuse | Verified | Verify HTTPS with a preexisting certificate through native installation. | [L68](FEATURE-PARITY.md#l68) trusted connection and unchanged certificate fingerprint |
| CX01-009 | Rollback | Verified | Induce a native upgrade failure and restore the prior database, checkout and services. | [L70](FEATURE-PARITY.md#l70) deliberate PostgreSQL failure and operator rollback with authenticated login |
| CX01-010 | Migration and recovery | Verified | Prove database and service recovery with persistent user data. | [L70](FEATURE-PARITY.md#l70) verified native PostgreSQL recovery, then a successful migration with the original owner and media |
| CX01-011 | Clean install test | Verified | Run the full native installer outside Docker, finish the wizard and sign in. | [L68](FEATURE-PARITY.md#l68) new installation and setup on a Debian 12.15 VM |
| CX01-012 | Failed-install recovery test | Verified | Recover from native installation and service-configuration failures. | [L68](FEATURE-PARITY.md#l68) resumed Composer-stage failure, [L76](FEATURE-PARITY.md#l76) rejected certificate and validated HTTPS retry |
| CX01-013 | Dependency validation and service package installation | Verified | Run unattended install with Nginx, PHP, PostgreSQL, Redis, FreeSWITCH, Node and systemd. | [L68](FEATURE-PARITY.md#l68) native dependencies, service units and setup checks on Debian 12 |
| CX01-014 | Service health after reboot and upgrade | Verified | Run reboot and upgrade checks on native hosts. | [L70](FEATURE-PARITY.md#l70) native upgrade, [L77](FEATURE-PARITY.md#l77) source reboot, [L78](FEATURE-PARITY.md#l78) separate full reboot after recovery |
| CX01-016 | Backup before native upgrade | Verified | Capture a snapshot before a cross-revision upgrade and recover the earlier installation. | [L70](FEATURE-PARITY.md#l70) checksummed PostgreSQL and configuration snapshot used for native rollback |
| CX01-018 | Standalone tenant profile and operating-system permissions | Verified | Run full bootstrap and registration outside Docker. | [L72](FEATURE-PARITY.md#l72) protected native PHP-FPM paths, [L74](FEATURE-PARITY.md#l74) isolated SIP registration and calls |
| CX07-009 | Service health | Partial | Verify alerting and degraded service in an authorized external managed PBX pilot. | [L76](FEATURE-PARITY.md#l76) standalone service interruption, [L83](FEATURE-PARITY.md#l83) native read-only lab with continued RTP and backend recovery |
| CX07-010 | Authorized service restart | Verified | Exercise a valid restart on a disposable native installation. | [L75](FEATURE-PARITY.md#l75) owner-authenticated restart, runtime uptime reset and tenant-admin denials |
| CX07-013 | Backup / restore | Verified | Restore a protected full export independently and verify calls after reboot. | [L78](FEATURE-PARITY.md#l78) encrypted native archive, PostgreSQL and configuration restore, and two real SIP calls on the rebooted recovery host |
| CX07-014 | Updates | Partial | Verify approved publisher signature on a supported release. | [L67](FEATURE-PARITY.md#l67) verified pinned CI archive, [L70](FEATURE-PARITY.md#l70) applied update and rollback on native Debian 12 |

### Workspace, permissions and security

| CX ID | Requirement | Current status | Acceptance criteria and remaining work | Evidence |
| --- | --- | --- | --- | --- |
| CX07-001 | Tenants / domains | Verified | Exercise the populated standalone lifecycle and scoped control. | [L82](FEATURE-PARITY.md#l82) actual native populated lifecycle, [L86](FEATURE-PARITY.md#l86) scoped native API and Android emulator |
| CX07-002 | Users / groups | Verified | Exercise tenant membership, role changes and access to groups after restoration. | [L61](FEATURE-PARITY.md#l61) group lifecycle and role reconciliation, [L64](FEATURE-PARITY.md#l64) restored roles and tenant HTTP isolation |
| CX07-003 | Granular RBAC / ACLs | Partial | Extend per-action least-privilege and ownership evidence across administrative areas. Scoped service, platform user and role, and tenant audit checks have passed. | [A9](FEATURE-PARITY.md#a9) role, token ability and tenant tests · [Operator and audit follow-up](engineering/CURRENT-ACCEPTANCE.md#cx07-003-operator-role-ownership-and-token-scope) · [Route inventory and explicit Android grants](engineering/V1-ACL-ROUTES.md) · [Call control](engineering/V1-OPERATOR-AUTHORIZATION.md) · [Provisioning actions](engineering/V1-PROVISIONING-ACTIONS.md) · [Recording actions](engineering/V1-RECORDING-ACTIONS.md) |
| CX07-004 | MFA / recovery | Verified | Active client role changes and device revocation are tracked independently. | [L30](FEATURE-PARITY.md#l30) PostgreSQL consumed recovery codes and rotated them; localized Chromium replaced the lost authenticator using a recovery sign-in and locally generated QR; expired grants and old codes were denied |
| CX07-005 | Device management | Verified | Exercise scoped Android enrollment, owner inventory, active revocation and recovery across two tenants. | [A9](FEATURE-PARITY.md#a9) token abilities and revocation endpoint · [Two-tenant device checks](engineering/CURRENT-ACCEPTANCE.md#cx07-005-live-paired-device-management) |
| CX07-011 | Audit | Partial | Repeat export, retention and checkpoint verification on the pinned host. Prove independent custody of the original checkpoint. | [Scoped attribution and export](engineering/CURRENT-ACCEPTANCE.md#m19-organization-audit-attribution-and-export), [detail retention and hold](engineering/CURRENT-ACCEPTANCE.md#m19-audit-detail-retention-and-hold) |
| CX07-016 | Fraud controls / destination restrictions | Partial | Exercise native freeze controls and qualify managed policy recovery after a CDR outage. Destination restrictions, concurrent-call limits and reservations have isolated SIP evidence. | [A9](FEATURE-PARITY.md#a9) freeze authorization · [Selective live gateway freeze](engineering/CURRENT-ACCEPTANCE.md#selective-gateway-freeze-and-authorized-lift) |
| CX07-018 | Session expiry, rotation and privilege changes | Verified | Exercise concurrent HTTPS session rotation and expiry, scope-specific token revocation and Android recovery after factor replacement. | [L43](FEATURE-PARITY.md#l43) bearer expiry and revocation · [L45](FEATURE-PARITY.md#l45) browser lifecycle · [HTTPS authenticator replacement](engineering/CURRENT-ACCEPTANCE.md#cx07-018-https-sessions-after-authenticator-replacement) |
| CX13-003 | Encrypted credentials | Partial | Prove key rotation and recovery on native and managed installs. | [A9](FEATURE-PARITY.md#a9) encryption and serialization tests, [D9](FEATURE-PARITY.md#d9) credential continuity |
| CX13-008 | Fraud Protection Center | Partial | Complete the operator alert workflow and qualify recovery when CDR delivery is interrupted. Destination, concurrent-call and spending controls have isolated SIP evidence. | [A9](FEATURE-PARITY.md#a9) freeze policy tests · [Live freeze and recovery](engineering/CURRENT-ACCEPTANCE.md#selective-gateway-freeze-and-authorized-lift) |

### PBX and SIP trunks

| CX ID | Requirement | Current status | Acceptance criteria and remaining work | Evidence |
| --- | --- | --- | --- | --- |
| CX02-001 | Extensions | Partial | Complete sustained concurrent load and legacy migration acceptance. | [D7](FEATURE-PARITY.md#d7) Sofia and worker reconciliation, [L84](FEATURE-PARITY.md#l84) actual native extension lifecycle |
| CX02-002 | SIP credentials | Verified | Preserve, restore and safely rotate enrolled native credentials. | [L78](FEATURE-PARITY.md#l78) encrypted native restore, [L84](FEATURE-PARITY.md#l84) edit preservation and revoked old credentials |
| CX02-003 | Registration | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [D9](FEATURE-PARITY.md#d9) lab, valid and invalid SIPp registration and cross-tenant denial |
| CX02-004 | Gateways / trunks | Partial | Verify additional transport and authorized external carrier cases. | [L84](FEATURE-PARITY.md#l84) native registration, failure recovery, credential retention and explicit UDP/TCP signaling |
| CX02-006 | DIDs | Verified | Route an authorized test DID on Sofia. | [L85](FEATURE-PARITY.md#l85) native inbound SIP with tenant match, RTP and CDR |
| CX02-007 | Inbound / outbound routing | Partial | Verify routing and fallback with an authorized carrier. | [L85](FEATURE-PARITY.md#l85) native inbound, [L88](FEATURE-PARITY.md#l88) native outbound with tenant CDR, and [L93](FEATURE-PARITY.md#l93) prioritized native fallback and busy response · [Connected two-tenant journey](engineering/V1-ACCEPTANCE-CLOSURE.md#hosted-connected-journey) |
| CX02-008 | Caller ID / privacy | Partial | Check caller ID and privacy with an authorized provider. | [A9](FEATURE-PARITY.md#a9) PHPUnit |
| CX02-010 | Codecs | Verified | Custom Sofia profile activation remains under CX02-011. | [L24](FEATURE-PARITY.md#l24) managed Sofia negotiated independent PCMU, PCMA and Opus SIP offers on the actual engine. Codec notices document the defaults. |
| CX02-011 | SIP profiles | Verified | Preserve scoped listener administration, tenant isolation and interrupted-operation recovery. | [Hosted Android and FreeSWITCH](engineering/CURRENT-ACCEPTANCE.md#android-sip-profile-management-and-recovery), [L97](FEATURE-PARITY.md#l97) and [Docker deactivation follow-up](engineering/CURRENT-ACCEPTANCE.md#docker-sip-profile-and-queue-fairness-follow-up) |
| CX02-013 | TLS / SRTP | Verified | Application-managed TLS-only listener with independent registration, SRTP and received audio on both legs. Repeat on the selected native candidate. | [Two-party managed secure call](engineering/CURRENT-ACCEPTANCE.md#cx02-013-managed-tls-and-two-party-srtp), [L89](FEATURE-PARITY.md#l89) and [L98](FEATURE-PARITY.md#l98) |
| CX02-015 | Dialplan editor | Verified | Preserve scoped publication, disable and delete behavior. | [A8](FEATURE-PARITY.md#a8) XML regression, [L8](FEATURE-PARITY.md#l8) Chromium and loopback, [L27](FEATURE-PARITY.md#l27) same number sent to different destinations in two live tenant contexts with SIPp and RTP. Disable and delete removed only the owning route. |
| CX02-016 | Validation | Verified | Reject invalid or foreign values before publication and preserve both tenants' saved and effective configurations. | [Calendar validation](engineering/CURRENT-ACCEPTANCE.md#cx02-016-live-validation-before-publication) · [Ring group validation](engineering/CURRENT-ACCEPTANCE.md#cx02-016-ring-group-validation) · [IVR destinations](engineering/CURRENT-ACCEPTANCE.md#cx02-016-ivr-destination-validation) · [Managed queues](engineering/CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-managed-queue-publication) · [Dialplan rules](engineering/CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-dialplan-rule-publication) |
| CX02-017 | Configuration activation and rollback | Verified | Restore previous settings and loaded routing after a failed activation and apply the valid change on retry. SIP profile interruption is covered under CX02-011. | [IVR rollback](engineering/CURRENT-ACCEPTANCE.md#cx02-017-ivr-rollback-after-reload) · [Ring group rollback](engineering/CURRENT-ACCEPTANCE.md#cx02-017-ring-group-rollback-after-reload) · [Managed queues](engineering/CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-managed-queue-publication) · [Dialplan rules](engineering/CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-dialplan-rule-publication) |
| CX02-018 | SIP calls and bidirectional RTP | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [D9](FEATURE-PARITY.md#d9) real Sofia, SIPp, bidirectional RTP via echo and media counters |
| CX02-019 | Extension registration revocation and rotated credentials | Verified | Concurrency and native deployments remain CX02-001 scope. | [D7](FEATURE-PARITY.md#d7) SIPp rejects obsolete credentials and preserves the other tenant's registration |
| CX02-020 | Extension worker interruption and transactional recovery | Verified | Native service restart acceptance remains CX02-001 scope. | [A7](FEATURE-PARITY.md#a7) PostgreSQL and [D7](FEATURE-PARITY.md#d7) worker termination with real Sofia |
| CX02-023 | Gateway non-secret edits preserving existing credentials | Verified | External carrier verification remains a separate acceptance requirement. | [D9](FEATURE-PARITY.md#d9) observed Sofia config; [L36](FEATURE-PARITY.md#l36) live INVITEs followed the edited proxy, caller identity and UDP-to-TCP transport while the encrypted credential remained unchanged |
| CX02-024 | Gateway reactivation with preserved Digest credentials | Verified | Credential rotation and carrier behavior tracked separately. | [D9](FEATURE-PARITY.md#d9) two real Sofia registrations around a separate deactivate/reactivate cycle |
| CX02-025 | Gateway credential rotation and rejected Digest credentials | Verified | See CX13-025 for external carrier verification. | [L10](FEATURE-PARITY.md#l10) Sofia entered a failed state with the obsolete credential and registered after applying the encrypted replacement |
| CX13-002 | Generic custom SIP | Verified | Isolated generic gateway interoperates over UDP, TCP and TLS. External carrier qualification remains under CX13-025. | [Gateway transport acceptance](engineering/CURRENT-ACCEPTANCE.md#cx13-002-generic-sip-transport-acceptance) and [D9](FEATURE-PARITY.md#d9) IP-authentication and Digest acceptance |
| CX13-005 | Gateway Center (health, reconnect, stats) | Partial | Compare live gateway health, costs and measured media quality under the approved telephony profile. | [D9](FEATURE-PARITY.md#d9) real Sofia status and reconnect via lifecycle controls; [Gateway detail and scoped statistics](engineering/V1-ACCEPTANCE-CLOSURE.md#review-of-the-24-baseline-partial-requirements). |

### Call control, IVR, ring groups and queues

| CX ID | Requirement | Current status | Acceptance criteria and remaining work | Evidence |
| --- | --- | --- | --- | --- |
| CX03-001 | Transfer | Verified | Operator consultation, completion, cancellation and recovery on destination busy passed the functional scenario. | [Operator API with live RTP](engineering/CURRENT-ACCEPTANCE.md#operator-consultation-and-recovery), [L18](FEATURE-PARITY.md#l18) live blind and attended transfer, [L38](FEATURE-PARITY.md#l38) Redis contention |
| CX03-002 | Hold / resume | Verified | Hold music audio is tracked under CX03-014. | [L19](FEATURE-PARITY.md#l19) live SIPp re-INVITE/ACK, HELD state, unchanged bridge, bidirectional RTP after resume, teardown and foreign/ended denial |
| CX03-006 | DND | Verified | Managed tenant extension routing. Handset feature codes are tracked separately. | [L35](FEATURE-PARITY.md#l35) registered live endpoint rejected new calls with USER_BUSY, preserved active media and the other tenant, then routed normally after clearing DND |
| CX03-008 | Blacklist | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [L42](FEATURE-PARITY.md#l42) legacy XML replacement, authenticated SIP 603 before answer, and bidirectional RTP for allowed calls in both tenants |
| CX03-014 | Music on hold | Verified | Accepted on the patched FreeSWITCH 1.10.11 Docker build. Native packages must incorporate the same source fix. | [L34](FEATURE-PARITY.md#l34) named 880 Hz stream decoded at the recipient through three holds, with two clean resumptions and isolated second tenant |
| CX04-001 | IVR | Verified | Android management and reload, localized prompt selection, digit routing, invalid input, timeout and exit passed across two tenants. | [Android and live FreeSWITCH](engineering/CURRENT-ACCEPTANCE.md#android-ivr-and-live-prompt-acceptance), [L16](FEATURE-PARITY.md#l16) tenant extension and failure cases, [L20](FEATURE-PARITY.md#l20) SIP INFO across menus, [L28](FEATURE-PARITY.md#l28) RFC 4733, [L46](FEATURE-PARITY.md#l46) live ring-group and FIFO routes, [L100](FEATURE-PARITY.md#l100) native bilingual greeting playback |
| CX04-002 | Ring groups | Verified | Android management and reload, two-tenant live delivery and authorization passed. | [Android and live FreeSWITCH](engineering/CURRENT-ACCEPTANCE.md#android-ring-groups), [L20](FEATURE-PARITY.md#l20) simultaneous ringing and SIP cancellation, [L31](FEATURE-PARITY.md#l31) no-answer progression and extension fallback, [L37](FEATURE-PARITY.md#l37) IVR and voicemail fallback |
| CX04-003 | Queues | Verified | Verify live assignment and agent presence, distribution, abandonment and restart recovery. The native cycle remains a separate blocked gate. | [Hosted two-agent receipt](engineering/CURRENT-ACCEPTANCE.md#hosted-managed-queue-at-876e325), [L15](FEATURE-PARITY.md#l15) tenant-isolated FIFO and timeout, [L25](FEATURE-PARITY.md#l25) live timeout overflow |
| CX04-004 | Agents | Verified | Verify authorized agent sign-in and sign-out, state changes, and real switch allocation. | [Focused HTTP and live allocation evidence](engineering/CURRENT-ACCEPTANCE.md#cx04-004-managed-agent-state-and-allocation), [L41](FEATURE-PARITY.md#l41) PostgreSQL migration and ownership |
| CX04-005 | Distribution strategies | Verified | Managed distribution, strategy-appropriate fairness and exclusion of unavailable agents passed the functional scenario. Sustained load has its own release gate. | [Measured managed queue fairness](engineering/CURRENT-ACCEPTANCE.md#hosted-cx04-005-evidence-at-9092502), [L17](FEATURE-PARITY.md#l17) ordered and [L20](FEATURE-PARITY.md#l20) simultaneous FreeSWITCH member ringing |
| CX04-006 | Operator panel / live calls | Partial | Verify full operator controls and scalability with sustained concurrent calls. | [L12](FEATURE-PARITY.md#l12) live call listing scoped to tenant; [L3](FEATURE-PARITY.md#l3) managed count · [60-second hosted operator profile](engineering/V1-ACCEPTANCE-CLOSURE.md#hosted-connected-journey) |
| CX04-007 | Authorized hangup | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [L12](FEATURE-PARITY.md#l12) role denial, tenant filtering, rejection by a real switch and successful authorized hangup in loopback |
| CX04-008 | CDR | Verified | Recording retention remains under CX04-010. | [L22](FEATURE-PARITY.md#l22) and [L24](FEATURE-PARITY.md#l24) authentic inbound and outbound CDRs over HTTPS, scoped PostgreSQL attribution, duplicate delivery and tenant retention regression |
| CX04-014 | Skills, availability and agent state | Verified | Managed queue delivery honors the minimum skill and the available, on-break and signed-in states. | [Live SIP/RTP and queue transitions at `9410f2a`](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47482801764/job/145557446890#step:75:1) |
| CX09-007 | Core PBX without AI | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [D9](FEATURE-PARITY.md#d9) SIPp registration, calls and bidirectional RTP in stack without AI |

### Operator and administrator experience

| CX ID | Requirement | Current status | Acceptance criteria and remaining work | Evidence |
| --- | --- | --- | --- | --- |
| CX12-005 | Responsive desktop / mobile | Partial | Extend responsive checks to remaining surfaces. | [Q8](FEATURE-PARITY.md#q8) four setup/dashboard cases and [Q5](FEATURE-PARITY.md#q5) catalog at 390/1440 px |
| CX12-006 | Bilingual Arabic / English RTL / LTR | Partial | Verify all page strings and native RTL layouts. | [L21](FEATURE-PARITY.md#l21) locale persisted by account, bilingual views and no loss of the guide search while switching language |
| CX12-007 | Guided setup | Verified | Repeat the verified path where applicable in the single-system acceptance run. | [Q8](FEATURE-PARITY.md#q8) bilingual Chromium wizard with connection failure and retry |
| CX12-013 | Real operational data in dashboard | Partial | Confirm runtime totals and rendered metrics for the exact candidate. | [A9](FEATURE-PARITY.md#a9) dashboard tests with application data and [L24](FEATURE-PARITY.md#l24) tenant-only live count, private status redaction and unavailable-state rendering · [Operational sources](engineering/V1-DASHBOARD-SOURCES.md) |
| CX12-014 | Empty / loading / error states | Partial | Verify consistent loading, empty and error states across modules. | [Q8](FEATURE-PARITY.md#q8) wizard failure and empty states; [D9](FEATURE-PARITY.md#d9) native state transitions |
| CX12-015 | Navigation order, roles, breadcrumbs and search | Partial | Verify agreed order, search, breadcrumbs and role visibility across web/mobile. | [Q8](FEATURE-PARITY.md#q8) administration/navigation visibly exercised |
| CX12-016 | Keyboard navigation, focus and non-color cues | Partial | Complete keyboard, screen reader and contrast checks. | [Q8](FEATURE-PARITY.md#q8) browser coverage for common forms |
| CX12-017 | Confirmation and destructive action states | Partial | Verify destructive confirmation patterns throughout the product. | [D9](FEATURE-PARITY.md#d9) scoped native gateway confirmations · [Web provisioning dialogs](engineering/V1-PROVISIONING-ACTIONS.md) · [Recording dialog](engineering/V1-RECORDING-ACTIONS.md) |
| CX12-018 | Independent branding and third-party acknowledgements | Partial | Audit user-facing identity and current required notices together. | Static inventory [T](FEATURE-PARITY.md#t), product and compatibility labels |

## Deferred from the standalone V1 gate

The following IDs retain their current engineering status. Their original acceptance criteria, evidence and remaining work are in the [requirement register](FEATURE-PARITY.md). Work on a deferred area during V1 is limited to a defect or security correction that affects a required path. Independent gates above still apply to any component or integration advertised for release.

| Area | Current status | Deferred IDs |
| --- | --- | --- |
| CX01 | Verified | CX01-017 |
| CX01 | Partial | CX01-015 |
| CX02 | Verified | CX02-005, CX02-022 |
| CX02 | Partial | CX02-009, CX02-012, CX02-014 |
| CX02 | Blocked | CX02-021 |
| CX03 | Verified | CX03-004, CX03-005 |
| CX03 | Partial | CX03-003, CX03-007, CX03-009, CX03-010, CX03-013, CX03-015 |
| CX03 | Missing | CX03-011, CX03-012 |
| CX04 | Verified | CX04-012 |
| CX04 | Partial | CX04-009, CX04-010, CX04-011, CX04-013 |
| CX04 | Missing | CX04-015, CX04-016, CX04-017 |
| CX05 | Verified | CX05-002, CX05-004, CX05-006, CX05-007 |
| CX05 | Partial | CX05-001, CX05-003, CX05-005, CX05-008, CX05-009 |
| CX06 | Partial | CX06-001, CX06-002, CX06-003, CX06-004, CX06-005, CX06-006, CX06-007, CX06-009, CX06-010 |
| CX06 | Missing | CX06-008, CX06-011 |
| CX06 | Blocked | CX06-012 |
| CX07 | Partial | CX07-015, CX07-017, CX07-019 |
| CX07 | Missing | CX07-006, CX07-007, CX07-008, CX07-012 |
| CX08 | Verified | CX08-004, CX08-006, CX08-014 |
| CX08 | Partial | CX08-001, CX08-002, CX08-003, CX08-005, CX08-007, CX08-010, CX08-012, CX08-015, CX08-016 |
| CX08 | Missing | CX08-008, CX08-009, CX08-011, CX08-013 |
| CX09 | Partial | CX09-001, CX09-002, CX09-008, CX09-010, CX09-011 |
| CX09 | Missing | CX09-003, CX09-004, CX09-005, CX09-006, CX09-009, CX09-012, CX09-013 |
| CX10 | Verified | CX10-001, CX10-002, CX10-005, CX10-010, CX10-011, CX10-014, CX10-015 |
| CX10 | Partial | CX10-003, CX10-004, CX10-006, CX10-007, CX10-008, CX10-009, CX10-012, CX10-013, CX10-017, CX10-018, CX10-019, CX10-020, CX10-021, CX10-023, CX10-025 |
| CX10 | Missing | CX10-016, CX10-022, CX10-024 |
| CX10 | Blocked | CX10-026 |
| CX11 | Verified | CX11-001, CX11-002, CX11-009 |
| CX11 | Partial | CX11-003, CX11-004, CX11-005, CX11-006, CX11-007, CX11-008, CX11-010, CX11-011, CX11-012, CX11-013 |
| CX12 | Verified | CX12-009, CX12-010 |
| CX12 | Partial | CX12-001, CX12-002, CX12-003, CX12-008, CX12-011, CX12-012 |
| CX12 | Missing | CX12-004 |
| CX13 | Verified | CX13-001 |
| CX13 | Partial | CX13-004, CX13-009, CX13-010, CX13-013, CX13-015, CX13-016, CX13-021, CX13-024 |
| CX13 | Missing | CX13-006, CX13-007, CX13-011, CX13-012, CX13-014, CX13-017, CX13-018, CX13-019, CX13-020, CX13-022, CX13-023 |
| CX13 | Blocked | CX13-025 |

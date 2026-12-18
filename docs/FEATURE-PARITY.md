# NEXVARY CX Cloud feature parity

## Update 17

Scoped fixes for hold reuse, settlement, callback privacy, quota accounting and conflicting mailbox or fax reports. Competitor findings are documentary only. [Evidence and handoff](engineering/update17/README.md).

## Update 16.5

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-165) · Q 40/42, R 24/36, V 21/35, F 24/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-165). Historical rows below retain their original scope.

## Update 16.4

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-164) · Q 39/42, R 21/36, V 18/35, F 22/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-164). Historical rows below retain their original scope.

## Update 16.3

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-163) · Q 38/42, R 20/36, V 17/35, F 19/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-163). Historical rows below retain their original scope.

## Update 16.2

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-162) · Q 33/42, R 17/36, V 15/35, F 12/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-162). Historical rows below retain their original scope.

[Update 16.1 acceptance and limitations](engineering/CURRENT-ACCEPTANCE.md#update-161) · [Development receipts](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-161).

[Update 16 Q/R/V/F acceptance](engineering/CURRENT-ACCEPTANCE.md#update-16) and [release handoff](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-16) track the new candidate separately from the historical IDs. Both Debian rehearsals passed. Development publication and signed Android emulator upgrade passed. Physical pairing retention remains open.

This public summary tracks the engineering status of the 226 stable requirement IDs. See the [versioned requirement register](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/4220b838be23b549c5ba1c0e6b13491f8af5e577/docs/FEATURE-PARITY.md), [current acceptance](engineering/CURRENT-ACCEPTANCE.md) and [release gates](ACCEPTANCE-BLOCKERS.md).

**79 / 226 = 34.96%** engineering verification.

The [V1 execution fields](V1_RELEASE_SCOPE.md#execution-metrics) track implementation, integration, engineering verification, external qualification and production readiness by stable ID. The V1 scope accounts for all 226 IDs, including the 151 deferred rows. The current [independent engineering review](engineering/V1-INDEPENDENT-REVIEW.md) records V1 implementation at 75/75 after completing granular access, responsive layouts, Arabic and English locale support, operation states and accessibility for the V1 scope. Integration remains at 53/75 under the complete original journeys. The original engineering labels retain their acceptance criteria.

The V1 continuation obtained hosted connected SIP, RTP and CDR evidence for CX02-007 and a bounded operator profile for CX04-006 at `eae3392`. Both remain Partial pending their remaining acceptance conditions. [V1 continuation evidence](engineering/V1-ACCEPTANCE-CLOSURE.md#hosted-connected-journey)

The December 2 integration recovery verified the push workflow results for `c40b43e`. The integrated native Debian 12 sequence and independent custody remain open. The incident owner closed G0.0 for the known demo deployment. [Decision and evidence scope](SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04) No stable requirement status changed in this batch. [Exact-source evidence](V1_CANDIDATE_QUALIFICATION.md#candidate-c40b43e--integration-push-and-native-resumption)

CX02-011 advances to Verified after Android administration and interrupted listener recovery in the two-tenant lab. The stop acknowledgement and observed listener checks passed a focused live API retest. [SIP profile evidence](engineering/CURRENT-ACCEPTANCE.md#android-sip-profile-management-and-recovery) · [Docker follow-up](engineering/CURRENT-ACCEPTANCE.md#docker-sip-profile-and-queue-fairness-follow-up)

CX02-013 advances to Verified. Independent TLS registrations, SRTP on both call legs, received audio in both directions, trust rejection and mandatory media policy passed on an application-managed Sofia listener. [Secure call acceptance](engineering/CURRENT-ACCEPTANCE.md#cx02-013-managed-tls-and-two-party-srtp)

CX13-002 advances to Verified after the generic gateway exercised UDP, TCP and TLS signaling against synthetic peers. [Gateway acceptance](engineering/CURRENT-ACCEPTANCE.md#cx13-002-generic-sip-transport-acceptance)

Live IVR destination validation rejected seven ineligible entries without a reload and reached the accepted ring group in the owning tenant. [IVR destination validation](engineering/CURRENT-ACCEPTANCE.md#cx02-016-ivr-destination-validation)

An isolated IVR rollback restored the saved menu and its loaded switch configuration following an injected reload acknowledgement failure. A second tenant's bridged call continued through the failed update and successful retry. [IVR rollback acceptance](engineering/CURRENT-ACCEPTANCE.md#cx02-017-ivr-rollback-after-reload)

A live ring group rollback restored the saved group and loaded bridge, then applied the intended route on retry. Both tenants' routes carried RTP. [Ring group rollback acceptance](engineering/CURRENT-ACCEPTANCE.md#cx02-017-ring-group-rollback-after-reload)

CX02-016 advances to Verified with live validation of business hours, ring groups, IVR destinations, managed queues and dialplan conditions and actions. CX02-017 advances to Verified with live restoration and retry for IVR, ring groups, managed queues and dialplan rules. Both criteria used tenant-scoped application, loaded switch and SIP/RTP evidence. [Managed queue publication](engineering/CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-managed-queue-publication) · [Dialplan rule publication](engineering/CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-dialplan-rule-publication)

CX07-018 advances to Verified. Hosted HTTPS proved authenticator replacement, cookie settings and concurrent session expiry. Android displayed the re-pair prompt and recovered through the pairing screen after the revoked bearer received HTTP 401. [Session acceptance](engineering/CURRENT-ACCEPTANCE.md#cx07-018-https-sessions-after-authenticator-replacement)

CX07-005 advances to Verified. Hosted Android pairing, inventory, revocation and re-enrollment matched the live two-tenant API evidence for scoped enrollment, ownership and isolation. [Device acceptance](engineering/CURRENT-ACCEPTANCE.md#cx07-005-live-paired-device-management)

CX12-013 is Verified. The dashboard reconciled the live call count and persisted organization totals against an isolated two-tenant FreeSWITCH and PostgreSQL journey. PostgreSQL and bilingual Chromium checks covered date bounds, selected organization, unavailable reads and observed zero. [Dashboard sources and evidence](engineering/V1-DASHBOARD-SOURCES.md)

CX07-003 remains Partial. The operator consultation API requires its explicit bearer ability and verifies the current role and tenant. The isolated switch maintained the active bridge after denied requests. Focused PostgreSQL checks cover platform service controls, user and role management, and tenant audit operations. Call control now checks the exact ability before validation. Consultation ownership and device provisioning mutations have additional PostgreSQL checks. Extension controls, queue assignment and recording administration have focused PostgreSQL evidence. The bound administrator can update the organization's profile. Seven web resources have positive and denial evidence for both view URLs. Remaining configuration writes and other settings still need per-action evidence. [Resource views](engineering/V1-ACL-ROUTES.md#resource-view-regression) · [Recordings and organization profile](engineering/V1-RECORDING-ACTIONS.md) · [Call control](engineering/V1-OPERATOR-AUTHORIZATION.md) · [Provisioning](engineering/V1-PROVISIONING-ACTIONS.md) · [Role and token acceptance](engineering/CURRENT-ACCEPTANCE.md#cx07-003-operator-role-ownership-and-token-scope)

CX07-016 and CX13-008 remain Partial. The isolated switch blocked one managed gateway and continued the same tenant's alternate route and the other tenant's active call. A fresh TOTP authorized the lift and the selected route carried media again. Managed destination rules, concurrent admission and spend reservations have live SIP and CDR evidence. [Managed admission](engineering/CURRENT-ACCEPTANCE.md#managed-outbound-admission-and-spending-reservations) · [Gateway freeze acceptance](engineering/CURRENT-ACCEPTANCE.md#selective-gateway-freeze-and-authorized-lift)

| Status | Count |
| --- | ---: |
| Missing | 37 |
| Partial | 106 |
| Implemented | 0 |
| Verified | 79 |
| Blocked | 4 |

| Group | Missing | Partial | Implemented | Verified | Blocked |
| --- | --- | --- | --- | --- | --- |
| CX01 | — | CX01-003, CX01-004, CX01-015 | — | CX01-001, CX01-002, CX01-005, CX01-006, CX01-007, CX01-008, CX01-009, CX01-010, CX01-011, CX01-012, CX01-013, CX01-014, CX01-016, CX01-017, CX01-018 | — |
| CX02 | — | CX02-001, CX02-004, CX02-007, CX02-008, CX02-009, CX02-012, CX02-014 | — | CX02-002, CX02-003, CX02-005, CX02-006, CX02-010, CX02-011, CX02-013, CX02-015, CX02-016, CX02-017, CX02-018, CX02-019, CX02-020, CX02-022, CX02-023, CX02-024, CX02-025 | CX02-021 |
| CX03 | CX03-011, CX03-012 | CX03-003, CX03-007, CX03-009, CX03-010, CX03-013, CX03-015 | — | CX03-001, CX03-002, CX03-004, CX03-005, CX03-006, CX03-008, CX03-014 | — |
| CX04 | CX04-015, CX04-016, CX04-017 | CX04-006, CX04-009, CX04-010, CX04-011, CX04-013 | — | CX04-001, CX04-002, CX04-003, CX04-004, CX04-005, CX04-007, CX04-008, CX04-012, CX04-014 | — |
| CX05 | — | CX05-001, CX05-003, CX05-005, CX05-008, CX05-009 | — | CX05-002, CX05-004, CX05-006, CX05-007 | — |
| CX06 | CX06-008, CX06-011 | CX06-001, CX06-002, CX06-003, CX06-004, CX06-005, CX06-006, CX06-007, CX06-009, CX06-010 | — | — | CX06-012 |
| CX07 | CX07-006, CX07-007, CX07-008, CX07-012 | CX07-003, CX07-009, CX07-011, CX07-014, CX07-015, CX07-016, CX07-017, CX07-019 | — | CX07-001, CX07-002, CX07-004, CX07-005, CX07-010, CX07-013, CX07-018 | — |
| CX08 | CX08-008, CX08-009, CX08-011, CX08-013 | CX08-001, CX08-002, CX08-003, CX08-005, CX08-007, CX08-010, CX08-012, CX08-015, CX08-016 | — | CX08-004, CX08-006, CX08-014 | — |
| CX09 | CX09-003, CX09-004, CX09-005, CX09-006, CX09-009, CX09-012, CX09-013 | CX09-001, CX09-002, CX09-008, CX09-010, CX09-011 | — | CX09-007 | — |
| CX10 | CX10-016, CX10-022, CX10-024 | CX10-003, CX10-004, CX10-006, CX10-007, CX10-008, CX10-009, CX10-012, CX10-013, CX10-017, CX10-018, CX10-019, CX10-020, CX10-021, CX10-023, CX10-025 | — | CX10-001, CX10-002, CX10-005, CX10-010, CX10-011, CX10-014, CX10-015 | CX10-026 |
| CX11 | — | CX11-003, CX11-004, CX11-005, CX11-006, CX11-007, CX11-008, CX11-010, CX11-011, CX11-012, CX11-013 | — | CX11-001, CX11-002, CX11-009 | — |
| CX12 | CX12-004 | CX12-001, CX12-002, CX12-003, CX12-005, CX12-006, CX12-008, CX12-011, CX12-012, CX12-014, CX12-015, CX12-016, CX12-017, CX12-018 | — | CX12-007, CX12-009, CX12-010, CX12-013 | — |
| CX13 | CX13-006, CX13-007, CX13-011, CX13-012, CX13-014, CX13-017, CX13-018, CX13-019, CX13-020, CX13-022, CX13-023 | CX13-003, CX13-004, CX13-005, CX13-008, CX13-009, CX13-010, CX13-013, CX13-015, CX13-016, CX13-021, CX13-024 | — | CX13-001, CX13-002 | CX13-025 |

M13 scoped browser calling and session revocation passed. CX09-002 remains partial pending external network acceptance. [Current result](engineering/CURRENT-ACCEPTANCE.md#m13-browser-session-revocation)

M14 web messaging and scoped native inbox checks are recorded for CX06. [Current result](engineering/CURRENT-ACCEPTANCE.md#m14-native-inbox)

M15 web and native contact management passed scoped checks for CX08-001, CX08-003 and CX08-012. [Current result](engineering/CURRENT-ACCEPTANCE.md#m15-native-contacts)

M16 scoped billing, mobile administration and switch admission advanced CX08 and CX10. [Current result](engineering/CURRENT-ACCEPTANCE.md#m16-managed-call-admission)

M17 web, isolated switch and scoped native workflow checks advanced CX11. [Current result](engineering/CURRENT-ACCEPTANCE.md#m17-native-visual-workflows)

M18 isolated SIP deposit and protected playback verified CX04-012. Scoped native voicemail advanced CX10. Opt-in voicemail email notices advanced CX04-013 and isolated audio conferences advanced CX04-011. Protected announcement uploads and SIP workflow playback advanced CX03-015 and CX11-012. [Current result](engineering/CURRENT-ACCEPTANCE.md#m18-announcement-workflow-playback)

M18 tenant fax inboxes, native reception and authorized TIFF delivery advanced CX05. Isolated SIP T.38 and G.711 fallback verified CX05-006. Scoped native TIFF and converted PDF downloads verified CX05-007. Local PDF fax delivery and retry verified CX05-002 and CX05-004. [Current result](engineering/CURRENT-ACCEPTANCE.md#m18-local-outbound-fax-and-retry)

M18 isolated SMTP fax and voicemail notices advanced CX05-005 and CX06-007. [Current result](engineering/CURRENT-ACCEPTANCE.md#m18-fax-and-voicemail-smtp-notices)

M19 native detachment and fixture rollback advanced CX01-015. [Current result](engineering/CURRENT-ACCEPTANCE.md#m19-native-installation-detachment)

Phase 0 repeated native detachment and backup scheduling with disposable fixtures after fixing installer lint. CX01-015 retains its Partial status pending the native host exercise. [CI repair evidence](engineering/CURRENT-ACCEPTANCE.md#phase-0-ci-repair)

Candidate receipts for the Phase 0 CI, managed queue and independently restored PostgreSQL checks retain the original acceptance states. See the [exact-source candidate evidence](V1_CANDIDATE_QUALIFICATION.md#candidate-fba7038--exact-source-qualification) and the [public qualification ledger](engineering/PUBLIC-QUALIFICATION-LEDGER.md).

M19 organization audit attribution, CSV export, audit detail retention and monthly checkpoint verification advanced CX07-011. [Attribution and export](engineering/CURRENT-ACCEPTANCE.md#m19-organization-audit-attribution-and-export) · [Retention](engineering/CURRENT-ACCEPTANCE.md#m19-audit-detail-retention-and-hold) · [Checkpoint](engineering/CURRENT-ACCEPTANCE.md#m19-audit-metadata-checkpoints)

M19 encrypted backup scheduling extends CX07-013 with fixture evidence. [Current result](engineering/CURRENT-ACCEPTANCE.md#m19-encrypted-native-backup-schedule)

M19 scoped organization maintenance diagnostics and JSON export advanced CX07-009 and CX07-015. [Current result](engineering/CURRENT-ACCEPTANCE.md#m19-scoped-operations-diagnostics)

M20 prepared a provider-independent organization policy and applied retention to scoped session content. [Current result](engineering/CURRENT-ACCEPTANCE.md#m20-organization-voice-ai-policy-and-retention)

M21 release archive verification checks runtime inventories and third-party notices. The Android release dependency inventory and V1 matrix checks passed local fixtures. [Pinned candidate](V1_CANDIDATE_QUALIFICATION.md) · [Current result](engineering/CURRENT-ACCEPTANCE.md#m21-android-runtime-inventory-and-v1-matrix)

Organization, account and mobile platform administration checks now share the existing platform administrator rule. [Current result](engineering/CURRENT-ACCEPTANCE.md#platform-administrator-scope-across-web-and-mobile)

The two-host Debian runner advances acceptance preparation for CX01, CX02 and CX07. Its dry-run, mocked orchestration and checks for separate archives and individual service health passed. Native evidence and verified counts remain unchanged. [Lab runner](engineering/NATIVE-DEBIAN-LAB.md)

CX04-003 is Verified. Hosted Docker passed two-agent managed distribution, abandoned-call cleanup and restart recovery. Scoped regressions also rejected stale and malformed tier assignments. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#hosted-managed-queue-at-876e325)

CX04-005 is Verified. The hosted two-tenant scenario measured longest-idle selection and priority ties across three comparable agents, availability changes and simultaneous distribution. Fourteen completed calls had bidirectional RTP and matching CDRs. Sustained capacity remains open. The Docker fixture now avoids ADB's mDNS port. [Distribution acceptance](engineering/CURRENT-ACCEPTANCE.md#hosted-cx04-005-evidence-at-9092502) · [Docker follow-up](engineering/CURRENT-ACCEPTANCE.md#docker-sip-profile-and-queue-fairness-follow-up)

CX04-004 is Verified. The agent-state HTTP regression and live allocation evidence cover sign-in, status, sign-out, tenant boundaries and recovery. [Agent acceptance](engineering/CURRENT-ACCEPTANCE.md#cx04-004-managed-agent-state-and-allocation)

CX03-001 is Verified. The application API and live switch confirmed operator consultation, completion and restoration of two-way media after cancellation and a busy destination. [Consultation acceptance](engineering/CURRENT-ACCEPTANCE.md#operator-consultation-and-recovery)

CX04-002 is Verified. Android management, persisted settings and live switch behavior passed for two tenants, including simultaneous and sequential ringing, no-answer fallback and denied edits. Six answered calls had bidirectional RTP and matching CDRs. [Ring-group acceptance](engineering/CURRENT-ACCEPTANCE.md#android-ring-groups)

CX04-001 is Verified. Android published and reopened two tenant IVR menus. Eight live calls verified greeting, digit routing, invalid input, timeout and exit, with RTP and tenant-correlated CDRs. Role and tenant denials preserved the published settings. [IVR acceptance](engineering/CURRENT-ACCEPTANCE.md#android-ivr-and-live-prompt-acceptance)

The Docker app publishes managed queue files and locks directory-local changes within its restricted write scope. The hosted permission check prevents app writes to the catalog and ESL configuration. [Docker permission check](../.github/workflows/docker-integration-test.yml)

The CX07-013 native acceptance runner requires both an advanced systemd timer timestamp and a successful service journal entry for the returned archive. Mocked acceptance covers failed services and stale journal entries. Current-candidate native acceptance remains blocked. [Native lab runbook](engineering/NATIVE-DEBIAN-LAB.md)

CX03-005 is Verified. Hosted Docker passed parking, group and directed pickup, contention, tenant denial and recovery after a FreeSWITCH restart. [Acceptance scenarios](engineering/CURRENT-ACCEPTANCE.md#cx03-005-and-cx04-003-live-acceptance-scenarios)

## Historical evidence index

The labels below correspond to the [versioned evidence index](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/4220b838be23b549c5ba1c0e6b13491f8af5e577/docs/FEATURE-PARITY.md#evidence-index).

<a id="c1"></a>C1 <a id="t"></a>T <a id="a7"></a>A7 <a id="d7"></a>D7 <a id="i7"></a>I7 <a id="a8"></a>A8 <a id="q8"></a>Q8 <a id="l8"></a>L8 <a id="d4"></a>D4 <a id="a3"></a>A3 <a id="l3"></a>L3 <a id="q5"></a>Q5
<a id="a9"></a>A9 <a id="d9"></a>D9 <a id="m9"></a>M9 <a id="l10"></a>L10 <a id="l11"></a>L11 <a id="l12"></a>L12 <a id="l13"></a>L13 <a id="l14"></a>L14 <a id="l15"></a>L15 <a id="l16"></a>L16 <a id="l17"></a>L17 <a id="l18"></a>L18
<a id="l19"></a>L19 <a id="l20"></a>L20 <a id="l21"></a>L21 <a id="l22"></a>L22 <a id="l23"></a>L23 <a id="l24"></a>L24 <a id="l25"></a>L25 <a id="l26"></a>L26 <a id="l27"></a>L27 <a id="l28"></a>L28 <a id="l29"></a>L29 <a id="l30"></a>L30
<a id="l31"></a>L31 <a id="l32"></a>L32 <a id="l33"></a>L33 <a id="l34"></a>L34 <a id="l35"></a>L35 <a id="l36"></a>L36 <a id="l37"></a>L37 <a id="l38"></a>L38 <a id="l39"></a>L39 <a id="l40"></a>L40 <a id="l41"></a>L41 <a id="l42"></a>L42
<a id="l43"></a>L43 <a id="l44"></a>L44 <a id="l45"></a>L45 <a id="l46"></a>L46 <a id="l47"></a>L47 <a id="l48"></a>L48 <a id="l49"></a>L49 <a id="l50"></a>L50 <a id="l51"></a>L51 <a id="l52"></a>L52 <a id="l53"></a>L53 <a id="l54"></a>L54
<a id="l55"></a>L55 <a id="l56"></a>L56 <a id="l57"></a>L57 <a id="l58"></a>L58 <a id="l59"></a>L59 <a id="l60"></a>L60 <a id="l61"></a>L61 <a id="l62"></a>L62 <a id="l63"></a>L63 <a id="l64"></a>L64 <a id="l65"></a>L65 <a id="l66"></a>L66
<a id="l67"></a>L67 <a id="l68"></a>L68 <a id="l69"></a>L69 <a id="l70"></a>L70 <a id="l71"></a>L71 <a id="l72"></a>L72 <a id="l73"></a>L73 <a id="l74"></a>L74 <a id="l75"></a>L75 <a id="l76"></a>L76 <a id="l77"></a>L77 <a id="l78"></a>L78
<a id="l79"></a>L79 <a id="l80"></a>L80 <a id="l81"></a>L81 <a id="l82"></a>L82 <a id="l83"></a>L83 <a id="l84"></a>L84 <a id="l85"></a>L85 <a id="l86"></a>L86 <a id="l87"></a>L87 <a id="l88"></a>L88 <a id="l89"></a>L89 <a id="l90"></a>L90
<a id="l91"></a>L91 <a id="l92"></a>L92 <a id="l93"></a>L93 <a id="l94"></a>L94 <a id="l95"></a>L95 <a id="l96"></a>L96 <a id="l97"></a>L97 <a id="l98"></a>L98 <a id="l99"></a>L99 <a id="l100"></a>L100 <a id="l101"></a>L101 <a id="r1"></a>R1

See the [V1 acceptance review](engineering/V1-ACCEPTANCE-CLOSURE.md) for the baseline partial items, current evidence and external test owners.

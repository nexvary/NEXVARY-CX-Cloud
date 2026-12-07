# V1 independent engineering review

This pass starts from `333d8610eb706fa5e046ec75d147c9c4f35ed184`. The draft integration PR carries the candidate source. The [V1 register](../V1_RELEASE_SCOPE.md) records implementation separately from integration, original verification and release gates.

## Changed paths

- The standalone service monitor samples eligible, enabled gateways from FreeSWITCH Sofia XML. It keeps a bounded outage and recovery history, records the last successful connection it observed, and treats idle or unavailable CDR samples as unknown. CDR delivery observations are emitted only after Basic authentication and reflect the result of ingestion. They do not measure undelivered events or durability of the switch retry spool.
- Standalone outbound routes tag the selected managed gateway before each bridge attempt. Plain routes converge through the existing locked outbound reconciliation. Authenticated CDR ingestion verifies the gateway belongs to the resolved organization and uses the authenticated extension for attribution. The existing reservation and settlement paths retain their admission checks.
- Gateway detail shows cumulative Sofia attempts and failures, a bounded live count of attributed outbound calls, tenant-scoped CDR and costs, and the last successful connection observed by the monitor. Available media samples are inbound audio from the caller leg of the outbound CDR. The display identifies the measured leg and uses an unavailable state for absent observations. The live count is unavailable above 32 switch call rows. Historical CDRs are preserved.
- Business hours and day/night routes resolve the same active selection as the other organization-scoped PBX configuration. The JSON deletion paths retain role checks, tenant boundaries and existing referenced-resource validation.
- Web deletion, archive, suspension, device revocation and audit retention actions use the same native dialog behavior. Existing explicit identifier and password requirements for organization decommissioning still apply. The reviewed PBX catalogs and action texts use the English and Arabic locale data.

## Limited verification and release gates

The affected web catalogs were exercised with Chromium on Linux in Arabic RTL and English LTR at 320 px and 1440 px. At 320 px, axe-core checked the changed PBX catalog pages and the DID confirmation dialog. The Chromium accessibility tree exposed the dialog name and description. The DID exercise included keyboard entry, initial cancel focus, Escape, focus restoration, an in-flight request, a simulated HTTP 503, successful retry against the real endpoint, and focus on the heading after the row disappeared. Five additional web forms passed the same width, locale and axe-core checks after localization and label fixes. These covered SIP profiles, number translations, dialplan rules, ring groups and organization settings. The organization test returned validation errors, accepted corrected input and preserved the saved profile after reload for both synthetic tenants. The gateway fixture completed a standalone FreeSWITCH 1.10.11 SIPp bridge and correlated one switch attempt with the originating row’s gateway marker.

The hosted backend run on the first batch exposed an XML assertion tied to an action index and a SIP-profile web deletion response change. The billing regression now checks the gateway marker directly before the intended bridge. SIP-profile deletion preserves redirects for its legacy web callers and returns HTTP 204 when the new dialog requests a minimal response.

Previous [two-tenant call capacity, billing and recovery evidence](V1-FINAL-EXECUTION.md) remains scoped to the revisions and profiles recorded there. Current carrier, managed PBX, physical Android, native Debian install/reboot/restore/rollback, publisher signature and independent audit custody gates remain separate. The [gate register](../ACCEPTANCE-BLOCKERS.md) governs release and production.

## Review of the 22 V1 Partial rows

All rows retain their original verification status. “Scoped” refers to the integration and engineering evidence in the V1 register.

| Criterion | Implementation | Integration and engineering evidence | Remaining verification |
| --- | --- | --- | --- |
| CX01-003 | Implemented | Scoped installer, upgrade and rollback rehearsals | Exact native and independent restore hosts |
| CX01-004 | Implemented | Scoped HTTPS, redirect and ACME renewal | Public DNS, trust and reachability |
| CX02-001 | Implemented | Scoped native registration and two-tenant call and RTP profile | Sustained load and supported legacy migration |
| CX02-004 | Implemented | Scoped native gateway registration, failure recovery and UDP/TCP | Additional transport and approved carrier |
| CX02-007 | Implemented | Scoped connected inbound, outbound and fallback journeys | Approved carrier and target profiles |
| CX02-008 | Implemented | Caller-ID and privacy source and unit evidence | Integrated approved provider checks |
| CX04-006 | Implemented | Scoped operator controls and concurrent tenant isolation | Sustained profile and native call controls |
| CX07-003 | Partial review | Scoped configuration, device, recording, operator and token coverage, including selected-organization schedules | Complete the per-action authorization inventory for remaining V1 routes |
| CX07-009 | Implemented | Scoped switch, database, Redis, Laravel/Nginx, scheduler, worker, gateway and CDR observations | Native interruption/recovery and approved managed PBX and alert pilot |
| CX07-011 | Implemented | Scoped audit attribution, filtered export, retention and holds | Exact pinned host and independent checkpoint custody |
| CX07-014 | Implemented | Scoped pinned installer, upgrade and rollback checks | Approved publisher signature and native final execution |
| CX07-016 | Implemented | Scoped policy, reservations, concurrent caps and freeze | Native controls and managed CDR outage recovery |
| CX12-005 | Partial review | Scoped web catalogs, setup and dashboard sizing | Extend review to remaining populated forms and native views |
| CX12-006 | Partial review | Scoped tenant locale, Arabic and English PBX catalogs and dialogs | Translate remaining forms and check native RTL layouts |
| CX12-014 | Partial review | Scoped wizard, deletion progress, denial, retry and resulting empty states | Review remaining non-destructive and native asynchronous actions |
| CX12-015 | Implemented | Scoped role-aware web search, breadcrumbs, skip link and native capabilities | Remaining Web and Android navigation paths |
| CX12-016 | Partial review | Scoped Chromium accessibility tree, axe-core, keyboard and focus behavior | Cover remaining surfaces and the physical Android assistive-technology check |
| CX12-017 | Implemented | Shared confirmation and retry states on Web plus scoped native confirmation evidence | Include remaining native destructive flows in device qualification |
| CX12-018 | Implemented | Source and in-app notices for Web and Android | Audit notices and distribution terms on exact artifacts |
| CX13-003 | Implemented | Scoped encrypted storage, serialization and credential recovery tests | Native and managed key rotation and restore |
| CX13-005 | Implemented | Scoped gateway state, attributed call volume, observed connection, costs and available caller-leg media | Repeat with real standalone traffic and in the authorized managed/carrier qualification profile |
| CX13-008 | Implemented | Scoped freeze, fraud policy, durable mail outbox and retry | Authorized external transport and managed CDR interruption |

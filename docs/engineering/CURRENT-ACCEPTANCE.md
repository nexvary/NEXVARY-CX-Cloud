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

CX09-001, CX09-002 and CX09-008 retain their broader acceptance requirements. Full browser calling, scoped session authorization, protected TURN and live media remain M13. Continue with G0.4 schedule validation and XML.

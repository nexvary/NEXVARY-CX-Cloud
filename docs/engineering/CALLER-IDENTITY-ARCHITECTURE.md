# Caller Identity Center · CX13-CID

Independent development track based on Update 14 (633878440a4621c8fce2b0d1ed100ef451556749). [Draft PR 12](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12) targets feature/cx-update-14. No release or change to the Phase 12 acceptance baseline.

## Decision flow

1. IdentityController resolves an active organization from the authenticated context. Registry serializes changes on the tenant row. A revision is an encrypted snapshot containing grants, route and gateway bindings, policy and rules. View and write permissions are separate from a phone session.
2. PhoneController resolves the existing line, destination translation, route priority, role, freeze and first-minute tariff. Browser registration uses the assigned line. Review checks CallerPrivacy and the carrier profile before Selector evaluates enabled rules. Lowest numeric priority wins. Equal winners, multiple eligible defaults, missing data or a conflicting explicit choice deny selection.
3. Native phone and browser clients send an opaque review ticket. The 45-second encrypted cache record binds the quote, policy revision, destination, line scope, tenant generation, gateway, route and privacy. A mobile ticket additionally binds the current phone session. A browser ticket checks line ownership and browser enablement but lacks immediate browser logout invalidation.
4. The existing XML dialplan invokes resources/pbx/outbound-admission.lua. The authenticated callback checks the ticket, compares the live grant and tariff, calls OutboundAdmission and records the decision in the same transaction as the existing hold. The selected number drives the bridge identity and PAI. A private call adds Privacy id. Explicit selection ends after that bridge attempt. No new SIP profile, engine, restart or billing path.
5. Migration 2026_12_16_000001_create_caller_identity_records.php adds caller_identity_revisions and caller_identity_decisions. Decisions keep choice, grant UUID, revision, rule, route, gateway, line, privacy and a one-use correlation digest. Join call_records on tenant_id and call UUID for observed gateway and end time. The CDR remains authoritative for settlement. An admitted call does not establish what the recipient saw.

## API v1

| Method and path | Contract |
| --- | --- |
| GET /pbx/v1/identities | Local PBX admin. Inertia or JSON, pool and rules capped at 250 each. Audit and decisions share page, 25 rows each. |
| POST /pbx/v1/identities | JSON with organization UUID, operation UUID, revision, confirmed, current_password, code, action. Actions add, verify, active, disabled, suspended, rejected, policy, rule, toggle and restore. Returns revision. |
| POST /pbx/v1/identities/simulate | line, route, destination, identity and private. Tests policy against the supplied path without creating a hold. |
| GET /api/mobile/v1/phone/identities | Current phone session. Candidate IDs still need destination review. |
| POST /api/mobile/v1/phone/preview | Existing external review with flexible=true, number, privacy and optional identity (UUID, default, extension, company or route). Check target, dial, estimate, label, provider, identity, caller and privacy before using ticket. |
| GET /rtc/v1/identities and POST /rtc/v1/identity-review | Browser session and assigned line. Review requires line UUID. |
| GET /api/mobile/v1/trunks/identity-center and POST /api/mobile/v1/trunks/identity-center/suspend | Existing trunk administration scopes. Suspension accepts only action suspended with id and write envelope. |

Handle 401 by authenticating again, 403 by stopping, 409 by refreshing state, 422 by correcting input and 429 by waiting. Never resubmit a denied selection as an ordinary call.

## Scope boundaries

Platform is local. Organization maps to tenant. User, group and department come from an active line owner. Queue is a reserved predicate without an authoritative source. Country matching covers reviewed EG mobile ranges only. Managed compatibility retains its existing admission path. Dynamic choices require native mode. A rule restore copies rules only. Deployment rollback and active-call continuity need separate lab evidence.

Design references reviewed 2026-12-15 include [outbound options](https://support.portsip.com/portsip-communications-solution/portsip-pbx-administration-guide/7-trunk-management/handle-outbound-calls-through-sip-trunk) and [trunk configuration](https://support.portsip.com/portsip-communications-solution/portsip-pbx-administration-guide/7-trunk-management/configuring-sip-trunk). No third-party PBX code is required. [SIP](https://www.rfc-editor.org/rfc/rfc3261.html), [privacy](https://www.rfc-editor.org/rfc/rfc3323.html) and [trusted asserted identity](https://www.rfc-editor.org/rfc/rfc3325.html) govern separate concerns. No [Identity signing](https://www.rfc-editor.org/rfc/rfc8224.html) or [PASSporT issuance](https://www.rfc-editor.org/rfc/rfc8225.html) is implemented.


## CX13-CID-B qualification follow-up

The current browser path reopens the saved login and checks roles, permissions, password, MFA and generation. [International metadata](CARRIER-ADAPTER-ARCHITECTURE.md) and tenant-scoped active memberships extend destination selection. See [SIP Inspector](SIP-INSPECTOR-ARCHITECTURE.md) for new query parameters and limits.

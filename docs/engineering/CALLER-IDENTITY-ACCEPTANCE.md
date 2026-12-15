# CX13-CID acceptance register

Independent identifiers. Existing Phase 12 rows and production gates remain open. Verified refers only to the listed evidence. Integrated means a path exists across components. Field qualification requires carrier and receiver evidence. No row is production ready.

| ID | Requirement | Status and evidence | Next gate |
| --- | --- | --- | --- |
| CID-001 | Valid number and grant lifecycle | Implemented, Selector and Registry | Independent scrutiny of ownership documents |
| CID-002 | Tenant, route, gateway and extension isolation | Verified for synthetic fixtures in PhoneClientTest and qa-cid.php | Concurrent reassignment and live account revocation |
| CID-003 | Rule precedence, conflict and simulation | Verified for deterministic selection, simulation integrated | Broader numbering plans and authenticated queue context |
| CID-004 | MFA, authorization and audit | Integrated, IdentityController and sealed revisions | Verify mobile write against real test server and external audit anchoring |
| CID-005 | Caller privacy | Integrated, existing SIP Center constraints preserved | Approved carrier and destination field matrix |
| CID-006 | Native admission and SIP | Integrated, see test results for wire assertions | Explicit selected-call rejection, failover and continuous active media through deployment |
| CID-007 | Existing reservations, rate and CDR | Integrated, synthetic hold and replay tests | Independent retail and wholesale settlement reconciliation |
| CID-008 | Android selector and review | Verified on debug emulator with test services | Bilingual device, open-screen permission loss and SIP transport |
| CID-009 | Android administration | Verified for mocked gateway review and suspension | Live scoped admin token and MFA integration |
| CID-010 | Browser and web management | Verified layout and navigation in four browser configurations | Authenticated WebRTC call and browser logout invalidation |
| CID-011 | Diagnostics | Implemented admission and CDR correlation | Trusted redacted SIP events, response, cause, ladder and recipient evidence |
| CID-012 | Provider adapters | Telnyx inventory lookup tested with HTTP fakes | Carrier account authorization and live verification for each profile |
| CID-013 | Migration and rule recovery | Migration harness verified, rules-only restore implemented | Full deployment rollback during active traffic |
| CID-014 | Managed compatibility | Legacy path preserved, dynamic choice restricted to native | Managed regression with external lab |
| CID-015 | Release | Draft only | Phase gates, security review and separate owner approval |

See [test scope](CALLER-IDENTITY-TEST-RESULTS.md), [security](CALLER-IDENTITY-SECURITY.md) and [carrier evidence](CALLER-IDENTITY-PROVIDER-MATRIX.md).


## CX13-CID-B qualification follow-up

The [B acceptance matrix](CALLER-IDENTITY-CX13-CID-B.md) adds CID-B01 through CID-B13 without renumbering earlier requirements. Partial rows stay open.

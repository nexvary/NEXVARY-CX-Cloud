# CX13-CID-B · Qualification record

Start b9a59990acc78f7268fada85bcd9b2135734af7d. Draft PR #12 into feature/cx-update-14. Original CID-001 through CID-015 and Phase 12 gates remain intact. This record supersedes the earlier session and destination limitations only where explicitly tested.

| ID | Status | Evidence and remaining qualification |
| --- | --- | --- |
| CID-B01 | Integrated | [Browser state](../../app/Http/Controllers/PBX/BrowserRegistrationController.php), [review](../../app/Services/Identity/Review.php) and [tests](../../tests/Feature/PhoneClientTest.php) check logout, role drift, phone logout, ticket substitution, suspension and global withdrawal. Multi-session races need further testing. |
| CID-B02 | Partial | [Privacy validation](../../app/Services/PBX/CallerPrivacy.php) and per-line restrictions. *67 already belongs to FeatureCodeController. No second handler. See [field taxonomy](CALLER-PRIVACY-QUALIFICATION.md). |
| CID-B03 | Restricted | [Carrier](../../app/Services/Identity/Carrier.php) permits Telnyx only. [Profiles](CARRIER-ADAPTER-ARCHITECTURE.md) are documentation and deny-by-default metadata for the remainder. |
| CID-B04 | Verified in isolation | [Number checks](../../scripts/qa-cid-b.php) cover 10 regions. PhoneNumberUtil uses metadata and shared-code resolution. Country matching does not grant carrier permission. |
| CID-B05 | Partial | [Review](../../app/Services/Identity/Review.php) resolves active tenant queue memberships, available agents, ring memberships and user department. This is eligibility, not proof of a callback for a particular queue. No transfer-specific grant. |
| CID-B06 | Partial | [Inspector](SIP-INSPECTOR-ARCHITECTURE.md) uses admitted decisions, CDR fields, bounded switch response evidence and a lab-only ladder. |
| CID-B07 | Partial | [Checkpoint](IDENTITY-REVOCATION-SECURITY.md) validates the chain against a retained anchor. External custody and rotation rehearsal pending. |
| CID-B08 | Debug verified | [Android](cid-evidence/privacy-selector.png), [web](cid-evidence/diagnostics-ar-day.jpg) and test services. Device registration recovery, actual SIP transport and field presentation pending. |
| CID-B09 | Partial | [Lab](../../scripts/qa-live-outbound-admission.php) checks reservations, simultaneous attempts, refusal, replay, exact debit and final balance. Independent wholesale and delayed provider reconciliation pending. |
| CID-B10 | Restricted | Native and managed boundaries below. No external managed account or host used. |
| CID-B11 | Partial | [Recovery scope](CALLER-IDENTITY-ROLLBACK.md). No full upgrade across active calls. |
| CID-B12 | Awaiting authorization | [Field matrix](CARRIER-FIELD-TEST-MATRIX.md) and [comparison protocol](PORTSIP-COMPARATIVE-BENCHMARK.md). Zero carrier calls. |
| CID-B13 | See PR | [Exact head checks](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12/checks). A failed, skipped, pending or cancelled run is never a full Docker pass. |

## Operating modes

| Operation | Native | Managed |
| --- | --- | --- |
| Original dispatch | Existing XML, Lua and OutboundAdmission | Existing ManagedOutboundCalls plan |
| Dynamic grants | Reviewed number, enabled native profile and admission required | Hidden or rejected |
| Presentation request | Only approved line, route, gateway and EG mobile | No new support |
| Revoked CLI | Bound gateway defaults screened under tenant lock | Refuse if identity cannot be attested under restrictions |
| Diagnostics | Scoped admitted decisions joined to existing CDR | No inferred carrier trace |

[Webhook](../../app/Http/Controllers/Webhooks/OutboundAdmissionController.php) and [phone options](../../app/Services/Identity/Review.php) enforce this boundary. Existing managed routes are not converted. Unmanaged external switching paths need separate carrier-side enforcement.

## Repeatable checks

Use the project PHP runtime and composer.lock. Run php scripts/qa-cid.php and php scripts/qa-cid-b.php. Run PhoneClientTest with the CI PostgreSQL and Redis configuration. Run scripts/qa-cid.mjs against a compiled web build and a local Chromium executable via QA_CHROMIUM_PATH. QA_SCREENSHOTS selects a private output folder. The UI responses in that test are synthetic. Run the existing Android debug JVM and instrumentation targets, then inspect the admission and accounting step in the full Docker run. Never reuse a prior SHA as final evidence.

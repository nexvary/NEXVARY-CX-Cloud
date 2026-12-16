# CX13-CID-D · Draft PR 12

Base 2583e2d. [CID-C Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49732303595) concluded success on that SHA. Keep the original Android conditions and distinguish skipped steps. No carrier traffic or publication.

## IMPLEMENTED · INTEGRATED

SIP Inspector V2 → outbound history. Admin JSON POST /pbx/v1/identities/history takes the current organization and a UTC day or call UUID. Pages hold 25 masked outbound CDRs. Refresh requires one UUID and reselects the tenant, actual gateway and local charge. An admission mismatch blocks lookup. A local privacy flag can reflect a caller name or an input flag. Only a separate decision shows admission. Bridge status, wire evidence, provider disposition and recipient reports are independent. A different display remains INCONCLUSIVE for attribution.

Inspector::observeOutbound is a console boundary for a trusted collector with independent outbound leg mapping. It retains five presence booleans for five minutes. No automatic collector, values, inferred privacy acceptance or changed SIP behavior. The lab path stays isolated.

## ACCOUNT_VERIFICATION_PENDING

[Search](https://developers.telnyx.com/api-reference/detail-records/search-detail-records) and [OpenAPI](https://github.com/team-telnyx/openapi/blob/master/openapi/spec3.json) document sip-trunking, started_at, pagination and CredentialOutbound ANI settings. DetailRecord.oneOf omits a SIP-specific response. Do not reuse messaging or conference fields. Before activation, independently verify exclusive account ownership, minimum read permissions, filter support via detail_records/options and the account dictionary. No authenticated checks performed.

TELNYX_DIAGNOSTIC_BINDINGS is absent by default. Only provision through a protected operator process using Crypt::encryptString on a JSON list. Each entry needs tenant and gateway UUIDs, dedicated true, unique account identifier, numeric connection string and unique key distinct from the messaging credential. No shared account, even with different credentials. The account label is operator attestation, not an API ownership check. Keep keys, bindings and config cache private. Remove temporary mappings after review.

Map internal fields connection, destination and ref to verified response keys, optionally outboundSip, cost (decimal string), seconds (integer duration), currency and disposition. Verify UTC gte/lt and connection filtering before use. Missing dictionary stops after ANI inspection. calls indexed by local UUID may supply independently established ref and outboundSip for the B-leg. Never substitute an A-leg UUID. Without an independent anchor time and destination cannot match. Exact results expose only a reference digest, projected measures and differences. No FX or ledger writes. Pending window 24 hours, at most three pages of 25, manual refresh after cooldown. No durable record ingestion.

## LAB_VERIFIED · FIELD_QUALIFICATION_PENDING

56 focused PHP tests passed with 927 assertions including phone, fax, synthetic legacy CDR, tenant rejection, shared credentials, duplicate rows and throttling. Opaque test columns exercise the adapter only. Chromium history and export checks used synthetic data in both languages and themes. Physical Android upgrade remains pending. Outstanding work includes simultaneous mobile/browser revocation, forwarded and queue identity provenance, external checkpoints and consented end-to-end carrier verification. See [Update 15](UPDATE-15-QUALIFICATION.md).

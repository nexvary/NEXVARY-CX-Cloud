# Security gates for each increment

Retain the [integration review](CX-CLOUD-INTEGRATION-SECURITY-REVIEW.md)
and earlier incident controls. Use isolated synthetic tenants. Record
revision, environment, redacted evidence, scope and failed cases.

| Boundary | Required negative checks |
| --- | --- |
| Identity | Expired/revoked sessions, role removal, device revocation, missing MFA and cross-tenant references |
| Provider and storage | Encrypted credentials, TLS validation, redacted logs and responses, replay, consent withdrawal and unauthorized addresses |
| Files | Invalid format, excessive pages, size and CPU limits, private storage, temporary cleanup and unauthorized download |
| Execution | Duplicate commands, stale claims, crash recovery, outage, reconnect, low resources and restart |
| Updates | Untrusted key, changed bytes, stale sequence, interrupted migration, restoration and data comparison |
| Supply chain | Static checks, dependency audit, secret scan, artifact review, license review and signed provenance |

Repeat long-running load and recovery drills for release qualification.
Keep missing checks visible. Critical findings and unresolved high risks
affecting production block stable publication. A passing scan covers its
configured scope only.

# Security incidents

Repository containment was verified on the integration branch. See the [acceptance blockers](ACCEPTANCE-BLOCKERS.md) and [current acceptance](engineering/CURRENT-ACCEPTANCE.md).

Record only redacted acceptance outcomes here. Store detailed incident evidence through the owner's authorized process.


## G0.0 closure decision — 2026-12-04

The incident owner accepted the protected rotation receipt, closed G0.0 for the known deployment and lifted the development freeze on draft PR #10. Production remains NO-GO.

The owner described one demo deployment with one test account and no customer data. According to the owner's summary of the protected receipt, the web runtime and local demo service both rejected ciphertext encrypted under the old key, passed an encryption/decryption round trip using the new key, and accepted zero previous keys. The rotation isolated 87 web session files and 5 local service session files. Both sign-in pages returned HTTP 200. A fresh authenticated sign-in was not exercised in this review. The protected receipt was accepted by the incident owner and was not independently read on the demo host during this documentation update.

The historical match against the Git fixture could not be established. The documented source repair remains in place. Historical Git objects and the prior stale-branch evidence remain in the [incident history](security/APP-KEY-INCIDENT-2026-12-01.md). This decision covers the owner-confirmed demo deployment. The failed [Docker integration run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47218217184) remains a separate release blocker.

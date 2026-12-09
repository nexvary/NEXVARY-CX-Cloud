# V1 operator authorization follow-up

CX07-003 remains Partial. The focused PostgreSQL call-control and consultation suites passed 39 tests and 296 assertions. The orchestration tests use a simulated switch. The separate hosted SIP integration exercises actual switch commands.

| Action | Role and grant | Ownership boundary and observed result |
| --- | --- | --- |
| Hold and resume | Tenant administrator session or explicit calls management grant | Both call legs belong to the tenant. Allowed fixtures hold or resume. Restricted tokens are rejected before validation or ESL. |
| Blind and attended transfer | Tenant administrator session or explicit calls management grant | Controlled legs and peers remain in the tenant. Allowed fixtures transfer or bridge the call. Restricted tokens are rejected before validation or ESL. |
| Park, list and pickup | Tenant administrator session or explicit calls management grant | Parking slots are tenant-scoped. Allowed fixtures park or bridge the call. Restricted tokens cannot open ESL. |
| Consultation start | Administrator session, explicit calls management grant for API, or explicit mobile calls grant for Android | A local enabled destination and tenant-owned call pair are required. A foreign destination is rejected before ESL. |
| Consultation status, cancel and complete | Same grants as start | Both initiating administrator and organization must match. Web, API and Mobile API reject other administrators and preserve the stored consultation without opening ESL. The owner fixture cancels or completes the simulated transfer. |

Continue resource-specific action coverage for queue assignments, recording administration, and other provisioning and settings modules. Use the route inventory to select the next scope. Security QA owns the remaining acceptance.

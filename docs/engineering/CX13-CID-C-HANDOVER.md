# Diagnostic development handover

[Baseline](CX13-CID-C-BASELINE.md) · [Acceptance](CX13-CID-C-ACCEPTANCE.md) · [Results](CX13-CID-C-TEST-RESULTS.md) · [Next release](UPDATE-15-READINESS.md)

Draft #12 only. Preserve Phase 12, Update 14, all existing identity policy and the previous matrix. No deployment, paid call, account access, signing or approval to merge.

| Capability | Implemented | Integrated | Lab | Docker | Account | Field | Production |
|---|---|---|---|---|---|---|---|
| Read-only API probe | yes | service only | fixtures | no account | no | no | no |
| Carrier correlation | yes | test CDR projection | synthetic | no carrier | no | no | no |
| Privacy assessment | yes | admission and temporary lab events | synthetic | see PR | no | no | no |
| Inspector, reports and planner | yes | admin | see results | no UI claim | no | no | no |
| Phone history | yes | limited choice and decision | server and debug emulator | no device | no | no | no |
| Deployment recovery | partial | previous guard | simulated interruption | no active migration | no | no | no |

Next secure the authorized historical trace before retention expires. Inspect both legs and independently reconcile provider disposition, terminating network and recipient evidence. Obtain a separate owner decision for any account access or cost. Keep outbound isolated on rollback if revocations cannot be proven. Never infer a successful presentation or a responsible carrier from the local CDR.

The six Android live groups cover session/device management, SIP profile recovery, gateway, extension, ring group and IVR controls. Existing Docker conditions require a qualifying integration PR and the matching branch, JDK 17, Gradle cache, emulator acceleration and live isolated services. Standalone release-oriented Android CI excludes this pair of branches. The independent read-only debug workflow covers isolated synthetic tests on the CID branch only. Do not retarget or loosen conditions. Physical installation, queue callback provenance, transfer-specific authorization, external audit custody, simultaneous race tests and wholesale billing remain open.

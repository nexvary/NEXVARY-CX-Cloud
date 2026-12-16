# Verification journal · CX13-CID

Base 633878440a4621c8fce2b0d1ed100ef451556749. [Draft and final-head checks](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12/checks). [Complete file changes](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12/files). Test services use synthetic accounts. No carrier call, production database, signed build or field qualification.

## Scoped evidence

| Check | Result | Scope |
| --- | --- | --- |
| php scripts/qa-cid.php | 50 passed | E.164, header injection, expiry, authorization, rule ordering, scope, ambiguity and privacy |
| scripts/panel/test-migrations.sh | Passed | Existing migration harness and strict allowlist including the additive CID migration |
| TypeScript, lint, Vite and scripts/qa-cid.mjs | Passed in 4 configurations | Browser uses compiled assets, intercepted synthetic responses, section count, search and empty results, diagnostics and MFA prompt |
| Android offline Gradle debug | Build passed, 13 JVM tests passed | IdentitySelectionTest 2, PhoneFailureTest 4, PhoneHistoryTest 3, PhonePreviewContractTest 4 |
| Android API 35 emulator | 4 passed | ExtensionsScreenTest picker and return to gateway, existing line workflow and review, plus three GatewaysScreenTest cases including suspension with test services |
| Secret scanning | Incremental checks [push](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49652367310) and [PR](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49652379022) passed | See [historical finding](CALLER-IDENTITY-SECURITY.md) |

## Regressions and disposition

- [Earlier CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49650079215) passed after XML ordering correction. [Earlier Docker run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49648285241) exercised legacy privacy and accounting. Only the relevant steps are relied on.
- [Initial expanded SIPp run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49650089970) reached the private choice after destination and CLIR denials and a simulated refusal without a debit. The fixture assumed a second user. A new inactive reviewer now satisfies the audit foreign key in the isolated lab.
- [Browser dependency failure](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49651950757) was a package mirror HTTP 403. The [following run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49652367324) passed frontend, security audit, localization and installer. Each PHP version had 762 passed, three skipped and one failure. PostgreSQL rejected text to UUID comparison. The fix casts only the decision identifier to text for the CDR join. Tests cover diagnostics without a CDR, phone logout and tampering.
- [SIPp loopback with a scoped company identity](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49652379100/job/152928388296) uses the existing admission step. The test requires three outbound INVITEs, one approved PAI each, privacy only on the middle one, no copied selection header, two-way RTP, one rated decision and three distinct calls. Check the step outcome separately from the long Docker suite. Superseded and out-of-scope runs may be cancelled.
- Final-head results are recorded on [PR 12](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12), without a self-referential commit hash. Do not count the same PHP scenarios twice across runtimes.

## Captured UI

| Screen | Arabic day | Arabic night | English day | English night |
| --- | --- | --- | --- | --- |
| overview | [ar-day](cid-evidence/overview-ar-day.jpg) | [ar-night](cid-evidence/overview-ar-night.jpg) | [en-day](cid-evidence/overview-en-day.jpg) | [en-night](cid-evidence/overview-en-night.jpg) |
| diagnostics | [ar-day](cid-evidence/diagnostics-ar-day.jpg) | [ar-night](cid-evidence/diagnostics-ar-night.jpg) | [en-day](cid-evidence/diagnostics-en-day.jpg) | [en-night](cid-evidence/diagnostics-en-night.jpg) |
| mobile | [ar-day](cid-evidence/mobile-ar-day.jpg) | [ar-night](cid-evidence/mobile-ar-night.jpg) | [en-day](cid-evidence/mobile-en-day.jpg) | [en-night](cid-evidence/mobile-en-night.jpg) |

[Native Android picker](cid-evidence/identity-picker.png). These are actual rendered test interfaces with synthetic records. No trusted production SIP event feed was available for a ladder screenshot. No user media or raw SIP captures are included.

See [acceptance register](CALLER-IDENTITY-ACCEPTANCE.md) for outstanding checks, including paired-device regression and provider presentation.

The outbound admission and spending reservations step passed at 5ed0720. The selective gateway freeze step also passed. The remaining Docker run was stopped after those checks. This is scoped loopback verification only. The subsequent admin query fix does not change dialplan, selection, rating, or SIPp fixture code.


## CX13-CID-B qualification follow-up

56 selector and 42 CID-B checks passed. Debug JVM tests passed 13/13, emulator 4/4, browser 4/4, migration guard and 5 interruption scenarios passed. [4165f61 CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49658615258) passed 764 with 3 skips on each PHP version. Earlier ca230bd failed logout and revocation tests. [Intermediate Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49656941233) failed waiting for the reset call and was stopped. The lab now waits for the original attempt with an upper bound. [Final checks](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12/checks) determine status. [Rendered UI evidence](cid-evidence/) uses synthetic data. No field observations.

# Test journal · 16 December 2026

Base 4d07413. [Baseline](CX13-CID-C-BASELINE.md) · [Acceptance](CX13-CID-C-ACCEPTANCE.md) · [Final head and checks](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12/checks).

- [CI at e262a33](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49725478427) passed PHP 8.3 and 8.5. Each ran 774 passing tests, three skipped and 11,319 assertions. The increase over B is ten passing cases and 74 assertions per runtime. No double counting. The managed skips remain external.
- HTTP fakes cover dedicated scope, invalid records, pagination, denial, rate limits and outage. PhoneClientTest checks 109 and 110 with a separate denied 111, session logout, replay, anchored rotation across a synthetic withdrawal, scoped history, delayed and repeated carrier rows, one projection, no new charges, and different display without attribution. Requests interleave sequentially. No simultaneous race or independent key custodian was tested.
- [Frontend](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49725478427/job/153178993031) built and rendered the application using synthetic Inertia data in Chromium in four locale and appearance combinations. [Artifact](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49725478427/artifacts/16966545713). The SIP ladder replays the five sanitized [CID-B SIPp messages](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49664104354/job/152970353031). It is a separate row from the synthetic recipient report. No live numbers, credentials or external requests. See [selected screenshots](cid-c-evidence/).
- Node checks rejected hostile input and verified missing evidence, integer rounding and overflow handling. Earlier CI flagged a control character regex. Unicode character classes now retain prefix protection. Composer audit found PKSA-z26z-pvg7-6wn1 and PKSA-w814-cy5q-nwjc. The lock entry was updated against the upstream v5.8.1 tag, unchanged requirements, and checked through Composer install and audit.
- Using the remote source files and 72 migrations from the migration job, bash scripts/panel/test-migrations.sh passed. All five test-native-panel-interruption.py scenarios passed including the simulated migration failure and rollback marker. No real active-call deployment or signed upgrade.
- The Phase 12 delivery helper was invoked and could not authenticate gh in scratch. It also targets a different PR. Check PR #12 head and both push and pull_request workflows using the authorized connector. Superseded and canceled runs supply no qualification. Final head results are recorded on the PR to avoid a self-referential SHA.

## Execution boundaries

CI exercises TypeScript, ESLint, localization, build, PHP tests, security audit, installer and secret scans. No separate PHP static analyzer result is claimed. The six excluded live Android groups remain outside the synthetic device lab. No API access, account-specific tariff, provider trace, network observation, field approval or release.

## Synthetic instrumentation and worksheet · 89ca48e

[Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49726077283/job/153180793615) completed testDebugUnitTest and debug assemblies, then ran two tests on an API 35 x86_64 emulator. HistoryList verifies normal internal and private external redial, missed filtering and the server decision label. ExtensionsScreenTest exercises a simulated paired line with synthetic services. No live registration, signed APK or in-place update. [Device artifact](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49726077283/artifacts/16965992513).

[Web and server checks](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49726077082) passed with additional worksheet fields and per-provider details. [Rendering artifact](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49726077082/artifacts/16965314336). All artifacts are synthetic. Screenshots document rendered state, not international calling behavior.

## SIPp reset investigation

In [the e262a33 job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49725481939/job/153178853976) the private call had bidirectional RTP but the subsequent normal call did not signal answer. Seven INVITE start lines were counted across the listener. That count alone cannot distinguish new dialogs from retransmission. Two later jobs also failed the same admission step. Earlier successful jobs cannot certify the final tree.

The revised fixture waits for each SIPp process to exit, validates one INVITE, ACK and BYE per dialog, checks UDP port release, uses independent RTP pairs on the same gateway and evaluates the concatenated sanitized assertions. No per-call retry, route edit, switch reset or policy relaxation. Local shell syntax, three synthetic complete dialogs and rejection of missing BYE were checked. Use PR #12 for the final Docker result.

### Health-check correction after 43afe18

The listener handoff experiment passed both initial dialogs but the reset returned SIP 480 before a new gateway INVITE. The experiment was superseded. The generated gateway uses a 25-second ping. In [SIPp 3.7.2 server dispatch](https://github.com/SIPp/sipp/blob/v3.7.2/src/socket.cpp) a new incoming Call-ID increments the incoming count before automatic handling. [The stop condition](https://github.com/SIPp/sipp/blob/v3.7.2/src/sipp.cpp) uses that count. A health request can therefore exhaust a three-call listener. This explains a test vulnerability, not subscriber presentation.

Keep a single gateway UAS, route OPTIONS separately, exercise an explicit loopback probe, drain gracefully after all calls and require exactly three INVITEs, ACKs and BYEs and the original identity, privacy, RTP and accounting checks. The timeline correlates the second INVITE by its own lab Call-ID in memory to exclude health responses. A local mixed trace retained five sanitized messages and rejected an unrelated 200. Final workflow results are attached to the draft.

# NEXVARY CX Cloud engineering handoff

## Resume here

- Keep the repository public and draft PR #10 open, unmerged and targeted at the current default branch. Use non-force integration pushes. Production, deployment and release actions require separate owner authorization.
- G0.0 remains an open release gate. Publish concise, redacted evidence. Keep protected incident material in the owner's authorized storage. Follow the [acceptance blockers](docs/ACCEPTANCE-BLOCKERS.md).
- G0.1 web authorization passed at `886b5d1`. G0.6 managed outbound SIP acceptance passed at `a587d00`. Native freeze controls remain open. See [current acceptance](docs/engineering/CURRENT-ACCEPTANCE.md).
- G0.2–G0.7 and M01–M06 passed scoped local checks. The M05 Android emulator run passed. M06 ring groups and M07 IVR passed isolated switch and local Android build checks. The M06 and M07 emulator checks passed. M08 number translation, calendar routing and manual day/night passed isolated switch checks. M09 interrupted SIP profile recovery passed isolated checks. M09 mobile profile and provisioning controls passed local Android builds and live API checks. The M09 emulator passed. Authorized handset gates remain open. M10 web and mobile consultation passed isolated switch checks. Track the matching Android emulator run. Continue with direct pickup, then M11–M21 in the [active queue](docs/engineering/INTEGRATION-BACKLOG.md). This handoff supplies the current checkpoint.

## Scope and delivery

Read the [engineering charter](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/886b5d18d5c4ec49ca9ac87fc9d2633c3068376c/AGENTS.md) for the complete CX01–CX13 scope, architecture, UI and acceptance rules. Apply the [default-branch secret controls](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/747408734157ae118c03949fe54b68c52305e5e1/AGENTS.md#mandatory-secret-management-and-docker-security) alongside the integration branch's APP_KEY guard and isolated test bootstrap. The release gate permits independent engineering on bounded units.

Use one primary unit at a time. Check the latest remote, current source, applicable stable requirements and prior evidence before editing. Preserve existing work. Test positive, failure and authorization paths using synthetic fixtures. Exercise the applicable web, API and native flows and distinguish simulated, isolated live, provider and physical-device evidence.

Review the diff, run applicable security and acceptance checks, commit and push each safe batch, and check the remote SHA and hosted status. Keep the [feature matrix](docs/FEATURE-PARITY.md) and [current acceptance](docs/engineering/CURRENT-ACCEPTANCE.md) accurate. Record the tested revision, outcome, remaining gates and next unit. Keep stable IDs and the existing scope. Preserve historical evidence in Git.

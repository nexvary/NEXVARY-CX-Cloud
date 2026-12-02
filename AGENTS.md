# NEXVARY CX Cloud engineering handoff

## Resume here

- Keep the repository public and draft PR #10 open, unmerged and targeted at the current default branch. Use non-force integration pushes. Production, deployment and release actions require separate owner authorization.
- G0.0 remains an open release gate. Publish concise, redacted evidence. Keep protected incident material in the owner's authorized storage. Follow the [acceptance blockers](docs/ACCEPTANCE-BLOCKERS.md).
- G0.1 web authorization passed at `886b5d1`. G0.6 managed outbound SIP acceptance passed at `a587d00`. Native freeze controls remain open. See [current acceptance](docs/engineering/CURRENT-ACCEPTANCE.md).
- G0.2–G0.7 and M01–M12 passed scoped local checks. The M05–M07, M09, M10 and M12 Android emulator runs passed. M12 inbound recording required consent from both participants in an isolated switch lab. M13 registration, protected calls, controls, reconnect and revocation passed scoped checks. M14 messaging and the hosted native inbox check passed. M15 web and native contact workflows passed scoped tests, including the hosted emulator. M16 accounts, ledger, assignment, invoice drafts and spending-limit visibility passed scoped checks. M16 scoped mobile billing passed the hosted emulator. Managed call admission passed isolated checks. M17 drafts, simulation and the visual web editor passed scoped checks. M17 switch publication and rollback passed in an isolated lab. Bilingual publication controls and inbound workflows passed against the isolated switch. Scoped M17 Android management passed API and local build checks. Continue with M18 voicemail, then M19–M21 in the [active queue](docs/engineering/INTEGRATION-BACKLOG.md). Authorized physical device gates remain open.

## Scope and delivery

Read the [engineering charter](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/886b5d18d5c4ec49ca9ac87fc9d2633c3068376c/AGENTS.md) for the complete CX01–CX13 scope, architecture, UI and acceptance rules. Apply the [default-branch secret controls](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/747408734157ae118c03949fe54b68c52305e5e1/AGENTS.md#mandatory-secret-management-and-docker-security) alongside the integration branch's APP_KEY guard and isolated test bootstrap. The release gate permits independent engineering on bounded units.

Use one primary unit at a time. Check the latest remote, current source, applicable stable requirements and prior evidence before editing. Preserve existing work. Test positive, failure and authorization paths using synthetic fixtures. Exercise the applicable web, API and native flows and distinguish simulated, isolated live, provider and physical-device evidence.

Review the diff, run applicable security and acceptance checks, commit and push each safe batch, and check the remote SHA and hosted status. Keep the [feature matrix](docs/FEATURE-PARITY.md) and [current acceptance](docs/engineering/CURRENT-ACCEPTANCE.md) accurate. Record the tested revision, outcome, remaining gates and next unit. Keep stable IDs and the existing scope. Preserve historical evidence in Git.

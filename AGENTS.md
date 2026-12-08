# NEXVARY CX Cloud engineering

Start with the [current V1 execution record](docs/engineering/V1-FINAL-EXECUTION.md). Check the remote integration branch and prior evidence, then implement the remaining V1 gaps. Preserve the 75 V1 and 226 engineering IDs and the existing Verified criteria. The [engineering charter](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/886b5d18d5c4ec49ca9ac87fc9d2633c3068376c/AGENTS.md) contains the original scope and architecture. Keep the [default-branch secret controls](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/747408734157ae118c03949fe54b68c52305e5e1/AGENTS.md#mandatory-secret-management-and-docker-security) and the integration branch APP_KEY guard.

- Fix actual implementation and integration gaps first. Preserve working behavior and avoid expanding V1. Run focused regressions during development, and comprehensive integration and security checks at candidate checkpoints. Reuse valid evidence for unchanged paths.
- Use synthetic data and local, isolated or existing authorized CI resources first. Use free, practical alternatives when a resource is unavailable. Continue independent engineering while external qualification is pending. Ask the owner only for required access, secrets, spending or production decisions.
- Track implementation, integration, engineering verification, external qualification and production readiness independently. Identify the tested revision and environment. Keep historical evidence and distinguish local, emulated, live, carrier, native and physical-device results.
- Keep the repository public and PR #10 open and draft. Commit cohesive batches to `feature/cx-engineering-integration`, push without force and confirm the remote SHA and checks. Review staged changes and artifact contents before publication. Preserve historical documentation and keep protected incident material, call records, raw logs, archives and secrets in approved restricted storage.
- Keep G0.0 closed for the known demo unless new evidence warrants reopening. Use test signing for internal rehearsal. Public releases, production changes and paid resources require owner approval.

## Permanent autonomous execution policy

Make routine engineering decisions within the approved scope. Continue through independent implementation, integration and verification work when an individual tool, environment or acceptance check is unavailable. Use authorized alternatives before escalating.

When GitHub denies writes, check available authorized authentication methods and preserve each batch in local commits. If the denial persists, create and verify a Git bundle containing the integration branch. When write access returns, reconcile the current remote head and push the preserved commits without force.

Consolidate blockers that require owner intervention. Escalate only when personal authentication, new permissions, spending or an irreversible action requires it. Honor security controls and mandatory approvals throughout.

Use the `nexvary` GitHub account for NEXVARY repositories and `Erthuna` for Erthi-Org repositories. Verify the active account before each push. If the CLI or credential helper selects the wrong account, use a repository-scoped credential for the correct account or select its authorized GitHub Connector. Preserve both account connections.


## Managed Debian field acceptance

Use [final managed acceptance](docs/engineering/FINAL-MANAGED-ACCEPTANCE.md) for
the 17 field and installer items, alongside the existing V1 register. Check the
deployment's installed CX and FusionPBX revisions, gateway and dialplan schema,
and service topology through an authorized read-only channel before selecting a
FusionPBX write interface. Rehearse changes on a matching isolated installation.
Keep FusionPBX authoritative until an adapter has passed the managed lifecycle
and tenant-isolation cases. Follow the [managed update runbook](docs/deployment/MANAGED-FIELD-UPDATE.md)
for signed release admission, encrypted recovery exports and interrupted switches.

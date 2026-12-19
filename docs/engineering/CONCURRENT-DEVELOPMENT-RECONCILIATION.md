# Concurrent development reconciliation

Git parents, trees and exact-source CI govern the integration record. The entries below belong to `feature/cx-engineering-integration` and draft [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). Dates are Git committer dates.

### `fba7038`

- Commit `fba703848a761555ece2a56e5b61e9bf5d757823`, parent `38f22ae6a080d37a44a8f14d60efb182379b72ec`, tree `b0373003dfa767048b529ea93dcc40abba3a7df3`.
- Committed at 2026-12-02T15:17:00+00:00 UTC and 2026-12-02T17:17:00+02:00 Africa/Cairo. Automation account identity is unverified.
- Files changed — `deploy/esl-guard-entrypoint.sh`.
- Guarded FreeSWITCH entrypoint through Bash. Verified in CI. Debian installer and HTTPS evidence are scoped to this revision. [Exact-source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912773799).

### `876166a`

- Commit `876166a7275ac3f82653617c909b5561cf15ed02`, parent `fba703848a761555ece2a56e5b61e9bf5d757823`, tree `2417147a205563019564fbdd3d946972946e40f6`.
- Committed at 2026-12-02T17:29:08+00:00 UTC and 2026-12-02T19:29:08+02:00 Africa/Cairo. Automation account identity is unverified.
- Files changed — `.github/workflows/release-bundle.yml`, `AGENTS.md`, `docs/ACCEPTANCE-BLOCKERS.md`, `docs/FEATURE-PARITY.md`, `docs/V1_CANDIDATE_QUALIFICATION.md`, `docs/V1_OPERATOR_GUIDE.md`, `docs/V1_RELEASE_SCOPE.md`, `docs/engineering/CURRENT-ACCEPTANCE.md`, `docs/engineering/PUBLIC-QUALIFICATION-LEDGER.md`.
- Public evidence ledger, candidate record, external gates and archive evidence policy. Verified for two push workflows. No integrated qualification at this SHA. [Exact-source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933475068).

### `c40b43e`

- Commit `c40b43e485dbee73dc88d773bd40e651e42c7ea9`, parent `876166a7275ac3f82653617c909b5561cf15ed02`, tree `f9822291899c4432476610b4c65b0bd1a2bee05d`.
- Committed at 2026-12-02T17:33:31+00:00 UTC and 2026-12-02T19:33:31+02:00 Africa/Cairo. Automation account identity is unverified.
- Files changed — `.github/workflows/android.yml`, `.github/workflows/docker-build.yml`, `.github/workflows/docker-integration-test.yml`, `.github/workflows/installation-qa.yml`, `.github/workflows/installer-linux.yml`, `.github/workflows/release-bundle.yml`.
- Integration-branch qualification triggers and build-only image result. Verified in eight integration push workflows. Android-to-live-PBX PR-only steps were skipped. [Exact-source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768559).

### `c23f70b`

- Commit `c23f70b75b37027d6fee355123446da60ffa5739`, parent `c40b43e485dbee73dc88d773bd40e651e42c7ea9`, tree `e2410c2567e672beb109c530a381289c1b9fe2dc`.
- Committed at 2026-12-02T20:11:24+00:00 UTC and 2026-12-02T22:11:24+02:00 Africa/Cairo. Automation account identity is unverified.
- Files changed — `AGENTS.md`, `docs/FEATURE-PARITY.md`, `docs/V1_CANDIDATE_QUALIFICATION.md`, `docs/engineering/PUBLIC-QUALIFICATION-LEDGER.md`.
- Recorded c40b43e results and a native resumption point. Changes are documentation only. Partial at inspection. Eleven runs succeeded and a Docker run was in progress. The c40b43e report remains linked to c40b43e. [Exact-source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46960547991).

## Parallel work and preservation

The ancestry is `fba7038 → 876166a → c40b43e → c23f70b`. At inspection the PR test merge `1b35ff1ba5a72f9242f34850e44f38861828e9db` had the same tree as `c23f70b`. Remote default branch `feature/stage-1-foundation` was `747408734157ae118c03949fe54b68c52305e5e1`.

The previous local work remains on its original refs. Local `67941c0` and `5282082` had the trees published as `c40b43e` and `876166a`. The local `f5ecd3f` and `2230c6e` variants retain additional historical development-log content. Their corresponding public commits `8ae8930` and `38f22ae` preserve the other changes. The restricted log is outside the reconciliation commits.

The documentation-only tip introduced no database schema, Laravel API, Android, installer or product behavior changes relative to `c40b43e`. The inspection did not find a duplicated implementation in that interval. The report recorded by that tip describes the earlier qualified revision.

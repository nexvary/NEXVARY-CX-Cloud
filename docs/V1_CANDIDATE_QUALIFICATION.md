# NEXVARY CX Cloud 1.0 candidate qualification

The incident owner closed G0.0 for the known demo installation. The [V1 acceptance review](engineering/V1-ACCEPTANCE-CLOSURE.md) records the current candidate evidence and pending native and external qualification. Production remains NO-GO.

## Candidate 716b716 — Source and archive acceptance

The source at `716b7160c93dc3a059349041bb93ee48a02fc0a3` and the synthetic PR checkout `81e15040272c580370e6081fb2753be67299e5f8` shared tree `e652a0a2b00d946f393c3b63e26856eb00ac501c`. Twelve hosted workflows passed. The independently downloaded artifact matched the Actions ZIP digest, the published tarball digest, all 110 internal checksums and `installer/RELEASE`. Source notices and lockfile inventories matched and the extracted bundle returned no Gitleaks findings. [Bundle and tarball](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46966360768/artifacts/15654625347)

An independent PostgreSQL recovery rehearsal passed with two fresh clusters and synthetic rows. Clean native installation, SIP/RTP/CDR after Debian reboot, real scheduled full backup, independent host restore and native upgrade rollback remain blocked on lab access. The later scheduling correction requires a separately verified archive. [Native Debian acceptance](engineering/CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md)


## Candidate c40b43e — Integration push and native resumption

On December 2 the remote integration branch and draft PR #10 both resolved to `c40b43e485dbee73dc88d773bd40e651e42c7ea9`. The synthetic PR merge checkout `6ddfcb9416f607b5a8a303cbcf6ee9a8c6863121` matched the integration tree `f9822291899c4432476610b4c65b0bd1a2bee05d`. PR #10 remained open and draft against the default branch.

| Hosted integration workflow | Result |
| --- | --- |
| Cloud CI and Secret Scanning | Application, installer, dependency, APP_KEY source guard and secret scanning checks passed. [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768559) · [Secret Scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768570) |
| Docker integration and Android CI | Isolated SIP/RTP and ESL checks passed. Dedicated Android tests passed. The PR-only live Android-to-PBX steps were skipped in the push job. [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768564) · [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768576) |
| Installation and visual QA and Multi-Linux installer | Hosted jobs passed. The integrated native host qualification remains open. [Visual QA](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768571) · [Installer](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768585) |
| Release bundle and FreeSWITCH image | The pinned CI bundle and its checksums passed. FreeSWITCH ran in build-only mode and skipped registry publication verification. [Bundle](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768579/artifacts/15636246169) · [Image build](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46933768589) |

Local recovery checks passed the source APP_KEY guard, its 15 unit fixtures and the synthetic installer upgrade-recovery fixture. The encrypted schedule fixture stopped during local GnuPG agent startup before exercising installer logic. The hosted encrypted schedule step passed on this revision.

The latest [native checkpoint](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7353436182) shows the pinned `fba7038` installer still compiling FreeSWITCH on Debian 12.15. The checkpoint records restarts of PHP-FPM, PostgreSQL, Redis and Nginx. No completion receipt was found for authenticated setup, native SIP/CDR, scheduled backup, independent restore or upgrade rollback. The expired approval record itself was unavailable. Resume from the last verified checkpoint when the owner confirms access and scope for a disposable Debian host and independent restore target. Verify the pinned source and installer before continuing. Preserve the previous native and hosted results as separate receipts.

**G0.0 was blocked at this checkpoint.** At that time the incident owner needed to provide redacted active and previous key outcomes for replicas and workers, retained-artifact disposition and alert correlation. **Production remains NO-GO.** [Gate register](ACCEPTANCE-BLOCKERS.md#external-gate-decisions)

## Candidate fba7038 — Exact-Source Qualification

The integration head was `fba703848a761555ece2a56e5b61e9bf5d757823`. Its Git tree and the tree of PR #10's synthetic merge `a0fe6186e8644a5db37347699775a14f237dfd40` were both `b0373003dfa767048b529ea93dcc40abba3a7df3`. The PR base was `747408734157ae118c03949fe54b68c52305e5e1`. The release bundle checked out the integration SHA directly. [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10)

| GitHub Actions workflow | Result and scope | PR run | Push run |
| --- | --- | --- | --- |
| Cloud CI | Passed. PHP reported 451 tests and 5,072 assertions. Frontend, localization, installer checks, dependency audits, TruffleHog and APP_KEY source guard passed. | [46912773799](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912773799) | [46912751812](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912751812) |
| Docker integration | Passed live synthetic SIP/RTP. Authenticated ESL reached the switch from the authorized bridge. A separate bridge's TCP probe was dropped before and after FreeSWITCH restart. | [46912774764](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912774764) | [46912751327](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912751327) |
| Secret scanning | Gitleaks passed for tracked source and the incoming range. | [46912774772](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912774772) | [46912751323](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912751323) |
| Android CI | Passed the debug build, unit and hosted emulator checks and runtime dependency inventory. | [46912774327](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912774327) | — |
| Installation and visual QA | Passed browser and isolated FreeSWITCH checks. | [46912773798](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912773798) | — |
| Multi-Linux installer | Passed the installer container matrix. | [46912773723](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912773723) | — |
| FreeSWITCH image | The PR image build passed. | [46912774325](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912774325) | — |
| Release bundle | Passed archive/source verification, dependency inventory and license notices. | [46912774348](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912774348) | — |

The 11 workflows ran on GitHub-hosted Linux runners. The bundle used Ubuntu 24.04. Docker workflows used isolated service and SIP test networks. Android CI used a hosted emulator. The installer tarball SHA-256 is `678c8265b52d3bc1a26edc3e8253a41bc0550aa026d58f2cba5a1e5b67616ab1`. [Archive and checksum](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46912774348/artifacts/15622616916) · [Proof comment](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10#issuecomment-7350142252)

- **SOURCE VERIFIED** — Git tree equivalence, hosted application checks and pinned bundle checks apply to this revision.
- **CONTAINER VERIFIED** — Hosted Docker ESL, SIP/RTP and installer matrix results apply to their tested topology.
- **NATIVE HOST VERIFIED** — Pending the end-to-end installation and recovery sequence, including post-reboot calls/CDRs and the Debian ESL boundary.
- **EXTERNAL / OWNER VERIFIED** — Pending the applicable owner receipts. G0.0 was blocked at this checkpoint.

**Phase 0 remains OPEN. Production remains NO-GO.** Older native runs remain historical evidence for their own revisions. [Public qualification ledger](engineering/PUBLIC-QUALIFICATION-LEDGER.md) · [Gate register](ACCEPTANCE-BLOCKERS.md)

## Tested candidate — 8ae8930

The tested integration source is [`8ae89306b3fe72425000f43a9378c0246c03247f`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/8ae89306b3fe72425000f43a9378c0246c03247f). PR #10 used merge checkout `03cb9a512214a95e00c4c18ff5f544775dd495db`. Git confirmed both revisions have tree `353eedd3bb2a01885bf5eed698b1cd7a6030b362`. The bundle workflow checked out the source commit explicitly. A later source revision requires its own receipts. [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10)

### Hosted checks

| Workflow | Evidence |
| --- | --- |
| Cloud CI | 450 PHP tests and 5,048 assertions. Installer, security, frontend and localization gates passed. [PR](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380994) · [Push](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890370082) |
| Secret scanning | Tracked files and incoming commits passed. [PR](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380812) · [Push](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890370121) |
| Docker integration | Live SIP, bidirectional RTP, tenant isolation, container restart and live Android gateway and extension workflows passed. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380910) |
| Installation and visual QA | Setup, dashboard, direction, and day and night modes passed for English and Arabic at desktop and mobile widths. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380463) · [Screenshots](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380463/artifacts/15606854451) |
| Android CI | Debug APK, unit tests, instrumented emulator tests and runtime inventory passed. Physical signed-device evidence remains open. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380983) |
| Multi-Linux installer | Container-based dependency, configuration and detection matrix passed. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380658) |
| FreeSWITCH image | The PR build passed. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380771) |
| Release bundle | The pinned archive and its contents, checksums, runtime inventories and notices passed. Tarball SHA-256 `2a86fbf97bc96fc14de02ca488991e9ab7ff1bc69056e5cac337f3c96e2cc492`. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380484) · [Archive](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46890380484/artifacts/15609185740) |

### Independent checks

The exact application source at `8ae8930` passed the managed longest-idle queue lab with the candidate configuration and a FreeSWITCH 1.10.11 binary from the existing registry image. One eligible agent answered. RTP packet counts grew by 44/42 and 43/45 across the two legs. The other tenant timed out. Busy and unanswered offers reached the queue timeout. A forced ESL outage preserved the database, queue XML and observed agent status. Multi-agent fairness, load and switch restart recovery require independent evidence.

The independent PostgreSQL 16 export was encrypted, restored into a new instance and checked after restart. Two tenants and four extensions matched. A Debian 12 container passed all seven bundle revision checks on this source. Full native installation, scheduled host recovery, CDR correlation and post-reboot calls were outside these checks. [Detailed candidate notes](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10)

### Qualification gates

**Native Debian 12 — BLOCKED — HOST ENVIRONMENT.** The remaining run needs a clean, disposable Debian 12 system with systemd, isolated SIP/RTP networking and snapshot recovery. Use one exact candidate and its matching installer archive for the installation, call, backup, restart, restore, CDR, upgrade and injected rollback sequence. A newer release source must retain its own run links, archive digest and checkout tree. Production remains **NO-GO**. [V1 scope](V1_RELEASE_SCOPE.md) · [Release gates](ACCEPTANCE-BLOCKERS.md)

## Historical candidate — 90286d5

The installer candidate is `90286d596526c65b991c045ee5879e7e2fedcf05`. Draft PR #10 continues to accept verified engineering batches. The release decision remains open. [Candidate commit](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/90286d596526c65b991c045ee5879e7e2fedcf05) · [Draft PR](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10)

| Gate | Recorded evidence |
| --- | --- |
| Installer archive | GitHub Actions built the pinned installer archive and the local archive round-trip passed all seven installer revision checks. The hosted verification job passed the exact revision, archive checksum and required notice checks. The hosted tarball SHA-256 is `dbb3936c173252c4c318982cb88dd68bca6ff640841c72f952b0274439ff47f1`. [Bundle run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46880059376) |
| Application checks | This candidate retains the application code tested with 444 PHP tests and 4,906 assertions. Hosted frontend and localization passed. The dedicated hosted secret scan also passed. The backend and online security jobs were cancelled on this candidate. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m20-organization-voice-ai-policy-and-retention) · [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46880059317) · [Secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46880059549) |
| Runtime inventory | The hosted bundle verified 89 web, 2 signaling bridge and 95 PHP components against their runtime lockfiles. The scoped npm and Composer runtime audit services reported zero advisories. Android and operating-system libraries need artifact-level license review. [Dependency evidence](security/DEPENDENCY-REVIEW.md) |
| Integrated acceptance | The recorded checks come from several iterations and isolated test environments. Repeat the required flows together on a clean Debian 12 host at one selected SHA, including safe upgrade, rollback, restore, CDR correlation, media, tenant isolation and supported administrator flows. [V1 acceptance scope](V1_RELEASE_SCOPE.md) |
| External and owner acceptance | APP_KEY history and runtime disposition, public DNS and TLS, scoped carrier interoperability, signed physical Android device evidence, release provenance, approved publisher signature and owner approval remain open. [Acceptance dependencies](ACCEPTANCE-BLOCKERS.md) |

The V1 matrix contains 75 required rows, including 38 Verified and 37 Partial. The full engineering register contains 63 Verified of 226 rows. These counts describe recorded evidence for individual rows. The selected release candidate still requires integrated qualification and owner approval. [V1 scope](V1_RELEASE_SCOPE.md) · [Feature register](FEATURE-PARITY.md)

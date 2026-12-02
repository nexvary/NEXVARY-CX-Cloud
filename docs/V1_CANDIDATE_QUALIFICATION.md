# NEXVARY CX Cloud 1.0 candidate qualification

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

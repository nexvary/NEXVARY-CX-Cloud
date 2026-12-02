# NEXVARY CX Cloud 1.0 candidate qualification

## Candidate evidence

The installer candidate is `90286d596526c65b991c045ee5879e7e2fedcf05`. Draft PR #10 continues to accept verified engineering batches. The release decision remains open. [Candidate commit](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/90286d596526c65b991c045ee5879e7e2fedcf05) · [Draft PR](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10)

| Gate | Recorded evidence |
| --- | --- |
| Installer archive | GitHub Actions built the pinned installer archive and the local archive round-trip passed all seven installer revision checks. The hosted verification job passed the exact revision, archive checksum and required notice checks. The hosted tarball SHA-256 is `dbb3936c173252c4c318982cb88dd68bca6ff640841c72f952b0274439ff47f1`. [Bundle run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46880059376) |
| Application checks | This candidate retains the application code tested with 444 PHP tests and 4,906 assertions. Hosted frontend and localization passed. The dedicated hosted secret scan also passed. The backend and online security jobs were cancelled on this candidate. [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m20-organization-voice-ai-policy-and-retention) · [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46880059317) · [Secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46880059549) |
| Runtime inventory | The hosted bundle verified 89 web, 2 signaling bridge and 95 PHP components against their runtime lockfiles. The scoped npm and Composer runtime audit services reported zero advisories. Android and operating-system libraries need artifact-level license review. [Dependency evidence](security/DEPENDENCY-REVIEW.md) |
| Integrated acceptance | The recorded checks come from several iterations and isolated test environments. Repeat the required flows together on a clean Debian 12 host at one selected SHA, including safe upgrade, rollback, restore, CDR correlation, media, tenant isolation and supported administrator flows. [V1 acceptance scope](V1_RELEASE_SCOPE.md) |
| External and owner acceptance | APP_KEY history and runtime disposition, public DNS and TLS, scoped carrier interoperability, signed physical Android device evidence, release provenance, approved publisher signature and owner approval remain open. [Acceptance dependencies](ACCEPTANCE-BLOCKERS.md) |

The V1 matrix contains 75 required rows, including 38 Verified and 37 Partial. The full engineering register contains 63 Verified of 226 rows. These counts describe recorded evidence for individual rows. The selected release candidate still requires integrated qualification and owner approval. [V1 scope](V1_RELEASE_SCOPE.md) · [Feature register](FEATURE-PARITY.md)

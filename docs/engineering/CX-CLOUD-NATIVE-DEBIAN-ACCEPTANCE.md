# CX Cloud native Debian 12 acceptance

**Current decision:** Phase 0 OPEN · Production NO-GO. G0.0 closed for the known demo deployment. [Current acceptance review](V1-ACCEPTANCE-CLOSURE.md)

## Exact source identification

On 3 December 2026 (Africa/Cairo), the integration branch and PR #10 head both resolved to `716b7160c93dc3a059349041bb93ee48a02fc0a3`. The working tree used for source checks was clean. The source and GitHub's synthetic PR merge `81e15040272c580370e6081fb2753be67299e5f8` had the same tree `e652a0a2b00d946f393c3b63e26856eb00ac501c`. The draft targeted the default branch and was open and unmerged. [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10)

Eight PR-triggered and four push-triggered workflows passed. Hosted PHP reported 462 tests and 5,112 assertions. The PR jobs include the installer container matrix, emulator and live Android-to-PBX checks, isolated Docker/SIP/RTP, and the archive gate. [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46966360784) · [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46966360858) · [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46966360869)

The downloaded Actions ZIP matched GitHub's artifact digest. Its installer tarball matched SHA-256 `9b095583146210eb57e459cc9724d4e97f043086351271eafb072020dd6a84aa`. The complete internal manifest covered 110 files, and every checksum matched. `installer/RELEASE` contained the exact source SHA, all seven pin checks passed, notice and inventory files matched source, and Gitleaks reported zero findings in the unpacked archive. The lockfile inventory matched 89 web, 2 signaling bridge and 95 PHP components. Native package and Android binary license review remain separate. [Archive and hosted verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46966360768/artifacts/15654625347)

## Host environment inventory

The available executor reported Debian 13, a non-systemd PID 1, no KVM device or local QEMU binary, five logical CPUs, 17 GiB of reported memory, roughly 336 MiB of writable space and more than one million free inodes. A namespace probe could not allocate a user namespace. No authorized Debian 12 source host or independently accessible restore host was available to this run. An isolated container supported the PostgreSQL rehearsal below. Earlier native receipts remain linked to their own revisions. [Earlier native evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/716b7160c93dc3a059349041bb93ee48a02fc0a3/docs/engineering/CX-CLOUD-INTEGRATION-SECURITY-REVIEW.md)

## Native installation and service activation

**BLOCKED — HOST ENVIRONMENT** for the exact candidate. On the authorized blank Debian 12 source host, capture the OS/kernel, CPU, memory, free space/inodes, snapshot capability and lab TLS configuration before installation. Follow the verified package's `INSTALL.md`. Use the approved lab TLS hostname or the installer's self-signed mode with trust established on the test peers. Compare the installed revision with `installer/RELEASE`; verify HTTPS, initial owner login and PostgreSQL, Redis, PHP-FPM, Nginx, FreeSWITCH, queue and scheduler health. Record service identity, switch directory traversal and scheduler state. [Operator guide](../V1_OPERATOR_GUIDE.md#install-and-verify)

## SIP registration, RTP and tenant isolation

**BLOCKED — HOST ENVIRONMENT** for native C01–C06. Hosted isolation and live media remain recorded for the hosted topology. On the pinned host, enroll two synthetic administrators and two SIP peers per tenant in separate SIP domains. Use four scoped registrations and compare both tenant-local routes with denied foreign reads, call control and recording access. Capture inbound and outbound RTP deltas at both endpoints for each completed call. Exercise pickup, parking/retrieval, queue offer and teardown, and ring-group progression and failure. Keep raw SIP and RTP evidence under restricted custody.

## CDR correlation

**BLOCKED — HOST ENVIRONMENT** for native C07. For every completed synthetic call record the SIP Call-ID, switch UUID, tenant, start/end times and disposition privately and compare them to the authenticated CDR. Verify the foreign tenant cannot read the record and a recognized retry does not create a second entry. PostgreSQL fixture rows below were inserted deliberately and establish recovery scope only. [CDR procedure](../V1_OPERATOR_GUIDE.md#call-detail-records)

## Switch restart, full host reboot and ESL security

**BLOCKED — HOST ENVIRONMENT** for native C08–C10. Verify authenticated ESL from the application and a denied TCP connection from a separately isolated lab peer. Run those probes and repeat registration, a two-leg media call and CDR correlation after a FreeSWITCH restart and again after a full Debian reboot. Confirm the host boot ID changed in the private record. Save redacted service and access outcomes.

## Encrypted backup

**SIMULATED** scheduler fixture passed timer definition, rejection of private recipient material, real GnuPG round trip and rollback on failed activation. The fixture detected a gap in the preflight check. Its updated regression rejects an unavailable systemd unit inspection and preserves the existing schedule. A real timer firing and the full host export remain **BLOCKED — HOST ENVIRONMENT** on the candidate.

On the approved source host, prepare mode-0700 backup storage and a public-only test recipient. Use the manual exporter and the supported `nexvary backup --schedule --apply` path. Observe an actual scheduled run, compare the file inventory and permissions, and verify missing/wrong-recipient handling and the outer and inner SHA-256 manifests. Keep the recovery private key on the independent target. [Backup procedure](../V1_OPERATOR_GUIDE.md#recovery-and-release-checks)

## Independent full restore

**CONTAINER VERIFIED — DATABASE REHEARSAL.** On the exact-source checkpoint, two fresh, socket-only PostgreSQL 16 clusters had distinct system identifiers. A custom-format dump with two synthetic organizations, their extensions and four synthetic receipt rows was encrypted using OpenPGP. An unrelated key could not decrypt it and the external manifest rejected a corrupted copy. The correct key decrypted the envelope, both manifests passed, and a single-transaction restore yielded identical rows after the target database restarted.

**BLOCKED — HOST ENVIRONMENT** for independent full restore. Verify both manifests and inspect the archive inventory privately. Restore into empty PostgreSQL on the separate Debian host with compatible packages and the pinned application and FreeSWITCH binaries. Restore and verify service identities, application encryption material, configuration, media, TLS and systemd configuration. Recreate and test the backup timer with approved public recipient material. Verify HTTPS and tenant login, register both groups of SIP peers, complete two or more calls per domain with bidirectional RTP and correlate new CDRs. Reboot the restore host and repeat the essential checks. [Operator procedure](../V1_OPERATOR_GUIDE.md#recovery-and-release-checks)

## Failed upgrade and rollback

**SIMULATED** installer regression checked pre-upgrade manifests, preserved snapshots across migration failure, and rejected damaged configuration archives before applying recovery. No candidate native upgrade and rollback were observed.

On the authorized disposable source host, pin and record both revisions, take a VM snapshot and encrypted backup, and capture the baseline application, database, media and call outcomes. Exercise the existing migration-failure pattern on synthetic data using the project upgrade procedure. Verify the source revision marker and failure receipt, then use the snapshot and a separately verified database restore as applicable. Repeat HTTPS, SIP/RTP and CDR. Record which recovery was automatic, operator-assisted or provided by a VM snapshot. E09 still requires the owner's prior-release policy. [Historical injected failure](../FEATURE-PARITY.md#l70) · [Upgrade procedure](../V1_OPERATOR_GUIDE.md#signed-update-policy)

## New defects and fixes

- The scheduled backup configuration previously treated an empty result from a failed `systemctl show` query as proof that an override was absent. The regression reproduced an accepted schedule update with a failing inspection. The correction checks the process result and refuses the update before writing managed files. Positive setup, failure rollback and the new negative case pass. [Fixture](../../installer/tests/test-backup-schedule.sh)
- The optional Codecov upload reported an error in the otherwise successful backend job. Review found no Codecov consumer in the repository. The workflow still generates Clover coverage and retains it as an optional seven-day GitHub Actions artifact without adding a third-party credential. The workflow configuration was checked locally. [Baseline backend job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46966360784/job/143768631771)

## Acceptance changes

Engineering remains **63/226 Verified** and V1 remains **38/75 Verified**. Zero complete criteria changed status. The scoped checks were reviewed in this engineering session. Owner and independent custody reviews remain separate.

| Stable requirements | Previous status | Tested revision and environment | Expected and actual outcome | New status and remaining dependency |
| --- | --- | --- | --- | --- |
| CX01-001, CX07-014 | Verified / Partial | `716b716`, hosted archive and clean local artifact inspection | Expect matching archive, file manifest and pinned revision. All matched. | Unchanged. Fresh native installation and approved publisher evidence remain applicable. |
| CX02-003, CX02-018, CX04-008 | Verified, historical scoped receipts | `716b716`, hosted containers and emulator | Expect registrations, media and isolation in the hosted topology. Hosted workflows passed. | Unchanged. Repeat on a clean pinned Debian host with per-call CDR and after reboot. |
| CX07-013 | Verified, historical independent restore | `716b716`, synthetic PostgreSQL recovery and scheduler fixture | Expect recoverable database and protected archive. Both manifests and restored rows matched. | Unchanged. Re-run scheduled full export and independent host restore on the chosen candidate. |
| CX01-003, CX01-009, CX01-016 | Partial / Verified / Verified in V1 | `716b716`, installer fixture | Expect detection of migration failures and rejection of invalid recovery input. Fixture passed. | Unchanged. Repeat native trial with the exact source and preserve E09. |
| G0.0 / E01 | BLOCKED — EXTERNAL EVIDENCE | `716b716`, hosted source guard and local tarball scan | Expect source and bundle containment. Checks passed in that scope. | BLOCKED. Effective current/previous keys, retained artifacts, historical refs and alert disposition require incident custody. |

## Remaining blockers and production decision

The environment dependency is an approved, clean Debian 12 systemd source host with enough build and snapshot capacity, isolated SIP/RTP and lab TLS, plus a separate empty Debian target and controlled backup transfer. Engineering still needs the integrated post-reboot SIP/RTP/CDR proof, the timed full backup and independent host restore, and the failed-upgrade recovery on one pinned candidate. The current state of the owner and external release gates is tracked separately. **Phase 0 OPEN · Production NO-GO.** [External gate register](../ACCEPTANCE-BLOCKERS.md#external-gate-decisions)

## Next resume point

Use the [two-host runner and private hook contract](NATIVE-DEBIAN-LAB.md). Its dry-run and orchestration tests use local fixtures. The native state remains blocked.

The matching installer archive for the executable candidate `977c7a823d3597223ce15203e911eda6542740bd` passed archive inspection. The GitHub Actions ZIP matched its published digest. The tarball SHA-256 is `08c0c7705efc7a20b61970654ac7fcbecdf781eda4bc720043960a97128b4d2a`. The internal manifest matched all 111 files, `installer/RELEASE` matched the exact commit, and the bundled PHP inventory contains Laravel 12.74.0. [Verified candidate archive](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47033021568/artifacts/15684421474)

The later package at `d084cbddd84b323fe1b003ff4a6f62a0ef9f7e7b` passed the same archive inspection, including the updated V1 scope and PHP inventory. Its tarball SHA-256 is `5005d5cd52d9cee4bfdcb46982206e48ea4f4d0233dd488fb1449a65f2239381`. [Verified continuation archive](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47034545406/artifacts/15685371733)

### Selected candidate and archive-only run

The branch and draft PR #10 resolved to `78004fa3fe7fd90087d8410a4c394391319bcb29` at selection. The PR merge and source trees both resolved to `11c4325dec6f4c6542be9e7cf6e8df338f68b61f`. All eight PR workflows passed. The matching CI ZIPs and all 111 internal tarball entries per archive passed verification. [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47035793947) · [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47035793805) · [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47035793838)

| Role | Source SHA and `installer/RELEASE` | Tarball SHA-256 | Artifact |
| --- | --- | --- | --- |
| Selected clean installation and baseline rollback | `78004fa3fe7fd90087d8410a4c394391319bcb29` | `aff34b33453dd3bba308fc91782de37f65b7e0a94da4c05b0f5c860490a108b4` | [CI archive](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47035793859/artifacts/15686161140) |
| Historical predecessor used only for archive validation | `d084cbddd84b323fe1b003ff4a6f62a0ef9f7e7b` | `5005d5cd52d9cee4bfdcb46982206e48ea4f4d0233dd488fb1449a65f2239381` | [CI archive](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47034545406/artifacts/15685371733) |
| Actual upgrade target | Pending a pinned descendant with an applicable migration | Pending | Release owner and lab operator |

The existing runner's `--dry-run` passed with the ancestor-ordered `d084cbd` → `78004fa` pair in a local archive-validation configuration. The system-call trace recorded zero network operations. That pair has no migration changes and serves only as an integrity check. The selected native install stays pinned to `78004fa`. The runner now validates a new systemd invocation and separate SIP/RTP/CDR receipts after a FreeSWITCH-only restart and before rebooting Debian.

The integration descendants through `af82dc2b3b88775a8c976b3a6492a2d372939b44` change the qualification runner, tests and acceptance records. The branch review found no migration delta from `78004fa`. The release owner still needs to approve an exact forward revision with a CI artifact and applicable migration for the failure rehearsal.

| Stage | Expected | Actual and scope |
| --- | --- | --- |
| Archive and plan | Published digests, exact release markers, all internal files and the full ordered plan | Passed locally for both archive inputs above. |
| Host preflight | Two independently bootable Debian 12 systemd hosts, verified SSH identities, source/restore roles and backup preconditions | Pending. The available Cloud executor is Debian 13 and supplies no approved native pair. |
| Install, switch restart, host reboot, and calls | Owner login, live services, distinct switch invocation and boot ID, isolated SIP and ESL, RTP and tenant-matched CDR | Pending on the selected native candidate. |
| Scheduled backup, restore and upgrade recovery | Journal-matched encrypted backup, full recovery on the second host and proven rollback after the intended migration failure | Pending the approved pair, private hook and forward archive. |

**BLOCKED — HOST ENVIRONMENT AND UPGRADE TARGET.** The lab operator supplies the approved source and restore guests with SSH settings, test peers, snapshots and the restricted hook. The release owner identifies the pinned forward upgrade and migration. After those prerequisites are available, run `--dry-run` for the actual archive pair, then `--probe` with the approved configuration. Take the clean snapshots and start the pinned installation after both checks pass. Keep draft PR #10 open and unmerged.

### December 3 continuation

The Cloud executor again verified the published ZIP digests and ran the archive-only `d084cbd` → `78004fa` plan. The nine native harness fixtures passed. The backup schedule and installer rollback fixtures passed locally. The hosted signed-update fixture passed with synthetic signing material. [Installer workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47126556022)

The hosted ZIP digests, all 111 internal files per archive and both exact `installer/RELEASE` markers passed for `2cecafb2df1d8aedcaa1d37732d672a1392fabb9` and `e1a6188e55d784770fbcd43313847b1b37f9fa67`. The tarball SHA-256 for `2cecafb` is `e8d8cc0b0a6564e95c5dd825f2b779340ac9dc7326105e2c97b22e7d2af54a4a`. For `e1a6188` it is `6c0cfeab00dbc9c9e1b0c8727deb1407ccd46c4fab0199803f46bb30068a1db8`. Neither revision adds a migration relative to the clean-install baseline. [Archive at 2cecafb](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47123667952/artifacts/15730518164) · [Archive at e1a6188](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47126556295/artifacts/15732891125)

The first pending stage is `--dry-run` with the actual approved pair. The lab operator still needs to provide two approved Debian 12 systemd guests, verified SSH settings and the private hook. The release owner still needs to supply a pinned descendant with an applicable migration for the failure rehearsal. The Cloud executor is Debian 13. The actual host probe, native installation and recovery stages are pending. At this historical checkpoint, G0.0 was pending. See the [subsequent closure decision](../SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04). **Production NO-GO.**

### After the validation and rollback batches

The nine native harness fixtures, the historical `d084cbd` → `78004fa` archive-only dry run, the encrypted backup schedule fixture and the installer rollback fixture passed again. At `bad9eda1253dab0ab5079a05d9a4656e4c0e3349`, the hosted artifact ZIP digest, all 111 manifest entries and the exact `installer/RELEASE` marker passed. The tarball SHA-256 is `2e3f79c049e9b28f56476c89ea0ab05691410ab0c5ce130be75fa35e4508ea2c`. [Hosted archive](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47148889100/artifacts/15748442861)

The local switch receipts for ring groups and IVR use a disposable Docker bridge and PostgreSQL. The branch adds no migration relative to `78004fa`. The approved forward package and migration, the approved Debian 12 hosts and verified SSH settings are still required for the actual-pair dry run. G0.0 evidence was pending at this checkpoint. See the [subsequent closure decision](../SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04). [External gate owners](../ACCEPTANCE-BLOCKERS.md#external-gate-decisions)

The subsequent ring group, IVR destination, managed queue and dialplan batches used the isolated Docker lab. The nine harness tests and the `d084cbd` → `78004fa` archive-only dry run passed again. The actual-pair `--dry-run` is the first outstanding step. The lab operator supplies two approved Debian 12 hosts, verified SSH settings and the private hook. The release owner supplies the pinned forward package and an applicable migration. [Native lab procedure](NATIVE-DEBIAN-LAB.md)

## Two-command installer rehearsal · 2026-12-10

Clean checkout of default `feature/stage-1-foundation` at
`37b587b9597a8b8ef51fe4175c94959c16907616`. Reviewed the installer and workflow
trees across the remote refs. Most foundation, documentation and fix refs
share the original installer tree. The TEL-002 and TEL-003 refs add standalone
FreeSWITCH tests and Ubuntu PHP changes. `master` has the older top-level
entry points. `ops/public-installer-5355363` has an independent history with
a publishing workflow. Selected `feature/cx-engineering-integration` at
`a4376862e6e1d128a4d1ae16ef5f73e98152db4f` for its native bundle, signed update
admission, managed recovery and FusionPBX inventory. PR #10 was open and draft.

The installer candidate is `82add0e6f40c83d773a6196b43b884e9b19fa1a2` on the
local branch `installer/two-command-native`. The local Release Bundle replay
built a 172-file inventory. The archive passed the generated bootstrap and
seven pin checks. Rehearsal SHA-256
`cda2e02c65ed685109c0b4a5464da6767cc4401fe4c3fe9e86bbeb861e3ed84f`.

| Stage and defect | Baseline evidence and effect | Correction and regression check |
| --- | --- | --- |
| Bootstrap delivery | `installer/nexvary-bootstrap.sh` defaulted to `master` and ran `git reset --hard`. It only checked the entry point existed. It could change revisions between attempts and overwrite the existing installer checkout. | Generated HTTPS bootstrap pins version, commit and archive SHA-256. Archive and complete file checks precede wrapper activation. Fixtures reject the raw template, changed archive, mismatched marker or manifest and tampered cache. |
| Admission and concurrency | The bootstrap wrapper called `nexvary-install.sh` directly, bypassing `install-cx.sh` admission. `nx_check_conflicts` warned and checked TCP listeners only. A pre-existing PBX or UDP listener could be discovered after a mutating step. | The wrapper delegates to `install-cx.sh`. Fresh admission distinguishes a recognized FusionPBX installation, occupied host, existing native revision and recoverable attempts. Fixtures cover locks, DNS, disk, repository failures, occupied SIP port and FusionPBX rejection. |
| PostgreSQL and retries | The component rehearsal found that a preinstalled PostgreSQL metapackage could create a newer cluster instead of `16/main`. The old installer also rotated an existing role's password if its local password file was missing. | Dedicated fresh installation validates the cluster and port, records the generated credential before creating its role and refuses unmanaged role adoption. The PostgreSQL 16 fixture succeeded with credentials and fixture rows preserved and rejected foreign ownership. |
| Nginx and certificates | The HTTP path added `conf.d/nexvary-cx.conf` and a link into the other directory included by stock Nginx. Certbot failure continued via HTTP. A self-signed public certificate could inherit the private installer umask and become unreadable by FreeSWITCH. | Load the vhost once. Fresh issuance uses a temporary standalone ACME listener, reports issuance failures, and uses TLS by default. The fresh path checkpoints app, web and service work separately. Container TLS checks proved stable cert reuse, HTTPS, correct permissions, and recovery of protected links. |
| Local health and calls | The installer wrote the installed marker after service/ESL checks. Those checks provided no evidence of a successful Laravel PostgreSQL query, an active internal Sofia profile or media and CDR. | Record completion after checking migrations, PHP-FPM socket, services, local HTTPS and the Sofia profile. Fixture evidence covers admission and stage handling. SIP registration, bidirectional RTP and call CDR have separate acceptance outcomes. |

| Environment | Evidence from this session | Native systemd acceptance |
| --- | --- | --- |
| Debian 12 amd64 container | OS detection, PHP 8.3/PostgreSQL 16/Redis, exact bundle and seven pin tests, bootstrap and wrapper, admission, failure checkpoints, resume and Sofia summary, PostgreSQL 16 credential recovery and ownership, real container Nginx TLS, signed updates, limited repair, recovery, encrypted scheduled-backup and detachment fixtures | BLOCKED — native-host acceptance not executed |
| Debian 13 amd64 container | OS detection, PHP 8.3/PostgreSQL 16/Redis and bootstrap fresh-platform rejection. Debian 13 legacy inventory is covered by isolated fixtures without a cutover. | Outside the two-command fresh matrix |
| Ubuntu 24.04 amd64 container | OS detection, PHP 8.3/PostgreSQL 16/Redis and bootstrap fresh-platform rejection | Outside the two-command fresh matrix |

Local CI commands also passed Bash syntax, ShellCheck at error severity, YAML
parsing for the changed workflows, runtime inventory (89 web, 2 bridge and
95 PHP entries), the tracked-file APP_KEY scan, its 15 tests, and 45 Python
tests for compatibility, inventory, managed operations, update recovery and
the native harness. A disposable repair fixture passed dry-run and refused
to act with PostgreSQL unavailable. With healthy infrastructure it started
only the mock inactive PHP-FPM unit and preserved application configuration.
The historical checks on the upstream PR are scoped to its remote head.
The local changes were neither pushed nor used to trigger hosted CI.

The Cloud executor itself was Debian 13 with a non-systemd PID 1 and no
`/dev/kvm`. A clean approved Debian 12 systemd source and independent restore
target are still required. Qualify install, restart and reboot, then verify
SIP registration, a synthetic call with two-way RTP and correlated CDR.
Rehearse a supported forward upgrade with encrypted recovery and verify the
restore on the independent host. The separate legacy FusionPBX gate still
requires a matching inventory, backup and isolated cutover rehearsal. The
public bootstrap requires owner approval of the candidate and the endpoint.

## Follow-up review of the two-command installer · 2026-12-10

The checkout of `installer/two-command-native` was clean. Both
`82add0e6f40c83d773a6196b43b884e9b19fa1a2` and
`30dc42e260e53a3d4888861598b8e43e966c87c1` exist locally. The latter was HEAD at
intake. Reviewed the full change range from integration base
`a4376862e6e1d128a4d1ae16ef5f73e98152db4f`. PR #10 remained open and draft.
The fixes below are in `994b5c1cafe321ac2c21289638013c863980cce8`.

- An exact Git fetch succeeded for the public integration base and GitHub
  refused both reported local SHAs. The old path detected this only after
  package and switch changes. The new preflight confirms the pinned commit
  before the package stages or progress record. The fixture passed for a
  reachable exact SHA and rejected a missing one without creating a progress
  record. The reviewed candidate SHA also passed against a private bare
  mirror using the invocation-scoped remap in the handoff.
- Both Redis versions reproduced the original false positive. Implicit
  authentication failed and the CLI still printed `PONG`. The fresh path now
  requires explicit AUTH success before persisting the application
  credential. The component tests accepted the configured credential and
  rejected both the unauthenticated server and an incorrect credential.
- The exact local archive for the implementation revision covered 172 files.
  Its SHA-256 was
  `785530c1ec3a8bd8b56aa4d3169241e288669d8a144cef3bf956b68bd609dcb0`.
  The generated bootstrap passed the offline archive and cache checks, the
  wrapper reached the unified install dry run, and the seven pin checks
  passed. Debian 13.8 reported `fresh_platform_supported=no`. Bootstrap,
  install, and blank-host check refused the platform before creating an
  installation record or wrapper.

| Component | New evidence from isolated amd64 containers |
| --- | --- |
| OS and systemd | Debian 12.15 and 13.8. systemd packages were 252.39 and 257.13. Both containers had Bash as PID 1 and systemd reported offline. The Cloud executor was Debian 13.7 with a non-systemd PID 1 and no KVM. |
| APT and PHP | APT resolved and installed PHP 8.3.37 from Sury on both distributions. The PostgreSQL and Redis PHP extensions loaded. The production fresh repository checks still target Bookworm. |
| PostgreSQL | PGDG installed 16.16. The live `16/main` cluster was online on `5432` in both containers. The seven-section Debian 13.8 idempotency and ownership fixture passed. |
| Redis | 7.0.15 on Debian 12.15 and 8.0.2 on Debian 13.8. PING and explicit AUTH tests passed after the probe correction. |
| FreeSWITCH from source | APT simulated the full source dependency list on both distributions. Trixie resolved the pinned build's PCRE1 development dependency through Sury. The pinned FreeSWITCH checkout, two patches, module manifest and SpanDSP and Sofia-SIP archive hashes passed. Compilation, systemd activation and SIP on a fresh Debian 13 host were outside this evidence. |
| Nginx and TLS | Nginx 1.22.1 and 1.26.3 passed actual HTTPS, redirect and certificate reuse on the respective containers, including the self-signed certificate and permission checks. Certbot 2.1.0 and 4.0.0 installed. Public ACME issuance remains open. |

Shell syntax, ShellCheck at error severity, both workflow YAML files, runtime
inventories and the tracked APP_KEY scan passed. Fresh admission and retry,
unified install/upgrade/repair dispatch, FusionPBX rejection, configuration
rollback, archive checksum and signed upgrade, PostgreSQL key retry, native
detachment, encrypted backup scheduling and standalone layout fixtures
passed. The five Python fixture suites for the compatibility report, legacy
inventory and clean plan, managed update recovery and native harness passed
35 tests. The FusionPBX fixture retained its sentinel data.

**Decision B.** Debian 12 amd64 with systemd remains the fresh-install target.
The reported Debian 13.8 target is outside this gate. No protected host was
contacted. **BLOCKED — native-host acceptance not executed.** Prepare a
separate Debian 12 environment with recoverable state and isolated TLS/SIP
peers as set out in the installer handoff. Qualify bootstrap and the unified
command there, then prove application and service health after reboot,
authenticated SIP, bidirectional RTP and correlated CDR. The historical
native harness invokes the lower-level install script directly for its
installation stage. Its fixture results establish harness behavior. The
two-command path requires its own native execution and receipt. Public
publication, DNS and the production target were outside this review.

The later local branch implements Bookworm and Trixie package paths and
records preliminary native VM evidence. Use its
[Debian 12 and 13.8 acceptance record](CX-CLOUD-TRIXIE-ACCEPTANCE.md) for the
current deployment gate.

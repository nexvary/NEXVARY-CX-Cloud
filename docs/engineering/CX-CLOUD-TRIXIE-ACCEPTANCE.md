# Fresh Debian 12 and 13.8 installer acceptance

## Scope and qualification

The local branch `installer/debian13-native` descends from the clean
`installer/two-command-native` checkpoint
`d9cf4898e7b655de107225b120bcd47bd7a4ffaa`. Verified
`994b5c1cafe321ac2c21289638013c863980cce8` as its local implementation ancestor.
Also verified the earlier `82add0e6f40c83d773a6196b43b884e9b19fa1a2` implementation
and `30dc42e260e53a3d4888861598b8e43e966c87c1` documentation checkpoint.
The remote integration head was `a4376862e6e1d128a4d1ae16ef5f73e98152db4f` and
PR #10 was open and draft.

The deployment runbook identifies the existing domain as `cx.erthi.org`, which
has an address in the local DNS lookup. These rehearsals use isolated names.
Clean lab acceptance passed on Debian 12.15 and 13.8 for `adcc4ba` and the
exact archive recorded below. Public two-command delivery remains **BLOCKED**
pending approval, publication and an official GitHub download rehearsal.
Production installation and release publication require separate approval.

| Item | Debian 12 Bookworm amd64 | Debian 13.8 Trixie amd64 |
| --- | --- | --- |
| System package trust | Signed Debian Bookworm and security/update suites | Signed Debian Trixie and security/update suites |
| PHP and PostgreSQL | Suite-specific signed PHP 8.3 from Sury and PostgreSQL 16 from PGDG | Suite-specific signed PHP 8.3 from Sury and PostgreSQL 16 from PGDG |
| Redis, Nginx and Certbot | Candidate versions from the corresponding Debian suites | Candidate versions from the corresponding Debian suites |
| Node and Composer | Signed NodeSource 22.x and SHA-256 pinned Composer 2.11.4 | Signed NodeSource 22.x and the same pinned Composer |
| FreeSWITCH | Pinned 1.10.11 checkout and Bookworm PCRE1 build package | Same switch checkout with private static PIC PCRE 8.45 built from the verified upstream archive |
| Acceptance environment | Dedicated Debian cloud-image VM with systemd | Dedicated Debian cloud-image VM with systemd, two vCPU, 2 GB RAM and 60 GiB virtual disk |

The APT package plan is resolved and downloaded from scoped repositories before
application packages are changed. Suite selection is separate from the vendor
deployment configuration. Revalidate repository key hashes when the publisher
rotates a key. Bootstrap verifies the release archive and its internal
manifest, then acquires missing base tools from signed Debian metadata before
it activates the wrapper. Curl and a CA trust bundle are needed for the
download. A JSON validator, Python 3 or jq, must be present on the base image.

The upstream compiler test helper failed on GCC 14 with
`-Werror=stringop-truncation` during the FreeSWITCH build. The pinned fix
preserves the bounded copy and zero padding, including the terminator, while
retaining runtime modules and compiler error checking.

| Stage | Observed cause and effect | Implemented control |
| --- | --- | --- |
| Distribution and APT | The original platform gate rejected Trixie. The optional SignalWire path named Bookworm and Trixie APT had no `libpcre3-dev` candidate. Forcing either source could mix incompatible packages. | Scope signed APT sources to the current suite and require a complete package download. Refuse the Bookworm SignalWire path on other systems. Build the verified, private PCRE 8.45 dependency on Trixie. |
| Preflight space | The target-size Trixie image supplied a 987 MiB `/tmp` tmpfs. Package and source staging competed with RAM. | Use disk-backed `/var/tmp`, test free space on the relevant filesystems and calculate workers from effective RAM and CPU count. |
| Switch compilation | A Trixie component build stopped at `-Werror=stringop-truncation` in the upstream test helper under GCC 14. Its container memory limit did not match the target VM. | Apply and verify the bounded-copy patch and preserve runtime modules. Measure the target-size guest build separately. |
| Switch source recovery | A container's Git fetch failed certificate verification and left an initialized repository with no `HEAD`. The original retry would skip the fetch when `.git` existed. | Retry the authenticated fetch when the repository has no commit. Verify the exact revision before applying source patches. |
| Release installation | The generated guide lost its bootstrap URL variable during unrestricted template substitution. `4379df8` failed in both guests at startup because it named the previous APT helper file. | Substitute only build metadata and verify the resulting guide. Use the shared APT helper and exercise the real unified entry in the fresh admission fixture. |
| Native login | The older setup wizard used email as the login and expected interactive web configuration. | Reserve `nexvary.com` for the unbound native owner, store a hashed random credential and gate one-time delivery on the controlling terminal. |

## 2026-12-10 local and VM evidence

The VM artifact was built with the release workflow at
`8f5d9ed98d5f4e2f36d289a1c9ad9259cc80ff8a`. The build verified 177 file
checksums. The exact private archive had SHA-256
`b444e2760a026fdc144691ebd7fac8087e6bf29e47f1c05c1775f6d828bf02bc`.
The generated private HTTPS bootstrap had SHA-256
`cc61e5de58c5ae05fef1e76aae9d13ebb0c454d5d9427c15a8be9792ccb8d6f5`.
Both artifacts are local and the application source was served through
an exact-commit local Git mirror. For publication, the GitHub asset URLs and
bootstrap bytes must be checked against their own approved digests.

| Environment | Reproduced result |
| --- | --- |
| Debian 12.15 and 13.8 QEMU guests | Both ran a Debian cloud-image kernel with systemd as PID 1, two vCPUs, 2 GiB configured RAM, 60 GiB disk and about 56 GiB initially free. The Debian 13 `/tmp` was a 987 MiB tmpfs. Both accepted the digest-checked bootstrap twice over private trusted HTTPS, rejected a test archive with a modified file and the correct outer digest, and retained the active wrapper. Both reached the native package stage and rejected a concurrent installation. The lab used SSH and a PTY. |
| Earlier Debian 13.8 VM candidate `3f7f335` | Rejected a bad archive digest and a concurrent installation. Completed dependency and PostgreSQL stages. Confirmed an online PostgreSQL 16 `main` cluster on port 5432 and active PHP-FPM, Redis and Nginx units. The build reported 2,020,520 KiB effective RAM and one compiler worker. The installation unit's observed peak before FreeSWITCH compilation was 1,724,616,704 bytes. The older run was paused during private PCRE compilation to leave resources for the newer guests. |
| Debian 12 and 13 containers | Exercised CLI parsing, pinned release acceptance and tampering, test DNS and APT failures, conflicts, stage failure/retry with injected faults, and the fresh installer lock. The Debian 12 unified fixture exercised inventory, upgrade delegation, repair, configuration rollback, and the FusionPBX preservation check. |
| Application containers | Pest ran `NativeOwnerInstallationTest`, `InstallTest`, `MfaSetupTest` and `PasswordResetTest`, with 38 tests and 252 assertions passing on PHP 8.3.37 and PostgreSQL 16 on port 5432. The same suite passed against PHP 8.4.28 and PostgreSQL 17. This includes reserved owner login without a mailbox, original password hash on resume, API/profile persistence, and refusal of automatic setup for managed or populated environments. The shell fixture separately checked unique generation, redaction and one-time terminal delivery. |
| PostgreSQL 16 and Nginx component checks | The Debian 13 PostgreSQL fixture passed seven cases, including repeat authentication, retention of known roles and data, and rejection of foreign database ownership. The Nginx fixture validated a local HTTPS response, stable reused and generated certificates, rejection of invalid certificate assets, and protected TLS backup paths. The separately isolated updater fixture validated signed update admission and downgrade rejection. |

The preceding artifact at `4379df8` failed at the unified entry on both VMs
because it sourced the renamed APT file via its former filename. The `8f5d9ed`
artifact corrected the file path and proceeded to the signed suite-specific
APT preflight on both guests.

The earlier native Trixie run installed PHP-FPM `8.3.37-3+debsuryorg13.1+1`,
PostgreSQL `16.16-1.pgdg13+1`, Redis `5:8.0.2-3+deb13u3`, Nginx
`1.26.3-3+deb13u12` and Node.js `22.24.0-1nodesource1`. This is evidence of the
scoped package plan and PostgreSQL cluster, before application TLS or calls.
In the Debian 13 container, the optional Certbot plan also resolved the signed
`4.0.0-2+deb13u1` package. Public ACME issuance remains open.
The Debian 12.15 guest's package stage selected PHP-FPM
`8.3.37-3+debsuryorg12.1+1`, PostgreSQL `16.16-1.pgdg12+1`, Redis
`5:7.0.15-1~deb12u10`, Nginx `1.22.1-9+deb12u12` and Node.js
`22.24.0-1nodesource1`. The observed package-stage unit peaks were
1,596,915,712 bytes on Bookworm and 1,737,080,832 bytes on Trixie in the
`8f5d9ed` guest runs. These observations precede the switch builds.
Both guests completed the dependencies and PostgreSQL stages and reported an
online PostgreSQL 16 cluster on port 5432. The switch build started at
19:50:43 UTC on Bookworm with 2,025,984 KiB effective RAM and at 19:50:59 UTC
on Trixie with 2,020,520 KiB effective RAM. Both selected one compiler worker.
The earlier guest runs were paused during the switch dependency builds after
the component run exposed the C90 issue in their patch. Unit peaks observed
by the pause were 1,601,187,840 bytes on Bookworm and 1,737,080,832 bytes on
Trixie. `/var/tmp` still had about 55 GiB free on each guest. These are
partial measurements, with no clean-install or finished-build claim.

`58ef1373e28d8e21626b8a7131d86c8d0d2f669b` removes the parallel option from
the upstream configure preparation and extracts the two verified audio
archives directly into the switch staging directory. Its local archive
SHA-256 `2fa487f18538ca9780a92b7b332a55050f0ad6b1bd35bf4bbe9f77b33d0bd583`
passed exact-artifact bootstrap and unified-wrapper dry-run in a container.
The switch staging fixture used the actual pinned audio archives and a
simulated compiled layout. It blocked publication for a modified archive and
extracted both original archives successfully. Frontend type checking and the
Vite build passed locally using Node 24. The build warned about runtime
background image paths and bundle size.
The `8f5d9ed` guest measurements apply to the corresponding earlier archive.

The checkout recovery fix at `7e7bf17a008316fa676585bc589814b542db5fab`
passed an interrupted-fetch fixture and a real retry from an initialized
repository without `HEAD` against pinned upstream `f24064f7`. GCC 14 compiled
the patched string helper with `-Werror=stringop-truncation`. Short, truncated
and one-byte destination cases passed. The exact `7e7bf17` archive passed
bootstrap twice and the unified-wrapper dry run in a container. Its archive
SHA-256 was `5967de89925beada0a3ba00c4e84adccad8dccd1115bc535faeebd9daa8bd8d7`.

The full Trixie component run then reached `mod_conference`, which compiles
its tests with `-Werror=declaration-after-statement`. The first bounded-copy
patch failed that check. `323c3fcf8f1c4f0ce3c780a7fa6af1dfb36b6121` confines
the declaration to a C90 block. A Debian 13.8 VM test reproduced the old
compiler error and built and ran the corrected helper using GCC 14 with both
warnings promoted to errors.

The same revision walks the installer process's systemd cgroup and parent
slices when choosing effective memory. With a real `MemoryMax=1G` on Debian
13.8, the original function reported 2,020,520 KiB. The corrected function
reported 1,048,576 KiB and fresh preflight refused to start.

The exact `323c3fc` archive passed bootstrap twice and the unified-wrapper
dry run in a container. Archive SHA-256
`7802e8849b846afd68a824b7d330121747ee5291f1e823ae8f601af33007d759` was verified.
Bash syntax, ShellCheck at error severity, the scoped package and owner
fixtures, and the tracked APP_KEY scan also passed.

With the C90 fix, the Trixie component build resumed from its intermediate
objects and completed compilation and staged publication. FreeSWITCH reported
`1.10.11-release` at `f24064f7c9`. The runtime occupied 84 MiB. The five
required modules `mod_sofia`, `mod_event_socket`, `mod_pgsql`, `mod_xml_cdr`
and `mod_loopback` had no missing dynamic dependencies. This was an isolated
container build with one compiler worker and a larger cgroup limit than the
VMs. The resumed build time is separate from a full clean 2 GiB build.

Before the branch push, GitHub returned HTTP 422 for the candidate commit
and HTTP 404 for `1.0.0-rc.323c3fc`. No approved official release or public bootstrap was
verified. PR #10 was still open, draft and unmerged at `a437686`.

Before installation on `cx.erthi.org`, complete the clean-install proof on
both suites, including the measured FreeSWITCH build, successful re-run,
post-reboot verification, first-owner login and an authenticated SIP call
with two-way RTP and its correlated application CDR. The exact domain-only
command uses the installer's self-signed TLS mode. A publicly trusted
certificate requires a separately qualified TLS mode and issuance setup.
The approved GitHub artifact and independent bootstrap digest remain required.
There was no production connection, deployment or DNS change.

## Exact candidate native acceptance rerun

The local worktree was clean at `03f4d07f925b9f2ae15b5ced3d37b84e567c4e73`.
Only documentation differs from the executable candidate
`323c3fcf8f1c4f0ce3c780a7fa6af1dfb36b6121`. The 6,584,260-byte rehearsal
archive `nexvary-cx-1.0.0-rc.323c3fc.tar.gz` was independently rechecked.

| Rehearsal file | SHA-256 |
| --- | --- |
| Archive | `7802e8849b846afd68a824b7d330121747ee5291f1e823ae8f601af33007d759` |
| Archive's `SHA256SUMS` | `4553e2a4baf1b713722188e898f6b4f7848105c7b5b82dafb50176226965e8ac` |
| HTTPS bootstrap for the private lab origin | `d2bcbc380961ca29530e5a952b89a6b79e5607503ff33e6f087000a65ad30591` |

The published Debian checksums matched both downloaded cloud images. The
Debian 13.8 run uses a new writable QCOW2 overlay over that verified base
image in QEMU TCG, with amd64, systemd as PID 1, two vCPUs, 2 GiB configured
RAM, and a 60 GiB virtual disk. At intake it reported 1,973 MiB of guest RAM,
1,713 MiB available, no swap, and about 56 GiB available on the root disk.

The 1 GiB limit came from the test invocation of `systemd-run -p MemoryMax=1G`.
It applies to the deliberate fault unit only. The exact installer rejected
that run before creating an installation checkpoint. The normal invocation
uses the same release and domain with no imposed unit cap. Its systemd
properties were `MemoryMax=infinity` and `EffectiveMemoryMax=2069008384` bytes,
and its cgroup reported `memory.max=max`. The candidate reads cgroup limits.

The Debian 13.8 guest downloaded the lab bootstrap over HTTPS and verified
its separately computed digest on both invocations. Both selected the exact
release. The installed wrapper SHA-256 was
`b0061d103bb3f0233dd0dbfc170e9a37011daed56899b3d94e3d75b8d26916b3`. A valid
outer digest wrapped a deliberately modified archive file, and bootstrap
rejected it without replacing the wrapper. A second installer invocation
received the active unified-operation lock rejection.

The clean Trixie install completed dependency setup and PostgreSQL 16. The
FreeSWITCH phase started at 20:24:05 UTC with one build worker and reported
FreeSWITCH 1.10.11 installed at 22:15:08 UTC. The phase consumed 6,687 seconds
through its readiness failure, including activation. The measured phase
cgroup peak was 1,670,512,640 bytes, and peak additional guest disk use was
391,024,640 bytes. The exact candidate built within the 2 GiB VM budget.

The exact `323c3fc` readiness check expired at 22:15:31 UTC. FreeSWITCH
logged that ESL opened on `127.0.0.1:8021` at 22:15:44 UTC, about 41 seconds
after systemd reported the service started. A retry of the original command
reused the switch installation and preserved its configuration checksum. It
also exposed that the bootstrap wrapper omitted `/usr/local/bin`: `fs_cli`
was installed, but the wrapper's readiness check skipped ESL authentication
and module checks. The follow-up patch keeps `/usr/local/bin` after the
system directories, uses a 90-second bounded ESL wait, aborts if the service
stops, and requires `fs_cli` for fresh native verification. Fixture checks
cover a 42-second startup, the timeout, and a missing CLI.

The verified branch was first published at
`03f4d07f925b9f2ae15b5ced3d37b84e567c4e73` to `installer/debian13-native`.
Gitleaks found no leaks in the tracked tree or the 15 newly published
commits. The candidate revision is now reachable through that branch. Its
release returned HTTP 404 before publication of the branch, and no release
was created by the branch push. PR #10 remained open and draft at `a437686`.
The lab bootstrap points at a private fixture. The release owner must approve
and publish the exact pinned revision and assets and provide an independent
trusted bootstrap digest or verified attestation before the official download
path can be exercised.

### Native HTTPS and IPv4 SIP recovery

The ESL correction was published at
`16557fbe85a3da3328d6214e83e368ef000e36c8`. The branch ref was verified with
`git ls-remote`. GitHub resolved the original `323c3fc` commit, but its release
assets remained unavailable. The local `16557fb` archive verified 177 file
checksums and had SHA-256
`526e89f0ba11a0f4691452f8a4604f3c1f01c7f6dae830c0398f72a274eaa678`. Bootstrap
twice and the wrapper dry run were exercised with that archive in a container.

The original Debian 13.8 retry completed application deployment and
migrations, then failed rendering CDR configuration. Laravel recorded a
permission error opening the CDR lock under the root-only preflight `TMPDIR`.
A retry from the web checkpoint no longer inherited that temporary path. It
used a private lab-only bootstrap with the wrapper `PATH` correction and the
unchanged `323c3fc` archive. Nginx, local HTTPS and CDR configuration then
completed. This confirmed the stage could resume; the original archive's
clean installation remained failed. CDR staging now uses a private directory
under `/var/tmp` reachable by the application account and passes that directory
as its process-local `TMPDIR`.

The final verification on that retry found that the IPv4 `internal` Sofia
profile had never opened. FreeSWITCH logged `Bad WSS.PEM certificate` when
starting that profile. ESL and `mod_sofia` responded, and the application
health endpoint, migrated PostgreSQL database, PHP-FPM, Redis, Nginx, queue
and scheduler passed their checks. The fresh native configuration now leaves
the upstream sample WS and WSS bindings disabled. Those bindings have no
managed SIP certificate in this install path. The HTTPS web application and
the ordinary IPv4 SIP transports have separate listeners.

The Trixie guest reproduced the original CDR render failure with a private
build `TMPDIR` and completed the same CDR function with the staging fix. A
controlled restart with the new Sofia defaults opened ESL in 27 seconds,
authenticated ESL, confirmed both modules and brought IPv4 UDP and TCP SIP
up on port 5060. These targeted checks reused the VM's compiled switch and
application. The isolated fixtures passed Bash syntax, ShellCheck at error
severity, fresh admission and staged retry, the scoped preflight plan, and
standalone SIP profile and ownership checks. The CDR fixture failed at the
expected render error with the previous implementation.

The native CDR and Sofia fixes were published and verified on the branch at
`adcc4ba9e836618d311e235d4d105afddf639386`. The local package for that commit
verified all 177 covered files. Its pinned-commit fixture passed seven
checks. The unified operation fixture passed inventory, admission,
delegation, repair and rollback. A separate fresh container passed bootstrap
twice and validated the unified install dry run against the exact archive.

| Local verification artifact for `adcc4ba` | SHA-256 |
| --- | --- |
| Release archive | `85225f4823f0ed0c4ab0d349a0d1d475fdfacdd1b4ec4e7935e33f3b4c067a4a` |
| Archive's `SHA256SUMS` | `8833b47f383cfb26dedb456dcf5777da9490dba1d58cf17430248db598916231` |
| Private HTTPS bootstrap | `eab42ab8dcc6b1954ce1c222fb420f17003bf3ed9521350033b5fba1902d15ec` |

Retrieved the generator and template from GitHub by full `adcc4ba` commit
ID, matched them to the tracked files and reproduced the local bootstrap
byte for byte. GitHub had no release for either `323c3fc` or `adcc4ba`.
Publication still requires the release owner's approval and a trusted
bootstrap digest or attestation for the actual GitHub asset.

On Trixie, a subsequent retry of the same `323c3fc` archive from its final
checkpoint exited zero after the lab wrapper and generated Sofia profile
changes described above. The owner reached MFA over local HTTPS with the
original pre-failure credential. The lab PTY recorded one redacted delivery
after verification, and the journal and installer/application logs did not
contain that credential. Running the original install command again
retained the one owner record and its exact password hash with no pending
delivery. These checks qualify the recovered installation only.

The recovered Trixie guest rebooted and reported a different boot ID.
Nginx, PHP-FPM, PostgreSQL 16, Redis, FreeSWITCH, the queue and scheduler were
active, and migrations, ESL, the IPv4 Sofia profile and HTTPS health passed
diagnostics. The owner signed in again, completed MFA and retained the
fixed `nexvary.com` identity and null email after a profile update and an
attempted API update. The private logs were scanned again without revealing
the credential.

Two synthetic extensions registered through SIP Digest after the reboot.
They answered separate SIP legs bridged by FreeSWITCH. The inbound/outbound
RTP packet counters increased by 147/147 and 152/151 on the two legs. The
application stored a billable CDR for switch UUID
`ece417f5-90a6-4255-bf89-6247e98f98ab` with tenant `ci-tenant-a` and seven
billable seconds. This was an actual isolated native call through the
recovered stack. Clean-install qualification requires another run from a
blank guest with the published code fixes packaged into one pinned archive.

The Debian 12.15 Bookworm run uses the same QEMU TCG, two vCPUs, 2 GiB and
60 GiB as Trixie. Its initial install process used the corrected wrapper
with the exact `323c3fc` archive. Repeated the original digest-pinned private
bootstrap twice on the guest during installation and obtained the same
`b0061d103bb3f0233dd0dbfc170e9a37011daed56899b3d94e3d75b8d26916b3` wrapper
checksum both times. The guest rejected a modified archived file with a
valid outer checksum, the concurrent install and the deliberate 1 GiB unit.
Bookworm completed the signed package plan and PostgreSQL 16. FreeSWITCH
source compilation began with one worker and 2,025,984 KiB effective RAM.
The complete build measurement and native acceptance are still pending.

### Clean Trixie admission for the fixed archive

A new writable overlay on the verified Debian 13.8 cloud image booted with
the same QEMU TCG, two vCPUs, 2 GiB and 60 GiB. It reported 1,973 MiB guest
RAM, 1,717 MiB initially available and no swap. The exact `adcc4ba` private
HTTPS bootstrap and archive were revalidated twice during the installation.
Both runs kept the wrapper checksum
`234fa0eac6224f53df96b5d766edbe782a8c4f5627a798edaca8d95918f31704`. The guest
rejected the valid-outer-digest archive containing a modified file, refused
a concurrent installer, and rejected the intentional 1 GiB systemd unit.
The ongoing normal unit reported `MemoryMax=infinity` and
`EffectiveMemoryMax=2069012480` bytes. Its full install, reboot and call
remain separate from the recovered `323c3fc` run above.

### Checkpoint before the fixed archive finished, 2026-12-11 UTC

| Gate | Debian 13.8 `323c3fc`, with recovery | Debian 13.8 `adcc4ba`, fresh | Debian 12.15 `323c3fc` archive |
| --- | --- | --- | --- |
| Pinned bootstrap twice, tampering and lock | Exercised on the original archive | Exercised on the fixed archive | Exercised on the original archive |
| APT, PostgreSQL 16 and FreeSWITCH source build | Completed in the clean VM, then failed the original ESL wait | APT and PostgreSQL completed, source build began with one worker and 2,020,520 KiB effective RAM | APT and PostgreSQL completed, source build is in progress |
| Native application, TLS, reboot and owner | Exercised after the wrapper and Sofia recovery | Pending completed source build | Pending completed source build |
| Registration, bridged RTP and tenant CDR | Exercised after reboot on the recovered VM | Pending | Pending |
| Official GitHub release bootstrap | Blocked on approved release assets and independent bootstrap verification | Blocked on approved release assets and independent bootstrap verification | Blocked on approved release assets and independent bootstrap verification |

Both active VM runs have guest-side build telemetry and an isolated watcher
that starts the post-install checks if the installer exits successfully. The
official version remains **BLOCKED**. Recovered Trixie evidence applies to
the recorded lab interventions and the specified archive, and the clean
results must come from the new runs.

### Clean Debian 13.8 result and Debian 12.15 rerun

The existing `adcc4ba9e836618d311e235d4d105afddf639386` Trixie run completed
from its new overlay with archive SHA-256
`85225f4823f0ed0c4ab0d349a0d1d475fdfacdd1b4ec4e7935e33f3b4c067a4a`.
The installer exited zero at 02:39:29 UTC on December 11 without a manual
recovery or mid-run package change. The isolated lab origin and exact-commit
mirror supplied the bootstrap, archive and application source. FreeSWITCH
1.10.11 built and passed readiness in 8,303 seconds from phase entry. The
phase cgroup peak was 1,656,238,080 bytes and peak additional guest disk use
was 497,266,688 bytes. The entire installer unit peaked at 1,716,658,176
bytes. ESL bound, authenticated and passed the IPv4 Sofia readiness check.

PHP-FPM 8.3, PostgreSQL 16 with application connectivity and migrations,
Redis, Nginx HTTPS, FreeSWITCH, the queue and the scheduler passed before and
after a verified guest reboot. The exact generated owner credential reached
MFA over trusted local HTTPS and was delivered once after verification. The
installer and application logs did not contain it. Rerunning the install
command preserved one owner and the same password hash. The owner completed
MFA after reboot and retained `nexvary.com` through profile and API changes.

After reboot, SIP Digest registration and a bridged call recorded RTP
increases of 122/121 and 124/124 packets on its two legs and stored UUID
`ecdd525e-4580-4bad-9942-44361d4e369c` for `ci-tenant-a` with five billable
seconds. A second verification used the same two extension numbers in two
tenants. Tenant A credentials received SIP 403 on tenant B's registration.
Both tenants' own credentials registered and each call had two-way RTP on
both legs. The switch UUID matched a single CDR in each correct tenant with
seven billable seconds: `10c9febd-8853-4571-8f85-22243126252b` for tenant A,
and `f69d38bb-3385-472a-9926-b1268987e57e` for tenant B.

The existing Debian 12.15 run completed the `323c3fc` FreeSWITCH build at
01:53:06 UTC after a 7,830.5-second build and service phase. The sampled
cgroup peak was 1,600,589,824 bytes and additional guest disk use peaked at
486,256,640 bytes. The phase ended with the original 20-second ESL timeout
at 01:53:30. ESL bound at 01:53:52, after the installer had already failed.
The switch also logged the same `Bad WSS.PEM certificate` while creating the
IPv4 Sofia profile. The failed guest and evidence were retained. A fresh
Debian 12.15 overlay with the same two vCPUs, 2 GiB RAM and 60 GiB disk now
rehearses the same fixed `adcc4ba` archive that passed the Trixie lab.

The clean Bookworm `adcc4ba` VM reported 1,978 MiB guest RAM and 1,771 MiB
initially available with no swap. It verified the private bootstrap digest,
archive manifest and pinned revision twice before starting the installer.
The two suites preserved the active wrapper through four distinct rejection
cases: a changed file with a valid outer checksum, an incorrect archive
digest, an overlapping bootstrap and an overlapping install. The Bookworm
guest also rejected the deliberately capped 1 GiB unit without a checkpoint.
The fixed Bookworm run completed the signed dependency stage at 04:13:47
UTC. Its PostgreSQL 16 `main` cluster was online on port 5432 before the
FreeSWITCH build started at 04:14:02 UTC. One worker was selected at 2,025,984
KiB effective RAM. Both guest-side measurements are active. To keep host
disk headroom, the offline recovered Trixie overlay was compressed. Its
compressed copy passed `qemu-img check` and virtual-disk equality verification
before it was put in place. The active Bookworm overlay and archive were
untouched by that operation.

The hosted multi-Linux installer matrix passed on branch head `428de0c`.
It includes component and container checks, and the clean VM evidence
above qualifies only its pinned package. [Installer CI run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48709041313)

The owner, tenant isolation and FreeSWITCH CDR feature files also passed on
the exact `adcc4ba` application source with 19 tests and 169 assertions in
a PHP 8.4.28/PostgreSQL 17.12 disposable container. The initial fixture lacked
a writable Laravel view cache and a test `.env`, yielding two Inertia
failures and fixture warnings. The corrected fixture passed with warnings
treated as failures. The native VMs have their own PHP 8.3/PostgreSQL 16
runtime evidence.

### Publisher review, pending approval

GitHub provided both bootstrap source files at the full `adcc4ba` commit,
and a fresh Git fetch by that SHA resolved it over the official GitHub Git
endpoint. A local publisher bundle pairs the actual `adcc4ba` archive with
a separate bootstrap pinned to its proposed GitHub Release asset URL under
tag `1.0.0-rc.adcc4ba`. The SHA-256 of those exact bootstrap bytes is
`3aeae8dab22806a42aa8d0cc945adeeb79cccbcbb8108bb57c7305e55f9c2940`.
The publisher review also holds the archive digest and an independently
reviewable copy of the internal file manifest. An offline fixture ran the
proposed first command twice using the exact asset bytes and rejected a
changed bootstrap before activation. It exercised the second command as a
dry run. The native lab ran the actual install command with the private
origin. A separate fetch on the Debian 13.8 guest used the official public
GitHub Git endpoint without the lab mirror and fetched the exact `adcc4ba`
commit. Gitleaks reported no findings in the unpacked archive. GitHub
returned HTTP 404 for the proposed release. Publishing the
pinned assets, distributing the separately approved bootstrap digest and
repeating the two commands against the official download remain required.

### Clean native acceptance result for both Debian suites

The fixed Debian 12.15 guest completed its first attempt with an exit status
of zero at 06:38:12 UTC on December 11, without operator recovery or a change
to the installer input. The exact archive and bootstrap were the ones listed
for `adcc4ba` above. The build installed FreeSWITCH 1.10.11 and moved through
authenticated ESL, verified modules, application migrations, local HTTPS and
services. FreeSWITCH readiness completed 8,085.8 seconds after the phase
started. The sampled cgroup peak was 1,588,310,016 bytes and peak additional
guest disk usage was 498,049,024 bytes. The Bookworm kernel did not expose a
resettable cgroup peak counter, so the memory figure is a sampled peak.

| Check | Debian 12.15 Bookworm | Debian 13.8 Trixie |
| --- | --- | --- |
| Clean QEMU guest | amd64, systemd, 2 vCPUs, 2 GiB, 60 GiB, no swap | amd64, systemd, 2 vCPUs, 2 GiB, 60 GiB, no swap |
| Bootstrap and admission | Exact bootstrap twice, incorrect digest, modified file, both locks and 1 GiB fault | Same |
| Clean install and services | First attempt, FreeSWITCH 1.10.11, PHP-FPM 8.3.37, PostgreSQL 16.16, Redis 7.0.15, Nginx 1.22.1, queue and scheduler | First attempt, FreeSWITCH 1.10.11, PHP-FPM 8.3.37, PostgreSQL 16.16, Redis 8.0.2, Nginx 1.26.3, queue and scheduler |
| HTTPS, database and real reboot | Trusted local TLS, migrations and authenticated ESL recovered after boot and passed diagnostics | Same |
| Initial owner | `nexvary.com` logged in over HTTPS, enrolled MFA and resisted profile/API identity changes. Delivery once, no plaintext in checked logs, same hash after repeat install. | Same, with a different generated credential. A restricted comparison disclosed neither password nor fingerprint. |
| SIP, RTP and tenant ownership | Both extensions registered and the first two-leg call increased incoming/outgoing RTP by 133/133 and 131/131 packets. Its CDR matched `a254f76b-ac54-45f3-b208-65b295bb708a` in `ci-tenant-a`, with seven billable seconds. | First call increased 122/121 and 124/124 packets and matched `ecdd525e-4580-4bad-9942-44361d4e369c` in `ci-tenant-a`, with five billable seconds. |

The Bookworm follow-up rejected a registration using tenant A's credentials
against the same extension number in tenant B with SIP 403. Both tenants
registered using their own credentials and bridged real two-leg calls with
positive incoming and outgoing RTP deltas. Their switch UUIDs matched single
application CDRs: `78e0095c-801d-43e7-aadd-1e91e3a77287` in `ci-tenant-a`
with six billable seconds, and `f9bf63ca-b710-44a5-9e35-25cffec99bbb` in
`ci-tenant-b` with seven. This parallels the Trixie tenant-isolation evidence.

Both clean runs qualify the same installer archive and exact application
revision with the private lab download and Git mirror. The earlier `323c3fc`
Trixie result required recovery and the `323c3fc` Bookworm run failed the ESL
deadline. The public two-command gate still requires the owner-approved
GitHub release assets and actual official HTTPS download verification. The
local self-signed TLS checks do not qualify public ACME or production.

## Public candidate ad78a00 and the cx admission gate

The previous `1.0.0-rc.adcc4ba` later passed public asset verification and
an isolated Debian 12.15 install that resumed after a lab proxy correction.
That rehearsal also passed reboot, owner, local SIP, two-way RTP and CDR.
The newer candidate is pinned to
`ad78a00a8abe1b584c5e8048c388023ab8bcf653`, with the SignalWire form fix from
`ab60055` and the shell lint and PHP dependency fixes on
`feature/release-1.0.0`. [Earlier prerelease](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.adcc4ba)

The hosted bundle produced the candidate archive at that exact commit.
The external archive digest, manifest version, commit and tree,
`installer/RELEASE`, and all 177 entries in the internal `SHA256SUMS`
passed independent verification. The redacted archive scan found no
secrets. All four published assets were fetched without GitHub
authentication from the native lab and returned HTTP 200. The prerelease
tag points to the pinned commit and `cx-managed-3016b55` remained latest.
[Bundle verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48854944805)
· [Published assets](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.ad78a00)

| Public asset | SHA-256 verified from the downloaded bytes |
| --- | --- |
| `nexvary-cx-1.0.0-rc.ad78a00.tar.gz` | `66f1716b2927b1def0d09d2ffc95ad83f98e897eb81909191ce28234602adbcf` |
| `nexvary-cx-1.0.0-rc.ad78a00.tar.gz.sha256` | `b54e3d56b10c4992351b738de734b058fc2d58f2177cb66b03761919aa61625c` |
| `bootstrap-ad78a00.sh` | `297eb7152a4d6a08071061130a14e22e0af253770d82eb88d423c996cad9c67b` |
| `bootstrap-ad78a00.sh.sha256` | `47ff5fb7297364ce0cc71f802ee40c5164d554ad0daca1c0cdc2394ebbe01666` |

The public bootstrap ran twice on a clean Debian 13.8 amd64 QEMU guest with
systemd, two vCPUs, 2 GiB RAM and a 60 GiB virtual disk. Both runs activated
identical wrappers for the pinned release. The invalid expected digest
and modified bootstrap failed verification before execution. A run with the
bootstrap lock already held failed without activating a wrapper. The
internal file checksums and cached archive digest matched after both runs.
The guest used the lab's HTTPS egress proxy. No full application installation
of this candidate was performed in that guest.

Hosted CI passed the application and frontend suites, Composer audit,
secret scan and the installer matrix. Browser QA exercised synthetic gateway
validation, disabled creation, edit, reload, credential redaction and
tenant isolation. The separate hosted FreeSWITCH job passed the isolated
internal call. Public carrier registration and calls, externally trusted
production TLS, the production owner account, and production persistence
after reboot await a host installation and acceptance.
[Installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48854950147)
· [Secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48854944900)
· [Installation and visual QA](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48854955671)

### Production admission

From the connected Windows device, DNS resolved `cx.erthi.org` to
`13.39.252.158`. Public HTTP returned 200 and a direct HTTPS connection
failed. The AWS CLI session was expired and the browser terminal could
not be controlled from this session. The host's current service inventory,
APT simulation, firewall rules and recovery point remain unverified.
There was no new AWS snapshot, production SSH session, package change,
DNS change, or external SIP call.

The owner-reported Nginx and PostgreSQL listeners were reproduced as an
isolated input to the candidate's admission check. It refused the attempt
with `Conflicting listener(s), protocol and port: tcp 5432, tcp 80`.
Its fresh mode also checks for existing service configuration directories
and service accounts. Stopping listeners alone would leave those checks
in place. The Certbot path requires an explicitly supplied registration
email and successful public HTTP validation.

Production remains **BLOCKED** by the missing verified host inventory and
recovery point, and by the conflict between the reported preinstalled
services and the candidate's fresh-host contract. The owner directed
that no AWS snapshot be created. Stable `1.0.0` and production installation
commands remain gated on production acceptance, including authorized
inbound and outbound provider calls with two-way RTP and matched CDRs.

## Debian base-profile admission

The remote `feature/release-1.0.0` started this review at
`ab32403d13355936c3a0997900af1407e0fb2aef`. The restored development log and
executable mode `100755` of `install-cx.sh` were verified. Native admission
tests used the GitHub Actions archive for
`ecd2353e2b68d713ab6c5f140cd0fa8b9281b1c4`, whose SHA-256 was
`8bb1537ad603cbe80b494ab71a4f283ddb9b77c3e843903fbd0b612415970266`.
The follow-up `e2e4d9e5312252dcbd3710d8f49e3edbe2f398d6` hardens bootstrap
APT preparation and keeps the tested native admission scripts and suite
byte-identical. [Admission commit](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/ecd2353e2b68d713ab6c5f140cd0fa8b9281b1c4)
[Bootstrap commit](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/e2e4d9e5312252dcbd3710d8f49e3edbe2f398d6)

The isolated systems were amd64 Debian QEMU guests with systemd, two vCPUs,
2 GiB of configured RAM and 60 GiB virtual disks. The guests ran Nginx, PHP-FPM,
PostgreSQL and Redis installed from the signed repositories for each suite.

| Guest | Nginx | PHP-FPM | PostgreSQL | Redis |
| --- | --- | --- | --- | --- |
| Debian 13.8 | 1.26.3 | 8.3.37 | 16.16 | 8.0.2 |
| Debian 12.15 | 1.22.1 | 8.3.37 | 16.16 | 7.0.15 |

`test-debian-base-native.sh` completed on both guests. It admitted the stock
stack, refused the default and inherited-profile attempts on occupied ports,
and rejected a custom Nginx site, extra PHP-FPM pool, PBX marker, changed
PostgreSQL parameter and HBA rules, additional role, table and database, and
a Redis key. It exercised an actual PostgreSQL listener started on `*`, verified
confinement to `127.0.0.1` and `::1`, and compared the original configuration
with the root-owned `0600` recovery copy. The retry preserved the copy and the
PostgreSQL process. The workspace memory limit terminated the first exact
Trixie run. The rerun from the downloaded archive exited zero.

A signed APT simulation on Trixie reported 222 proposed new packages and zero
upgrades or removals. The supplementary Bookworm APT simulation stopped at
archive-key retrieval when the lab network proxy was unreachable. The CX
installer's APT plan was left unapplied.

The final bundle's wrapper accepted the explicit profile on Trixie with empty,
inactive Redis and reached the expected failure for an intentionally unresolved
lab name. On Bookworm it passed admission and reached the missing Git
prerequisite. With the profile supplied only in the environment, the wrapper
refused the occupied ports on both guests. The package database checksum and
absence of installer progress were verified after both checks on each guest.

The candidate archive `nexvary-cx-1.0.0-rc.e2e4d9e.tar.gz` was downloaded from
GitHub Actions and verified against SHA-256
`4dc7a65010b82c78c97e3bffa19cc2837efc778b5a2ea9b1b0195d371448be21`.
The Actions ZIP digest, manifest version, Git tree, full commit in `installer/RELEASE`,
all 179 internal checksums and the executable wrapper were verified. The stored
installer code and tests were compared with the Git blobs. Gitleaks found no
secrets in the expanded archive. A Debian 13.8 container ran the exact archive
bootstrap twice using a local fixture, exercised the unified installer and ran
the Trixie package-plan tests. Separate bootstrap tests exercised the lock,
tamper refusal, and APT rejection before any unsafe plan could apply. These
are container and artifact checks.
[Release bundle verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48866723027)
[Download the tested Actions artifact](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48866723027/artifacts/16563684751)

CI, Composer security audit, secret scanning, the Linux installer matrix and
release archive verification passed for `e2e4d9e`. Early CI attempts hit Docker
Hub image authorization timeouts. Affected hosted jobs were retried. The
completed runs exercised the tests after the images became available.
[CI and security audit](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48866716648)
[Installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48866718346)
[Secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48866716600)

`cx.erthi.org` resolved to `13.39.252.158` and returned HTTP 200 from an
external probe. A public HTTPS connection failed. The authorized AWS CLI session
was expired and the production terminal was unavailable in this session. The
running host inventory, actual PostgreSQL binding and production admission remain
unverified. The installer was never run on `cx`. AWS, DNS, production services,
configurations and packages were left untouched. No AWS snapshot, AMI, S3 copy
or other backup resource was created.

Full native application installation and production qualification remain
**BLOCKED** pending full acceptance of this candidate, read-only host admission
and validation of the final GitHub Release distribution. This archive is an
Actions artifact. No release or final production commands were issued.

## Public base-profile rehearsal at `3a16dec`

GitHub Actions built the archive from `3a16decf6a8044c45d12191536f565482bd17df1`.
The ZIP digest, archive SHA-256, exact `installer/RELEASE`, Git tree, all 179
file checksums and the executable wrapper passed verification. The packaged
installer files match their Git blobs. CI, the security audit and secret
scanning passed for this source revision. The installer matrix result from
`e2e4d9e` still applies to the identical installer code.
[Build and archive verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48875840639)
[CI and security audit](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48867891525)
[Secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48867891609)

The four checked assets were published under `1.0.0-rc.3a16dec` as a prerelease.
The tag resolves to the source commit and the latest release remained
`cx-managed-3016b55`.

| Asset | SHA-256 |
| --- | --- |
| `nexvary-cx-1.0.0-rc.3a16dec.tar.gz` | `eae1d5848917fc8668800271a3dac8330434db1945b42cc2d73ec1ada1affcc1` |
| `nexvary-cx-1.0.0-rc.3a16dec.tar.gz.sha256` | `131dfef7f246a6cbd42ee9ed2109613032f9dd79b5f4b75cc22de89572355ba0` |
| `bootstrap-3a16dec.sh` | `1292b5827642cb159ce631c060edfcd3e3d9789d08e0c4633c791466710a499c` |
| `bootstrap-3a16dec.sh.sha256` | `93f3843f007f94c6d1b75d05a2ab32d847475abd5d980a6339a979260a3506c0` |

An isolated amd64 Debian 13.8 systemd guest with two vCPUs, 2 GiB of RAM and
a 60 GiB virtual disk received HTTP 200 for the release page and all four
public assets. It matched their bytes and rejected a wrong bootstrap digest,
modified bootstrap bytes and a concurrent bootstrap. Two normal bootstrap
runs retained a byte-identical wrapper and verified the pinned archive and
its internal files. The guest used a disposable overlay of the previous
stock-service fixture. The earlier bootstrap and an empty Redis persistence
file from that fixture were kept separately inside the overlay. No CX
application was present when the rehearsal began.
[Public prerelease and assets](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.3a16dec)

The first full-install attempt stopped before package installation because
root's `sudo` stripped the configured lab proxy variables. With a lab-only
sudoers rule to preserve those variables, the public GitHub source fetch,
signed APT preflight, dependencies and PostgreSQL installation completed.
The unchanged installer then started building FreeSWITCH 1.10.11 with one
worker on the 2 GiB guest. A full-install result requires the remaining
stages and post-reboot checks to finish.

The Windows device resolved `cx.erthi.org` to `13.39.252.158` and received
HTTP 200. Connection to TCP 443 failed. Read-only SSH could not authenticate
without interaction, and the AWS CLI session had expired. The production OS,
resources, service inventory, bindings and application state remain unchecked
from inside the host. No installer, service or configuration changes were
made on `cx`. No AWS or DNS resources were created or changed.

The owner deferred the gateway and external carrier tests to a separate
manual run after installation. No external call or provider credential was
used in this rehearsal. Public stable `1.0.0` and production install commands
remain gated.

### Full installation through the saved checkpoint

The signed APT dependency stage installed 222 new packages with zero upgrades
or removals. The installed Nginx, PHP-FPM, PostgreSQL and Redis package versions
matched the starting inventory. PostgreSQL listened on `127.0.0.1:5432` and
`[::1]:5432`, with a root-owned `0600` copy of the preceding configuration.
FreeSWITCH 1.10.11 built from source. Its service, authenticated ESL on
`127.0.0.1:8021`, `mod_sofia` and `mod_event_socket` passed installer checks.

The process stopped at checkpoint 4 when `npm ci` rejected the lab egress
proxy's certificate with `SELF_SIGNED_CERT_IN_CHAIN`. The system trusted the
proxy and Node used a separate trust store. The lab retry set
`NODE_EXTRA_CA_CERTS` to the system CA bundle and preserved it through lab
`sudo`. A registry request as the application user passed with `strict-ssl`
still enabled. The same verified public bootstrap archive and CLI options
then resumed from checkpoint 4. The installer built the frontend, ran the
migrations, configured Nginx and workers, and exited zero after verification.
No installer code or package bytes changed between these runs.

The HTTPS rehearsal used `--https=existing-cert` with an isolated CA and test
hostname. A strict Python client caught a missing key-usage extension on the
first lab CA. The lab CA and leaf certificate were reissued with the required
extensions. Strict hostname and chain verification then passed with TLS 1.3.
The generated `nexvary.com` password authenticated to the MFA step over that
connection. The restricted terminal capture counted one delivery after
verification and found no plaintext credential in the checked journals or
application and installer logs. A repeat of the same install command exited
zero without delivering a password and kept the same owner password hash.

After a guest reboot and a changed boot ID, `nexvary --verify` passed for
the same installed revision. Nginx, PHP-FPM, PostgreSQL, Redis, FreeSWITCH,
the queue worker and the scheduler timer were active. HTTPS health, the PHP
socket, PostgreSQL connection and migrations, authenticated ESL and internal
Sofia passed. The owner completed MFA and opened the dashboard over verified
HTTPS. Profile and API checks preserved `nexvary.com`, and the post-reboot
log scan found no plaintext owner password. This proves the lab CA and
existing-certificate path. Public ACME issuance for `cx.erthi.org` remains
outside this result.

### Internal voice after reboot

SIPp registered two synthetic extensions (`1001` and `1002`) using SIP Digest
against the installed FreeSWITCH. A bridged lab call increased inbound and
outbound RTP counters on both legs by 133/135 and 143/140 packets. The
application stored a billable CDR for the matching switch UUID and synthetic
tenant `ci-tenant-a`, with seven billable seconds. Gateway configuration and
external carrier/media tests stayed deferred at the owner's direction. This
qualifies the resumed installation and internal voice path on the isolated
guest. Production admission, the deferred tests and stable publication
remain open.

## Debian 13.8 PHP extension admission at f6b3d8b

The operator's production probe on the preceding RC reported template
mismatches for igbinary.ini and redis.ini. The diagnostic omitted both
from the expected conf.d set after template lookup failed. That result
alone cannot establish customization or file integrity on the host.

On an isolated Debian 13.8 amd64 systemd VM (2 vCPUs, 2 GiB RAM, 60 GiB
virtual disk), the signed Sury Trixie index and package digests verified.
Installing php8.3-igbinary 3.2.16-8+debsuryorg13.1+1 and php8.3-redis
6.3.0-5+debsuryorg13.1+1 alongside PHP-FPM 8.3.37-4 reproduced the
rejection with both conffiles intact. The packages register these files
directly under /etc/php/8.3/mods-available. The preceding installer only
searched for templates under /usr/share.

Commit `f6b3d8bed448ba94b027aeb907b7232bc3e156a1` checks the corresponding
installed package and its recorded digest for these two direct files and
retains the ownership, mode, link and priority requirements. The isolated
`installer/tests/test-debian-base-php.sh` accepted both stock files and
rejected edits to either, a group-writable redis.ini and priority 20
instead of 25 for Redis. The VM had an empty Redis persistence file from
an earlier lab shutdown. After verifying zero keys, the lab fixture kept
it separately and used inactive Redis and an empty data directory to match
the reported baseline. Production Redis was untouched.

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48948390442),
[secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48948390420)
and [bundle verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48948390673)
passed. The [prerelease](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.f6b3d8b)
and its four assets returned HTTP 200 on the guest. Downloaded SHA-256 values
matched the reviewed files.

    26d7b901c461d4ba6f69bbf64bc680f6066ed46f199b0d32de1cc03975c743c1  nexvary-cx-1.0.0-rc.f6b3d8b.tar.gz
    97b4c46ac9614f7166b0855403e0ed6ebb21eab67d18def3073f25e4c9fcdb9f  bootstrap-f6b3d8b.sh
    c44db56b483df9b122d521d4e2de3b621af3538f00fd2217aa0a486687ce6247  nexvary-cx-1.0.0-rc.f6b3d8b.tar.gz.sha256
    870c2974c4cb2b4459841080c426a0f309f1598d1799021a0b2b4a6b09d5b368  bootstrap-f6b3d8b.sh.sha256

The manifest commit and tree, installer/RELEASE, 180 internal checksums and
all tracked installer files matched the source. The lab rejected a bad
digest, changed bootstrap and held lock. Two public bootstrap runs produced
the same wrapper and pinned revision.
The inherited profile was refused on occupied ports 80 and 5432. An
explicit debian-base selection with Certbot arguments passed service
admission, then stopped as intended at the deliberately unresolvable lab
domain. The package database hash stayed unchanged and no installer
checkpoint was created. A standalone read-only check of the public
archive on the guest returned layout=fresh and debian_base=PASS.

This is targeted qualification of the changed admission path. The full
application, reboot, login and internal voice rehearsal above belongs to
3a16dec. Production admission on the new archive and public ACME issuance
remain unverified. External calls are deferred to the operator.

## Debian 13.8 local Composer admission at 66fd30e

The operator's read-only probe reached the local Composer gate on f6b3d8b
after the base service checks. The executable matched the official
[Composer 2.11.2](https://getcomposer.org/download/2.11.2/composer.phar.sha256sum)
download by SHA-256 and size (3,815,650 bytes). The local directories and
single-link regular file were root-owned with mode 0755. The old gate
rejected this fixture and even the pinned 2.11.4 on a fresh attempt.

An isolated Debian 13.8 amd64 systemd guest with two vCPUs, 2 GiB RAM and
a 60 GiB virtual disk reproduced the refusal. For the explicit debian-base
profile, [66fd30e](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/66fd30e303a682fe5d79cbc561743165aed9923e)
preserves reviewed official 2.11.2 and 2.11.4 files. The installer keeps
its verified 2.11.4 PHAR in private checkpoint storage and verifies the
staged copy before invoking PHP 8.3 as the application user. Strict
profile selection stays unchanged.

The guest passed fresh and step-one conflict checks. The disposable
Composer test used a private mount and an offline sample project with
the Debian web user. Its autoload hook reported Composer 2.11.4 after
the preflight directory had been removed. Repeated dependency setup
preserved the existing file's bytes, inode, permissions and modification
time. The test rejected modified bytes, an unsafe owner or mode, a second
hard link, a symlink and a tampered private PHAR. The last case produced
the expected verification error.

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48949770579),
[secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48949770550)
and the [release build](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48949770552)
passed for `66fd30e303a682fe5d79cbc561743165aed9923e`. All tracked installer
files matched that commit. The manifest, tree, installer/RELEASE and 181
archive checksums passed verification.

The VM downloaded the [prerelease](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/1.0.0-rc.66fd30e)
assets without GitHub credentials. The page and all four files returned
HTTP 200. The measured SHA-256 values were

    b1777b3777efaf34b4a631075242774b70d4935d028497a0d9e9247259dc23af  nexvary-cx-1.0.0-rc.66fd30e.tar.gz
    6bba5accd6ec807837c09613288783d7a2111316d3de763c260dd0671359d20b  bootstrap-66fd30e.sh
    778812a410f236a58cdacc3cd0aa5fe16236643b4120e5e346b99b5e8e522615  nexvary-cx-1.0.0-rc.66fd30e.tar.gz.sha256
    52a37eb1eeed5f808848f78633d874bdea8d32dd82cd8f92b49dc9a5faf5a6bf  bootstrap-66fd30e.sh.sha256

The guest rejected a modified bootstrap, a bad digest and a held lock.
Two bootstrap runs resolved the same revision and wrapper. The proposed
single-line bootstrap command also passed. An inherited profile still
failed on the occupied ports. Explicit debian-base and Certbot arguments
reached the expected DNS refusal for a deliberately unresolved test name.
The package database hash did not change and no checkpoint was created.

The separately downloaded read-only probe returned debian_base=PASS in
the VM. The targeted test used the published installer with an offline
sample project. Full CX installation, owner login, reboot and voice
evidence from 3a16dec remains specific to that older release. No production
installation, public ACME issuance or external call was attempted.

## Prebuilt installer engineering runs on 2026-12-12

These are internal tests on `feature/release-1.0.0`. They do not qualify
the current public RC, a new release or the 5–15 minute target.

### Package construction

[Rehearsal 48957899358](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48957899358)
built commit `684c35d61ce74df6f6d674a2e5e3bebe28851375`. The amd64
Bookworm and Trixie runtime jobs took 181 s and 196 s respectively, including
checkout and upload. The Node 22 production frontend job took 21 s.
These are GitHub job times. They do not measure an installation.
Both suites installed the packages in fresh containers and checked the
FreeSWITCH version and shared library resolution. SHA-256 from the signed
test manifests follows.

| Package | SHA-256 |
| --- | --- |
| Bookworm runtime | `640f6b7f8a2e513a7526b2bc480bfc1aa8f1082e4fbefe101ce1f13fe7ec2a53` |
| Trixie runtime | `825b92db1b27ac9e7b08aacea113c619cc092a22f42551baf008a85d2a1466f9` |
| Frontend | `5d4302c5d5c0e52b4d058fff563cc203c5704afe6b62c8936177419d527c6d52` |

A local negative test initially accepted extra bytes appended to a detached
signature. The verifier now checks the full RSA-3072 signature length.
The regression suite rejected missing or modified files, invalid signatures,
a different key, a different full commit sharing the same short prefix and
signed packages with mismatched control fields. The test signing keys are
ephemeral. No production signing key was used.

### Isolated systemd and SSH

The local QEMU guest used Debian 13.8 amd64, systemd running, 2 vCPUs,
2 GiB configured, 2,020,520 KiB effective memory and 57,960,096 KiB free
on the root filesystem. The stock Debian service fixture passed
`nx_fresh_preflight` and explicit `nx_fresh_conflict 0` with
`--profile=debian-base` at `602e7d6d76df9bd9b0b2d1d54c710850f3015857`.
The DNS probe used localhost and the self-signed mode was selected only
for the summary. No certificate was issued. A stage failure left the
checkpoint intact and progress reached 100% only after seven successful
fixture stages. No measured time estimate is available.

At `7f60e2dd77cbf04b70f2f3de60b9658d50ace0ce` the fresh path requires
signed native payloads. The focused Trixie APT test passed with no build
toolchain or NodeSource and retained rejection of upgrades, removals and
plan drift. Local extraction tests exercised the runtime marker, a retry
with only dependencies published, frontend deployment and tamper refusal.

At `ac9b8b04f733d4baeebe85abbf1f698bab229f6f` the disposable guest
ran `installer/tests/test-install-session.sh` with a synthetic worker payload.
An injected exit 23 delivered no credential. A second attached terminal was
refused. The unit survived terminal closure, rejected a different domain and
allowed the same request to reconnect. The temporary owner credential was
delivered once and absent from captured output and the unit journal.
A separate SSH test disconnected the client of `install-cx.sh install`
during a waiting fixture substituted for `INSTALL-NEXVARY.sh`. After reconnect,
the worker launch count was 1 and the counts for reconnect, fixture completion,
owner login and password delivery were each 1. The pending file was consumed.
The [hosted session regression](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958620819/job/150582374591)
also passed on an isolated Ubuntu runner. These scenarios did not provision a
real CX account or exercise the Laravel login.

### Integrated package and bootstrap checks

[Run 48958295797](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958295797)
at `7f60e2d` passed on both suites with the real packages. The tests
generated a bootstrap from the computed archive digest and supplied
the archive with a local transport fixture. Both the initial and
cached bootstrap passed, followed by wrapper dry-run, independent
package installation, dynamic linkage and comparison of the private
FreeSWITCH executable and deployed frontend with the installed files.
These tests used separate per-suite artifacts with identical basenames.
Keep those artifacts separate. They are not public release URLs.

| Suite | Installer archive SHA-256 |
| --- | --- |
| Bookworm | `0808013d0f5dc619dff8239276174e77de74a7d5fab7f9ca639fead7636346f4` |
| Trixie | `681ceb9cd8920d645ea64c434eced1cc22775fecdc53d5a7418d26c244494cd3` |

The initial general CI runs for `684c35d` and `602e7d6` were cancelled
as later pushes superseded them. Their secret scans passed.
[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958295805)
and [secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958295799)
passed at `7f60e2d`.

[General CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958621436),
[secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958620802)
and the [installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958677699)
passed at `ac9b8b0`. The matrix included Trixie admission and failure
recovery, Debian dependency tests and a separate existing-certificate test.

[Integrated run 48958620819](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48958620819)
passed all six jobs for `ac9b8b0`. Bookworm and Trixie build jobs took
185 s and 194 s. Both verification jobs exercised the bootstrap twice
with local transport and the package checks above.

| Internal test asset | SHA-256 at ac9b8b0 |
| --- | --- |
| Bookworm installer archive | `2070945d40406ccd4cc7b4d04c510f50df296f817592a5157228304050239ef6` |
| Bookworm FreeSWITCH | `202139c1a26d5228f6348de8470bb751e39a8b577b98415349a19e80da2fd7f9` |
| Trixie installer archive | `b9b8c6839c73952e8cb4fc2c09423e03e04b27f28c18a8cebe812a60165bf081` |
| Trixie FreeSWITCH | `c41e83eb44c6f9ceba802def3a952b1c122e76928200497bacfbdd618a9ce00f` |
| Shared frontend | `b834e78a2addff4f62e8845813d42261ff9af6ae46b7aba7a6f47cd6320115ad` |

### Remaining qualification

**BLOCKED for stable.** The CI artifact download attempt from this workspace
returned Forbidden for the first frontend ZIP. CI itself retrieved the
build artifacts for verification. No published release download was tested.
The next candidate needs an approved signing key and distinct release
asset paths per suite. Measure both clean and Debian base profile runs
from the first download through service, application and HTTPS checks
on native systemd guests. Record network conditions, stage times, reboot,
real login, owner handoff and recovery. Keep ETA unavailable until measured.
No production system, AWS resource or DNS record was changed. The operator
retains the external SIP test.

## KVM cold install trials on 2026-12-12

### Scope

The original two test archives at `ac9b8b04f733d4baeebe85abbf1f698bab229f6f`
were retrieved from Actions run 48958620819 with the archived SHA-256 values
above. The test harness initially failed before boot because the pinned
bootstrap generator refused an explicit port in its URL.
[Harness 9addf74](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48961743046)
served the unchanged archive on loopback TCP 443 inside each isolated guest
and stopped the server before admission. No installer protection was relaxed.

Each case used an independent 60 GiB qcow2 overlay, 2 vCPUs and 2 GiB memory
on an Ubuntu GitHub-hosted runner with KVM. The amd64 genericcloud images
were [Debian 12.15](https://cloud.debian.org/images/cloud/bookworm/20261209-2687/)
and [Debian 13.8](https://cloud.debian.org/images/cloud/trixie/20261209-2687/).
The harness checks the image SHA-512, the candidate archive SHA-256 and
`installer/RELEASE`, then generates the test bootstrap from that archive.
It pins the bootstrap digest before running it. The base fixture installs
stock Nginx, PHP 8.3 FPM with Redis and PostgreSQL extensions, PostgreSQL 16,
Redis and verified Composer 2.11.2 before timing. Redis runs with an empty
keyspace. The strict fixture has no preinstalled application services.
Both use a test-only CA and an existing certificate for `pbx.nexvary.test`.

The measured interval starts at the guest's HTTPS bootstrap download and
ends after the install command and initial credential log check. The GitHub
artifact transfer to the runner, guest provisioning, baseline preparation,
certificate generation, second bootstrap, repeat install and reboot are
outside the interval. Git, Composer and APT used the internet through QEMU
user-mode networking. Link throughput was uncontrolled. The bootstrap and
archive used guest loopback HTTPS. This excludes real public release download
latency and ACME issuance. These figures cannot establish public install time.

### Reproduced failures and changes

- On both strict guests the original installer correctly stopped before a
  checkpoint when the package plan changed an installed library. A
  [second run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48961910937)
  repeated the simulation after refusal. The sole change on each was
  `libpcre2-8-0`. Sury's PHP 8.3 CLI and FPM require PCRE2 >= 10.47.
- With `--profile=debian-base` the original package finished installation in
  56 s including 7 s of bootstrap on both suites. Both guests rebooted,
  passed native service checks and suppressed password replay. Bookworm
  passed MFA and the owner profile check. Trixie's Python TLS client
  rejected the test CA because its Key Usage extension was missing. The
  harness now supplies critical CA constraints and key usage and runs
  `openssl verify -x509_strict`. Client verification stays enabled.
- The new explicit `--pcre2=10.49` option is confined to strict fresh setup.
  Default admission and Debian base continue to reject planned upgrades.
  The supported old and new versions, archive hashes and option identity
  are checked separately from the unchanged APT plan comparison.
  Missing, modified and unexpected packages fail closed. Locally both real
  downloaded archives passed. Appending bytes to each copy caused refusal.
  Focused tests also rejected additional upgrades, removals, version drift
  and use of this option with the base profile.

| Suite | Installed version | Allowed Sury version | Reviewed amd64 package SHA-256 |
| --- | --- | --- | --- |
| Bookworm | `10.42-1+deb12u2` | `10.49-1+debsuryorg12.1+1` | `ff01b9fd650c08c40d48e06c32de72ea7de6ed78a14ab408b0c51a5139a05497` |
| Trixie | `10.46-1~deb13u3` | `10.49-1+debsuryorg13.1+1` | `d173a99968f7a9c9bc44285a4c0b274fe65cabbd2ff6dd65ce82d39067f804b3` |

The first three harness commits `a688538`, `9addf74` and `79100c1` passed
secret scanning. Their general CI runs were superseded by later pushes.

### Integrated result at 023ae6e

All ten [package and VM jobs](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196693)
passed for `023ae6e9c53e01f808e00a5f71b83f47d84ee818`, including a fresh
build per suite, signature and extraction checks and four cold installs.
[General CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196699),
[secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196721)
and the [installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962213212)
also passed. Strict used explicit `--pcre2=10.49`. Debian base did not.
All VM tests used `--https=existing-cert`. Measured times in seconds
include wrapper overhead in the total. Individual phase counters have
whole-second resolution, so a zero is a completed sub-second measurement.

| Debian and profile | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196693/job/150595062444) | 5 | 8 | 11 | 3 | 7 | 6 | 3 | 1 | 0 | 46 |
| [13.8 strict](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196693/job/150595062447) | 8 | 7 | 37 | 1 | 7 | 7 | 4 | 1 | 0 | 74 |
| [12.15 debian-base](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196693/job/150595062470) | 6 | 33 | 12 | 3 | 9 | 8 | 3 | 1 | 0 | 77 |
| [12.15 strict](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48962196693/job/150595062474) | 6 | 5 | 27 | 0 | 9 | 6 | 4 | 0 | 0 | 59 |

| Debian and profile | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base | `40e207bd-012f-4a7c-8594-ea310ffaccac` | `22f7130f-59f9-4c5c-96ec-f1be1db90d99` |
| 13.8 strict | `ffd88602-5feb-4a21-abb3-5f8ec5817c35` | `27380116-5018-48ee-a66c-b3a0fa56815b` |
| 12.15 debian-base | `edee1b62-0902-4859-a046-a3777ee194ef` | `0c081e3e-10bb-44a2-853e-84bae4d82596` |
| 12.15 strict | `9c47aadd-9506-4db6-b5f9-7751bac113dc` | `57093254-e4d8-4e8f-b7e7-4d8a8a7ce141` |

The two profiles on each suite received the same archive and bootstrap.
Each guest completed bootstrap twice and a second install invocation without
password replay. The test captured one 64-hex password in the private guest,
checked it against the journal and installer and application logs, and
authenticated with it after reboot. MFA enrollment and the fixed owner
profile succeeded. The guest passed native Nginx, PHP-FPM socket, PostgreSQL
connection and migrations, Redis, FreeSWITCH, ESL, Sofia, queue, scheduler
and HTTPS health checks. All VMs were destroyed after the run.

| Internal asset | SHA-256 |
| --- | --- |
| Trixie archive | `27391c99d1fb696834036b92a4a23378cb1370bef7934db200a4c07a15062ff6` |
| Trixie lab bootstrap | `76d2150f934859e653532163b62d76493e07dfd58233bc0e3c98c709ca501e1c` |
| Trixie FreeSWITCH | `f4a4b094daf65119dc68119add9235508abaf33f05cf6873090e546faf495425` |
| Bookworm archive | `965d085a1f3f65d8c11b44c7adbd6cccd73e58fe5be3c478d81790ff3cee706f` |
| Bookworm lab bootstrap | `bb3fd2c6f5787e9323b528ec3a9c8cdf73dda46805f5a944b9ab1a5ae63d81db` |
| Bookworm FreeSWITCH | `28d82fce593ca9ddb1c20ae759ad28de23627f7600eae4fce6f3d35aaea198ae` |
| Shared frontend | `ea6964d9bb3d24cd4feed122d3a1b683c6f2d4313e7082646f45a96505e8e7d8` |

### Suite-specific bootstrap and estimates at e074e6c

The [integrated workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079872)
passed for `e074e6cd0a0651b8fd11a7c0eb2962ffbfbbe5b9`. It now uploads
separate bootstrap scripts and archives for each suite, rejects the other
suite's bootstrap before fetching and compares the uploaded script byte
for byte with the one regenerated from the pinned archive. All four VMs
passed repeat install, post-reboot verification and owner login with MFA.
[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079866),
[secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079851)
and the [installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963088296)
passed.

The stage estimates use the same profile, existing certificate and
hardware class measured at `023ae6e`. They exclude bootstrap and preflight
and round up to ten seconds. The first estimates were 40, 60, 40 and
50 seconds respectively in the order below. The uncalibrated Certbot path
continues to report unavailable. Times in these tables are seconds with
the same private HTTPS transport and scope described above.

| Debian and profile | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079872/job/150597696203) | 6 | 8 | 13 | 4 | 7 | 6 | 4 | 1 | 0 | 50 |
| [13.8 strict](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079872/job/150597696232) | 7 | 32 | 28 | 0 | 7 | 5 | 4 | 0 | 1 | 84 |
| [12.15 debian-base](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079872/job/150597696224) | 7 | 35 | 16 | 4 | 7 | 8 | 4 | 1 | 0 | 84 |
| [12.15 strict](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963079872/job/150597696166) | 9 | 7 | 38 | 1 | 9 | 9 | 4 | 0 | 1 | 80 |

| Debian and profile | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base | `86380e3f-e5e4-4177-80c6-0f3207cebb97` | `ddf1b540-260c-4ca2-9f25-928598dd6d7c` |
| 13.8 strict | `b8fa93ad-e124-479a-a945-35f52354f2f1` | `9f3ba0a3-85ff-4f87-ba08-ac9474f88272` |
| 12.15 debian-base | `3c446a96-0a5f-4ff7-a03f-fad3130223af` | `f4e6ac7f-9a66-45e1-93a3-15cb25e971f2` |
| 12.15 strict | `5a2f144d-6d5f-48b3-9ccc-91691db6b4d2` | `70c8f1d7-482b-49f5-b800-d22d6525839b` |

| Internal test asset | SHA-256 |
| --- | --- |
| Trixie archive | `039332e84343ee828d8dd86d17f9ea42e0bf373e975550055ed0520b6a4968f0` |
| Trixie lab bootstrap | `bb2bf1134f441667f866890d6d5e8092aa663f13c977e4e8531b12daa3d555a0` |
| Trixie FreeSWITCH | `bd5bb9832132ddcad779e35d7ffb2c934873fae080eacd882569be92cc5e1541` |
| Bookworm archive | `19b7a675ec37cd91e10114e0bc023d71f2c46b6473b6b1c5958742c4bd0ff80d` |
| Bookworm lab bootstrap | `9bf073f77814a5d9b891552972272be46a696186703f54e0c41f730824cfec26` |
| Bookworm FreeSWITCH | `97c211f8330f5456cd6e056ed3a88bf37131ccdfc06cb10f87dfe04d78b7eadd` |
| Shared frontend | `cebde3e8ebf1343fa363c2b23fafc27184fced5757981ca6f994aced51e6bae8` |


### Test login policy and cold installation at 8681080

All ten [package and VM jobs](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789499)
passed on `8681080072c3bee2bd4a58b32bfad152f69906df`, as did
[general CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789589)
and [secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789504).
The four new KVM guests each used 2 vCPUs, 2 GiB RAM and a 60 GiB
virtual disk. Both profiles consumed identical verified bytes within
each suite. Strict used explicit PCRE2 approval. Both used existing-cert.
Times in seconds cover the first guest bootstrap download through first
successful installation on guest loopback HTTPS with internet package
downloads. They exclude VM provisioning, runner artifact transfer, certificate
creation, repeated invocation and reboot.

| Debian and profile | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789499/job/150599932086) | 7 | 8 | 15 | 4 | 7 | 8 | 4 | 1 | 1 | 55 |
| [13.8 strict](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789499/job/150599932302) | 7 | 32 | 29 | 0 | 7 | 6 | 4 | 0 | 1 | 87 |
| [12.15 debian-base](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789499/job/150599932121) | 6 | 32 | 12 | 3 | 7 | 6 | 3 | 0 | 1 | 70 |
| [12.15 strict](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48963789499/job/150599932055) | 7 | 5 | 29 | 0 | 7 | 5 | 3 | 1 | 0 | 58 |

| Debian and profile | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base | `ea037c30-c1b9-4ebb-8867-e1144a22a87b` | `6dfc44b3-83a5-4667-8121-93374fde6830` |
| 13.8 strict | `f80254d8-e3ba-4945-8f6a-5aece7836077` | `0d0ccb8a-b0fb-4a3b-a60c-1ebb35cc7714` |
| 12.15 debian-base | `09c11260-6c4b-4d41-9e1d-a17349160dfe` | `8ddf1010-5299-4177-965c-ff81844ab154` |
| 12.15 strict | `eaebbc60-452c-416e-b53b-45b69d9df49f` | `2796710e-192e-40eb-9dcb-dcdd85463d80` |

| Internal test asset | SHA-256 |
| --- | --- |
| Trixie archive | `5ace47fd2c380b93f2ab05064ea63751d37844ad7e1d4748bcd97d8a1049515a` |
| Trixie lab bootstrap | `9fe9371a73af3e2978385a25ad4ce7ae3002247cf2da92d8d326fbda23efda6a` |
| Trixie FreeSWITCH | `92320397a69c39266ba9cb7a87374e4cf1c03d21ab9ef4936f2874ce42f338ef` |
| Bookworm archive | `3970fc5d7d29b29a8b6cf5b91a7fb96a3187c6e2fc941152eb802427101eeddb` |
| Bookworm lab bootstrap | `8ff0c2f39878a5a3919b43dc3d0c81fd1db29cd02fbd5c938b27fcd428507f49` |
| Bookworm FreeSWITCH | `b06a40e8533b7db647b1200bc12117ed367ab52e67e545132d976ab6accac074` |
| Shared frontend | `10b56aab4a2a4779f68a44ba49b3c32e7290c187460a40cca3528f245b3aabd8` |

All four guests passed repeat invocation without password replay,
credential log checks, post-reboot service, database, migration, ESL,
Sofia, queue, timer and HTTPS checks, owner authentication and MFA.
Each VM initially refused to pause login MFA in production mode. The
probe then switched the isolated guest to QA, verified password login
over HTTPS during the pause, recorded the end of testing, checked the
grace period and restored the challenge immediately. These transitions
were confined to disposable guests.

The local PHP 8.4 and PostgreSQL 17 feature run covered 26 tests with
258 assertions, including simulated expiration from January 31 at
12:00 UTC to February 28 at 12:00 UTC, a protected request on the same
session at expiry, enrollment after restore and refusal on a public host.
The independent local QA database still records `active`. No project
completion event has been declared. See the [operator procedure](TEST-LOGIN-MFA.md).

These artifacts use test signing and private lab HTTPS. Public release
transport, production signing, ACME, deployment on cx and carrier calls
remain outside this evidence. No stable release or public timing claim.

## SSH loss during native package installation on 2026-12-12

[Workflow 48978212021](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021)
tested `6eabfea2aa1a0655730fa9861017166cbd6efc6f` on GitHub-hosted KVM.
Each isolated Debian amd64 systemd guest had 2 vCPUs, 2 GiB of RAM and a
60 GiB disk. The same uploaded test-signed package was used across each
suite's jobs. Host-side FreeSWITCH CI builds took 189 seconds for Trixie
and 210 seconds for Bookworm, including container setup.

The [first Trixie base run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150645821395)
failed at application staging after dependencies, PostgreSQL and FreeSWITCH.
The installer returned 1 and reported a checkpoint. The failure message
does not distinguish checkout, revision verification, Composer or frontend
installation. No root cause is established. Only the failed job was retried
on a new guest with the identical archive and bootstrap. This was a fresh
attempt. It does not establish recovery of that failed guest.

### Real connection loss

The host terminated the SSH client attached to the real install command
during dependency installation. A second installation terminal was refused
before disconnect. A changed domain was refused on reconnect. The systemd
invocation ID matched on either side of the cut in each case.

- 13.8 debian-base reconnect `9a38005261154422a5e782ea0162fcdf`. The same install command
  reattached to the active worker.
- 12.15 debian-base completed `802595119c36439ba9c9a603551d45d7`. The worker finished before the
  operator returned. The pending password belonged to root with mode 0600.
  The same command reverified the installation, skipped dependency work and
  delivered the exact pending value.

Every successful guest received the initial login once. Repetition did
not replay it. The client checked the installer output, application logs
and journal for the generated password. After a reboot with a different
boot ID it verified services, migrations, local ESL and Sofia, HTTPS,
the owner login and MFA policy. These tests cut SSH before password
delivery. They do not cover loss of the terminal during the write itself.

### Measured guest times and identities

Elapsed seconds start with guest bootstrap download and end after initial
success and credential checks. Reconnection cases include the interruption
and recovery. Package sources used the internet through QEMU NAT. The
archive and bootstrap used guest loopback HTTPS. Public transfer, guest
provisioning, certificate creation, repeat invocation and reboot are
excluded. Counters have one-second resolution. Strict used the reviewed
PCRE2 transition and all guests used existing-cert.

| Debian, profile and case | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150646900423) | 6 | 6 | 11 | 4 | 6 | 5 | 3 | 1 | 0 | 44 |
| [13.8 debian-base reconnect](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150645821354) | 6 | 7 | 14 | 4 | 7 | 6 | 4 | 1 | 0 | 51 |
| [13.8 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150645821349) | 9 | 10 | 41 | 0 | 7 | 7 | 4 | 1 | 1 | 80 |
| [12.15 debian-base completed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150645821365) | 8 | 9 | 15 | 3 | 10 | 7 | 4 | 0 | 1 | 59 |
| [12.15 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150645821351) | 6 | 8 | 12 | 3 | 7 | 6 | 3 | 1 | 0 | 49 |
| [12.15 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212021/job/150645821419) | 10 | 33 | 40 | 1 | 8 | 9 | 4 | 1 | 1 | 106 |

| Debian, profile and case | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base normal | `0823c904-58e6-42f4-b042-3e83373e59e9` | `9cf32ae2-0856-436a-92b0-d72f6a39d3af` |
| 13.8 debian-base reconnect | `7b2bb13e-c2d0-4d1f-b275-deffbbab3efe` | `c006abc1-73c2-4c82-a15e-0d28ce6ab1dd` |
| 13.8 strict normal | `8a6a0073-7a2a-4c7d-8184-ff0c312f55d5` | `15520e93-3058-4637-8f7a-272d8b3aadf2` |
| 12.15 debian-base completed | `ce3d24cb-aa86-435b-a896-175c6d5a3f72` | `4aab4538-8a25-4ddf-b4e0-75e074abda27` |
| 12.15 debian-base normal | `d504e879-1193-4e30-a2c6-708d7be6e79b` | `377ca4f6-4f1e-4710-ab47-6fa53f098f16` |
| 12.15 strict normal | `fcb553d3-fc67-4543-82d1-a568546c9b29` | `8070f684-0347-4249-9eca-e1b1cf964c54` |

| Internal test asset | SHA-256 |
| --- | --- |
| 13.8 archive | `0e1978faea4967c7524a355da7117cef422ce508af78f61ddfdc38f25992f9e4` |
| 13.8 lab bootstrap | `2712f766d63bc831c61105480613d51ca373bcb9dfc36ee87ac51b7bfcd9d2f7` |
| 13.8 FreeSWITCH | `38a169325ae101126b1de8ae866003776dcdcf27298b1c9d03a608a7da2a8e9d` |
| 12.15 archive | `db18cd95f3479becb20f43852c1a29952c84a201e04583709827313cca33de43` |
| 12.15 lab bootstrap | `98b5c32ffc22d4209fd43ebf3439c90396c383ed79fbfd273db4c2972e675ad6` |
| 12.15 FreeSWITCH | `7b5f1b24326d61d022575ae221e2b9c881411b2de0495cf892804fe2354fb328` |
| Shared frontend | `21683642daf60413b8dbee8a564c6ec97f92c8f16181b516597ec227253db1b8` |

[General CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978211985)
and [secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48978212000)
passed. Backend results were 607 passed and 3 live managed FusionPBX tests
skipped. Signing remains test-only by owner decision. No public release,
ACME, production change, carrier test or public deployment timing claim.

## Same-guest application staging recovery on 2026-12-12

Revision `921504a4dbe27e14ccee978121b9be456303abc9` identifies failures
at source checkout, revision verification, Composer or frontend staging.
The installer reports the step and exit status without printing raw Git
or Composer output in the packaged fresh path. Local tests checked all
four labels, suppression of fixture output, staging cleanup, preservation
of the previous checkout, progress and one-time owner delivery. A real Git
transport denial in a local temporary checkout produced source exit 128.
The [session job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150656748271)
also exercised these four diagnostic paths.

### Failed attempt and controlled recovery

The [first recovery test](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307292)
did not observe the expected source failure. The assertion stopped the
probe about ten seconds after bootstrap. It did not retain the underlying
terminal message. That attempt is inconclusive. Only this job was rerun,
using the original archive and bootstrap with matching SHA-256 values.

On the [new Debian 13.8 guest](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150659379868)
the following sequence took place on one machine before reboot.

1. A guest-only conditional Git policy denied HTTPS for the staging checkout
   only. Preflight and the first three installation stages completed.
   The source step then failed with status 128. The probe removed its policy.
2. The installer retained checkpoint 4. No deployed or temporary application
   tree, installed revision marker or pending password remained. The queue
   and scheduler were inactive. The failed terminal received no credential.
3. A changed domain was refused without advancing the checkpoint.
4. The original command resumed application staging. Dependencies, PostgreSQL
   and FreeSWITCH reported previously completed and did not restart their
   installation stages. The same request identity reached checkpoint 8.
5. The owner credential was delivered once, absent from inspected logs and
   accepted over verified lab HTTPS after reboot. Repeating installation
   did not replay it.

This demonstrates recovery from the controlled checkout fault. The earlier
intermittent staging failure at `6eabfea` remains unattributed.

### Measured results at 921504a

[Package workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579)
used separate amd64 systemd KVM guests with 2 vCPUs, 2 GiB RAM and a
60 GiB virtual disk. Both profiles used existing-cert. Strict included the
reviewed PCRE2 transition. All seven successful cases passed repeated
bootstrap and install, reboot, service and migration checks, ESL, Sofia,
HTTPS login and test MFA controls. Both SSH cases preserved the active
worker across disconnect. The Bookworm worker finished while detached.

Times are whole seconds from guest bootstrap download through first
successful installation and credential checks, including injected
interruptions. Resume shows the first preflight and successful application
phase. Its total also includes the failure, rejection and second preflight
(1 second). Guest loopback HTTPS served the test-signed artifacts. Other
packages used internet access through QEMU NAT. Timing excludes provisioning,
runner artifact transfer, certificate generation, subsequent replay tests
and reboot.

| Debian, profile and case | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307260) | 6 | 8 | 11 | 3 | 7 | 6 | 4 | 0 | 1 | 46 |
| [13.8 debian-base reconnect](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307334) | 7 | 10 | 16 | 4 | 7 | 7 | 5 | 1 | 0 | 59 |
| [13.8 debian-base resume](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150659379868) | 7 | 8 | 16 | 3 | 8 | 11 | 4 | 1 | 1 | 63 |
| [13.8 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307318) | 10 | 7 | 40 | 0 | 8 | 6 | 4 | 1 | 0 | 78 |
| [12.15 debian-base completed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307321) | 6 | 6 | 12 | 3 | 7 | 4 | 4 | 0 | 1 | 45 |
| [12.15 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307313) | 5 | 8 | 11 | 3 | 7 | 6 | 3 | 1 | 0 | 46 |
| [12.15 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986579/job/150658307347) | 12 | 7 | 38 | 1 | 7 | 8 | 4 | 1 | 0 | 78 |

| Debian, profile and case | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base normal | `bd82421f-26f4-4d0f-b4b3-822c8af916c4` | `244aa085-3b16-4d11-87fe-c490cc572895` |
| 13.8 debian-base reconnect | `df9a633d-212f-4ce8-bf83-12bd9255f083` | `fc67b8a2-93f4-42ca-864d-59e97a546998` |
| 13.8 debian-base resume | `64e9b726-a257-4bda-a68c-b7963ea8e397` | `205073fa-f645-49cf-a211-5989d1bfb3ce` |
| 13.8 strict normal | `0c54d9e2-635a-48a9-9a81-17661e046c08` | `69924cad-c72b-487e-b097-955f00986621` |
| 12.15 debian-base completed | `fc38b45f-d034-4633-97d1-a55140fde01b` | `b389fd04-5ae2-4ab3-910f-61d2ea8548d3` |
| 12.15 debian-base normal | `fa99b03f-46f5-4b24-9c68-1d9fff543704` | `64143f01-0e9e-4c8e-a743-f1b27b7c2329` |
| 12.15 strict normal | `3b646e1c-9e49-47e5-b1d4-a699d876a243` | `0bddc1ee-34fe-4144-93bc-25d6b670d0b3` |

| Internal test asset | SHA-256 |
| --- | --- |
| 13.8 archive | `a6fdb9e1dc83b6f9930ca92cef57e5526aca9796ca49cceed0fb2a9e9ae63b47` |
| 13.8 lab bootstrap | `c86b05d14588e6a57a0997f441149abb958496c01b5cfb22b6caab7bab6ceeda` |
| 13.8 FreeSWITCH | `cf405bb48a9f0a847b614a339622234b230bfcf9ffce7da211bf9171a3764200` |
| 12.15 archive | `6be9fc2567a2c254812a4e92407886a711984bc8cdc091316f25b2171414d5e1` |
| 12.15 lab bootstrap | `8efa5feb0934f2e7e5ad4a728622f679f6dbf7bd377b4ba8e6bbfe4cade2a494` |
| 12.15 FreeSWITCH | `10fbfa91747b35ec27830a72b9f5c12e5040d032788dd0437e9537919c3f402f` |
| Shared frontend | `9bd3be4fc18d32762d827b3665f04fddb4bc7cbd2714462147967c15472f4f92` |

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986606),
[installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48982012721)
and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48981986677)
passed. Backend tests recorded 607 passed, 8,233 assertions and three
skipped live managed FusionPBX cases. Test signing and isolated delivery
remain in effect. No production signing, publication, ACME, deployment
on cx or external call was attempted.

## Signed lab delivery and ACME renewal on 2026-12-12

### Delivery at 69af0da

Commit `69af0da5557d343f6012b1ca2c921494dc83977e` adds a signed
`DELIVERY` record binding both the bootstrap and archive to the full
commit, version, suite, architecture and internal test purpose. The
recipient verifies the exact public PEM against a suite-specific digest
from the CI job output before checking the record. It uses the checked-out
generator rather than executing a generator from the downloaded archive.
The archived public key and test-only marker must match. This separates
the verification input from the artifact within one trusted CI run.

Local and hosted tests rejected missing files, symlinks, changed assets
or checksums, a wrong suite or revision, a missing pin, a replacement
signer with consistent signatures and a signed but non-reproducible script.
[Seven VM jobs](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735)
verified the record before admission, then passed installation, repeated
invocation, reboot and login. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489694)
and [secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489702)
passed. All seven used existing-cert. Timing details for both builds follow below.


| Debian, profile and case | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672547036) | 7 | 9 | 15 | 4 | 7 | 6 | 4 | 1 | 1 | 55 |
| [13.8 debian-base reconnect](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672547027) | 7 | 8 | 15 | 4 | 7 | 6 | 4 | 1 | 0 | 55 |
| [13.8 debian-base resume](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672547058) | 8 | 8 | 15 | 3 | 7 | 6 | 4 | 2 | 0 | 58 |
| [13.8 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672547075) | 11 | 9 | 37 | 0 | 7 | 8 | 4 | 1 | 0 | 77 |
| [12.15 debian-base completed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672547195) | 5 | 8 | 11 | 3 | 7 | 6 | 3 | 1 | 0 | 47 |
| [12.15 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672546971) | 6 | 6 | 12 | 3 | 7 | 4 | 4 | 0 | 1 | 44 |
| [12.15 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672547023) | 11 | 34 | 40 | 1 | 9 | 8 | 4 | 1 | 1 | 108 |

| Debian, profile and case | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base normal | `4ed3a8c4-d034-4857-8e7a-cf1d73874d62` | `56469203-929a-4e6d-bf68-959c483736e8` |
| 13.8 debian-base reconnect | `712c16bd-1cd8-45da-b3f7-46e67e42f1d8` | `260bf709-f8b9-4be7-b03c-c7ff9a24e7a1` |
| 13.8 debian-base resume | `7ea6ea9d-42e0-4234-9faf-5eed0bf980eb` | `074e69a3-2509-44a1-858e-51d5ee751f4d` |
| 13.8 strict normal | `f8f01db3-48e4-48a4-9a32-14e76f5e2ece` | `846bce5e-236e-4221-8206-7a259085397e` |
| 12.15 debian-base completed | `bd9ef35c-edd1-4451-953b-b836c5a36a96` | `59c82dc6-2be0-4270-a73b-6c63f262c6a3` |
| 12.15 debian-base normal | `c4bddb25-fedb-4171-8efa-faa20e690e41` | `795a7ddd-32ff-4046-96d3-4f16838c5c74` |
| 12.15 strict normal | `2cadd5d1-ddbe-4734-9843-64a9f56f425b` | `5c3f4a0d-ce5c-49ec-abb6-31f599220cf9` |

| Test-only asset | SHA-256 |
| --- | --- |
| 13.8 archive | `472daa24ea7e2925fdab03e78cd8d86bc8c5eaf3d5a43247102a45a40145e924` |
| 13.8 lab bootstrap | `a2f64854ad9df66d6467e988bc748671037d2afbd125931cd05f63edeb73ee70` |
| 13.8 FreeSWITCH | `46693563dc6b0ec5bc868499d9847de5f2c1814afe30ff60ca764c3d5af238d5` |
| 12.15 archive | `a38543ba4f5a2934eb24bac04c7732fbb81e5289b58af87345fd7cde787ae27c` |
| 12.15 lab bootstrap | `6444c5c29f174703d707a37ed3714affd52095f24530bb314d4e001743fdb787` |
| 12.15 FreeSWITCH | `211b4017275a8775af36f949b5372be1f83c6450a8b0db46eaedb8ad9f702235` |
| Shared frontend | `af94b7789b0ec64f0b2efddaf9382e8a4febe901aefd4319700365917c32c203` |
| [trixie delivery record](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672298808) | `d6c2a4f2305d2e496a3f008c651d7ae78a70432168a99c67a402710fb7086cc4` |
| trixie test public PEM | `1f12db2c61b835536cbb6b5f218821f7b42bb83de9323a62a7746d67ee75b255` |
| [bookworm delivery record](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48986489735/job/150672298720) | `711b5ec7b070119ed83852f8952da5238f2eb39334014aeee1dfaea5e0746350` |
| bookworm test public PEM | `a785403745c08359bc493c7381acf93f31451fe06bdb77daa804fa79ae4ac536` |

### Certbot at de17469

Local isolated reproduction used Certbot 4.0.0, Pebble v2.10.3, a private
resolver and a test HTTP listener on loopback port 15002. Initial standalone
issuance succeeded. With the HTTP server bound, forced renewal reported
`Could not bind TCP port 15002`. Webroot issuance and renewal succeeded
with the HTTP listener still running. A separate hook test confirmed its
invocation on renewal. These local checks used a test HTTP server. An
earlier local container startup failed for lack of disk space and provides
no acceptance evidence.

Commit `de17469bf7dab753712659b4403d9498e8eb4f95` uses the common
HTTP-01 webroot served by both the admitted Debian site and the installed
Nginx configuration. A new Certbot lineage saves a deploy hook that tests
the configuration before reloading Nginx. Tests rejected a stopped server,
an unsafe challenge directory, a dangling symlink and a failed ACME client.
Existing lineages are unchanged.

[Debian 13.8 Certbot VM](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336195)
used Debian base with Certbot preinstalled. The pinned Pebble archive
SHA-256 was `7e33cf3e426b67e9e647c44e8cc91683caa8ab331f7a99e5e27fcee291c4c7e2`.
The disposable VM pointed Certbot at the private server and blocked the
public ACME hostnames locally. Authorization reuse was disabled. Nginx
logged successful HTTP-01 responses on TCP 80. Certbot saved the webroot
and reload hook, and its timer was active. Forced renewal caused another
successful challenge and changed the certificate serial served on 443 to
the new on-disk value. The client verified the lab CA chain and hostname.
The Nginx master PID was unchanged across renewal. HTTPS owner login and
MFA checks passed after reboot. The test did not wait for scheduled renewal.

All eight [VM cases](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699)
passed on the first attempt, including both SSH interruptions and same-guest
staging recovery. The other seven used existing-cert. Every job verified
the signed delivery, checked one-time credential handling, repeated install
and booted into the installed application with service, database, migration,
ESL, Sofia and login checks. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122709)
recorded 607 passed and three live managed FusionPBX tests skipped.
The [installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987140736)
and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122719)
passed.


| Debian, profile and case | Bootstrap | Preflight | Dependencies | PG | FreeSWITCH | App | TLS | Services | Checks | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [13.8 debian-base certbot](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336195) | 6 | 7 | 12 | 3 | 6 | 6 | 6 | 1 | 0 | 50 |
| [13.8 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336175) | 7 | 8 | 14 | 4 | 7 | 6 | 5 | 1 | 0 | 53 |
| [13.8 debian-base reconnect](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336203) | 7 | 8 | 14 | 3 | 7 | 8 | 3 | 1 | 1 | 52 |
| [13.8 debian-base resume](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336134) | 7 | 7 | 15 | 3 | 8 | 6 | 4 | 1 | 1 | 58 |
| [13.8 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336158) | 13 | 6 | 36 | 1 | 6 | 7 | 4 | 1 | 0 | 75 |
| [12.15 debian-base completed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336117) | 6 | 7 | 14 | 3 | 7 | 7 | 4 | 1 | 0 | 52 |
| [12.15 debian-base normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336147) | 5 | 7 | 11 | 3 | 9 | 6 | 4 | 0 | 1 | 48 |
| [12.15 strict normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674336104) | 7 | 6 | 27 | 1 | 7 | 6 | 3 | 1 | 0 | 57 |

| Debian, profile and case | Before reboot | After reboot |
| --- | --- | --- |
| 13.8 debian-base certbot | `18b44837-f85a-4cd1-a193-bd45ebd565c3` | `f413919b-073f-4713-b688-39a61a30e714` |
| 13.8 debian-base normal | `8fe42157-f8ed-44f2-ab16-1598fc863a2c` | `7aa8f645-c005-49f6-b53c-7e04baaebcb7` |
| 13.8 debian-base reconnect | `fcc69709-a8aa-4b12-ac80-66093d7fb77f` | `82e65661-409e-4ef8-b5f0-e5bb3934dfcc` |
| 13.8 debian-base resume | `35af4f80-a3a7-4ab8-9ee6-16a34461a64d` | `9578b23c-df5b-410e-9e3d-18199dd3027d` |
| 13.8 strict normal | `4f2fa520-9ea4-4b9e-b9c7-96145e31990e` | `ffeb036e-7607-4082-b5da-9a3b1d834fa0` |
| 12.15 debian-base completed | `f9908567-3027-45a0-ab21-01b6e39acc66` | `27aeffb5-cca8-4acd-b0f1-91bfb0a45629` |
| 12.15 debian-base normal | `fcfbc82d-ed58-4d09-8c9a-69493e135d81` | `f3117818-2912-4424-b913-b406706fd6f0` |
| 12.15 strict normal | `c79020d9-3917-4268-8185-716197647620` | `b5a23175-829f-432c-a6b0-809cb4189dc1` |

| Test-only asset | SHA-256 |
| --- | --- |
| 13.8 archive | `c62fc0bc158814d438013208c902b6dc3a579e078ec2d4f2bd43d9a58a223427` |
| 13.8 lab bootstrap | `1bb0e3f1b07ede69705e36e9242d6a111485098f973f4c01b5b0d2620a102765` |
| 13.8 FreeSWITCH | `10bbbb337f2b73a134d0c041f462feb654575238cded4111e2bb1f54768daead` |
| 12.15 archive | `aede2ae53a30f9c43897918ec5d8c2e33bd7ac70e9327cf13ed93f3468d9becc` |
| 12.15 lab bootstrap | `e8d6d27304974364d3d5a80cf5075b86853c053a348cb8ca2cbdcdee2ef69fa3` |
| 12.15 FreeSWITCH | `2b0aa88b2dd739fdce7faa03f1ec67a475571b0718ab5139bd91b44a2b610260` |
| Shared frontend | `e6e8a22214e2fbaecad308dc8728ed00feb06d529f46da69dd84fa22957f0b0e` |
| [trixie delivery record](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674114596) | `ae0d765429176b9fb9bf1a11f9684e453063aad7e549fb4ba5e7021e9b1a7505` |
| trixie test public PEM | `c4ac28a729843239332ae9211b434e222ad067ca0e0c77644a99b684f51e0058` |
| [bookworm delivery record](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699/job/150674114639) | `6d6030873736acf712a9b2f350682876ffbf8581832b47eaffdb021b5a22411c` |
| bookworm test public PEM | `fc0cf1a571c7da6dd0f9280d368530b6f3e6a6a7cafc66f4c9af66aa76b534db` |

Each job used a separate amd64 systemd KVM guest with 2 vCPUs, 2 GiB RAM
and a 60 GiB disk. Strict used explicit PCRE2 approval. All table times
are whole seconds from first guest bootstrap download to initial success
and credential checks. A zero can represent a sub-second stage. Reconnect,
unattended completion and recovery totals include the disruption. Recovery
shows the first preflight and successful app stage. The Certbot total
includes private CA startup and initial issuance. Forced renewal, repeated
invocation and reboot are outside the total. Downloads of bootstrap and
archive used loopback HTTPS. Other packages used the internet via QEMU NAT.
The host artifact transfer and guest provisioning are excluded.

**Lab only.** The key pin comes from the same workflow as the signer.
No independent production trust anchor, public GitHub release download,
public DNS or CA validation, real host change or carrier call is established.
Never publish or deploy these test artifacts.

## Native owner panel upgrade rehearsal on 2026-12-12

[Debian 13.8 systemd VM evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48991538487/job/150687004820)
covers a disposable amd64 KVM guest with two vCPUs, 2 GiB RAM, a 60 GiB
virtual disk and the Debian base profile. The starting installation was
`de17469bf7dab753712659b4403d9498e8eb4f95`, archive SHA-256
`c62fc0bc158814d438013208c902b6dc3a579e078ec2d4f2bd43d9a58a223427`.
The guest rebooted **before** the update. The generated owner password and
authenticator enrollment worked over guest HTTPS.

The [first VM attempt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48991132789/job/150685696227)
stopped at Composer exit 100 while staging the baseline. The specific
upstream cause was not captured. The fixture now allows one visible retry
of that failure from the same checkpoint. The passing run did not use it.

| Tested property | Observed result |
| --- | --- |
| Application target | `696e3d12b75352d41b9caf80837377555f1055b2` |
| Test application release.tar.gz SHA-256 | `e80119228abaf3a10580045137a61f5807b65ceda02621b1c2c067232d64ef60` |
| Transport and trust | Guest HTTPS asset server substituted for GitHub in a private runner copy. Ephemeral publisher key. No public update or published key. |
| Old panel and service | No initial operations socket. Provisioned once in the VM. Owner API invoked via Nginx, PHP-FPM and the systemd socket with password and fresh TOTP. |
| Negative and positive admission | Invalid signature rejected before archive download. Valid preparation left the installed revision unchanged. Apply completed at the exact target and cleared prepared state. |
| Live state | Environment hash, storage directory inode and FreeSWITCH PID unchanged. Application verification ran before and after the switch. |
| Login | Same owner password, authenticator challenge, opt-in, sign-out and password login with remembered browser, then revocation and renewed challenge. |

This run exercised HTTP requests to the panel endpoints. Separate Chromium
checks covered the Arabic form with a simulated release index and operation
responses. The guest did not reboot again after the update. No interruption
or rollback drill, external carrier call, public GitHub download of the
application update, Debian 12 panel upgrade or customer deployment was
qualified here. Test keys and packages remain internal.

## 2026-12-12 — Unified mail and fax build 1.0.0-rc.0ac9846

**INTEGRATION VERIFIED** for the following lab scenarios at
[0ac9846a88cca072873d8aefbd5f6887643aa125](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/0ac9846a88cca072873d8aefbd5f6887643aa125).
[Native run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531) completed all eight KVM guests with systemd,
amd64, 2 vCPUs, 2048 MiB and a 60 GiB virtual disk each.
The archive digest in each guest log matched its suite's verification job.
The internal [Bookworm](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/artifacts/16631783292) and
[Trixie](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/artifacts/16631932693) artifacts expire on 2026-12-19.
They contain test keys and target an isolated hostname. Do not publish.

```text
408223393b5e203a4163c77df941fff21c4a5affb9415b1ac8f868fba07fcbc8  nexvary-cx-1.0.0-rc.0ac9846-trixie-amd64.tar.gz
57d42821841d14830776ce3dd49353f4e421bfa785dbba234eb87ec513f881aa  bootstrap-1.0.0-rc.0ac9846-trixie-amd64.sh
24c7a5b2956ccf11b4dbf04a7c4909a0e576bf83a21b181175d2133f2646b4d2  nexvary-cx-1.0.0-rc.0ac9846-bookworm-amd64.tar.gz
3489abc72ab92540fb810298dabb4cfc85b12a82f0f306287b8a80989e22616b  bootstrap-1.0.0-rc.0ac9846-bookworm-amd64.sh
```

| Debian | Profile / scenario | Bootstrap seconds | Total seconds |
| --- | --- | ---: | ---: |
| 12.15 | [strict / normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901444) | 9 | 104 |
| 12.15 | [debian-base / normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901462) | 8 | 91 |
| 13.8 | [debian-base / resume](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901473) | 6 | 90 |
| 13.8 | [debian-base / certbot](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901475) | 8 | 86 |
| 13.8 | [debian-base / normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901494) | 7 | 63 |
| 13.8 | [debian-base / reconnect](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901504) | 7 | 80 |
| 12.15 | [debian-base / completed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901507) | 5 | 51 |
| 13.8 | [strict / normal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531/job/150747901523) | 9 | 104 |

Total time starts at loopback HTTPS bootstrap download and includes the
first successful install with internet dependencies. It excludes VM setup,
the second invocation and post-reboot checks. The resume case includes
a deliberate staging failure. The timing target on a public host remains
unmeasured. FreeSWITCH and frontend packages were built on Actions.
Pinned source retrieval and Composer still require connectivity.

All eight repeated the commands, verified the installed revision and
checked HTTPS, the same owner password, MFA and email settings after reboot.
The strict path had no approved SMTP host. Base guests saved then edited
a synthetic account without replacing its secret. The ACME lab used
Pebble. No public issuer or real mailbox participated.

### Signed guest update and real local fax traffic

The separate Debian 13.8 QEMU guest had 2 vCPUs, 2 GiB RAM, a 60 GiB
virtual disk, systemd and restricted egress. Its original deployed revision
was 66fd30e with synthetic data. The first step to 16f7175 exercised
the local fax opt-in and a deliberate post-migration configuration failure.
Rollback restored the previous application, environment, Nginx and FPM
settings. Retrying the same signed bytes after clearing the lab conflict
succeeded. The next step installed cccf903. The last signed update used
`UPDATE-NEXVARY.sh --native-panel` with an ephemeral publisher. Its
application archive SHA-256 was
`836653d542b7b331592b8266bd05536bacca471f8b747035e86d3b3178bb04d4`.
This archive differs from the fresh Debian installers. The final installed
revision matched 0ac9846. The fixture's before and after checks matched,
including tenant and account IDs, password hashes, extensions 109 and
110, trunk credentials, encrypted SMTP settings and CDR identifiers.

On 0ac9846, a real two-page T.38 transmission between two loopback Sofia
profiles on a single switch finished with a delivered job, a two-page
receipt and two CDR legs in one tenant. The scheduler delivered two
messages to a verified synthetic inbox through authenticated local SMTPS.
The only attachment was fax.pdf. It had a PDF header and two page objects.
The receiver confirmed the pre-update SMTP credential by digest.

The interruption fixture initially could not read its synthetic source in
the switch's private directory. A separate readable test TIFF resolved
fixture setup without changing spool permissions. Interrupting the next call after page one of eight yielded
SpanDSP result 49 on both legs. The job failed, the one-page artifact was
not marked received and both CDRs matched the tenant. An unused loopback
SIP port returned NORMAL_TEMPORARY_FAILURE with a failed job, no receipt
and one scoped CDR. These jobs were seeded as submitted and originated by
local ESL. No carrier, charge, outbound routing or browser upload was
involved. Authorization, ambiguous external outcomes and duplicate
callbacks have separate application tests.

The earlier single-page, multi-page, PCMU and T.38 pixel comparisons used
the older 696e3d1 lab guest. A hot profile restart with interrupted channels
on that guest crashed FreeSWITCH. Avoid live profile restarts. The cause
of that crash remains open. No such restart is required by the updater.

A new boot ID confirmed reboot after the final switch. Nginx, FPM,
PostgreSQL, Redis, FreeSWITCH, queue and scheduler timer were active.
Migrations, socket, internal Sofia, ESL, HTTP health, existing owner MFA,
retained numeric SMTP port and file digests passed. No pending update,
no FreeSWITCH restart on this boot and external fax remained disabled.
A direct single-hop customer upgrade, its actual data and carrier delivery
remain unverified. See the [operator guide](MAIL-FAX.md).

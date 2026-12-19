# CX Cloud integration security review

**Release decision** — Phase 0 OPEN. Production NO-GO. G0.0 APP_KEY BLOCKED — EXTERNAL EVIDENCE.

## Executive summary and source reconciliation

The review began at integration revision `c23f70b`. Git confirmed that the preceding `c40b43e` was its direct parent and that the change addressed documentation. The [reconciliation record](CONCURRENT-DEVELOPMENT-RECONCILIATION.md) records committer dates, trees, parents, file lists, prior workflow receipts and local branch preservation. The security changes cover operator authorization, FreeSWITCH input integrity, CI publication permissions and Docker package bootstrap. Draft [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) carries exact-source workflow receipts.

## Findings and root causes

| Priority | Result | Finding and disposition |
| --- | --- | --- |
| P1 | Confirmed, corrected in source | Operator call mutation routes shared generic Sanctum authentication and lacked an operator role check for sessions. The existing service checked tenant ownership. The routes now use the established administrative policy before reaching the service. Personal access tokens require an explicit `calls.manage` entry. |
| P1 | Confirmed, corrected in source | Docker used an unpinned Sofia-SIP branch and mutable FreeSWITCH tag. Docker now checksums exact input archives and pins the Debian base manifest. It verifies both patched source files against the native installer receipts. |
| P1 | Confirmed, corrected in source | Image CI had package write access and a publication branch in the build workflow. The replacement builds and validates a runner-local image for push, PR and dispatch with read access, regardless of inputs. |
| P2 | Confirmed, corrected in source | The Docker installer ran a downloaded shell script and accepted an unverified Compose binary. Bootstrap now uses the official APT repository, validates the signing key fingerprint and installs Engine and Compose as authenticated packages. |
| P1 | Confirmed, corrected in source | Native tenant directories inherited the shared group but a restrictive umask removed group traversal. Sofia rejected both synthetic registrations before the fix. The writer restores intended group access for the exact restricted mode under the managed setgid parent. Existing unrelated modes are preserved. |
| P1 | Boundary tested in part | Existing cross-tenant ownership and bridged-peer checks rejected foreign calls in service regressions. The Docker listener's wildcard bind alone did not establish access. Earlier hosted Docker and a Debian bridge fixture independently showed TCP drops for denied peers. Exact-head Docker qualification and native live SIP/CDR remain separately tracked. |

## Operator authorization matrix

The table covers hold, resume, blind and attended transfer, park, list parked, and pickup at `/api/v1/calls`. The generic active-call read endpoint keeps its existing tenant filtering. Consultation and paired mobile operator paths keep their separately scoped routes.

| Caller | Session | Personal access token | Call scope |
| --- | --- | --- | --- |
| Tenant administrator | Allowed | Explicit `calls.manage` | Own tenant only. Operations check the owned primary channel and applicable peer or retrieval channel. |
| Superadministrator with a tenant context | Allowed by the established admin middleware | Explicit `calls.manage` | The same tenant boundary applies. |
| Platform administrator without a tenant context | Denied | Denied | No global control through this API. |
| Supervisor, agent, regular user | Denied | Denied | These roles have no tenant-wide operator grant here. Scoped SIP or paired client controls retain their existing routes and policies. |
| Administrator with read, unrelated or wildcard-only bearer | Not applicable | Denied | No ESL session opens for the denied request. |

The request tests cover separate roles and tenants and verify that unauthorized requests issue no mutation to FreeSWITCH. The patch uses existing `EnsureAdmin`, tenant domain checks and service serialization.

## FreeSWITCH inputs and release governance

| Input | Identity and license |
| --- | --- |
| FreeSWITCH | 1.10.11, `f24064f7c9c2b939226712d3f498c17931386589`, MPL 1.1. |
| Sofia-SIP | `6dce59d35535e6dd3945c7b0f76dbf1ba884202d`, LGPL-2.1-or-later. |
| SpanDSP | `0d2e6ac65e0e8f53d652665a743015a88bf048d4`, LGPL-2.1 family. Retain the upstream component notices. |
| Base image and audio data | Debian Bookworm OCI manifest pinned by digest. The Callie 1.0.53 and music-on-hold 1.0.52 archives are fetched over HTTPS and content-checked. |

The source pin test verifies the three archives against the native revisions, the base image and the Hold and PostgreSQL patch contract. Debian security packages still resolve from authenticated Bookworm repositories at build time, so qualification does not claim bit-for-bit image reproduction.

CI has no publishing job, registry login or package write permission in the image workflow. The operator may select the approved `FREESWITCH_IMAGE` digest in `deploy/.env`; the installer resolves and pulls that same Compose image. An owner-approved release identity, digest, signing evidence and independently governed release process remain necessary before replacing the deployed artifact.

## Installer, ESL and regression evidence

Docker package bootstrap supports Debian Bookworm/Trixie and Ubuntu Jammy/Noble. An already working Engine and Compose installation can continue without automatic provisioning. The isolated APT fixture runs download rejection, invalid fingerprint, update failure, package failure, configuration cleanup and retry. Package transactions remain governed by APT; a failed host package transaction must be repaired before retrying the stack installer.

- **Simulated operator regression** — `php artisan test --filter='ActiveCallTest|ConsultationTest'` against isolated PostgreSQL, 27 tests, 226 assertions, zero assertion failures. The expanded native directory, extension lifecycle and operator regressions passed 54 tests and 413 assertions against isolated PostgreSQL. The Pest result cache was read-only during local testing. Use hosted CI for the exact-commit receipt.
- **Static supply and policy checks** — `python3 docker/freeswitch/test-source-pins.py`, ShellCheck, actionlint, and `bash deploy/tests/test-docker-packages.sh`. Independently checked the upstream archive hashes and applied Hold and PostgreSQL patches to the pinned FreeSWITCH source. The test configuration checks normal tag and digest resolution without installing anything.
- **Native Debian 12.15 at `fba7038`** — the pinned installation completed. After a full guest reboot, FreeSWITCH, PHP-FPM, Redis, PostgreSQL, Nginx, queue and scheduler reported active. `php scripts/qa-freeswitch.php` authenticated to ESL and HTTPS login passed. The encrypted backup timer was installed and a manual service invocation produced an archive with a valid outer manifest. The second Debian guest decrypted the archive and checked the inner manifest and pinned revision. Applying only the directory change to the disposable original guest restored both synthetic tenant registrations. Full native call and per-call CDR qualification, applying the archive on the recovery host and injected rollback remain open.
- **Docker ESL** — the candidate provisions a host nftables boundary, exercises rejection with the boot stamp absent, and retests the allowed connection and denied bridge after FreeSWITCH and Docker daemon restart in hosted CI. A passed native reboot of the standalone installation and the earlier synthetic bridge fixture do not qualify nested Docker on Debian.

Changed areas include `routes/api.php`, `ActiveCallController.php`, the authority and tenant regression tests, the FreeSWITCH Dockerfile and patches, Compose, Docker package bootstrap and its tests, the hosted workflows and engineering records. Check [PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) for the tested commit and run links.

## Release gates and resume point

Engineering remains **63/226 Verified**, V1 **38/75 Verified**. This review did not close a whole additional acceptance criterion. See the [external gate register](../ACCEPTANCE-BLOCKERS.md#external-gate-decisions). E02–E09 require carrier, public DNS/TLS, release signing, physical Android, independent pilot, audit custody, capacity/HA and prior-release evidence or decisions. For E01 collect redacted coverage for all serving copies, workers, old/active key status, backup and cache inventory, retained images and correlated alerts through the protected incident channel. Never publish key values or fingerprints linked to deployed systems.

Resume with exact-source Docker results, the native two-tenant SIP/RTP probe, per-call CDR correlation, encrypted restore on the second host and injected failed-upgrade rollback. Keep qualified environment, source SHA and evidence attached to each claim.

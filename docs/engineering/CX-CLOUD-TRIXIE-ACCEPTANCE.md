# Fresh Debian 12 and 13.8 installer acceptance

## Scope and qualification

The local branch `installer/debian13-native` descends from the clean
`installer/two-command-native` checkpoint
`d9cf4898e7b655de107225b120bcd47bd7a4ffaa`. Verified
`994b5c1cafe321ac2c21289638013c863980cce8` as its local implementation ancestor.
The remote integration head was `a4376862e6e1d128a4d1ae16ef5f73e98152db4f` and
PR #10 was open and draft.

The deployment runbook identifies the existing domain as `cx.erthi.org`, which
has an address in the local DNS lookup. These rehearsals use isolated names.
**BLOCKED** until clean installation, restart, SIP/RTP/CDR and the approved
official GitHub artifact are demonstrated at the applicable revisions. No
approval to install or publish is recorded here.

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

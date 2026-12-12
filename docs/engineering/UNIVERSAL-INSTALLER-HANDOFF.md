# NEXVARY CX Cloud — Debian installer handoff for Work

Start with host inventory. Run the commands on the authorized Debian host only
after confirming its identity and your authorized maintenance scope. During
inventory, record the Debian release, install method, detected revision, domain,
and service states. Keep configuration files and operational records in
restricted storage.

For a new disposable installation, skip to [Fresh native installation](#fresh-native-installation).
The maintenance bundle below lacks the signed native payloads required by
the packaged fresh installer.

## Stage the pinned bundle

Use the Release Bundle artifact for the approved commit. Confirm the workflow
verification succeeded and obtain the archive SHA-256 independently from the
approved build record. Choose a private working directory, then set the absolute
archive path and trusted digest. The extracted installer and the archive used
for upgrade must be from the same build.

```bash
: "${ARCHIVE:?Set the absolute path to the approved tar.gz archive}"
: "${EXPECTED_SHA256:?Set the independently verified SHA-256}"
umask 077
printf '%s  %s\n' "$EXPECTED_SHA256" "$ARCHIVE" | sha256sum --check --strict
bundle_dir=$(mktemp -d)
tar -xzf "$ARCHIVE" --strip-components=1 -C "$bundle_dir"
cd "$bundle_dir"
sha256sum --check --strict --quiet SHA256SUMS
cat installer/RELEASE
```

Run the following read-only operations with administrative access. Check the
result of each command before proceeding.

```bash
sudo bash ./install-cx.sh --check
sudo bash ./install-cx.sh --status
```

A `native` result identifies the conventional Laravel native path, a trusted
installed revision marker, and the standalone FreeSWITCH configuration.
Inventory can also report `fresh`, `legacy`, `fusionpbx`, `container`, `mixed`, `managed-pbx`,
or `unclassified`. Investigate any ambiguous deployment, missing version marker,
external switch, custom TLS layout, Docker/Compose environment, or service
manager before running a native mutation. For example, inspect local systemd
unit names, container names, and service paths without printing environment
variables or secrets. Apply the documented deployment-specific procedure once
identified. A host reported as fresh still needs operator confirmation that
there is no active deployment outside the standard paths.

### Custom-path and managed-PBX deployments

For a Laravel tree outside the standard native paths, an unknown installed
revision, or an app configured to manage an existing FusionPBX/FreeSWITCH, use
the [Debian 13 legacy migration gate](LEGACY-DEBIAN13-MIGRATION.md). The bundled
`installer/legacy-preflight.py` reports only allowlisted, non-secret metadata;
it does not connect to a database or mutate the host. A preflight report does
not make the deployment eligible for `--upgrade`, `--backup`, or `--rollback`.
Do not create native installer markers to bypass classification. Require a
trusted source revision, isolated database migration rehearsal, complete
encrypted backup/restore rehearsal, and an owner-approved maintenance window
before implementing or running a legacy cutover.

## Existing native deployment

Record the installed revision reported by `--check` as `CURRENT`. Review the
compatibility ledger for the installed-to-target path. In the maintenance plan,
schedule a call drain, protected backup, and tested recovery to an isolated
target. Check free space for the bundle, backup and application build. Review
external dependencies and the expected traffic interruption. Validate the
current service state before taking a backup. When the host uses its own CA,
pass the approved CA certificate path in `--ca-file` to `--verify` and
`--repair`.

```bash
: "${CURRENT:?Set installed_revision exactly as reported by inventory}"
sudo bash ./install-cx.sh --verify
AUTH=("--sha256=$EXPECTED_SHA256")
UPDATE=("--bundle=$ARCHIVE" "--upgrade-from=$CURRENT")
```

When the host has a publisher key or update sequence, obtain the approved
detached signature and signed manifest for this exact source revision and
archive. Set `MANIFEST` and `SIGNATURE` to their absolute paths, then use the
following `AUTH` array for the dry run and upgrade. The dry run validates
integrity, the pinned target and applicable signature and sequence policy in
temporary staging. It runs no installer or migrations.

```bash
: "${MANIFEST:?Set the approved manifest path}"
: "${SIGNATURE:?Set the approved detached signature path}"
AUTH=("--manifest=$MANIFEST" "--signature=$SIGNATURE")
```

After choosing the authentication mode, run the preflight.

```bash
sudo bash ./install-cx.sh --dry-run --for=upgrade "${UPDATE[@]}" "${AUTH[@]}"
```

Use the approved recovery **public** key and an existing root-owned backup
directory with mode 0700. Preserve the directory and the private recovery key
in separate approved storage. Verify outer checksums and rehearse recovery
against an isolated target as described in the [operator guide](../V1_OPERATOR_GUIDE.md#recovery-and-release-checks)
before authorizing production traffic on an upgraded installation.

```bash
: "${RECOVERY_KEY:?Set the recovery public key path}"
: "${BACKUP_DIR:?Set the private root-owned backup directory}"
sudo bash ./install-cx.sh --dry-run --for=backup \
  "--recovery-key=$RECOVERY_KEY" "--output-dir=$BACKUP_DIR"
sudo bash ./install-cx.sh --backup \
  "--recovery-key=$RECOVERY_KEY" "--output-dir=$BACKUP_DIR"

# Run the next command in the authorized maintenance window.
sudo bash ./install-cx.sh --upgrade "${UPDATE[@]}" "${AUTH[@]}"
sudo bash ./install-cx.sh --status
sudo bash ./install-cx.sh --verify
```

The upgrade also makes a private local PostgreSQL dump and configuration
snapshot before package or configuration changes. Capture the printed path.
The upgrade requires the expected installed SHA and supports the native
Nginx certificate layouts for Let's Encrypt and installer-generated
self-signed certificates. Preserve the domain and active HTTP/HTTPS scheme.
After a successful upgrade, compare the installed SHA with `installer/RELEASE`.
The loopback HTTP check and systemd statuses cover basic availability. Complete
the authorized functional checks for administration, tenant isolation, and
calls before restoring traffic.

## Fresh native installation

**Isolated lab only.** The [native package workflow](../../.github/workflows/native-packages.yml)
builds FreeSWITCH and the production frontend before installation. The
runner signs the packages and manifest with a temporary test key. Keep
the `TEST-ONLY` archive, bootstrap and key inside this rehearsal. Never
use them on a public host or publish them as release assets.

| Requirement | What to check |
| --- | --- |
| Operating system | Debian 13.8 Trixie or Debian 12 Bookworm, amd64, booted with systemd |
| CPU and RAM | At least 2 vCPUs and 2 GB RAM with at least 1,800,000 KiB effective under cgroup limits |
| Disk | At least 20 GiB free on each filesystem backing /var/www, /usr/local, /usr/src, /var/cache, /var/tmp and /opt |
| Base tools | Interactive sudo terminal, curl, CA certificates, Python 3 or jq. Bootstrap can install missing Git, iproute2 and OpenSSL. |
| Network | Working clock and DNS, HTTPS access to the pinned Git revision, Debian, Sury PHP, PGDG, Composer and PHP package sources |
| Lab TLS | A locally resolvable lab domain and a matching trusted certificate chain and private key on the guest |

These minimums cover installation. Measure concurrent call capacity separately.
The packaged fresh path performs no FreeSWITCH compilation or npm build on
the guest. The pinned application checkout, PHP dependencies and runtime
packages still require network access.

Select one host profile before starting.

- **Strict** requires a clean host. The pinned cloud images used for rehearsal
  need explicit `--pcre2=10.49` approval for the [reviewed library transition](CX-CLOUD-TRIXIE-ACCEPTANCE.md#reproduced-failures-and-changes).
  Verify the installed version and approved plan first.
- **Debian base** requires explicit `--profile=debian-base` and supported stock
  services. The rehearsal preinstalls Nginx, PHP 8.3 FPM, PostgreSQL 16,
  empty Redis and a verified Composer executable. Never combine this profile
  with the PCRE2 option. Stop and review conflicting ports, shared services,
  custom configuration, data or existing PBX software. Preserve them.

Before extraction, the [VM host](../../scripts/qa-debian-vm/host.sh) checks
the RSA-3072 signature on `rehearsal/DELIVERY` against a SHA-256 pin of
`test-public.pem` supplied through a separate workflow output for each
Debian suite. The [verifier](../../scripts/native/delivery.sh) reconstructs
the complete record using the expected commit, suite, architecture and
the exact archive and bootstrap bytes. It compares both checksum files
and regenerates the bootstrap from the checked-out source. The VM host
requires the archived key to match and the internal test marker to be present.
The trust boundary is this CI run. Anyone controlling the signing job
could also change the job output. A release needs a separate approved
trust anchor.

The [guest harness](../../scripts/qa-debian-vm/guest.sh) supplies the lab
certificate and temporary HTTPS endpoint. It checks the bootstrap hash
before execution. The bootstrap checks the suite, pinned archive digest,
manifest, file inventory, revision and signed packages before activating
`nexvary`. The second command is the single `nexvary install` invocation
with the guest domain, selected profile and either `--https=existing-cert`
or `--https=certbot` with a test email for the private ACME case.
The [test client](../../scripts/qa-debian-vm/probe.py) captures the initial
credential privately for login and replay checks. No public installation
commands are available for this test build.

### Certbot issuance and renewal

The fresh Certbot path uses the Debian Nginx webroot `/var/www/html`.
Both the default site and the installed HTTP redirect site must serve
`/.well-known/acme-challenge/` from this directory on port 80. Keep the
path root-owned, without symlinks or group or world write access. Review
a failed challenge before retrying. Do not stop Nginx to let Certbot bind
the port. Check that the renewal configuration uses `webroot`, that the
Certbot timer is active and that the saved deploy hook tests the Nginx
configuration and reloads it. Compare the serial presented on port 443
with the renewed certificate on disk.

This applies to newly issued lineages. Existing certificates retain their
renewal settings. Review any older standalone renewal configuration
separately before the next renewal window. The [Pebble test](../../scripts/qa-debian-vm/pebble.sh)
uses a private CA on loopback. Never copy its trust material or client
configuration to a real server. Public qualification still requires the
real hostname, correct public DNS, inbound HTTP, an approved email and
verification of the publicly trusted chain.

### Diagnose and resume

During installation, the terminal shows detected resources, the current
stage and the percentage of completed stages. Each stage counts equally
regardless of duration. Estimates use measured guest profiles with an existing
certificate. An unavailable estimate, including on Certbot, is expected
when there is no matching timing record.

If PuTTY disconnects, reconnect to the same system and repeat the **same
install command** in an interactive terminal. Preserve the release, domain,
TLS mode, email and profile options. Leave the systemd worker and lock files
alone. Only one terminal can attach. If it is still attached, close the
old session before retrying. If the worker finished in your absence, the
same command verifies the installed application before handing over any
pending password. Disable terminal logging. Save the password for
`nexvary.com` in a password manager immediately. A password already delivered
is never replayed. If delivery itself was interrupted, use authorized
account recovery.

For an application staging failure, record the step and exit status.
Check access to the pinned source for `source`, the expected Git commit
for `revision`, PHP and dependency availability for `composer`, or the
signed package and target filesystem for `frontend`. A status alone
does not establish the underlying cause. Keep full logs private.

A failed stage returns its name and the path to a root-only report. Fix the
cause and repeat with the same release and options. Keep
`/var/lib/nexvary-installer` and the deployment artifacts for review after an
interrupted run. Completed stages are reused. Interrupted phases validate known
resources when retried. After a failed migration, confirm database state and
review the migration before retrying. A fully completed rerun only performs
local verification. Use `sudo nexvary status` or `sudo nexvary diagnose`.
Diagnostics report unit health, the PHP-FPM socket, the Laravel PostgreSQL
connection and migrations, loopback HTTPS, and the internal Sofia profile.
Collect separate evidence for registered SIP endpoints, an end-to-end call
with two-way RTP, and the associated CDR.

### Release endpoint handoff

Fresh installation requires a suite-specific archive and bootstrap.
The generic Release Bundle and the temporary test signer cannot authorize
this path. Before any public handoff, obtain owner approval for a durable
signing identity and distribute its fingerprint independently. Build
and verify both Debian suites from the approved full revision. Bind the
matching archive SHA-256 and exact GitHub release URL into each bootstrap.
Independently record the bootstrap hashes. Verify the publicly served
bytes, file inventory, signed packages and full install on clean guests
before issuing operator commands. HTTPS authenticates transport. A digest
downloaded with the asset alone does not authenticate the publisher.
Public bootstrap signatures are unconfigured. See the
[native acceptance record](CX-CLOUD-TRIXIE-ACCEPTANCE.md).

## Repair and recovery

Use `--dry-run --for=repair` to check basic eligibility. `--repair` validates
Nginx and starts inactive application units when PostgreSQL, Redis, and
FreeSWITCH are already active. Use `--verify` afterward. Inspect unit logs for
failures and keep logs in restricted storage.

`--rollback` restores configuration from an explicitly selected, checksummed
snapshot whose recorded source revision matches the current installed revision.
It requires the named application, web and switch units to be stopped during an
authorized maintenance window. A snapshot without source revision metadata
requires manual review. Application code, packages, and databases follow the
separate recovery procedure.

```bash
: "${SNAPSHOT:?Set the exact /var/backups/nexvary/pre-upgrade-* directory}"
sudo bash ./install-cx.sh --dry-run --for=rollback "--snapshot=$SNAPSHOT"
# Stop the affected units during the authorized maintenance window.
sudo systemctl stop nexvary-scheduler.timer nexvary-scheduler.service \
  nexvary-queue nginx php8.3-fpm freeswitch
sudo bash ./install-cx.sh --rollback "--snapshot=$SNAPSHOT"
```

After a configuration rollback, review the restored configuration and Laravel
cache state before restarting the switch and application services. Run the
local availability and functional checks before admitting traffic.

For an interrupted upgrade or changed database schema, preserve the failed
state and the pre-upgrade snapshot. Follow the
[operator recovery guide](../V1_OPERATOR_GUIDE.md#recovery-and-release-checks)
to rehearse restoring the matching application revision, database, switch
configuration and protected files together on an isolated system. Obtain a
production decision before changing live data or switching traffic.

The integration-branch artifact is available for engineering rehearsal.
Production qualification is tracked in the
[V1 candidate ledger](../V1_CANDIDATE_QUALIFICATION.md).

## Remembering a browser for 30 days

On HTTPS, enter the password and choose **Remember this device for 30 days**
on the authenticator challenge. Use this only in a private browser profile.
The next login still requires the password. Signing out ends the session
and keeps the device grant. **MFA settings → Forget all devices** revokes
the account's grants, including any copied cookies. Sessions admitted through
a grant are challenged on their next protected web request.

The 30-day deadline starts at verification and does not slide. A recovery code,
the isolated QA login pause and the local engineering lease cannot create a
device grant. The password hash, authenticator generation and secret, account,
tenant access generation, roles, host and browser user agent bind the grant.
An update still requires the owner password and a fresh authenticator code.

## Native application updates from the owner panel

This is a separate application delivery path for a standalone HTTPS
installation in `/var/www/nexvary-cx`. The first installation of the local
runner is an administrative operation. The web application cannot provision
its own privileged service. An old panel can already submit preparation and
application requests if its owner operations API and socket protocol match.

1. Verify the deployed revision, healthy services and maintenance window.
   Check the protected recovery procedure before authorizing an update.
   For this first transition, only the new MFA device table may be added.
   The updater rejects removed or modified migrations and other new migrations.
2. Independently verify the distribution containing the runner, service
   templates and `UPDATE-NEXVARY.sh`. Install the approved publisher public
   key as a root-owned regular file at `/etc/nexvary/update-publisher.pem`.
   Supply the independently approved DER SHA-256 fingerprint as the sole
   argument to `installer/provision-native-updates.sh` under Bash as root.
   Never provision a rehearsal key on a customer server. The provisioner
   checks the profile and pins the key before enabling the local socket.
3. As system owner, open **Diagnostics and updates** and check the intended
   release channel. Choose **Download and verify a signed release**, select
   the version and confirm with your password and authenticator. Wait for
   completion and verify the prepared version. Select **Apply the prepared
   signed update** and enter your password and a new code. Acknowledgement
   means the request was accepted. Wait for the completed state, refresh
   the page, compare the installed revision, then verify login and services.
   Expect a short maintenance interval as the app and workers switch.

### Building and approving an update

Use a clean, disposable checkout at the target SHA. Build the production UI
and install locked production Composer dependencies in CI as in
`.github/workflows/panel-update.yml`. Run `scripts/panel/build.sh` under Bash
with the exact checkout SHA and a fresh output directory. Inspect and scan
the resulting files. Never include the deployment's configuration, live
storage, credentials or signing material. The owner runner only retrieves
assets from the fixed project on GitHub.

The four assets are `release.tar.gz`, `release.manifest`, `release.sig` and
`native-app-v1`. The last is a discovery hint. Only the signed manifest
authorizes a transition. Follow the [six-line signing format](../deployment/MANAGED-FIELD-UPDATE.md#release-admission)
with the exact native starting SHA, target SHA, next monotonic sequence,
publisher fingerprint and archive digest. The archive also carries
`installer/NATIVE-APP`, `installer/RELEASE` and `SHA256SUMS`.
The privileged runner authenticates the manifest before downloading the
archive and repeats admission at installation. It accepts no arbitrary URL,
shell command, package operation or managed PBX operation.

### Recovery boundaries

Application code and prebuilt assets switch locally. The active storage
directory and environment are preserved. There is no APT, Node, Composer
or FreeSWITCH build step on this path. A failed switch attempts to restore
the previous code and verify it. An additive database migration may remain.
No database restore is automatic. If the host loses power or recovery fails,
stop and inspect the root-only stage named by `/etc/nexvary/panel-pending`,
the revision marker, signed sequence and service state. Protect all copies of
the environment and locate the single live storage tree before any manual
recovery. A pending marker prevents another switch. Do not remove it to
force admission. No AWS recovery resources are created by this path.

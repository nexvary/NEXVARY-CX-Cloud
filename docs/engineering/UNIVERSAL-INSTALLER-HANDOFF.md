# NEXVARY CX Cloud — Debian installer handoff for Work

Start with host inventory. Run the commands on the authorized Debian host only
after confirming its identity and your authorized maintenance scope. During
inventory, record the Debian release, install method, detected revision, domain,
and service states. Keep configuration files and operational records in
restricted storage.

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

The current production-target candidate is Debian 13.8 amd64 with systemd.
The lab should match the existing server profile of two vCPUs, 2 GB RAM and
a 60 GB disk. Record actual free space on the disk-backed filesystems, memory,
CPU architecture and systemd state. Keep the live host out of the lab.
The plan uses the existing deployment domain `cx.erthi.org` only at the
authorized installation. Use a separate DNS name for rehearsal.

1. Prepare blank Debian 13.8 and Debian 12 amd64 guests, each with systemd, two
   vCPUs, 2 GB RAM and 20 GiB free on its disk-backed build and installation
   filesystems. Confirm that curl, CA certificates, sudo and Python 3 or jq
   come with the image. The bootstrap installs missing Git, iproute2 and
   OpenSSL from the detected Debian suite after it verifies the release.
   Record a recoverable checkpoint and check existing services and sockets.
   Admission stops if it finds a shared PostgreSQL, Redis, PHP-FPM, Nginx,
   FreeSWITCH or FusionPBX deployment. Review any remaining configuration
   with the operator before retrying.
2. Use a fully qualified name resolved by lab DNS or the host resolver.
   Make the signed Debian suite, Sury PHP, PGDG and NodeSource repositories
   reachable, together with the exact Git revision, source archives, Composer,
   Packagist and npm. The scoped APT plan uses pinned archive keys,
   resolves and downloads without changing the host's APT sources, and admits
   no package removals. Keep the package plan with the acceptance evidence.
3. Verify the candidate archive SHA-256, internal checksums and release marker.
   For local-only revisions, seed a root-owned bare mirror on the isolated
   guest with the exact Git commit. Map the canonical repository URL for the
   installation process. The lab URL serves the generated bootstrap and
   exact archive over HTTPS using explicitly trusted lab certificate material.
   Obtain `NEXVARY_BOOTSTRAP_SHA256` from the trusted lab build record.

   ```bash
   (set -euo pipefail; file=$(mktemp); trap 'rm -f "$file"' EXIT; curl --disable -fsSL --proto '=https' --proto-redir '=https' "$NEXVARY_BOOTSTRAP_URL" -o "$file"; printf '%s  %s\n' "$NEXVARY_BOOTSTRAP_SHA256" "$file" | sha256sum --check --strict; sudo bash "$file")
   sudo env GIT_CONFIG_COUNT=1 \
     GIT_CONFIG_KEY_0=url.file:///srv/nexvary-lab-source.git.insteadOf \
     GIT_CONFIG_VALUE_0=https://github.com/nexvary/NEXVARY-CX-Cloud.git \
     nexvary install --domain=pbx.nexvary.test
   ```

4. Use `sudo nexvary diagnose`, sign in as the initial owner and verify the installed revision,
   app login, PostgreSQL and migrations, Nginx, PHP-FPM socket and FreeSWITCH
   ESL. Repeat after reboot. Qualify authenticated SIP, two-way RTP and the
   associated CDR with isolated test peers and repeat installation with the
   same options.

### Diagnose and resume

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

Package the approved commit with the Release Bundle workflow and retain the
verified artifact SHA-256 and Git tree. After owner approval, generate the
exact bootstrap from the checkout with:

```bash
bash installer/generate-bootstrap.sh "$VERSION" "$COMMIT" "$EXPECTED_SHA256" "$HTTPS_ARCHIVE_URL" > bootstrap.sh
```

The planned publication uses a fixed GitHub release for the reviewed commit
in the official `nexvary/NEXVARY-CX-Cloud` repository. Publish the exact archive
and generated bootstrap together after approval. Configure the bootstrap with
that release's archive URL. Validate the served bytes and both approved
digests before issuing the two deployment commands. HTTPS authenticates the
transport. The first command checks a bootstrap SHA-256 from a trusted build
record before running it. The script then checks its embedded archive SHA-256,
every bundled file, and the pinned commit. Public bootstrap signatures are
unconfigured. The managed upgrade signer applies where a publisher key was
already provisioned. See the [native acceptance record](CX-CLOUD-TRIXIE-ACCEPTANCE.md)
before requesting publication.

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

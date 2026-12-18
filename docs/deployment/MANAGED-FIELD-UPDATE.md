# Update the dedicated managed CX deployment

The managed profile updates the existing application in
`/srv/nexvary-cx-managed`. It uses the existing dedicated PHP-FPM service
and selects that service's PHP version. It keeps PostgreSQL, Nginx,
FusionPBX and FreeSWITCH running. The updater preserves the existing
`.env`, PHP-FPM configuration, application storage and PostgreSQL data.
It holds an operations lock for update and rollback.

## Release admission

### Update 17 recovery constraints

For a future authorized rehearsal, reconcile active calls, holds and posted amounts before taking a consistent encrypted database and media snapshot. Preserve application keys and authorized previous recording keys in separate protected custody. Restore to a network-isolated copy first. Reject a truncated archive. Compare tenant balances, invoice totals, reversal links, holds, monthly limits and media digests. Verify a known recording through authorized playback, repeat without its key and require denial. Never print the keys or copy production media into CI.

Legacy accounts must retain a null monthly limit unless explicitly configured. Zero is a real cap. Older code cannot enforce these new limits. Keep paid routes unavailable during recovery until the enforcing version and reconciliation are confirmed. Never drop populated reversal links. The reverse migration refuses this operation. Preserve post-snapshot entries and reconcile them with the restored ledger before reopening service. No live rollback or release is authorized by this note.

Use a trusted copy of UPDATE-NEXVARY.sh and the approved release files.
The archived bytes, starting revision, target revision and monotonic
sequence must match the detached signed manifest. Provision the approved
publisher's public key as root at `/etc/nexvary/update-publisher.pem`.
Keep the private signing key outside the web server. Provision the approved
recovery recipient’s public certificate as a root-owned regular file at
`/etc/nexvary/backup-recipient.pem`. Keep its private recovery key separately
in approved custody. The updater validates the certificate before an upgrade
can stop PHP-FPM. A GitHub download
checksum alone is insufficient for this profile.

The owner opens **Diagnostics and updates**, checks the intended release
channel, and selects the release in **Download and verify a signed release**.
A managed GitHub release exposes `release.tar.gz`, `release.manifest` and
`release.sig`. The local owner runner verifies the publisher signature before
downloading the archive and runs signed check-only admission before marking
the release prepared. The owner can then install, follow the operation state,
or roll back from the same panel. Preparing and installing each require the
owner password and a fresh authenticator code.

An existing installation with the older owner runner needs the one-time
operations bootstrap from the approved release. This places the fixed
service and helper files independently of the web user. Later release
preparation, installation and rollback use the panel.

After the final lab qualification, freeze the archive and the matching
CycloneDX runtime SBOMs. Validate the SBOMs against the dependency locks with
`node scripts/check-runtime-sboms.mjs`. Prepare `SHA256SUMS` for the archive,
manifest, detached signature and SBOMs. The authorized publisher verifies
the archive digest, exact starting revision `f8f8cbc5a1e330c03e73969959f8506f5aa5cec2`,
target revision and next sequence before signing the following six lines in
order, with one line feed after each:

```text
schema=nexvary-update-v1
publisher_key_sha256=<SHA-256 of the admitted public key in DER encoding>
sequence=<approved release sequence>
from_revision=<exact field revision>
target_revision=<exact qualified commit>
archive_sha256=<SHA-256 of the frozen archive>
```

Sign in the publisher's approved signing environment. Confirm the signature
using the approved public key that the deployment admits. Generate
the checksum list after signing. Keep the private key out of the archive
and the deployment.

```sh
openssl pkey -pubin -in "$PUBLISHER_PUBLIC_KEY" -outform DER | sha256sum
openssl dgst -sha256 -sign "$PUBLISHER_PRIVATE_KEY" -out release.sig release.manifest
openssl dgst -sha256 -verify "$PUBLISHER_PUBLIC_KEY" -signature release.sig release.manifest
```

From an authorized shell, with the actual manifest, signature and archive:

```sh
sudo bash UPDATE-NEXVARY.sh --managed-fusionpbx \
  --bundle=/path/to/approved.tar.gz \
  --manifest=/path/to/approved.manifest \
  --signature=/path/to/approved.sig \
  --upgrade-from=INSTALLED_40_CHARACTER_COMMIT
```

Add `--check-only` to verify the release without switching services. Read
the installed revision from `/srv/nexvary-cx-managed/.git/HEAD`. A different
deployment profile or a changed migration tree requires a separately
qualified upgrade. This release path requires the same migration files
and preserves the existing database through both directions of the switch.

The updater builds the signed target commit outside the serving tree,
copies runtime data after stopping the dedicated FPM service, creates a
PostgreSQL recovery export in a protected directory and switches the application
tree. Activation requires the dedicated PHP-FPM socket to accept a
connection, a valid local HTTPS health report and a database with no pending
migrations. The same readiness checks apply to rollback and recovery. A
failed activation attempts to collect the last 30 entries for the dedicated
service in `service-journal.log` inside the protected snapshot. An activation
failure restores the previous application tree when
the preserved revisions match the switch record. Database exports are streamed
through OpenSSL CMS with AES-256-GCM into `database.dump.p7m`. The durable
filename is committed after the export and CMS structure checks complete.
The protected snapshot also contains prior runtime files and private logs.
Keep the snapshot and any decryption work in approved restricted storage.

## Interrupted operation

The updater holds the same operations lock for update, rollback and
interruption recovery. It records the source, target and switch paths before
stopping PHP-FPM. If an interruption leaves `pending-switch.json` in the
reported snapshot, confirm the active service and snapshot provenance before
using the trusted updater's recovery command.

When HTTPS is available, the owner operation runner can recover the sole
protected pending switch. It reports a terminated job as interrupted after
the operation lock has been released. Use the CLI path below when HTTPS is
unavailable or the interrupted layout needs inspection.

```sh
sudo python3 -I installer/managed-update.py recover --snapshot="$APPROVED_MANAGED_SNAPSHOT"
```

Recovery verifies the recorded revisions before restarting the pre-switch
application. If the candidate had already served traffic, recovery copies its
runtime data back before the code switch. PostgreSQL data stays in place.
An ambiguous layout or failed service verification keeps the recovery record
for authorized inspection. A new operation is blocked while a pending switch
exists.

For a protected directory from an interrupted **legacy clean cutover**, use
the read-only inventory. It reports the planned database or role, the on-disk
vhost fingerprint comparison and the locations of retained trees. It never
prints the setup token or retires a path.

```sh
sudo python3 -I installer/legacy-clean.py recovery-status --recovery="$APPROVED_LEGACY_RECOVERY_DIRECTORY"
```

## Explicit rollback

Use the updater from the approved release and the exact protected snapshot
reported by the successful upgrade:

```sh
sudo python3 -I installer/managed-update.py rollback \
  --snapshot=/srv/.nexvary-cx-update-XXXXXXXX
```

Rollback retains writes from the newer release in PostgreSQL and copies
current application storage to the restored code. It does not roll back
the admitted publisher sequence. The PostgreSQL recovery export requires a separately authorized restore.
In the isolated recovery environment, decrypt it using the approved private
recovery key into protected storage. Require successful authenticated
decryption before inspecting it with `pg_restore --list` or importing it into
the restore database. A code rollback retains the live PostgreSQL data.

## Managed owner services

Provision the managed services on the qualified host after the signed
release is active. The provisioning scripts run as a host administrator
and install root-owned files. PHP-FPM uses its dedicated account.

- `installer/provision-managed-services.sh notifications` starts a private
  Unix-only Redis instance and a PHP-version-specific systemd timer. The
  timer runs Laravel scheduling and drains the encrypted recovery and
  invitation queue. It stops with the dedicated CX service and skips
  releases that predate the managed worker. Install `redis-server` and
  `redis-cli` as host prerequisites.
- `installer/provision-managed-services.sh operations` installs a socket
  runner for the fixed operations shown under Settings. The web layer
  requires the owner's password and a fresh authenticator code. The runner
  accepts the dedicated CX Unix account and serializes changes. Its
  protected state contains the most recent operation and backup files.
- FusionPBX 5.6.8 remains the configuration writer under `www-data`.
FreeSWITCH runs as `nexvary-freeswitch`, and the scoped gateway broker runs
as `nexvary-cx-fusionpbx`; all three UIDs must differ from one another and
from the CX application account. Read-only ACLs let the switch and broker
consume the configuration they need while FusionPBX retains ownership and
write access. The Sofia private key and the CDR/outbound credentials are
root-owned and readable only by the FreeSWITCH secret group. The broker can
read the public Sofia key and tenant map, but cannot read the private key or
the FreeSWITCH-only sidecar.

FusionPBX regenerates `xml_cdr.conf.xml` from its template. The installer
adds the protected CX include to the root-owned template and leaves the
active generated file under FusionPBX ownership. CX credentials remain in
`/etc/nexvary/fusionpbx-cdr.xml`, outside the web-writable directory. A
pre-load module file ensures `mod_xml_cdr` is available after a switch start
without editing FusionPBX's native module configuration.

The owner runner writes managed downloads to its private operations
directory. The signed source revision and sequence are checked again when
installation starts. Previously approved offline releases can still be
staged under `/etc/nexvary/owner-update` for recovery.

The scoped outbound route uses the configured gateway Caller ID and ascending
route priority. Failover applies only to eligible gateways for the same
destination after a gateway or transport failure. Emergency freezes and
configured call admission checks continue to apply. Preserve native FusionPBX
disk CDR logging when enabling the CX HTTPS sender. The identity transition
uses `installer/fusionpbx/provision.sh <switch-group> --call-runtime
--maintenance-window-approved`. It first requires an empty active-call count;
when the running switch identity must change, FreeSWITCH is restarted and its
new UID is verified. Run that transition only inside an approved maintenance
window. If the switch reports active calls or the new service fails to start,
the change is refused or its unit, key metadata, ACLs and configuration files
are restored. Sites with another active vendor HTTP CDR destination require
separate migration before enabling the CX sender.

bundle when the release changes them. Interactive renewal targets the site's
Certbot certificate without Certbot's scheduled-renewal delay and
reloads Nginx after testing its configuration. Restore reads
`database.dump.p7m` and `recovery.key` from `/etc/nexvary/owner-restore`,
a root-only inbox on an authorized recovery host. It authenticates the
ciphertext before importing into a separate PostgreSQL database using a
temporary restricted login. Use PostgreSQL tools from the live server's
major version for backup and restore.

## Field qualification

An engineering test key proves the verification path only. A public
update requires an authorized publisher, a signature for the actual
installed revision and confirmation of key provisioning on that
installation. Production carrier registration and end-to-end calls require
the provider and existing PBX attachment. An independently scoped,
authenticated FusionPBX write adapter is required to manage that
installation's gateways from CX. Keep the lifetime of any trusted-browser
lease bounded to loopback engineering instances. SMTP configuration
requires an operator-approved host allowlist and the owner’s password and
authenticator code.


See [final managed acceptance](../engineering/FINAL-MANAGED-ACCEPTANCE.md)
for the simulated service and real database-restore evidence, and the
remaining native Debian and field gates.

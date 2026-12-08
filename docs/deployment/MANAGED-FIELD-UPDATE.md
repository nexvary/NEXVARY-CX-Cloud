# Update the dedicated managed CX deployment

The managed profile updates the existing application in
`/srv/nexvary-cx-managed`. It uses the existing dedicated PHP-FPM service
and selects that service's PHP version. It keeps PostgreSQL, Nginx,
FusionPBX and FreeSWITCH running. The updater preserves the existing
`.env`, PHP-FPM configuration, application storage and PostgreSQL data.
It holds an operations lock for update and rollback.

## Release admission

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

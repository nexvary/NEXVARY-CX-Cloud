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
Keep the private signing key outside the web server. A GitHub download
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
PostgreSQL recovery dump in a protected directory, switches code and checks
local HTTPS and DB-backed migration status. A normal activation failure
restores the previous tree. Logs and the dump stay in the root-owned
0700 snapshot directory. The dump contains live data. Treat it as sensitive.
A forced process termination or power loss requires inspecting the
reported snapshot before retrying.

## Explicit rollback

Use the updater from the approved release and the exact protected snapshot
reported by the successful upgrade:

```sh
sudo python3 -I installer/managed-update.py rollback \
  --snapshot=/srv/.nexvary-cx-update-XXXXXXXX
```

Rollback retains writes from the newer release in PostgreSQL and copies
current application storage to the restored code. It does not roll back
the admitted publisher sequence. The PostgreSQL dump is a recovery file
for a separately authorized database restore. It is not imported by a
code rollback.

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

# Debian 13 legacy deployment: discovery and migration gate

This runbook describes the inspected CX host shape and the supported boundary of
the installer at this revision. It is a Work-side engineering plan, not approval
to mutate a production host. The instance must be re-inventoried before use.

The two-command fresh installer has a separate gate and rejects recognized
FusionPBX deployments. Begin the legacy path with a read-only inventory of
the installed revisions, database ownership and schema, switch profiles and
dialplan, TLS paths, live registrars and service identities. Rehearse on a
matching isolated copy before an authorized cutover. Keep FusionPBX authoritative
until the adapter, recovery and tenant isolation are demonstrated.

## Inspected deployment facts

The supplied discovery record identifies Debian 13 at `cx.erthi.org`, with the
active Laravel tree at `/srv/nexvary-cx-web-5d90d10`, Nginx, PHP-FPM 8.3,
PostgreSQL 16 and a locally managed FusionPBX/FreeSWITCH installation. The app
uses PostgreSQL database `nexvary_lab`; FusionPBX has a separate database and
contains one domain and two extensions. A separate `nexvary_update_5d90d10`
database also exists and must be preserved until its purpose is established.
The Laravel app has 13 migrations recorded as applied. The target tree contains
45 additional migrations. The deployed source revision is not proven: there is
no trusted installer marker or Git checkout, and only a subset of files matched
the candidate source. Treat the source/schema pair as unknown until recovered
from a trusted build/deployment record.

The app is configured for `FREESWITCH_FUSIONPBX=true` and ESL on loopback port
8021. FreeSWITCH is active and FusionPBX is populated; this is a managed PBX,
not leftover package debris. Redis is absent; the app selects file cache and
sessions and `QUEUE_CONNECTION=sync`, with no persistent queue/scheduler units.
Those observations explain why Redis and workers are inactive; they are not a
reason to install or start duplicate services during migration.

The current installer supports Debian 13 and tests it in the OS/dependency
matrices. Its application upgrade, backup and rollback operations are limited
to its classified native layout. It does not support this custom `/srv` tree,
unknown installed revision, managed-PBX topology or its database migration
history. Do not remove Nginx site links, create an installed-revision marker,
change the app to standalone mode, or invoke native `--upgrade` to bypass these
guards.

## Selection: side-by-side application candidate

Prefer a versioned candidate tree beside the existing `/srv` release over
replacing the active code in place. It gives an atomic Nginx root switch and
keeps the prior code available. It does **not** make the database migration
side-by-side: both trees point at the same database unless an isolated database
copy is provisioned. Therefore:

1. Rehearse all target migrations on a separately restored PostgreSQL copy and
   synthetic/approved data. Confirm application queries, tenant boundaries and
   PBX mappings there. Never rehearse against the live database.
2. Build and validate the candidate without connecting it to the live PBX or
   processing jobs. Keep one active CX controller for the shared FreeSWITCH;
   stop/disable the previous controller before enabling the new controller.
   Two app versions must never issue ESL mutations concurrently.
3. In one approved maintenance window, drain calls, capture and verify a
   consistent encrypted backup, stop writers/workers, then take the final
   database snapshot. Apply only rehearsed migrations. Switch the Nginx
   document root/FPM pool atomically while retaining existing TLS paths and
   domain. Start one controller and validate it before admitting traffic.
4. If application code fails before a schema change, switch Nginx back. If a
   schema migration has run, do not point old code at the newer database unless
   compatibility was proven. Restore the matching pre-change database and
   application/configuration together only after the owner approves data-loss
   implications. Installer `--rollback` restores limited configuration; it is
   not application/database recovery.

An in-place code replacement is riskier here because the running `/srv` tree
has no trusted release identity and the installer cannot create a matching
recovery snapshot for it. A fresh install on the same host is also unsafe: it
would compete for Nginx/TLS, PostgreSQL and FreeSWITCH resources and does not
provide a data migration path.

## Read-only custom-path inventory

Extract and verify a reviewed bundle first. The following command reads the
legacy `.env` only for an allowlist of non-secret values and does not run
Laravel, connect to PostgreSQL, or change files. Its output is inventory only;
it deliberately cannot authorize an upgrade.

```bash
sudo python3 ./installer/legacy-preflight.py \
  --app-dir=/srv/nexvary-cx-web-5d90d10
```

For database migration status, use a separately reviewed read-only query in the
maintenance rehearsal environment. Do not run arbitrary old `artisan` commands
on production as part of discovery. Capture migration status, table/column
inventory, row counts for protected entities, PostgreSQL version/extensions,
and relevant foreign-key/index definitions without dumping credentials or
personal data into the engineering report.

## Backup and restore qualification

The native encrypted backup command is not eligible for this deployment. A
legacy backup is acceptable only when it includes, at minimum:

- consistent PostgreSQL dumps for the CX, FusionPBX and update databases, plus
  global roles/privileges;
- the full active application tree including `.env`, `APP_KEY`, storage/media,
  and any locally changed files;
- Nginx virtual host and PHP-FPM pool configuration, existing certificate
  chain and protected private key (retain exact ownership/modes);
- FusionPBX and FreeSWITCH configuration, ESL credentials, dialplan, SIP
  profiles, gateway/extension configuration, certificates, systemd units and
  secrets;
- inventory of enabled services, package versions, users/groups, listening
  ports and DNS/TLS details.

Encrypt the backup using the organization's approved recovery key, keep the
private decryption key separately, verify every ciphertext/checksum, and
restore to an isolated host/database. A file checksum alone does not prove a
usable database restore. Compare protected row counts and login/health paths on
the isolated restore before any production decision. The actual host has not
been accessed for this work, so no backup or restore is claimed as completed.

## Work execution variables and gates

Use only after verifying the instance identity, account, scope and actual source
revision. Never use a revision inferred from a directory suffix. `CURRENT` is
not known from the discovery record and must not be populated until a trusted
source is recovered.

```bash
: "${ARCHIVE:?absolute path to the independently reviewed bundle tar.gz}"
: "${EXPECTED_SHA256:?outer tar.gz SHA-256 from the reviewed build record}"
: "${CURRENT:?trusted exact deployed source SHA; otherwise STOP}"
: "${RECOVERY_KEY:?approved public recovery-key path}"
: "${BACKUP_DIR:?private root-owned directory, mode 0700}"
umask 077
printf '%s  %s\n' "$EXPECTED_SHA256" "$ARCHIVE" | sha256sum --check --strict
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
tar -xzf "$ARCHIVE" --strip-components=1 -C "$tmp"
(cd "$tmp" && sha256sum --check --strict --quiet SHA256SUMS)
printf 'bundle_revision='; cat "$tmp/installer/RELEASE"
```

Do not continue with the native command sequence below on this legacy host.
First, a reviewed Legacy Migration implementation must explicitly support the
custom root, managed PBX, database selection, encrypted full backup/restore,
and a rehearsed migration plan. Then run its dry-run against an isolated
restore, not production. Production execution still requires an owner-approved
maintenance window and verified recovery. The existing `--upgrade` and
`--backup` commands should reject this layout; that refusal is intentional.

## Acceptance evidence still required

- authoritative deployed source SHA and exact schema/migration status;
- isolated restore of all databases/configuration, followed by verified
  rehearsal of all target migrations and old-to-new data invariants;
- conflict-free Nginx/PHP-FPM and service cutover with one FreeSWITCH controller;
- live owner login, tenant isolation, billing, TLS, two test SIP registrations,
  internal two-way call and CDR/IVR/ring-group/queue checks;
- approved maintenance window, backup location/key custody and rollback owner.

Until every item is evidenced, deployment decision is **NO-GO**. No external
paid calls are part of acceptance.

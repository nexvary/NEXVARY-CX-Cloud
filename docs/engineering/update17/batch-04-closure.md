# Update 17 · Billing batch 04 · Ledger ownership

**Final decision** · [B44 VERIFIED after Debian 12 and 13 upgrade and recovery](batch-04-recovery.md). 173/253 verified, 80 open. The following first checkpoint preserves its original result and missing inputs.

## First checkpoint

**B44 — سجل محاسبي غير قابل للتعديل المباشر. PARTIAL → PARTIAL.**
[Source 07acd2ffa071da4fcb2a281cf3d05097d1f82bee](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/07acd2ffa071da4fcb2a281cf3d05097d1f82bee) follows [batch 03 evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/9d52a4724998900cf1e563c9371c1332f5844f74). The [applied guard](../../../database/migrations/2026_12_20_000002_guard_billing_ledger.php) is unchanged. The [draft](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/14) records the separate evidence revision and terminal Actions results.

The restricted service could post, rate, invoice and reverse. Both pinned VM upgrades stopped at the baseline download. Full system service and recovery coverage is outstanding. Keep 172/253 verified and 81 open, comprising core 119/152, billing 45/86 and outbound 8/15. All 253 IDs, positions, criteria, historical fields and decisions match the starting register. Only B44 evidence changed. B61, B48, B72, B18, B67 and B68 remain verified. B71 still needs an independent authorized supplier statement. No release, production signature, update channel, real call or money movement.

## Permission matrix

D is `nexvary_cx` on native and Compose, or a dedicated `nexvary_cx_clean_*` database on managed installations. The policy refuses restore and FusionPBX names. [SQL policy](../../../installer/database/roles.sql) · [Laravel connection check](../../../installer/database/session.php) · [Private native job](../../../installer/database/native.sh) · [Compose jobs](../../../compose.yaml)

| Object or operation | Earlier path | After the job |
|---|---|---|
| Web, queue and scheduler | Native D owned the database. Docker D was the image bootstrap superuser. | D on native and managed, `nexvary_cx_web` on Compose. No memberships, superuser, replication, bypass RLS, database or role creation. |
| Database, public schema, app tables, dependent sequences, trigger functions | Owned directly or through database ownership by the original installer login | D_owner NOLOGIN. Service has CONNECT and schema USAGE. PUBLIC has no database or schema access. No service CREATE or TEMP. |
| Schema migration | Same credentials as service | D_migrate logs in for a single job as D_owner. Ten-minute credential validity, advisory lock, private cache path. Finish removes LOGIN, password and owner membership. |
| billing_ledger_entries and billing_invoice_entries | Owner could disable protection | SELECT and INSERT only. No UPDATE, DELETE, TRUNCATE, TRIGGER or ownership. |
| migrations, billing_hold_coverage | Owner | SELECT only. No migrations sequence grant. |
| billing_hold_history, call_charges, invoices | Owner | SELECT, INSERT and UPDATE. |
| Other listed application tables, including billing_accounts and outbound_call_reservations | Owner | SELECT, INSERT, UPDATE and DELETE. This is a shared application role. Per-feature minimization beyond this matrix is unproven. |
| Application sequences and functions | Owner and default public function execution | USAGE on dependent application sequences except migration IDs. No direct EXECUTE on trigger functions for PUBLIC or service. Owner default function EXECUTE revoked from PUBLIC. New relations need explicit review. |
| Guard | Always-enabled statement trigger, owner could bypass it | Owner of table and function is D_owner. Body digest, invoker mode, function identity and trigger mask checked. Guard `A` covers all three statements. Authorized owner DDL still works. |

The PostgreSQL sidecars alone share the admin socket with PostgreSQL. Fresh Compose uses `nx_bootstrap`. On an old official-image volume the original OID 10 bootstrap remains a local administrator with its network password cleared. The web password belongs to the separate web role. The one-shot app job reads a private handoff file, uses no shared service cache or storage, and exits before the finalizer deletes the file and enables service login. On native systems a separate OS user `nexvary-migrate` runs PHP in a temporary copy without runtime caches, with the secret on stdin. PostgreSQL administration stays in psql. Native panel history checks and managed path checks include the three December 20 migrations by digest. Managed updates with no additions only check pending migrations.

These controls protect posted rows against the service. They do not prevent false new entries by a compromised writer, direct changes to other mutable business tables, privileged administration, or a compromised host, image or Docker daemon.

## Coverage by path

| Path | Clean install | Earlier ownership and restart | Recovery and limits |
|---|---|---|---|
| Debian 12.15 and 13.8 native database stages | PostgreSQL 16, PHP 8.3.38 and 8.4.29. Exercised nx_configure_postgresql, permissions, migration and cache in separate disposable containers. | Migrated populated owner schemas. Re-ran configuration, migration and PostgreSQL restart. Cached Laravel reported D/D, all four owners D_owner and guard A. Opening 100.000000 and debit to 98.800000 retained. | Native service interruption fixtures passed. Full OS installation and FPM, queue and timer recovery under systemd remain unverified. |
| Native panel VMs | Existing candidate required | Both Debian jobs stopped before boot. No VM upgrade credit. | [Run 50599594988](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599594988) built the unsigned archives. Both download steps failed for test-signed-{bookworm,trixie}-de17469bf7dab753712659b4403d9498e8eb4f95. [Run 48987122699](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699) and both name queries returned zero artifacts. Retention was seven days. Preserve the exact pins. |
| Managed, Debian 13.8 | Exercised private job in managed layout on PostgreSQL 16. Full FusionPBX install outstanding. | `nexvary_cx_clean_rehearsal` with an existing synthetic ledger and invoices. Cached connection verified after a new process. | Invalid path stopped the job, login stayed disabled. Retry with status succeeded. Real encrypted dump and managed restore produced a separate database with connections disabled, NOLOGIN owner and null password. Service data matched. No promotion or live PBX. Managed Debian 12 end-to-end remains open. |
| Compose PostgreSQL 16 Bookworm | New named volume, distinct administrator. All three jobs exited 0. | Separately initialized the previous Compose definition with original OID 10 owner and loaded synthetic financial data. Reused that volume without reinitializing. Web, worker and scheduler on both paths reported web/web, all owners nexvary_cx_owner and A before and after restart. All five running containers became healthy. | Re-ran provisioning after a prepare-only stop. Compared ordered ledger, accounts, invoices, links and charges before transfer, after and after service restart. Local database and service subset used prebuilt assets, local vendor and a local PECL Redis 6.2.0 archive after PECL discovery failed. Full image build belongs to hosted Docker. |
| Local PostgreSQL 17.12, PHP 8.4.27 | Isolated SCRAM cluster | Real original native owner and retained data, separate authenticated logins | Unknown relation and membership refused. Interrupted preparation, stale credential rejection, disabled guard refusal, retry and owner maintenance tested. |

The Compose comparison digest was `668525993f805dca3e9d24db07cae1cad3d1f0d54a609089b14bdf174bfaba31` on that synthetic dataset. Five balances in sequence were 100.000000, 98.800000, 99.300000, 99.800000 and 99.300000. Each of three additional local races observed two blocked workers. Duplicate posting and duplicate reversal attempts left one matching reversal and one invoice link. No customer snapshot or credential is included.

## Negative and positive controls

[Denial probes](../../../installer/tests/ledger-denials.php) used direct PDO SQL and Laravel. Each returned 12 privilege errors with SQLSTATE 42501, excluding the trigger message. They cover update, delete, cascading truncate, disable and drop trigger, rename and replace function, table ownership, three SET ROLE attempts and schema creation. Every attempt was rolled back and compared against rows, owner IDs, function body and trigger state. A separate non-owner with DML rights reached all three independent 42501 append-only errors. Owner disable succeeded inside a rollback. [Posting fixture](../../../installer/tests/ledger-seed.php) checks delayed rating retries, invoice, adjustment, linked reversal retries and reconciliation.

### B61 · GBP · America/New_York · 2030-03-10

The tenant day is 23 hours. A separate restricted Laravel replay matched the browser fixture. The +5.000000 at the next local midnight is excluded.

| Event | Ledger | Reserved | Available |
|---|---:|---:|---:|
| Opening | 10.000000 | 2.000000 | 8.000000 |
| Hold +3.000000 | 10.000000 | 5.000000 | 5.000000 |
| Release −2.000000 | 10.000000 | 3.000000 | 7.000000 |
| Call debit −1.200000 | 8.800000 | 3.000000 | 5.800000 |
| Test credit +0.500000 | 9.300000 | 3.000000 | 6.300000 |
| Reversal −0.500000 | 8.800000 | 3.000000 | 5.800000 |
| Final credit +1.000000 | 9.800000 | 3.000000 | 6.800000 |

## Reproduction and recovery

Run the [isolated role lab](../../../installer/tests/test-ledger-roles.sh) as an unprivileged user with local PostgreSQL tools, PHP extensions and locked dev dependencies. It creates a private cluster, checks its data directory and marker, and fails on a port collision. The Compose probe only reads an already isolated stack. Use an empty Docker laboratory with unique volume and network names, synthetic deploy/.env and no production credentials. Project names alone do not isolate the explicitly named volumes. Verify the actual target before any migration or rebuild.

```bash
bash installer/tests/test-ledger-roles.sh
bash installer/tests/test-upgrade-recovery.sh
python3 -B installer/tests/test-managed-operations.py
python3 -B installer/tests/test-managed-update-recovery.py
python3 -B installer/tests/test-native-panel-interruption.py
bash scripts/panel/test-migrations.sh
docker compose --env-file deploy/.env config -q
CX_COMPOSE_LAB=1 bash installer/tests/test-compose-ledger.sh --env-file deploy/.env
(cd docs/engineering/update17 && python3 -m unittest -v test_acceptance test_cycles)
git diff --check
```

Both dedicated Debian containers passed `installer/tests/test-postgres-idempotency.sh` including password recovery and rejection of a foreign owner. The first PGDG key fetch failed TLS verification. Mounting the laboratory trust certificates read-only resolved it without disabling verification. This test installs packages, writes system configuration and renames a fixture database. Run it only in new disposable containers, for example from the repo root.

```bash
for suite in bookworm trixie; do
    docker run --rm -v "$PWD/installer:/installer:ro" "debian:$suite" bash /installer/tests/test-postgres-idempotency.sh
done
```

[Source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599594997) passed seven jobs. Both PHP legs skipped the managed FusionPBX fixture. The panel failure skipped each VM rehearsal and its Node post-step. The draft records Docker, Android, scans and final evidence checks separately.

The [batch 03 reproduction groups](batch-03-closure.md#reproduction-and-results) passed on the separate disposable regression database. 21/221, 49/1756, 25/369 and 3/25 sum to **98 tests and 2,371 assertions**. Chromium reran 13 with 422 assertions separately, covering four statement and six profit states in Arabic RTL and English LTR. Tenant and currency isolation, DST, paging, scheduled pricing, loss, undefined ratio and precision checks passed. These regression fixtures use database rebuild authority. The restricted-role results above are separate. The admission shell fixture, typecheck, lint, translations (1,720), production frontend build, four Python register checks, 26 installer Python tests and migration admission checks passed.

1. Stop writers and retain the original code, environment, recording keys and database snapshot. Verify migration hashes and the exact local database, role, volume and backup target. Never use a service login to run schema repair.
2. On unexpected ownership, grants, live sessions, schema or guard mismatch keep services stopped. Review the offending object with an authorized administrator. Do not adopt unrelated objects, reset the volume or restore owner privileges to runtime. A failed migration can leave a short-lived migration login until retry. Revoke its login and password administratively before abandoning recovery.
3. Retry the same reviewed package and private migration job after correcting the cause. Recheck all identities, ledger sequence, balances, limits, reversals and invoice links before starting writers. On Compose use the normal dependency chain with writers stopped. Restart only app, queue and scheduler for service restarts.
4. Roll back application code only when its restricted connection and schema compatibility can be verified. Otherwise preserve the pending marker and maintenance state. A restore-check database is quarantined. For recovery validate a separate copy through the same role policy before any service switch. No automatic promotion.

[Source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599594997) · [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599600891) · [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599594990) · [Push scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599594996) · [PR scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50599600842)

# Update 17 · Batch 04 · Service recovery

[Draft PR 14](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/14) · [First checkpoint and privilege matrix](batch-04-closure.md) · [Tested source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/d15f237d88eaf6332b5186c8f378bac46f2dd8bb)

**B44 · سجل محاسبي غير قابل للتعديل المباشر. PARTIAL → VERIFIED** for the deployed application role. Billing 46/86, core 119/152, outbound 8/15. Total 173/253 (68.38%), 80 open. Compared with both `9d52a4724998900cf1e563c9371c1332f5844f74` and `f11f484a2492b0a57a06c761c79633d2ef51f3d8`, all 253 IDs, criteria and historical fields matched. Only the B44 row changed. Four acceptance and cycle tests passed.

## Reference custody

The [original seven-day artifacts](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/48987122699) expired. Their original test private keys are unavailable. The [panel workflow](../../../.github/workflows/panel-candidate.yml) rebuilds the original installer from commit `de17469bf7dab753712659b4403d9498e8eb4f95`, tree `e5805a47e805a0970624e028409c3332ecd94359`. This establishes source identity. Rebuilt bytes and temporary test signatures have their own provenance. Only ephemeral test package signing in Actions was authorized. Each suite signs in its verifier job, passes its public key digest separately to the VM job, and removes the private key. Bootstrap, runtime linkage, manifest, payload, archive, Debian image and signature checks remain mandatory. The separately verified Update 16.5 source is `dcb5968a79625ed8f7bdc2311749291ad8997fb6` (sequence 22).

[First run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50623633347) on `b34fe45c577ba9ad7425ee275892f255f2bffb5a` passed both upgrade and isolated restore stages. Both jobs then failed because the worker receipt under /run was missing. The worker uses ProtectSystem=strict. [The only follow-up change](https://github.com/nexvary/NEXVARY-CX-Cloud/compare/b34fe45c577ba9ad7425ee275892f255f2bffb5a...d15f237d88eaf6332b5186c8f378bac46f2dd8bb) keeps the temporary observer root-owned and places receipts inside the existing writable storage path. It also checks the owners and guard directly on each cached service connection. No service hardening or installer checks were relaxed.

## Debian VM results

[Run 50624978993](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50624978993) passed all eight jobs with zero skipped steps. Both QEMU guests completed the pinned installer, repeated installation, verified owner access, rejected a bad signature and a modified archive, then accepted the exact sequence 22 → 23 digest. Both retained settings and storage, passed post-reboot checks and restored 82 tables in isolation with row checks on 26 tables. Both recovered after connections were refused and rejected an incomplete archive after a simulated full disk.

| VM receipt | Ephemeral public key SHA-256 | Actions artifact ID and SHA-256 |
|---|---|---|
| [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50624978993/job/156212287069) | `1cbd3b2aeb0d984101494c2c3862d0a12547ebb5e658b78787e096b9a49b4d9e` | 17365703000 · `2ea54df1dd59e5028debfbf27a1c0a4fe5f73fa4ce89730c8dfc98a1c7094b30` |
| [Debian 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50624978993/job/156212287074) | `b36fb53b2771997ed13c0fa4b186fdf16b7e9ab90c2a0780e9dde5b107ad0a22` | 17366215343 · `f68c8aa93c5e53f533277b5ae5e0654f082b227dc7b33d6617b5b32fc79d76cc` |

In each guest the [observer](../../../scripts/panel/ledger-services.sh) read session_user = current_user = nexvary_cx from PHP-FPM over HTTPS, queue:work and schedule:run after reboot. Database, schema, ledger table and function belonged to nexvary_cx_owner in all six cases. Each guard reported ALWAYS. The scoped observer was removed and service checks repeated. Use the panel workflow on the same branch under an authorized disposable test-signing run to reproduce. Never substitute these keys for the publisher key.

## Independent database and service recovery

The [lab](lab/managed-ledger.sh) runs the shipped database job in both application layouts. It uses real PostgreSQL 16 with peer administration and SCRAM TCP service sessions, PHP-FPM with a dedicated socket and service UID, and actual Artisan commands with cached configuration. These network-disabled containers exercise the billing lifecycle. They use one-shot database queue workers and schedule invocations, without systemd, a live FusionPBX deployment or carrier traffic. Native systemd and Redis worker evidence comes from the VM jobs. Managed updater interruption tests use fixtures for orchestration. The container separately runs its real migration planner, private database job and encrypted restore procedure. The existing [Compose volume and restart evidence](batch-04-closure.md#coverage-by-path) applies unchanged.

Each upgrade runs Update 16.5 as its original database owner, then attempts an unreviewed migration path. Exit 69 and disabled service login are required before retrying the exact seven approved paths. Each clean case runs the current migration history directly. The [synthetic seed](lab/managed-seed.php) rates one minute at GBP 1.20 and creates one invoice link. The balance moves from 100.000000 to 98.800000. Ordered comparisons include every ledger row and intermediate balance, account balances, invoice entries, invoices and charges. JSON normalization omits null fields so adding an empty reverses_id does not change an old row. A populated link changes the digest.

At first service start, PostgreSQL and process restart, policy retry and independent recovery, FPM verifies login and effective user D, all four owners D_owner and ALWAYS guard A. Each phase requires nine 42501 privilege denials excluding the trigger message for UPDATE, DELETE, cascading TRUNCATE, trigger disable and drop, function rename, table ownership transfer and both privileged SET ROLE attempts. The actual queue worker and scheduler each report D/D from their own cached connection. The five-entry Compose and independent trigger controls are detailed in the first checkpoint.

| Layout | Debian | PHP | Start | FPM denials | Cached worker / scheduler | Independent recovery |
|---|---|---|---|---:|---|---|
| managed | 12.15 | 8.3.38 | fresh | 36 | 4 / 4 | Passed |
| managed | 12.15 | 8.3.38 | upgrade | 36 | 4 / 4 | Passed |
| managed | 13.8 | 8.4.29 | fresh | 36 | 4 / 4 | Passed |
| managed | 13.8 | 8.4.29 | upgrade | 36 | 4 / 4 | Passed |
| native | 12.15 | 8.3.38 | fresh | 36 | 4 / 4 | Passed |
| native | 12.15 | 8.3.38 | upgrade | 36 | 4 / 4 | Passed |
| native | 13.8 | 8.4.29 | fresh | 36 | 4 / 4 | Passed |
| native | 13.8 | 8.4.29 | upgrade | 36 | 4 / 4 | Passed |

Across eight isolated runs, 32 FPM probes produced 288 privilege denials. All 32 worker and 32 scheduler observations matched.

### Recovery procedure exercised

1. Keep traffic stopped for interrupted migrations. Retain the source data and repair the rejected input. Retry only the approved migration list and verify the policy before caching runtime configuration.
2. Restore the encrypted archive into a separate verification database. Require connections disabled, owner NOLOGIN and no password. Preserve this quarantine.
3. With FPM stopped, restore a second copy into a new database with a NOLOGIN role using a single transaction without importing old owners or grants. Compare financial rows before allowing login. Keep the source and its cache private.
4. Reapply the native database policy in status mode, rebuild the application cache under the service UID and run the runtime guard. Require the three service identities, all denials and the financial comparison to pass. Check the source again. No traffic switch or customer restore was performed.

### Reproduction on a disposable Docker host

Use a clean checkout containing this evidence and both pinned revisions. Install locked development dependencies for the seed. The [Dockerfile](lab/managed-ledger.Dockerfile) combines the equivalent local image stages. The executed Bookworm build reused the existing batch 04 PHP image with Redis 6.2.0. Run only on an isolated lab host with no customer mounts. The lab requires an empty container, the exact hostname and loopback alone.

```bash
set -euo pipefail
lab="$PWD/docs/engineering/update17/lab"
fixtures=$(mktemp -d)
composer install --no-interaction --prefer-dist --no-scripts
for rev in dcb5968a79625ed8f7bdc2311749291ad8997fb6 b34fe45c577ba9ad7425ee275892f255f2bffb5a; do
  git archive "$rev" app artisan bootstrap composer.json composer.lock config database installer lang resources routes >"$fixtures/${rev:0:7}.tar"
done
docker build -f docker/app/Dockerfile -t nexvary-cx-app:b44 .
for suite in bookworm trixie; do
  docker build --target "$suite" -f "$lab/managed-ledger.Dockerfile" -t "cx-b44:$suite" "$lab"
  for layout in native managed; do
    for mode in fresh upgrade; do
      docker run --rm --network none --hostname cx-managed-lab --entrypoint bash \
        -v "$PWD/vendor:/dependencies:ro" -v "$fixtures:/fixtures:ro" -v "$lab:/lab:ro" \
        "cx-b44:$suite" /lab/managed-ledger.sh "$mode" "$layout"
    done
  done
done
```

## Regression and scope

The database and application files are identical across the two rehearsal commits. Repeated the [first checkpoint commands](batch-04-closure.md#reproduction-and-recovery) for managed operations (5), managed update recovery (15), native interruption (6), upgrade recovery, admission, migration history and the PostgreSQL 17 role suite. PDO and Laravel each produced 12 privilege denials. The independent trigger, retained data, stale credentials, policy repair and legitimate posting checks passed. The four Pest groups passed 98 tests and 2,371 assertions. The Chromium subset repeated 13 cases and 422 assertions in English and Arabic, including profit and account statement. TypeScript, lint, 1,720 Arabic keys, direction checks and frontend build passed.

B61 includes Final credit +1.000000 after reversal, taking 8.800000 to 9.800000 with 3.000000 held and 6.800000 available. The next local midnight is excluded. B71 remains partial pending an independent authorized supplier statement. Authorized maintenance, false new postings by a compromised writer and privileged host access remain outside the direct-edit protection. No release signing, deployment, merge or update-channel activation.

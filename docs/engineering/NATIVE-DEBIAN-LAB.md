# Two-host Debian acceptance runner

Run `python3 scripts/qa-native-debian.py /private/lab.json --dry-run` on a controller with Python 3.11+ and the OpenSSH client. The default operation checks both local archives, confirms their exact revisions and prints the complete stage order. It opens no network connection. Run `--probe` to check both approved hosts through SSH without changing configuration. Run `--apply` only on the approved disposable pair.

## Hosts and inputs

- Provide two independently bootable Debian 12 guests using systemd, each with at least two CPUs, 4 GB RAM, 16 GiB free on the installation filesystem and 200,000 free inodes. Use separately initialized machine IDs, remote snapshots or equivalent recoverable copies, and an isolated SIP/RTP network.
- Use explicit SSH aliases with verified host keys and passwordless lab sudo. On each approved guest, have the operator create a root-owned, mode-0644 `/etc/nexvary-qualification-role` file containing exactly `source` or `restore`. Start both guests without an existing NEXVARY install. The source needs a prepared root-owned mode-0700 backup directory and a public-only test recovery recipient. Keep the private key on the independent target.
- Provide a lab-only HTTPS name under `.test`, isolated SIP peers, the installer tarball for the candidate and a second pinned tarball that exercises an applicable migration. Obtain the tarball digests from the corresponding artifact records. Install the project's existing browser and SIP tooling in the test controller or designated test peer. Keep the real configuration and hook in approved restricted storage.

```json
{
  "source": "lab-source",
  "restore": "lab-restore",
  "lab_domain": "pbx.example.test",
  "backup_recipient": "/var/tmp/qualification/recipient.asc",
  "backup_dir": "/var/tmp/qualification/backups",
  "candidate": {"archive": "candidate.tar.gz", "revision": "<full Git SHA>", "sha256": "<trusted tarball SHA-256>"},
  "upgrade": {"archive": "upgrade.tar.gz", "revision": "<different full Git SHA>", "sha256": "<trusted tarball SHA-256>"},
  "hook": "approved-lab-hook"
}
```

Relative archive and hook paths resolve from the config directory. The runner uses the repository installer and backup commands, checks the revision and each required live service, requires a new FreeSWITCH systemd invocation before the switch-only call retest, observes both host reboot IDs and a real systemd timer firing, checks source archive permissions, verifies both recovery manifests before restore, and requires a failed upgrade with identified cause and proven rollback. It provisions the application on the source guest. The hook prepares compatible runtime packages and applies the verified full restore on the blank guest. Credentials, log output and recovery material stay in the restricted lab record. The runner creates neither VMs nor cloud resources.

A dry run checks archive integrity and displays the stage order. Before probing the approved guests, select the pinned clean-install revision and a distinct forward revision with an applicable migration for the controlled failure. Check their Git ancestry and the migration delta from the source. Record both in the restricted lab configuration. [Pinned package evidence](CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md#next-resume-point)

## Lab hook contract

The private executable receives the stage name as its only argument and a JSON object on standard input. The context includes source and restore aliases, candidate revision and the lab domain. Once staged it includes `source_bundle`, `restore_bundle` and `upgrade_bundle` remote directories. Status zero allows the next step, with the receipt fields below where required. Emit only the documented JSON on standard output for receipt stages and record detailed evidence separately.

| Stage | Required action or receipt |
| --- | --- |
| `snapshot-clean`, `snapshot-before-upgrade` | Take and retain recoverable snapshots. Check both blank guests at the first stage and record the source's application, files and database state at the second. |
| `setup` | Complete the setup wizard and provision two distinct synthetic organizations, administrators and SIP peers. Reuse [visual setup QA](../../scripts/qa-installation.mjs) and the existing [SIP fixture](../../scripts/qa-sip-call-fixture.sh) or approved native peers. |
| `calls-*` | Use the supplied `host` for HTTPS login, authorized and denied ESL, tenant denial, live SIP/RTP and authenticated CDR correlation. Return `https`, `isolated`, `esl_allowed` and `esl_denied` as true and a `tenants` object keyed by `LAB-TENANT-A` and `LAB-TENANT-B`, each with `calls` (integer ≥ 2), `registered`, `rtp_both_directions` and `cdr_correlated` (all true). Retain per-call evidence privately. Run pickup, park, ring-group and queue scenarios from the native acceptance record as applicable. |
| `scheduled-backup` | Wait for the real on-calendar service run to exit and return `archive` as the newly generated backup directory basename. The runner requires an advanced timer timestamp, a successful backup service exit and a matching archive in that service's journal for the current boot. Allow up to 26 hours for the default daily timer. |
| `prepare-restore` | Transfer the archive into restricted storage on the target. Verify the received outer manifest before decrypting into the supplied root-owned mode-0700 `recovery_staging`. Have PostgreSQL client tools available there for the runner's archive validation. Return `outer_manifest_verified: true`. |
| `full-restore` | Use the verified staging directory and the [native restore procedure](../V1_OPERATOR_GUIDE.md#recovery-and-release-checks). Keep the database initially empty and preserve service identities, application encryption material, switch files, media and TLS. Return `database`, `configuration`, `media` and `encrypted_credentials` as true after verifying each. |
| `inject-upgrade-failure` | Prepare the agreed synthetic migration failure after the snapshot. Receive `upgrade_revision`. Preserve the last good data. |
| `verify-upgrade-failure` | Correlate the actual installer exit status to the intended failure and return `expected_fault: true`. A certificate, SSH or unrelated installer failure supplies no rollback evidence. |
| `rollback` | Apply the appropriate project rollback procedure. Return `method` as `automatic`, `operator-assisted` or `snapshot` and `data_preserved: true` after checking the baseline. |

Run the harness unit fixtures with `python3 -B -m unittest discover -s scripts/tests -p test_native_debian_harness.py`. They use mocked SSH and hooks and exercise archive checks, dry run isolation, distinct host identities, receipt validation, timer and backup-service journal checks, individual service health and failed-upgrade gating. Native acceptance remains **BLOCKED — HOST ENVIRONMENT** until the full cycle has an actual host receipt. [Acceptance ledger](CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md)

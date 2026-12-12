# NEXVARY CX Cloud 1.0 operator guide

This guide accompanies the V1 acceptance package. Use the pinned installer revision on a disposable Debian 12 host and keep the acceptance record for that host. The [V1 release scope](V1_RELEASE_SCOPE.md) lists the acceptance gates and links to the measured evidence.

## Install and verify

1. For the approved public bootstrap, follow the two commands in the [README](../README.md). For an archive rehearsal, check its SHA-256 against the independently approved build record, then extract the archive and enter its top-level directory.
2. Run `sha256sum --check --strict SHA256SUMS`. Compare `installer/RELEASE` with the Git commit named on the acceptance package.
3. Follow the package's top-level `INSTALL.md` and the [installer handoff](engineering/UNIVERSAL-INSTALLER-HANDOFF.md) for setup, retry, repair and explicit upgrades. Use a disposable host, lab SIP endpoints and a hostname resolvable on the server.
4. Retrieve the first-visit token on the host with `sudo cat /etc/nexvary/setup_token`. Enter it in the setup wizard and create the administrator. Check HTTPS and the PostgreSQL, Redis and FreeSWITCH status panels. For a local lab, use `--https=self` with a hostname that resolves to the server, and trust the generated certificate on the lab clients. Keep ESL and the data services private.
5. Record the installed revision, OS, package hash, firewall policy, service status and results from the first call. Repeat the service and call checks after restart and reboot.

## Provision and use the PBX

1. Create two test workspaces. Give each administrator a tenant-scoped role. Create a caller and a destination extension in each.
2. Configure the phone or SIP application with its extension number, SIP domain, and generated password. Set its registrar and transport to the configured test SIP profile. Keep passwords out of screenshots and reports.
3. Register both phones in each workspace. Place an internal call and confirm ringing, answer, two-way audio, hold, resume and hangup. Repeat with the occupied and unanswered destination cases.
4. Configure the synthetic SIP trunk and DID. Verify gateway status and place both inbound and outbound calls through authorized test destinations. For a switch behind NAT, configure the advertised SIP and RTP addresses for that network before testing external calls.
5. Provision the greeting WAV on the managed switch and select its relative path in the IVR. Set a digit to each desired extension, ring group or queue. Test DTMF, an invalid digit and timeout. Saving the IVR refreshes referenced ring groups with their UUID routes while retaining their existing dialed numbers.
6. Compare the calls with their CDRs and confirm that each workspace shows only its own records. Repeat media and control checks for both tenants.

## Call detail records

The managed FreeSWITCH source installer enables authenticated CDR delivery when the installer configures HTTPS. FreeSWITCH verifies the application's hostname and certificate and uses the generated shared credential. For `--https=self`, keep the generated public certificate at the installed path so FreeSWITCH can verify the site's identity. Configure the host to resolve the HTTPS name to the intended site.

Failed deliveries are written by FreeSWITCH to its private `log/cdr-failed` directory. Preserve the spool as call data and restrict access to authorized operators. The SIPp lab verified outage spooling and two authenticated HTTPS submissions that produced one record after recovery. Repeat that check on the native acceptance host.

## Recovery and release checks

Record results for database backup, protected configuration backup and restore to a disposable host before accepting the system. Verify the restored users, SIP credentials and routes by registering the phones and placing new calls. Preserve the database, encrypted credential material and tenant configuration together, and restrict backup access. Use the package's pinned upgrade procedure and verify the same acceptance cases after upgrade and failed-upgrade rollback.

The installer bundle includes an encrypted export for the standalone native layout. Pause provisioning changes while collecting the database and configuration. Run it with the recovery public key and an existing root-owned mode-0700 destination. Hold the corresponding private key on the recovery system.

The native export and pre-upgrade snapshot resolve the PostgreSQL connection used by the application. They require a local PostgreSQL database that the system `postgres` user can read through its Unix socket. Coordinate a separate recovery procedure with the database operator for an external connection.

```bash
sudo bash installer/nexvary-backup.sh /path/to/recovery-public-key.asc /path/to/private-backups
```

On the recovery system, verify the outer `SHA256SUMS` before decrypting. Extract the decrypted envelope into a private staging directory and verify its inner `SHA256SUMS`. Match the application commit, PostgreSQL version and switch configuration path in `RECOVERY` to the isolated restore target. The host configuration archive contains sensitive files, including the certificate and key used by the native Nginx site. Inspect its inventory before applying the relevant files to that target. Public certificate renewal credentials remain with their certificate operator.

The following database commands assume that PostgreSQL client authentication is configured, `NEXVARY_SOURCE_DB` names the database being backed up, and `NEXVARY_RESTORE_DB` names an empty database on a disposable PostgreSQL instance. Run them in a private backup directory. Keep the Laravel application key in separately protected storage so the restored app can decrypt its credentials.

```bash
umask 077
pg_dump --format=custom --no-owner --no-privileges \
  --dbname="${NEXVARY_SOURCE_DB:?Set the source database}" --file=nexvary-data.dump
sha256sum nexvary-data.dump > nexvary-data.dump.sha256
sha256sum --check --strict nexvary-data.dump.sha256
pg_restore --exit-on-error --single-transaction --no-owner --no-privileges \
  --dbname="${NEXVARY_RESTORE_DB:?Set the empty, isolated restore database}" nexvary-data.dump
```

The standalone Debian 12 recovery drill prepared a second host with compatible packages and the pinned application and switch binaries. After checking the outer and inner manifests, it restored the database into an empty database owned by the application role. It then restored the protected host files, re-established the application and switch service accounts and shared PBX group, and regenerated the Laravel caches. After `nginx -t` and `systemctl daemon-reload`, the operator started the restored services and rebooted the guest. The restored HTTPS certificate fingerprint and both media checksums matched. Both tenant administrators retained scoped access, and two SIP calls carried RTP in both directions after reboot. [Historical qualification and recovery scope](V1_CANDIDATE_QUALIFICATION.md)

### Signed update policy

The operator installs the approved PEM public key as `/etc/nexvary/update-publisher.pem`, owned by root with write access limited to root. Obtain and verify the public key fingerprint through the separately authorized publisher channel. The publisher supplies a detached OpenSSL SHA-256 signature over an ordered six-line manifest. The lines use `schema=nexvary-update-v1`, `publisher_key_sha256` (the SHA-256 of the public key's DER representation), `sequence`, `from_revision`, `target_revision` and `archive_sha256`, in that order. The revision values are the exact Git SHAs and the sequence increases across signed releases. The archive includes a matching `installer/RELEASE` and a `SHA256SUMS` file.

```bash
sudo bash UPDATE-NEXVARY.sh --bundle=update.tar.gz --manifest=release.manifest \
  --signature=release.sig --upgrade-from="$INSTALLED_REVISION" --reuse-cert
```

With the key installed, the updater requires the detached signature and records the highest admitted release sequence under `/etc/nexvary`. An interrupted or failed attempt can retry the same signed archive after recovery. A lower sequence or another archive reusing the same sequence is rejected. Keep the sequence file through recovery and authorized key rotations. Verify any replacement public key out of band and keep the publisher sequence increasing across rotation. Production keys remain in the approved signing system. The current verification evidence uses temporary lab keys.

The current test build adds IVR destinations for ring groups and FIFO queues with measured two-way SIP audio. Its queue test uses a scripted dequeue. Scoped app-managed agent allocation and historical native call-to-CDR correlation have lab evidence. Repeat these checks together on the selected native candidate. Authorized carrier and signed Android device acceptance remain open. [Public qualification evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md) · [Known acceptance limits](ACCEPTANCE-BLOCKERS.md) · [Security review](security/THREAT-MODEL.md)

## Audit metadata checkpoints

For an organization and a completed UTC month, generate an audit checkpoint with `php artisan nexvary:audit:checkpoint ORGANIZATION_UUID YYYY-MM`. Keep the JSON in approved storage outside the application database. Compare the current metadata with the trusted digest using `php artisan nexvary:audit:checkpoint ORGANIZATION_UUID YYYY-MM --expected=SHA256`. A mismatch returns a failing exit code. Use the original checkpoint independently of the environment being checked.

Pruning expired audit detail preserves the checkpoint. The digest covers event identity, attribution, action, resource and creation time. Late entries, deletion and metadata changes require investigation. Store release and incident evidence under their existing access rules.

## Docker ESL boundary

The Docker installer installs `nexvary-esl-firewall.service` and applies its dedicated nftables input table before starting the stack. The table allows TCP 8021 on loopback and on the resolved NEXVARY bridge for IPv4. It drops other inputs on that port. The service records the current boot ID only after successful application. The Compose FreeSWITCH entrypoint requires that stamp. `--skip-firewall` skips optional UFW public-service rules. The ESL boundary still applies.

After changing the NEXVARY bridge, rerun the authorized installer procedure so the service uses the new interface. After any host firewall ruleset replacement, reapply the service and verify `nft list table inet nexvary_esl` before restoring access. An authorized application should reach ESL. An isolated host on another interface should fail to open TCP 8021. The [Docker gate](../.github/workflows/docker-integration-test.yml) includes both probes after a switch restart.

## Developer contact

Set `NEXVARY_DEVELOPER_CONTACT_EMAIL` to a verified support address for this installation. The separate Contact Developer page shows that address and opens the user's mail application. The default developer contact is `cx@nexvary.com` when this setting is empty or invalid. The application page requests no diagnostic attachments.

## Private call recording access

The media endpoint serves a tenant's WAV when the authenticated administrator belongs to that tenant and its CDR links the exact file `<recordings root>/<tenant UUID>/<FreeSWITCH call UUID>.wav`. On native hosts, grant the application account traversal and read access to the authorized recording tree while retaining the engine's write access. The application container mounts the recording volume read-only. An alternate canonical recordings root can be configured with `FREESWITCH_RECORDINGS_DIR`. The endpoint supports HTTP byte ranges. Consent, capture and retention policies must be configured by the operator before recording live calls.

## Outbound policy alerts

Tenant administrators can review the latest policy denials from the call-freeze view. To deliver the same events to an authorized platform operator mailbox, configure the existing Laravel mail transport and set `NEXVARY_FRAUD_ALERT_RECIPIENT` to that mailbox. Reload application configuration and keep the scheduler running. Each new denial creates at most one delivery record for the same tenant, call and policy reason.

The message contains the event ID, policy reason and recorded time. Delivery retries are bounded to five attempts and use a stable Message-ID. A sent entry records transport acceptance. An SMTP response lost after acceptance can cause redelivery, so a receiving integration can deduplicate by Message-ID.

## Web path monitoring

The Docker scheduler checks the Laravel health response through the local Nginx service. Native operators can set `NEXVARY_WEB_HEALTH_URL` to the installation’s authorized `/api/health` endpoint. The probe requires HTTP 200 and the application’s health response, follows no redirects and retains normal HTTPS verification. The authorized Server health view shows an unavailable state until the endpoint is configured and sampled.

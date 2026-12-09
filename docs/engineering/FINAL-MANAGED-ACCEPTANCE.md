# Final managed acceptance

## Decision

**The laboratory upgrade is qualified for the exercised profile. Release readiness and field acceptance remain open.**
The gateway write and native upgrade experiments below cover the matched
field revisions. The remaining managed functionality and the field session
remain release gates. PR #10 is the integration branch's draft review. The
field host inventory confirmed the managed layout, active services, five
FusionPBX table definitions and deployed CX revision. The field release was
not applied.

The managed and standalone paths are evaluated against the same outcomes in
their own runtime profiles. Laboratory service fixtures and data below are
synthetic. The original V1 and engineering acceptance registers remain
authoritative for the broader release.

## Field defects

| ID | Result | Implementation commit | Test and environment | Evidence | Remaining gate |
|---|---|---|---|---|---|
| FIELD-001 | TESTED | `d168b0b` | Engineering MFA lease, local PHP and PostgreSQL | `FieldRemediationTest.php` validates local opt-in, expiry and forwarded-header denial | Confirm browser-session behavior on the approved field deployment |
| FIELD-002 | TESTED | `afb2cc8`, `ba1457b`, `8e68b1f` | CX web actions, matched FusionPBX 5.6.8 with PostgreSQL 16.16 and FreeSWITCH 1.10.11 | CX authored inbound and outbound routes. Isolated SIP peers verified caller ID, SIP 503 failover and bidirectional media. The CDR sender posted automatically. A forced receiver outage generated a native retry file. Replaying the file twice produced one record for the authorized organization. | Verify actual carrier behaviors and the field CDR configuration |
| FIELD-003 | TESTED | `afb2cc8`, `ba1457b`, `98b9690` | Managed TLS SMTP and Redis worker fixture, native Debian 13 PHP 8.3.37 scheduler | CX controls outage, recovery and security alerts. Earlier SMTP evidence covered rejection and retry. The final native candidate processed a fresh heartbeat after restart. | Confirm delivery to the approved field mailbox |
| FIELD-004 | TESTED | `d168b0b` | Developer links in Chromium Arabic and English | [Current hosted installation journey](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410431) · [Historical visual evidence](../design/FIELD-007-VISUAL-EVIDENCE.md) | Field smoke check |
| FIELD-005 | TESTED | `d168b0b` | Mandatory administrator MFA and eligible account tests, local PHP and PostgreSQL | `FieldRemediationTest.php` checks the platform policy and self-service form | Verify the expected policy on the field deployment |
| FIELD-006 | TESTED | `d168b0b`, `57796b7`, `98b9690` | PHP and PostgreSQL feature tests | Profile, avatar, password step-up, device revocation and owner-managed platform browser idle expiry are covered. | Confirm behavior on the deployed profile |
| FIELD-007 | VERIFIED | `53b895e`, `fe210fe` | Arabic and English Chromium with the pinned RC.3 assets | Before and after evidence covers both themes. Hosted checks verified image and inline SVG rendering. [Visual evidence](../design/FIELD-007-VISUAL-EVIDENCE.md) · [Hosted checks](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410431) | Keep visual evidence tied to the deployed revision |
| FIELD-008 | TESTED | `c84ddf4`, `e89a262`, `ba1457b` | Native owner socket runner and disposable release publisher, isolated ACME | The runner prepared signed release bytes from an offline publication fixture, validated compatibility, installed and rolled back. Previous owner HTTPS evidence covered MFA, backup, restore and HTTPS certificate renewal. | Verify the authorized release publication and first field use from the owner panel |

## Installer defects

| ID | Result | Implementation commit | Test and environment | Evidence | Remaining gate |
|---|---|---|---|---|---|
| INSTALL-001 | TESTED | `f8f8cbc`, `d168b0b` | Unified installer fixture in disposable Debian 13 | Profile detection, existing app protection and rollback delegation passed | Confirm that the inventoried deployment still meets the signed package admission checks |
| INSTALL-002 | TESTED | `f8f8cbc`, `9fdd82e` | Legacy PHP-FPM and custom-socket fixtures | `test-legacy-clean.py` exercises tagged and custom socket configurations | Confirm the field pool and listener |
| INSTALL-003 | TESTED | `9fdd82e` | Existing trusted-tool discovery fixtures | Installer matrix and `test-legacy-clean.py` cover managed executable selection. [Installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410424) | Confirm actual Node/npm ownership and versions during admission |
| INSTALL-004 | TESTED | `9fdd82e` | Trusted local Composer selection in legacy fixtures | Root-managed local Composer is recognized by the existing tool probe | Verify actual binary with the installed PHP runtime |
| INSTALL-005 | TESTED | `f8f8cbc`, `d168b0b`, `071e0dc` | Native Debian 13, systemd 257 and PHP-FPM 8.3.37 | The matched-stack rehearsal recorded the dedicated FPM startup in the native journal. Earlier regressions also covered failed-activation journal retention | Check journal output on the approved field deployment |
| INSTALL-006 | TESTED | `f8f8cbc`, `d168b0b` | Legacy Nginx rewrite fixture | Known setup denial is rewritten and other location rules are preserved | Confirm the actual vhost remains eligible |
| INSTALL-007 | TESTED | `d168b0b`, `071e0dc` | Native Debian 13, systemd 257 and PHP-FPM 8.3.37 with the dedicated Unix socket | Matched-stack upgrade and rollback exercised socket readiness before the HTTPS and database checks | Check socket readiness on the approved field deployment |
| INSTALL-008 | TESTED | `3cfe61d`, `05f52b2`, `98b9690` | Native Debian 13, systemd, PHP 8.3.37, PostgreSQL 16.16, FusionPBX 5.6.8 | The actual installed source upgraded and rolled back using the same final archive. The live call retained the FreeSWITCH invocation and received 9625 PCMU frames in 222.4 seconds with a maximum 0.342-second gap. | Run the approved field acceptance session |
| INSTALL-009 | TESTED | `d168b0b`, `763d448` | Failed HTTPS health check and failed managed activation fixtures | Fixture output reports the failed phase and protected snapshot path | Verify privacy and usefulness of native service logs |

## Managed gateway acceptance still required

The field read-only inventory reported PostgreSQL database `fusionpbx`,
FusionPBX under `/var/www/fusionpbx`, and CX under `/srv/nexvary-cx-managed`.
Nginx, FreeSWITCH, PostgreSQL and the dedicated CX service were active.
The five tables supplied 120 PostgreSQL columns.

`scripts/qa-fusionpbx-schema.py` compared column names and PostgreSQL data
types from the inventory with official schema declarations. The comparison
treats `timestamptz` as `timestamp with time zone` and excludes upstream
deprecated fields. The published `5.5.7`, the checked 5.5 branch head
(version `5.5.16`), the tag `5.6.5` (source declares `5.5.13`), the checked
5.6 branch head (version `5.6.8`) and the checked master (version `5.7.1`)
all match. The `5.4.4` tag lacks `v_destinations.provider_uuid` and differs
on multiple Boolean fields. The inventory alone cannot distinguish the
matching releases or prove the installation's exact source revision.
`v_gateways.supress_cng` retains its upstream spelling.
[Official tags](https://github.com/fusionpbx/fusionpbx/tags) · [5.5 release source](https://github.com/fusionpbx/fusionpbx/blob/3c13d5cf8c80230409fd28d51fce5bbdb088e2e6/core/software/resources/classes/software.php) · [5.6 release source](https://github.com/fusionpbx/fusionpbx/blob/53c822ddd8bd1b470ba3107e89503e6d08a9f91f/core/software/resources/classes/software.php)

The follow-up field inventory declared FusionPBX `5.6.8` and reported
SHA-256 digests for `software.php`, `gateway_edit.php` and gateway
`app_config.php`. All three files match official revision
`53c822ddd8bd1b470ba3107e89503e6d08a9f91f` byte for byte. The remaining
installed tree was outside that fingerprint sample. The field reported CX
revision `f8f8cbc5a1e330c03e73969959f8506f5aa5cec2`. Its `composer.json`,
`composer.lock` and `package.json` each match the supplied field SHA-256.

The matched FusionPBX schema upgrader built a lab database with PHP 8.3.37
and PostgreSQL 16.16. All 120 column definitions matched the field inventory.
A compatibility regression rejected a test inventory that renamed
`supress_cng`. The upstream application database layer created, edited,
disabled, re-enabled and deleted a synthetic IP-authentication gateway.
A domain-scoped read returned no record for the second synthetic domain.
A separate disabled credential probe showed that upstream stores the supplied
registration password verbatim. The upstream Sofia XML handler reads the
password from that row. The lab kept the value out of its output.

On an internal network with FreeSWITCH 1.10.11, the matched Lua generator
rendered real PostgreSQL gateway records into Sofia XML. A synthetic UDP Digest
registrar accepted registration, accepted reuse after disable and re-enable,
rejected the obsolete credential and accepted its replacement. The deleted
gateway disappeared after refresh. For a separate IP-auth gateway, the
synthetic peer answered a real outbound SIP INVITE and received 12 PCMU frames
back from the switch's echo application. This exercised both directions of
the outbound media path. Fixtures inserted and changed lab records directly
for the switch test. Later evidence below covers CX gateway authoring and isolated route behavior.
Commercial provider acceptance remains open.

The upstream gateway editor checks FusionPBX login, its domain scope and form
token, writes through its application database layer, invalidates the Sofia
configuration cache, and triggers a rescan. Its presence does not establish
a supported machine write endpoint. FusionPBX remains authoritative for
gateways, domains and dialplan. [Matched gateway source](https://github.com/fusionpbx/fusionpbx/blob/53c822ddd8bd1b470ba3107e89503e6d08a9f91f/app/gateways/gateway_edit.php) · [Matched Sofia source](https://github.com/fusionpbx/fusionpbx/blob/53c822ddd8bd1b470ba3107e89503e6d08a9f91f/app/switch/resources/scripts/app/xml_handler/resources/scripts/configuration/sofia.conf.lua) · [Gateway documentation](https://docs.fusionpbx.com/en/latest/accounts/gateways.html)

- Use two synthetic organizations against one isolated matching FusionPBX
  installation. Verify scoped provider selection and defaults, encrypted
  provisioning, switch observations, registration with a synthetic provider,
  authentication failure, credential rotation and reconnect, disable,
  re-enable, delete, and rollback after an apply failure.
- Assign DID and inbound and outbound routes. Verify failover, caller ID,
  matching CDRs and bidirectional RTP in both calls. Verify cross-tenant
  denials before a mutation reaches FusionPBX.
- Repeat supported transports against the authorized synthetic provider. Keep
  independent commercial carrier acceptance subject to the owner's permission.

## Native interruption rehearsal

The native Debian 13 guest ran the actual CX source at
`f8f8cbc5a1e330c03e73969959f8506f5aa5cec2` with its migrations and build.
The signed update script admitted a disposable lab key and switched to
`071e0dce692054f6ab123341ffcbebceead6ad0c` after building its Composer and
npm dependencies. The dedicated systemd invocation changed, its Unix socket
accepted a connection, the HTTPS health route passed, and the database
reported no pending migrations. Authenticated CMS decryption and
`pg_restore --exit-on-error` restored the encrypted backup into a separate
database. The application recognized the same synthetic owner and password
hash after upgrade and rollback. The original CX revision retained new
tenant data and storage written after upgrade. Reusing the built candidate,
the lab killed the real switch process between directory renames and again
after the new PHP-FPM worker passed HTTPS and database checks. The recovery
command restored the baseline in both cases and preserved database state and
the storage write made while the interrupted candidate was active. The native
FPM journal held the startup records. The candidate test covered actual CX code with PHP
8.4.28 and PostgreSQL 17. The matched field-profile test and subsequent owner sign-in, forced recovery
and SIP continuity evidence appear below.

## Managed email and notifications

The managed deployment retains `QUEUE_CONNECTION=sync` as its default for
rollback compatibility. Managed recovery notifications use the dedicated
private Redis socket. In the native Debian 13 lab, the managed systemd
timer scheduled a heartbeat that the managed worker consumed. The TLS SMTP
rehearsal recorded rejection and retry. The native transition and restart receipts for the latest exercised build
appear below. Field delivery and qualification of the final release remain open.

## Managed integration evidence after `c07636b`

The application routes gateway writes through a Unix socket to the matched
FusionPBX application database layer. The broker checks a root-owned map
that assigns one upstream domain to each CX organization. It journals a
compensating write before changing a gateway. The password column contains
a sodium sealed box bound to the gateway UUID and domain. The matched Lua
handler keeps ciphertext in the vendor cache and resolves it in a pipe
before handing the rendered XML to Sofia. The private key is held under
the switch account's group permissions.

An isolated FusionPBX 5.6.8 and PostgreSQL 16.16 test verified encrypted
write, cross-domain denial, apply-failure compensation and deletion.
FreeSWITCH 1.10.11 registered through the matched handler using the resolved
credential, rejected an obsolete password and registered with its replacement.
A logical gateway export held the sealed envelopes. Neither fixture password
appeared in the export or in the retained FreeSWITCH logs.
The opt-in CX HTTP fixture exercised create, activate, scoped status,
cross-organization denial, rejection of an invalid update, deactivate
and delete against the live broker and Sofia. The matched vendor dialplan
loaded routes from PostgreSQL. Two inbound numbers reached their respective
tenant contexts, and direct public calls to their local extensions returned
404. A call in the first context bridged through its configured gateway with
bidirectional PCMU. The second context could not use that route. CX route
authoring and attribution of routed calls to CX CDRs remain open.

The managed mail path now uses a separate encrypted job queue on a private
Redis Unix socket, while the managed deployment's default queue remains
compatible with the installed revision. In the isolated TLS SMTP fixture
the worker scheduled a retry after a temporary rejection, delivered the
Arabic message on the second attempt and recorded one successful delivery.
The stored queue payload held neither the raw token nor the email address.

The owner operations endpoint requires explicit role, password and MFA
verification. The service account can connect to a bounded socket with a
fixed operation list. The runner owns privileged files and accepts no paths,
commands or service names from the client. PostgreSQL exports and restores
select a client from the known Debian path for the server major version.
The correction addresses the native mixed-client rehearsal that hit an
unsupported PostgreSQL 17 session parameter while restoring into 16.16.

On Debian 13 and systemd 257, actual CX `f8f8cbc` upgraded to `3cfe61d`
under PHP 8.3.37 and PostgreSQL 16.16 using a disposable publisher key.
The PostgreSQL 16 clients restored the encrypted snapshot to a separate
database. A synthetic owner signed in through HTTPS with a password and
TOTP. The native operations runner rejected an unknown action, reloaded
Nginx, created an encrypted backup and restored it using a restricted
PostgreSQL login. Explicit rollback preserved the original owner, a tenant
created after upgrade and new application storage. Forced interruption
between the directory renames and after the new PHP-FPM worker answered
HTTPS both recovered the original revision and preserved tenant state. An
authenticated HTTPS owner then requested rollback through the owner UI, and
the bounded runner restored the original revision.

A second native run attached FreeSWITCH 1.10.11 to the matched FusionPBX
5.6.8 dialplan and PostgreSQL 16.16 in the same Debian 13 guest. It established
a routed SIP call before submitting the signed `f8f8cbc` to `5c5d548`
update through the owner operation runner. The same FreeSWITCH invocation
survived. The isolated peer received 11,599 bidirectional PCMU echo frames
over 288 seconds, with a maximum inter-frame gap of 0.313 seconds. The
admitted release remained healthy over HTTPS after activation.

In a separate Debian 13 guest, Certbot issued an initial certificate through
Pebble's real HTTP-01 validation. The owner renewed it through the CX panel
after password and TOTP authentication. The runner bypassed Certbot's delay
for scheduled jobs, reloaded Nginx and served the new serial through the
trusted HTTPS endpoint. The managed Redis health probe also used the same
dedicated Unix connection as the notification worker in its health test.

The authenticated owner then submitted a separate lab-signed `5c5d548` to
`e89a262` update over the actual HTTPS operations endpoint. The bounded
runner installed the root-staged release. After activation, the same owner
session remained authorized and retrieved the successful operation status
from the HTTPS application.

The recovery operation distinguished an active lock from an abandoned
operation record. A native forced stop after activation left one protected
switch record. The runner reported the abandoned operation as interrupted,
restored the baseline through the scoped recovery action, and retained the
tenant state and the storage write created before interruption.

## Changes after `05f52b2`

The CX inbound route and DID screens now publish extension bindings through
the scoped FusionPBX broker. The broker rejects a mismatched tenant context
or destination, verifies the vendor dialplan handler, and preserves a prior
route if a switch apply fails. A lab writer test rejected a cross-domain route
UUID, a foreign extension and a duplicate DID and restored the prior entry
after a forced apply failure. The matched FreeSWITCH runtime returned 12
PCMU echo frames for each of two synthetic organizations. The rejected
route number and a direct public request for a local extension returned
SIP 404. The opt-in CX web test exercised authoring and deletion, a rejected
cross-tenant write and rejected a conflicting domain on a synthetic CDR.
Replaying an authentic A-leg XML record from an isolated FreeSWITCH SIP
call through the CX endpoint stored one inbound record for the mapped
organization. The deployment's automatic CDR transport and managed outbound policy, caller ID and failover
still require qualification.

The owner can opt in independently to outage and recovery email in CX.
The scheduler uses saved incident state and retries with a stable message ID.
The PHP regression suite passed 600 tests. The opt-in live CX inbound test
passed 35 assertions with the captured native CDR.

A native Debian 13 systemd rehearsal upgraded actual `f8f8cbc` to
`54e76974187a0d7578139bd8c4390c37fba4d33d` using a disposable publisher
signature, PHP 8.3.37, PostgreSQL 16.16 and the matching FusionPBX checkout.
It verified HTTPS owner password and TOTP sign-in, restored an encrypted
snapshot into a separate database, and processed a heartbeat on the native
scheduler and private Redis worker. Restarting the dedicated PHP-FPM unit
reactivated the timer and the worker recorded a fresh heartbeat. Rollback
preserved the owner, post-update writes and private storage. The rolled-back
`f8f8cbc` release then restarted successfully and its condition prevented the
managed worker from processing candidate jobs. This rehearsal did not
exercise production SMTP delivery or live-call continuity at this revision.

## Final candidate qualification

The managed update target is `98b9690f1a383e117e0b871500e6710e1390edf1`, admitted from actual
`f8f8cbc5a1e330c03e73969959f8506f5aa5cec2`. The archive SHA-256 is
`e9935f00dd233b409493a477ab6307e25fec968455d7cd89ad3220bb45e1ba87`. The rehearsal used Debian 13, PHP 8.3.37, PostgreSQL 16.16
and FusionPBX 5.6.8. It signed the exact archive with a disposable key.

The root owner runner read a synthetic offline publication fixture, verified
its detached manifest, staged and installed the signed archive. The original
FreeSWITCH systemd invocation stayed active during one routed call and echoed
9625 PCMU frames over 222.4 seconds with a maximum 0.342-second
inter-frame gap. The same candidate ran the managed Redis worker after a
PHP-FPM restart. The owner runner then restored the original revision
while FreeSWITCH retained its invocation.

The independent managed SIP fixture exercised actual two-way RTP, Caller ID
on both carrier INVITEs and failover after SIP 503. The test injected a
pre-authenticated channel into the matched tenant dialplan. Actual FreeSWITCH
HTTP delivery recorded the successful gateway and organization. For retry,
the fixture rejected HTTPS delivery, supplied the actual native failure file
to the CX worker on the shared-path equivalent in its second container, and
verified one record after two deliveries. Earlier live registrar evidence
covers Digest registration. Carrier interoperability, the deployment's CDR
configuration and first signed publication are field gates.

## Release and field acceptance

Use the actual installed CX revision and verify its migration tree against the
candidate. Check-only admission requires the bundle to contain the managed
updater and was exercised with a disposable publisher key. Qualify a signed upgrade and an independently restored backup on
native Debian 13 with the same layout. Measure the dedicated PHP-FPM unit,
Nginx, FreeSWITCH and PostgreSQL before and after activation, forced failure,
interruption and rollback. Confirm ownership, data and secrets through
redacted checks. Require the authorized publisher's signature and the
approved backup public certificate.

Use one approved field session after publisher approval.

1. The owner confirms the maintenance window, publisher and recovery
   certificate fingerprints, approved carrier test numbers and SMTP endpoint.
   Record the exact installed revision and the admitted artifact digest.
2. Run check-only admission, take the protected recovery snapshot, then apply
   the signed update. Verify HTTPS, owner MFA, the dedicated FPM socket and
   journal, scheduler and worker heartbeats, and retained service health.
3. Use the approved carrier for registration, credential rotation, inbound
   DID, outbound caller ID and failover, and bidirectional RTP. Compare call
   records to the two approved tenant contexts and check denied cross-tenant
   operations. Revert synthetic changes within the same field session.
4. Verify owner operations, SMTP delivery and the queue outcome. Check the
   developer links, administrator MFA, profile and session controls, and the
   approved browser appearance in the deployed revision.
5. Record the result against all 17 rows. If an agreed gate fails, use the
   rehearsed rollback and verify the restored revision, owner access and
   service health. Keep recovery artifacts and call records in restricted
   storage.

[Managed field update runbook](../deployment/MANAGED-FIELD-UPDATE.md)

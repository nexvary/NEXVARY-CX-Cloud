# Final managed acceptance

## Decision

**Engineering coverage is partial. Release readiness and field acceptance remain blocked.**
The field host requires a compatible FusionPBX writer, a real Debian 13
systemd rehearsal, the installed revision and schema inventory, independent
recovery qualification, an authorized publisher and an approved maintenance
window. PR #10 is the integration branch's draft review. The public HTTPS
login endpoint responded. The owner's read-only inventory confirmed the managed layout, active services,
five FusionPBX table definitions and deployed CX revision. The gateway machine-write
interface remains open. The field release was not applied.

The managed and standalone paths are evaluated against the same outcomes in
their own runtime profiles. Laboratory service fixtures and data below are
synthetic. The original V1 and engineering acceptance registers remain
authoritative for the broader release.

## Field defects

| ID | Result | Implementation commit | Test and environment | Evidence | Remaining gate |
|---|---|---|---|---|---|
| FIELD-001 | TESTED | `d168b0b` | Engineering MFA lease, local PHP and PostgreSQL | `FieldRemediationTest.php` validates local opt-in, expiry and forwarded-header denial | Confirm browser-session behavior on the approved field deployment |
| FIELD-002 | BLOCKED | `68aeb4d`, `fe210fe` | Standalone browser journey and isolated FusionPBX 5.6.8, PostgreSQL 16.16 and FreeSWITCH 1.10.11 | Verified the vendor's gateway persistence, domain-scoped lookup, Digest registration and rotation, and an outbound PCMU echo call using the official Sofia XML generator. [Hosted standalone browser and SIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410431) | Implement the authenticated writer and encrypted runtime credential path. Verify the complete journey through CX, including inbound and outbound tenant routing, isolation, CDR and apply failure |
| FIELD-003 | IN PROGRESS | `d168b0b`, `f72bae1`, `8dcc113` | Account recovery and administrator invitation tests with PostgreSQL, plus a real isolated Redis worker and TLS SMTP listener | Unit and feature tests covered stale tokens and fallback behavior. The fixture observed a temporary SMTP rejection, a second accepted Arabic message and one scoped successful outcome. The payload contained neither the raw token nor recipient. Outbound policy alerts stay queued while only the log mailer is configured. A failure and retry test checked a stable message identifier and tenant-scoped audit | Confirm field worker and scheduler availability. Managed PBX ownership, unified preferences and alert delivery remain open |
| FIELD-004 | TESTED | `d168b0b` | Developer links in Chromium Arabic and English | [Current hosted installation journey](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410431) · [Historical visual evidence](../design/FIELD-007-VISUAL-EVIDENCE.md) | Field smoke check |
| FIELD-005 | TESTED | `d168b0b` | Mandatory administrator MFA and eligible account tests, local PHP and PostgreSQL | `FieldRemediationTest.php` checks the platform policy and self-service form | Verify the expected policy on the field deployment |
| FIELD-006 | TESTED | `d168b0b`, `57796b7` | Profile, avatar, password and session tests, PHP 8.3 and isolated PostgreSQL | `DesignIntegrationTest.php` verifies self-editing, avatar isolation, password step-up and authenticated session revocation | Verify the deployed profile, and qualify remaining self-service device and session-expiration controls |
| FIELD-007 | VERIFIED | `53b895e`, `fe210fe` | Arabic and English Chromium with the pinned RC.3 assets | Before and after evidence covers both themes. Hosted checks verified image and inline SVG rendering. [Visual evidence](../design/FIELD-007-VISUAL-EVIDENCE.md) · [Hosted checks](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410431) | Keep visual evidence tied to the deployed revision |
| FIELD-008 | IN PROGRESS | `53b895e`, `d168b0b`, `c84ddf4`, `763d448`, `3514d5e` | RC.3 operations tests, verified loopback HTTPS certificate fixture, simulated switch and real encrypted PostgreSQL restore | Certificate fixture measured a verified certificate and rejected a mismatched hostname. The owner-only endpoint fails closed when the local HTTPS listener is unavailable. [Template matrix](../design/FIELD-008-INTEGRATION.md) | Restrict, provision and qualify the privileged owner runner. Service control, approved key metadata and journal inspection, certificate renewal and update progress remain open |

## Installer defects

| ID | Result | Implementation commit | Test and environment | Evidence | Remaining gate |
|---|---|---|---|---|---|
| INSTALL-001 | TESTED | `f8f8cbc`, `d168b0b` | Unified installer fixture in disposable Debian 13 | Profile detection, existing app protection and rollback delegation passed | Verify installed layout using a read-only field inventory |
| INSTALL-002 | TESTED | `f8f8cbc`, `9fdd82e` | Legacy PHP-FPM and custom-socket fixtures | `test-legacy-clean.py` exercises tagged and custom socket configurations | Confirm the field pool and listener |
| INSTALL-003 | TESTED | `9fdd82e` | Existing trusted-tool discovery fixtures | Installer matrix and `test-legacy-clean.py` cover managed executable selection. [Installer matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410424) | Confirm actual Node/npm ownership and versions during admission |
| INSTALL-004 | TESTED | `9fdd82e` | Trusted local Composer selection in legacy fixtures | Root-managed local Composer is recognized by the existing tool probe | Verify actual binary with the installed PHP runtime |
| INSTALL-005 | TESTED | `f8f8cbc`, `d168b0b`, `071e0dc` | Actual CX under systemd 257 and PHP-FPM 8.4.28 on disposable Debian 13 | Dedicated FPM startup messages were present in the native journal after upgrade and rollback. Failed-activation journal retention passed a regression fixture | Qualify the PHP-FPM 8.3 production profile |
| INSTALL-006 | TESTED | `f8f8cbc`, `d168b0b` | Legacy Nginx rewrite fixture | Known setup denial is rewritten and other location rules are preserved | Confirm the actual vhost remains eligible |
| INSTALL-007 | TESTED | `d168b0b`, `071e0dc` | Managed updater fixtures and actual CX under systemd 257 with a dedicated Unix FPM socket | Managed upgrade, rollback and recovery now check the dedicated socket before HTTPS and database checks. The actual upgrade and rollback passed with the dedicated socket | Qualify the PHP-FPM 8.3 production profile |
| INSTALL-008 | TESTED | `763d448`, `3514d5e`, `be4f9cf`, `071e0dc` | Actual CX `f8f8cbc` and `071e0dc` under systemd 257, dedicated PHP-FPM 8.4.28, Nginx and PostgreSQL 17 on disposable Debian 13 | A lab-signed update and separate encrypted restore passed. Explicit rollback and recovery after two forced interruptions preserved CX data. Earlier native checks rejected an unhealthy HTTP 200 body | Qualify upgrade, interruption, owner sign-in and call continuity under the combined field stack with PHP 8.3, PostgreSQL 16 and FusionPBX 5.6.8 |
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
for the switch test. Qualification through the CX UI, inbound routes, tenant
call isolation and commercial providers remain open. A field adapter requires
an approved machine-write interface and an encrypted credential path through Sofia.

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
8.4.28 and PostgreSQL 17. The matched FusionPBX lab covered PHP 8.3.37 and
PostgreSQL 16.16 separately. A combined field-profile rehearsal, browser
sign-in and call continuity remain open.

## Managed email and notifications

The dedicated managed installer configures `QUEUE_CONNECTION=sync`, and the
current managed updater requires that profile. The encrypted Redis worker
test covers the existing asynchronous path. It leaves the managed worker
lifecycle unqualified. Laravel schedules the fraud-alert dispatcher every
minute and retains its pending records when no delivery transport is
configured. The dedicated managed unit runs PHP-FPM. Field evidence for a
separately configured worker or scheduler has not been supplied.

## Release and field acceptance

Use the actual installed CX revision and verify its migration tree against the
candidate. Check-only admission requires the bundle to contain the managed
updater and was exercised with a disposable publisher key. Qualify a signed upgrade and an independently restored backup on
native Debian 13 with the same layout. Measure the dedicated PHP-FPM unit,
Nginx, FreeSWITCH and PostgreSQL before and after activation, forced failure,
interruption and rollback. Confirm ownership, data and secrets through
redacted checks. Require the authorized publisher's signature and the
approved backup public certificate.

After engineering qualification, combine the owner actions into one field
session. Confirm publisher authorization and the maintenance window. Verify
the installed publisher key and recovery certificate against the approved
public fingerprints. Use the qualified update and verify owner sign-in,
HTTPS, service health and protected snapshot metadata. Observe the SIP
lifecycle, two-tenant isolation, authorized calls and RTP. Exercise the
owner-only SMTP configuration with the approved endpoint, including a
delivered message and its queue outcome. Record the installed revision and
artifact digest in the field record. Use the rehearsed rollback if an
agreed acceptance gate fails. [Managed field update runbook](../deployment/MANAGED-FIELD-UPDATE.md)

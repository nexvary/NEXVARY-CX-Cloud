# Final managed acceptance

## Decision

**Engineering coverage is partial. Release readiness and field acceptance remain blocked.**
The field host requires a compatible FusionPBX writer, a real Debian 13
systemd rehearsal, the installed revision and schema inventory, independent
recovery qualification, an authorized publisher and an approved maintenance
window. PR #10 is the integration branch's draft review. The public HTTPS
login endpoint responded. The owner's read-only inventory confirmed the managed layout, active services and
the five FusionPBX table definitions. Exact deployed revisions and the write
interface remain unconfirmed. The field release was not applied.

The managed and standalone paths are evaluated against the same outcomes in
their own runtime profiles. Laboratory service fixtures and data below are
synthetic. The original V1 and engineering acceptance registers remain
authoritative for the broader release.

## Field defects

| ID | Result | Implementation commit | Test and environment | Evidence | Remaining gate |
|---|---|---|---|---|---|
| FIELD-001 | TESTED | `d168b0b` | Engineering MFA lease, local PHP and PostgreSQL | `FieldRemediationTest.php` validates local opt-in, expiry and forwarded-header denial | Confirm browser-session behavior on the approved field deployment |
| FIELD-002 | BLOCKED | `68aeb4d`, `fe210fe` | Gateway lifecycle suite and Chromium install journey, standalone Laravel and isolated PostgreSQL | Browser opened a prefilled Telnyx form, filtered the picker, checked Twilio TLS 5061 and saved a synthetic IP-auth draft. Diagnostics returned allowlisted fields. [Hosted browser and SIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47957410431) · [Twilio TLS ports](https://www.twilio.com/docs/sip-trunking/ip-addresses) | Identify and implement the writer for the installed FusionPBX revision. Prove the full lifecycle, routing, media and failure cases in Managed mode |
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
| INSTALL-005 | IMPLEMENTED | `f8f8cbc`, `d168b0b` | Legacy cutover configuration fixtures | Generated PHP-FPM config routes errors to syslog. [Prior record](FIELD-DEFECT-REMEDIATION.md) | Verify real systemd journal behavior |
| INSTALL-006 | TESTED | `f8f8cbc`, `d168b0b` | Legacy Nginx rewrite fixture | Known setup denial is rewritten and other location rules are preserved | Confirm the actual vhost remains eligible |
| INSTALL-007 | IMPLEMENTED | `d168b0b` | Legacy cutover fixture and earlier isolated listener rehearsal | Listener readiness precedes the Nginx switch | Run the exact candidate with the custom socket and real systemd |
| INSTALL-008 | TESTED | `763d448`, `3514d5e`, `be4f9cf` | Recovery fixtures plus native Debian 13.8 under QEMU with systemd 257, dedicated PHP-FPM 8.4, Nginx and PostgreSQL 17 | Verified HTTPS activation, CLI rollback, rejection of a wrong HTTP 200 body, and SIGKILL recovery between renames and after the new worker started. A real encrypted PostgreSQL dump restored into a separate database. Post-upgrade runtime and database writes survived recovery | Repeat against the qualified CX and FusionPBX versions, including owner sign-in and call continuity. An operator must review any legacy remnant before action |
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

An isolated PostgreSQL 16 database was initialized by the official
FusionPBX 5.5.16 schema upgrader. It produced the same 120 columns and types
reported in the field. A compatibility regression rejected a test inventory
that renamed `supress_cng`. The upstream application database layer then
created, edited, disabled, re-enabled and deleted an IP-authentication
gateway in that lab. A domain-scoped read returned no record for the second
synthetic domain. A separate disabled credential probe showed that upstream
stores the supplied registration password verbatim. The lab never printed
the synthetic password and did not qualify live Sofia registration or RTP.
A field adapter requires a credential path that satisfies the deployment's
encryption policy as well as an approved machine-write interface.

The upstream gateway editor checks FusionPBX login, its domain scope and form
token, writes through its application database layer, invalidates the Sofia
configuration cache, and triggers a rescan. Its presence does not establish
a supported machine write endpoint. Confirm the actual declared release and
the enabled gateway interface before approving the adapter and its credential
handling. FusionPBX remains authoritative for its gateways, domains and
dialplan. [Gateway source](https://github.com/fusionpbx/fusionpbx/blob/3c13d5cf8c80230409fd28d51fce5bbdb088e2e6/app/gateways/gateway_edit.php) · [Gateway documentation](https://docs.fusionpbx.com/en/latest/accounts/gateways.html)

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

The native lab exercised the updater's real activation, rollback, recovery,
Nginx/TLS and backup paths against a synthetic application and database.
The production Laravel migration-status command was separately verified
against a PostgreSQL lab database with installed migrations and with a
deliberately pending migration. The native guest did not run the field's
FusionPBX or a commercial carrier. The end-to-end field update and call
acceptance remain open.

## Release and field acceptance

Use the actual installed CX revision and verify its migration tree against the
candidate. Check-only admission requires the bundle to contain the managed
updater and was exercised with a disposable publisher key. Qualify a signed upgrade and an independently restored backup on
native Debian 13 with the same layout. Measure the dedicated PHP-FPM unit,
Nginx, FreeSWITCH and PostgreSQL before and after activation, forced failure,
interruption and rollback. Confirm ownership, data and secrets through
redacted checks. Require the authorized publisher's signature and the
approved backup public certificate.

After those gates, run the approved field session with owner sign-in, tenant
isolation, SIP lifecycle and authorized calls, HTTPS, and service health
checks. Keep the field observation tied to the installed revision and
qualified update artifact. [Managed field update runbook](../deployment/MANAGED-FIELD-UPDATE.md)

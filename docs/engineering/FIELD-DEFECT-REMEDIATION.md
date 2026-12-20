# Field defect remediation

## Update 17

Reproduced unpriced review, changed retry intent and refused-bridge debit on synthetic data. No assertion about the original field incident without a matching sanitized trace. Keep receiving-device CLIR and network handover open. [Evidence and handoff](update17/README.md).

The [managed acceptance record](FINAL-MANAGED-ACCEPTANCE.md) pins the engineering evidence and current deployment gates.

| ID | Priority | Status | Evidence or remaining gate |
|---|---|---|---|
| FIELD-001 | P1 | TESTED | Reuse the existing verified session. An owner may choose a ten-minute browser lease after a real TOTP challenge in an explicitly enabled loopback local or testing instance. The production policy remains mandatory. |
| FIELD-002 | P0 | TESTED | The standalone gateway saves provider defaults server-side, retains overrides and encrypted credentials, and activates through the existing tenant-scoped FreeSWITCH lifecycle. Live Sofia REGISTER against the synthetic digest registrar verified credential reuse and recovery after rotation. The standalone catalog opens the searchable gateway editor and prefills the selected provider. Twilio TLS uses its documented port. The FusionPBX adapter also passed synthetic managed Digest registration and credential rotation. The isolated managed candidate also exercised CX outbound routes, Caller ID, failover and automatic CDR delivery and retry. Carrier acceptance remains open. |
| FIELD-003 | P0 | TESTED | CX now controls owner-approved SMTP configuration, transport tests and recorded test attempts. Password recovery and platform administrator invitations use encrypted jobs on configured asynchronous queues, with scoped delivery audit and transport retry. Managed recovery mail uses the dedicated Redis worker. CX lets the owner choose service outage, recovery and security emails. The final scheduler and worker passed the restart check. Confirm field delivery. |
| FIELD-004 | P1 | TESTED | The developer page renders the social destinations published by nexvary.com. Browser evidence covers the links and marks. |
| FIELD-005 | P1 | TESTED | The enrolled platform administrator sees the mandatory MFA policy in place of the disable form. Other eligible accounts retain the password-and-TOTP disable flow. |
| FIELD-006 | P1 | TESTED | Profile renders the authenticated account and roles. Users can update their name, language, time zone, and private PNG avatar. Password changes verify the existing password and enrolled authenticator, then revoke sessions and tokens. |
| FIELD-007 | P1 | VERIFIED | Pinned NEXVARY-Design vectors, shared feature and action icons, sourced provider marks and before/after Chromium captures in both languages and themes. [Evidence](../design/FIELD-007-VISUAL-EVIDENCE.md) |
| FIELD-008 | P1 | TESTED | The consolidated managed CLI updater verifies detached signatures, snapshots the PostgreSQL database and updates and rolls back under a lock. Debian 13 rehearsal retained the owner and post-upgrade data. In the matched laboratory, the MFA-authenticated owner started a signed update, rollback and ACME renewal through the bounded runner. The same runner exercised service control and encrypted backup and restore. The runner also prepared and validated signed bytes from an isolated publication fixture. Publisher approval and field acceptance remain open. [Runbook](../deployment/MANAGED-FIELD-UPDATE.md) |

The field installer items below retain their original identifiers. Prior approved engineering bundles and individual regression evidence remain recorded independently. The target host requires its own installation, upgrade and recovery evidence.

| ID | Status | Evidence or remaining gate |
|---|---|---|
| INSTALL-001 | TESTED | Dedicated legacy path and retained FusionPBX/FreeSWITCH, Debian 13 isolated HTTPS rehearsal. |
| INSTALL-002 | TESTED | PHP-FPM 8.3.37 and a custom listener verified in the isolated cutover. |
| INSTALL-003 | IMPLEMENTED | Trust and probe present npm before requesting Debian packages, including NodeSource layouts. |
| INSTALL-004 | IMPLEMENTED | Check root-managed Composer 2, including the standard local binary directory. Production publisher approval remains separate. |
| INSTALL-005 | TESTED | The dedicated PHP-FPM 8.3.37 unit wrote startup records to the native Debian 13 systemd journal. |
| INSTALL-006 | TESTED | Recognize the known legacy exact setup denial. Preserve other location rules and rely on the application setup token. |
| INSTALL-007 | TESTED | The dedicated PHP-FPM 8.3.37 socket accepted connections before HTTPS and PostgreSQL readiness checks in the matched-stack rehearsal. |
| INSTALL-008 | TESTED | Matched Debian 13, PHP 8.3.37, PostgreSQL 16.16 and FusionPBX 5.6.8 rehearsals covered signed `f8f8cbc` upgrade, interruption, owner sign-in, data-preserving rollback and live-call continuity. The candidate repeated the signed rehearsal with one live SIP call. Field acceptance remains open. |
| INSTALL-009 | IMPLEMENTED | Report the failed readiness path. Keep bounded curl failure output in private installer logs. |

## Laboratory and field boundary

The managed update rehearsal installed the previous public PHP-FPM 8.3
bundle, used a temporary RSA key to reject a tampered release manifest,
activated the candidate, wrote new data and rolled back the application.
PostgreSQL, the owner identifier, the new write, application storage, the
environment and Nginx configuration were preserved. Debian 13 Nginx,
PostgreSQL, PHP-FPM and FreeSWITCH were live. Service orchestration used
the laboratory's systemctl fixture. The company host and a carrier
account were outside the rehearsal. The focused PHP suite passed 93 tests
and 848 assertions across SMTP policy and storage, MFA, roles, FusionPBX
separation, profile, diagnostics and gateway lifecycle. Laravel mail delivery
to a real provider was outside the rehearsal.

A single production update remains gated by the authorized publisher's
signature, production host preflight and the managed telephony
acceptance. No additional public review prerelease is part of this batch.

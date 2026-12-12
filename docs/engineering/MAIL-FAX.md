# Native mail and fax operator guide

These settings target the native FreeSWITCH installation. Keep FusionPBX under its existing management. Updates leave host configuration alone unless the administrator opts in to provisioning local fax for a specific signed target.

## SMTP and notifications

1. For fresh installations, the optional `--smtp-host=FQDN` on the install command authorizes one hostname and is bound to resume. Supply no credentials on the command line. On existing hosts, allow only the intended SMTP hostname in `NEXVARY_SMTP_ADMIN_HOSTS`. Refresh cached Laravel configuration and restart queue workers after environment changes. Never commit credentials or paste them in a support ticket.
2. In the owner's Email settings, choose the approved server. For implicit TLS on port 465 select TLS. For a server advertising STARTTLS on 587 select STARTTLS. Use the full mailbox name and its SMTP password, plus the sender allowed by the provider. Save using the owner's current password and authenticator code. A change of host, port, encryption or username requires entering the SMTP password again.
3. Test the connection. For the fixed native login, request verification of a separate notification address. Enter the eight-digit code in the same session within ten minutes. This does not change the login or grant password recovery. Send a test and confirm receipt in the destination mailbox. SMTP acceptance alone cannot prove delivery.
4. Select the intended tenant and opt in separately in each fax inbox. Notices contain no fax document. After changing the address re-enable notifications for that address.

## Fax service

### Existing native installations

For the first fax upgrade of a standard native host, review the signed target and run an APT simulation for acl, ghostscript and libtiff-tools with no upgrades, removals or recommendations. Require current, authenticated Debian metadata. Check that the switch already loads mod_spandsp. Do not restart an active profile. Require the two service users in nexvary-pbx and an approved recovery procedure before maintenance.

To authorize provisioning, the server administrator creates /etc/nexvary/panel-fax-target as a regular root-owned file with mode 0600 containing just the **full target commit** and a newline. The owner can then prepare and apply that signed target in the panel. The marker is consumed after success. Without this marker, the panel only updates the application. A stale marker blocks a different update. Explicit fax settings or customized upload limits require separate review. Keep SMTP host approval separate.

The opt-in path checks the live module, prepares converters, the private spool, and upload sizes for the CX pool and site. It appends local-only fax settings to the staged environment. On switch failure the previous code, storage, environment and upload settings are restored. New Debian dependencies, additive database columns and spool contents remain intact. If a restore fails or power is interrupted, stop and inspect /etc/nexvary/panel-pending before retrying. Do not downgrade the signed sequence.

For a manually managed fax deployment, verify the signed application update and apply its additive migration before dispatch. Verify that FreeSWITCH has loaded `mod_spandsp`, that the authenticated XML CDR receiver works, and that the scheduler runs every minute. Install Debian packages `ghostscript` and `libtiff-tools` if absent. Verify the configured executables. The native application and FreeSWITCH accounts need the shared group `nexvary-pbx`. Use a dedicated directory outside the web root, owned by root and that group, mode 2770 with inherited group access and no permissions for others. Protect stored documents and set a retention policy. Ensure PHP accepts 4 MiB uploads and the web server and PHP accept 5 MiB requests.

Fresh native installations use the following settings. Keep external dispatch disabled until the operator approves the provider, routes and charges.

```dotenv
FREESWITCH_FAX_DIR=/var/lib/nexvary-fax
NEXVARY_FAX_PDF_BINARY=/usr/bin/tiff2pdf
NEXVARY_FAX_PDF_RENDERER=/usr/bin/gs
NEXVARY_FAX_OUTBOX_ENABLED=true
NEXVARY_FAX_EMAIL_ENABLED=true
NEXVARY_FAX_EXTERNAL_ENABLED=false
```

- **Receive** — Create an inbox, assign it to a fax node in a published inbound flow and point a test number at that flow. Verify the received TIFF and PDF page counts. Enable T.38 only on a compatible path.
- **Local send** — Select a registered fax endpoint without forwarding and upload a PDF of at most 4 MiB and 50 pages. The converted TIFF must fit 24 MiB.
- **External send** — Set a maximum call duration, approved prefixes and appropriate billing controls in the tenant outbound policy. Use an enabled route and gateway with a numeric authorized caller ID. The route must preserve E.164 digits and may strip the leading plus. After approval, enable `NEXVARY_FAX_EXTERNAL_ENABLED`, refresh configuration and select external delivery in the outbox. Choose the billing extension, enter the full international destination, and confirm charges. Only authorized administrators can submit.
- **Reconciliation** — Submitted means the switch accepted the background job. Delivered requires a matching authenticated result and all pages. Review uncertain jobs, carrier receipts and any open spending reservations manually before considering another transmission. Pause dispatch before rollback. External jobs deliberately lack a local destination, and the migration refuses reversal while external history exists.

## Remaining qualification

Rehearse the signed package on both supported Debian versions. Verify the module, spool access, scheduler, SMTP receipt and a real two-page transmit and receive test. Compare fax results and billing against the authorized endpoint. No production or carrier acceptance is implied by the local tests.

### Delivery privacy

The inbox attachment checkbox is separate from notification consent and defaults to off. It applies only to later receipts and requires a verified address, active administrator access, a PDF converter and an encrypted SMTP transport. SMTP encryption protects the hop to the configured relay. It does not encrypt a PDF in the recipient's mailbox. Use the dashboard alone for sensitive material. The outbox allows one result email per selected job. An uncertain result does not trigger a success or failure report. The scheduler claims each email before submission and does not retry ambiguous SMTP results. The history can be filtered by status or searched by exact fax or call UUID.

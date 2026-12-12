# Native mail and fax operator guide

Review branch only. These settings target the native FreeSWITCH installation. Keep FusionPBX under its existing management. An application-only update preserves host configuration and cannot provision system packages, filesystem permissions or switch modules.

## SMTP and notifications

1. On the deployment host, allow only the intended SMTP hostname in `NEXVARY_SMTP_ADMIN_HOSTS`. Refresh cached Laravel configuration and restart queue workers after environment changes. Never commit credentials or paste them in a support ticket.
2. In the owner's Email settings, choose the approved server. For implicit TLS on port 465 select TLS. For a server advertising STARTTLS on 587 select STARTTLS. Use the full mailbox name and its SMTP password, plus the sender allowed by the provider. Save using the owner's current password and authenticator code. A change of host, port, encryption or username requires entering the SMTP password again.
3. Test the connection. For the fixed native login, request verification of a separate notification address. Enter the eight-digit code in the same session within ten minutes. This does not change the login or grant password recovery. Send a test and confirm receipt in the destination mailbox. SMTP acceptance alone cannot prove delivery.
4. Select the intended tenant and opt in separately in each fax inbox. Notices contain no fax document. After changing the address re-enable notifications for that address.

## Fax service

For an existing native deployment, verify the signed application update and apply its additive migration before dispatch. Verify that FreeSWITCH has loaded `mod_spandsp`, that the authenticated XML CDR receiver works, and that the scheduler runs every minute. Install Debian packages `ghostscript` and `libtiff-tools` if absent. Verify the configured executables. The native application and FreeSWITCH accounts need the shared group `nexvary-pbx`. Use a dedicated directory outside the web root, owned by root and that group, mode 2770 with inherited group access and no permissions for others. Protect stored documents and set a retention policy. Ensure PHP accepts 4 MiB uploads and the web server and PHP accept 5 MiB requests.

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

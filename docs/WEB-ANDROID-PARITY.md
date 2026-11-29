# Web and Android administration parity

Evidence refers to the revisions in the [requirement register](FEATURE-PARITY.md). For each workflow, compare the native controls, mobile routes and web routes. Endpoint existence is tracked separately from device acceptance.

| Web workflow | Android behavior and acceptance | Remaining work |
| --- | --- | --- |
| Login, pairing and elevated management | TLS QR exchange, one-use pairing and scoped extension/gateway roles exercised in the [TEL-002](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46199164957) and [TEL-003](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205062143) labs. The server verifies bearer expiry, suspension, revocation and current roles. | Native manual connection, deployment certificate policy and device-side recovery after expiration, revocation or privilege changes. |
| Server profiles, dashboard and health | Native server and credential views plus v1 status endpoint. | Independent simultaneous connections, switching, offline recovery and status fidelity. |
| Extensions | Native status, enable/disable and rotation exercised against live FreeSWITCH. | Web-equivalent create, field edits and delete, protected recovery and deployment acceptance. |
| Trunks and gateways | Native edit/enable/disable/reactivate/delete exercised against real Sofia. Native create route exists. | Draft creation on device, complete field/transport coverage and an authorized external provider. |
| DIDs, inbound/outbound routes, SIP profiles and dialplan | No dedicated native workflow identified. | Shared routes and permissions followed by provisioning and rollback tests on device. |
| IVR, ring groups, queues and agents | The server passed live IVR, ring-group and FIFO checks. PostgreSQL verified the tenant-scoped queue-to-agent membership migration. | Native edit, publish and validation, and device acceptance for application-managed agent workflows when live queue assignment is wired. |
| Active calls and call records | Read endpoints exist. The server's blind and attended transfer and hold/resume passed real SIP and RTP labs. | Device acceptance for tenant visibility, hangup, hold/transfer, filtering and recording authorization. |
| Parking and pickup | Tenant-scoped v1 parking and retrieval passed live SIP and RTP acceptance. V1 call management requires `calls.manage` for bearer tokens. | Add authorized native controls and exercise them on a device. Directed and group pickup of ringing calls still require server acceptance. |
| Call blacklist | Web configuration passed server-side SIP rejection and allowed-media acceptance in two tenants. | Add the native management workflow with tenant authorization and run the published rule against the live switch. |
| Recordings, voicemail and fax | Complete administrative workflow unavailable. | Authorized capture, playback, downloads and retention controls. |
| SMS/MMS and email | SMS inbox/message API exists. | Native inbox and outbound workflows with applicable provider policies, and email administration. |
| CRM and billing | No dedicated native workflows identified. | Customer/ticket and authorized billing administration with tenant checks. |
| Provider catalog and diagnostics | Native gateway controls cover part of provider administration. | Presets, capability display, statistics, diagnostics and failover policies. |
| Users, groups, audit, services, logs and disaster recovery | Device management routes exist. | Web–mobile authorization parity and audited step-up for sensitive workflows. |
| Visual PBX Builder | Full web and native workflow remains open. | Shared schema, editor, simulation, revision, publishing and rollback acceptance. |
| Localization, accessibility, themes and support | Arabic and English resources and native theme code exist. | Bilingual visual evidence, RTL, accessible controls, persisted theme and support delivery. |
| Build and release | [Debug APK and emulator CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205062154) passed. | Signed release and physical-device matrix under owner-controlled signing. |

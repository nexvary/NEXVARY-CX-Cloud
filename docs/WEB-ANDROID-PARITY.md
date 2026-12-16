# Web and Android administration parity

Latest source reconciliation: [2026-12-01 review](engineering/SOURCE-AUDIT-2026-12-01.md), application commit `4ecbf4089dbd54274a3c13bde1c0133d8720c0c8`. [Android build/emulator](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456701) and [live Docker controls](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46605456710) passed at a PR merge checkout with the same source tree. This does not establish physical-device or complete native-administration coverage.

Evidence refers to the revisions in the [requirement register](FEATURE-PARITY.md). For each workflow, compare the native controls, mobile routes and web routes. Endpoint existence is tracked separately from device acceptance.

| Web workflow | Android behavior and acceptance | Remaining work |
| --- | --- | --- |
| Login, pairing and elevated management | TLS QR exchange, one-use pairing and scoped extension/gateway roles exercised in the [TEL-002](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46199164957) and [TEL-003](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46205062143) labs. The server verifies bearer expiry, suspension, revocation and current roles. | Native manual connection, deployment certificate policy and device-side recovery after expiration, revocation or privilege changes. |
| Server profiles, dashboard and health | One stored native server credential record and v1 status endpoint. Browser portal links launch CustomTabs. | Implement independent multi-server profiles, switching/offline recovery and truthful tenant-authorized dependency health; portal links do not count as native controls. |
| Organizations / tenant lifecycle | Native owner-scoped create, rename, suspend/reactivate controls with API/emulator evidence under CX07-001/L86. | Preserve tenant/role and populated lifecycle regressions; do not infer other native administration from this workflow. |
| Extensions | Native status/enable/disable/rotation and forwarding/Follow Me dialog; current hosted live workflow passed. | Native create/general edits/delete; busy and timed no-answer routing variants and recovery. |
| Trunks and gateways | Native edit/enable/disable/reactivate/delete exercised against real Sofia. Native create route exists. | Draft creation on device, complete field/transport coverage and an authorized external provider. |
| SIP profiles | Android create, edit, activate, reopen, deactivate and delete passed against the scoped Mobile API and real Sofia. Two organizations registered endpoints and carried bidirectional media. A denied foreign edit preserved both profiles. | Keep the native host and physical-device release gates. [SIP profile acceptance](engineering/CURRENT-ACCEPTANCE.md#android-sip-profile-management-and-recovery) |
| DIDs, inbound/outbound routes and dialplan | No dedicated native workflow identified. | Shared routes and permissions followed by provisioning and rollback tests on device. |
| Ring groups | Android create, edit, publish, disable and delete passed against the Mobile API and live FreeSWITCH. Reopened settings matched the published routes. Two tenants completed six synthetic SIP calls with bidirectional RTP and matching CDRs. | Integrated native host and physical-device release gates remain tracked separately. [Ring-group acceptance](engineering/CURRENT-ACCEPTANCE.md#android-ring-groups) |
| IVR | Android create, edit, publish, disable, delete and reopen passed against the Mobile API and live FreeSWITCH. Eight calls covered both locales, routing, invalid input, timeout and exit. | Integrated native host and physical-device release gates remain tracked separately. [IVR acceptance](engineering/CURRENT-ACCEPTANCE.md#android-ivr-and-live-prompt-acceptance) |
| Queues and agents | Live FIFO paths and tenant queue membership are implemented. | Native editors/publish/validation. Queue login/availability-to-offer allocation remains backend implementation work; scripted dequeue is not app-managed distribution. |
| Active calls and call records | Read endpoints exist. The server's blind and attended transfer and hold/resume passed real SIP and RTP labs. | Device acceptance for tenant visibility, hangup, hold/transfer, filtering and recording authorization. |
| Parking and pickup | Tenant-scoped v1 parking and retrieval passed live SIP and RTP acceptance. V1 call management requires `calls.manage` for bearer tokens. | Add authorized native controls and exercise them on a device. Directed and group pickup of ringing calls still require server acceptance. |
| Call blacklist | Web configuration passed server-side SIP rejection and allowed-media acceptance in two tenants. | Add the native management workflow with tenant authorization and run the published rule against the live switch. |
| Recordings, voicemail and fax | Web/API private tenant WAV playback/download and range acceptance now exist. No corresponding complete native administrative workflow identified. | Consent-controlled capture, retention/deletion and native media administration; voicemail/fax retain separate implementation and interop gates. |
| SMS/MMS and email | SMS inbox/message API exists. | Native inbox and outbound workflows with applicable provider policies, and email administration. |
| CRM and billing | No dedicated native workflows identified. | Customer/ticket and authorized billing administration with tenant checks. |
| Provider catalog and diagnostics | Native gateway controls cover part of provider administration. | Presets, capability display, statistics, diagnostics and failover policies. |
| Users, groups, audit, services, logs and disaster recovery | Scoped organization lifecycle and some management APIs exist; CLI native recovery has separate evidence. | Real device-management scope issuance, active revocation recovery and remaining native administration; CLI recovery does not verify a backup-page button. |
| Visual PBX Builder | Full web and native workflow remains open. | Shared schema, editor, simulation, revision, publishing and rollback acceptance. |
| Localization, accessibility, themes and support | Resource-backed newer screens coexist with hardcoded Arabic in older screens; current theme is dark-only. | Implement missing translations and persisted Day/Night selection, then bilingual RTL/accessibility/device screenshots. |
| Build and release | Current debug APK/unit task and four hosted emulator tests passed; live extension/gateway steps passed separately. | Owner-controlled signed release and supported physical-device/lifecycle acceptance. |


## CX13-CID development record (2026-12-15)

Both clients review a selected identity through PhoneController. Web supplies administration, rule simulation and audit. Android supports review and suspension under trunk management scope. Android debug evidence covers the picker and suspension with test services. WebRTC and device carrier parity are unqualified.


## CX13-CID-B qualification follow-up

Web administration includes permanent number withdrawal and the SIP Inspector. Android has scoped suspension and a [privacy selector](engineering/cid-evidence/privacy-selector.png). Debug only, package identity and signing unchanged.

## CX13-CID-C · 2026-12-16

Phone history can show originating policy and choice category. The UI does not expose administrator-only carrier records to extensions. Debug JVM and synthetic emulator checks passed. In-place upgrade remains pending. [Handover](engineering/CX13-CID-C-HANDOVER.md).

<div align="center">
  <img src="docs/showcase/seal.webp" width="132" alt="NEXVARY Inc.">

  <h1>NEXVARY CX Cloud</h1>
  <p><strong>Business communications. Customer operations. Your infrastructure.</strong></p>
  <p>A self-hosted unified communications platform bringing business telephony, contact centers, messaging, fax, email and customer operations together across web and native Android.</p>
  <p>
    <a href="https://nexvary.com/">Company website</a> &nbsp;·&nbsp;
    <a href="https://github.com/nexvary/NEXVARY-CX-Cloud/releases">Releases</a> &nbsp;·&nbsp;
    <a href="https://github.com/nexvary/NEXVARY-CX-Cloud/issues">Feedback</a>
  </p>
  <p>
    <img alt="Self-hosted" src="https://img.shields.io/badge/Deployment-Self--hosted-0B7180?style=flat-square">
    <img alt="Web and Android" src="https://img.shields.io/badge/Platforms-Web%20%7C%20Android-123247?style=flat-square">
    <img alt="Engineering preview" src="https://img.shields.io/badge/Status-Engineering%20preview-B18B42?style=flat-square">
  </p>
  <a href="docs/showcase/dashboard-en-night.jpg"><img src="docs/showcase/dashboard-en-night.jpg" width="92%" alt="CX Cloud desktop dashboard, English night theme"></a>
  <p><sub>Actual Update 13 web interface capture using synthetic laboratory data.</sub></p>
</div>

---

## Official product videos

<div align="center">

[![Watch in English](https://img.shields.io/badge/Watch-English-FF0000?style=for-the-badge&logo=youtube&logoColor=white)](https://www.youtube.com/watch?v=5jfQr3TO_0I)
[![Watch in Arabic](https://img.shields.io/badge/Watch-Arabic-FF0000?style=for-the-badge&logo=youtube&logoColor=white)](https://www.youtube.com/watch?v=J7ltrOzKodY)

[English video](https://www.youtube.com/watch?v=5jfQr3TO_0I) · [Arabic video](https://www.youtube.com/watch?v=J7ltrOzKodY) · [NEXVARY Inc. YouTube channel](https://www.youtube.com/channel/UC8GVl1e8Fls_nAL2n-1lEiw)

</div>

---

## Your communications, in one workspace

NEXVARY CX Cloud is designed for businesses, contact centers, telecom administrators and service teams that need to manage voice communications alongside customer interactions. It combines a FreeSWITCH-based PBX with a bilingual web control panel and a native Android companion, running on infrastructure under the operator's control.

> **Engineering preview:** This is a proprietary product under active qualification. Selected capabilities have documented laboratory evidence, but complete production acceptance remains open. The public default branch is an older foundation; newer development work is assessed separately. Screenshots are not proof of production readiness.

## Explore the control panel

<div align="center">
  <a href="docs/showcase/dashboard-en-day.jpg"><img src="docs/showcase/dashboard-en-day.jpg" width="48%" alt="English day dashboard"></a>
  <a href="docs/showcase/dashboard-ar-night.jpg"><img src="docs/showcase/dashboard-ar-night.jpg" width="48%" alt="Arabic RTL night dashboard"></a>
  <p><sub>Day and Night themes · English LTR and Arabic RTL</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/sip-center.jpg"><img src="docs/showcase/sip-center.jpg" width="48%" alt="SIP Center and gateway diagnostics"></a>
  <a href="docs/showcase/ivr-editor.png"><img src="docs/showcase/ivr-editor.png" width="48%" alt="IVR menu editor"></a>
  <p><sub>SIP Center · IVR menu editor</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/queue.jpeg"><img src="docs/showcase/queue.jpeg" width="48%" alt="Contact center queue supervisor"></a>
  <a href="docs/showcase/recordings.jpeg"><img src="docs/showcase/recordings.jpeg" width="48%" alt="Recording quota and consent policy"></a>
  <p><sub>Contact center · Recording policy</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/fax.jpeg"><img src="docs/showcase/fax.jpeg" width="48%" alt="Fax outbox and drafts"></a>
  <a href="docs/showcase/voicemail.jpeg"><img src="docs/showcase/voicemail.jpeg" width="48%" alt="Voicemail mailbox"></a>
  <p><sub>Fax Center · Voicemail</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/billing.png"><img src="docs/showcase/billing.png" width="75%" alt="Rated call usage report"></a>
  <p><sub>Rated usage report · synthetic calls</sub></p>
</div>
All web captures came from running development/test interfaces. The historical IVR and billing screens used an isolated host with FreeSWITCH offline; Update 13/16 screens depict synthetic fixtures. See [image provenance](docs/showcase/README.md) for exact source and test boundaries.

## Platform capabilities

| Area | Features and intended workflows | Evidence and qualification |
| :--- | :--- | :--- |
| **PBX and SIP Center** | Extensions, SIP accounts and registration, trunks and gateway presets, DID numbers, inbound/outbound routing, number translation, SIP profiles, codecs and authorized provisioning. | Selected SIP registrations, internal and synthetic trunk calls and RTP verified in labs; carrier/NAT/secure-media coverage remains incomplete. |
| **Calling and call control** | Call review, route selection, call history, hold/resume, forwarding, DND, transfer, business hours, Caller ID policy and privacy requests where supported. | Selected call controls and review paths tested; caller display and all carrier/handset behavior are not guaranteed. |
| **Contact center** | IVR menus, ring groups, queues, agents, callback scheduling, live call status, queue performance and operator actions. | Selected IVR, group, queue and callback scenarios tested; broader agent, failure and call-routing qualification remains open. |
| **Recordings and voicemail** | Consent-aware call recording, authorized playback/download, storage quotas and retention, voicemail mailboxes and greetings. | Selected recording/access and mailbox behaviors verified; complete retention, quota and field qualification remains open. |
| **Messaging** | SMS conversations, sender management, delivery states, signed provider webhooks, consent, templates and scheduling in the unified messaging roadmap. | Selected server and inbox workflows exist; sending, delivery and automation depend on grants, provider capability and remaining acceptance. |
| **Fax Center** | PDF send/receive, outbox/inbox, status, retry, draft handling and T.38/G.711 fallback. Mobile image-to-PDF fax is a roadmap workflow. | Selected synthetic fax transport and web flows tested; carrier interoperability and physical camera workflow remain open. |
| **Email Center** | SMTP/IMAP integration, email management and support for communications workflows. | Integration checkpoints documented; verify account configuration, transport and delivery separately. |
| **CRM and customer history** | Customer contacts, tickets, notes, communications context, follow-up and unified customer history. | Customer operations have different implementation depths; complete cross-channel history and automation are roadmap items. |
| **Billing and reports** | Rate tables, call rating, usage, balances, estimated call charges, budgets, invoice records and reports. | Scoped rating and invoice/account tests recorded; independent provider settlement, complete billing lifecycle and related acceptance remain open. |
| **Security and administration** | Organization and user management, scoped permissions, MFA/recovery, audit, fraud controls, destination restrictions and emergency call freeze. | Selected authorization and abuse-control tests recorded; security incident and full operational gates are not closed. |
| **Server and Update Center** | Service health, diagnostics, controlled service operations, signed updates, backup/restore and rollback. | Native Debian lab runs and published development packages exist; stable production deployment and upgrade gates remain open. |
| **Native Android** | Pairing, scoped telephony controls, dialer, history, authorized caller identity selection and selected administration. | Emulator tests and selected live-lab evidence exist. Full web parity, signed physical-device acceptance and all carrier workflows remain open. |
| **WebRTC and meetings** | Browser communication, signaling, audio/video rooms and meetings. | Browser media and signaling prototypes/selected tests exist; complete browser calling and meeting qualification remain open. |
| **Optional Voice AI** | Planned consent-based transcription, translation, summaries and voice assistance. | Optional roadmap; not a fully qualified service. The core PBX is designed to operate independently of AI. |
| **Visual workflows and operations** | Planned visual PBX builder, route simulation, quality diagnostics, multi-server control, continuity and provider automation. | Individual diagnostics and workflow checkpoints vary; broader automation and multi-server acceptance remain under development. |

Detailed evidence: [Feature register](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/FEATURE-PARITY.md) · [V1 scope](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/V1_RELEASE_SCOPE.md) · [Update 17 engineering handoff](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/engineering/update17/README.md) · [Product roadmap](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/PRODUCT-ROADMAP.md).

## NEXVARY CX for Android

The native Android app is designed to extend authorized communication workflows beyond the desktop. Connect to an approved CX server, use selected line and telephony controls, review outgoing call details, and see scoped call history and status.

<div align="center">
  <a href="docs/showcase/android-keypad.png"><img src="docs/showcase/android-keypad.png" width="29%" alt="Native Android dialer"></a>
  <a href="docs/showcase/android-history-en.png"><img src="docs/showcase/android-history-en.png" width="29%" alt="Native Android call history"></a>
  <a href="docs/showcase/android-privacy.png"><img src="docs/showcase/android-privacy.png" width="29%" alt="Native Android caller ID privacy request"></a>
  <p><sub>Native Android · Dialer · Call history · Privacy request</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/android-history-ar.png"><img src="docs/showcase/android-history-ar.png" width="29%" alt="Native Android call history in Arabic"></a>
  <a href="docs/showcase/android-detail-ar.png"><img src="docs/showcase/android-detail-ar.png" width="29%" alt="Native Android Arabic call details"></a>
  <p><sub>Arabic RTL · Night theme · Call details</sub></p>
</div>
These are real API 35 emulator captures from the debug application with stubbed phone services and synthetic data, not responsive web screenshots. Caller ID privacy is subject to approved identity, route and carrier policy; recipient display is unconfirmed. They do not establish signed physical-device acceptance.

[Android feature coverage](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/engineering/ANDROID-FEATURE-PARITY.md) · [Web/Android parity](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/WEB-ANDROID-PARITY.md) · [Published engineering packages](https://github.com/nexvary/NEXVARY-CX-Cloud/releases)

## Built for organizations

| | |
| :--- | :--- |
| **Self-hosted architecture** | Operate on your chosen Linux infrastructure with explicit installation, recovery and security procedures. |
| **Bilingual experience** | Arabic RTL and English LTR, desktop/mobile web layouts, Day and Night themes. |
| **Shared business context** | Design telephony, messaging, CRM and reporting around authorized organization data. |
| **Modular integration** | FreeSWITCH, Laravel/PHP, React/TypeScript, PostgreSQL, Redis and Node.js; optional provider integrations remain bounded by the evidence register. |

## Architecture

| Layer | Technology |
| :--- | :--- |
| Control panel | Laravel 12 / PHP 8.3, React 18, TypeScript, Inertia.js |
| Telephony | FreeSWITCH and XML PBX configuration |
| Persistence | PostgreSQL |
| Cache and jobs | Redis |
| Browser signaling | Node.js WebSocket bridge |
| Native Android | Kotlin / Jetpack Compose; versioned mobile API |

## Getting started — engineering use

The current public default branch contains the early foundation. Review the [V1 operator guide](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/V1_OPERATOR_GUIDE.md), [acceptance scope](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/V1_RELEASE_SCOPE.md) and [official release entries](https://github.com/nexvary/NEXVARY-CX-Cloud/releases) before choosing a package. Published engineering packages are not equivalent to a stable production release. Verify the source revision, checksums and signatures before any authorized installation; use an isolated Linux test host and synthetic data first.

<details>
<summary><strong>Historical foundation setup and development notes</strong></summary>

The following is the original foundation branch setup reference, retained for developers. It is not an instruction to run an unverified installer against an existing PBX or production system.

### Quick installation (historical reference)

```bash
curl -fsSL https://install.nexvary.com | sudo bash
```

Or download and run:

```bash
sudo bash INSTALL-NEXVARY.sh
```

The privileged script provisions the host. Configure HTTPS, then open `https://your-domain/setup`. Retrieve the setup key and PostgreSQL password from `/etc/nexvary-cx/setup-credentials` using an authorized server account. The web wizard checks the server, connects PostgreSQL and Redis, checks the existing FreeSWITCH Event Socket, creates the initial administrator and applies migrations.

The installation settings are encrypted with the Laravel application key and stored in `storage/installation-settings`. Keep this file and the application key together in protected backups. Run the installer against one application instance. Start or restart application workers after the wizard finishes so they load the saved settings.

Administration supports adding customers, reading system and audit status, and saving disabled configuration records for SIP trunks, extensions, routes, voice menus, queues and rate tables. Live provisioning, SMS transmission, usage or invoice billing and Voice AI activation require additional integration.

---

### Foundation system requirements

| Resource | Minimum | Recommended |
| --- | --- | --- |
| OS | Debian 12+ / Ubuntu 22.04+ | Debian 13 |
| CPU | 2 cores | 4+ cores |
| RAM | 2 GB | 4–8 GB |
| Disk | 20 GB | 40+ GB SSD |
| Architecture | x86_64 | x86_64 |

The historical SIP/RTP port list is 80, 443, 5060 UDP, 5061 TLS and 16384–32767 RTP. Expose only the ports explicitly needed by the approved deployment profile; keep internal data services and ESL private.

### Development setup

```bash
# Clone
git clone https://github.com/nexvary/NEXVARY-CX-Cloud.git
cd NEXVARY-CX-Cloud

# PHP dependencies
composer install

# Node dependencies
npm install

# Environment
cp .env.example .env
php artisan key:generate

# Allow setup on the loopback-only development server.
printf '\nSESSION_SECURE_COOKIE=false\nNEXVARY_INSTALL_SECRET=%s\n' "$(openssl rand -hex 32)" >> .env
npm run build
php artisan serve --host=127.0.0.1
```

Open `http://127.0.0.1:8000/setup` and use a dedicated empty PostgreSQL database and an available Redis server. The wizard applies the schema. The loopback session configuration above is for local development.

### Browser installation evidence

The Installation and visual QA workflow starts a temporary application against PostgreSQL and Redis. It runs the installer in Chromium in Arabic and English on desktop and mobile, exercises rejected connections and retry, signs in, checks administration, and publishes `nexvary-cx-installation-visual-evidence` with a per-viewport screenshot index. A runner with no FreeSWITCH server exercises the explicitly unavailable state.

---

### Foundation source layout

```
nexvary-cx-cloud/
├── app/
│   ├── Http/Controllers/     # Laravel controllers (Auth, PBX, CRM, Billing…)
│   ├── Models/               # Eloquent models
│   └── Services/
│       ├── PBX/              # FreeSWITCH ESL + PBX config
│       ├── Billing/          # Rating engine
│       ├── SMS/              # Telnyx SMS
│       ├── Email/            # IMAP/SMTP integration
│       └── AI/               # Voice AI adapters
├── database/migrations/      # PostgreSQL schema
├── resources/
│   ├── css/nexvary.css       # Nexvary design system
│   └── js/                   # React + TypeScript frontend
│       ├── layouts/          # AppLayout (header, sidebar)
│       └── pages/            # Inertia page components
├── rtc-bridge/               # Node.js WebRTC signaling bridge
├── installer/                # Setup wizard backend
├── INSTALL-NEXVARY.sh        # One-command installer
└── docs/                     # Documentation
```

---

</details>

## Documentation and security

- [Architecture](docs/ARCHITECTURE.md) · [Development log](docs/DEVELOPMENT-LOG.md) · [Foundation feature register](docs/FEATURE-PARITY.md)
- [Current engineering acceptance](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/engineering/CURRENT-ACCEPTANCE.md) · [Operator guide](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/V1_OPERATOR_GUIDE.md) · [Product roadmap](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/PRODUCT-ROADMAP.md)
- [Security incident record](docs/SECURITY-INCIDENTS.md) · [Third-party notices](docs/OPEN_SOURCE_COMPONENTS.md) · [Screenshot provenance](docs/showcase/README.md)

Keep FreeSWITCH ESL and internal data services private, use HTTPS, least privilege, MFA and destination controls, and protect keys and backups. Production gates, including unresolved security verification, remain open. Report vulnerabilities privately to security@nexvary.com, never in a public issue with credentials or call data.

NEXVARY CX Cloud is **proprietary software**. Public repository visibility does not grant an open-source license. Third-party components retain their own licenses.

---

<div align="center">
  <img src="docs/showcase/seal.webp" width="76" alt="NEXVARY Inc.">
  <h3>Connect with NEXVARY Inc.</h3>
  <p>Wyoming, United States</p>
  <p>
    <a href="https://nexvary.com/"><strong>nexvary.com</strong></a> &nbsp;·&nbsp;
    <a href="https://nexvary.net/">nexvary.net</a> &nbsp;·&nbsp;
    <a href="mailto:info@nexvary.com">Email</a>
  </p>
  <p>
    <a href="https://www.youtube.com/@NexvaryInc">YouTube</a> &nbsp;·&nbsp;
    <a href="https://www.facebook.com/share/14p9krEn5ij/">Facebook</a> &nbsp;·&nbsp;
    <a href="https://x.com/Nexvary">X</a> &nbsp;·&nbsp;
    <a href="https://github.com/nexvary">GitHub</a>
  </p>
  <p><sub>© NEXVARY Inc. · All rights reserved.</sub></p>
</div>

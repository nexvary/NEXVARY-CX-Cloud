# NEXVARY CX Cloud

### Self-hosted business communications, built for bilingual teams.

[![Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/workflows/ci.yml/badge.svg?branch=feature%2Fcx-engineering-integration)](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/workflows/ci.yml?query=branch%3Afeature%2Fcx-engineering-integration)
[![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)](composer.json)
[![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20.svg)](composer.json)
![Status: active development](https://img.shields.io/badge/status-active_development-blue.svg)
![Project license: proprietary](https://img.shields.io/badge/project_license-proprietary-lightgrey.svg)

**NEXVARY CX Cloud** is a self-hosted communications platform bringing business telephony and customer operations into one Arabic and English workspace. Its foundation combines a FreeSWITCH PBX with Laravel, React and a native Android application. The wider roadmap connects contact center workflows, customer records, messaging, billing and optional Voice AI.

The goal is practical: give organizations control over their communications infrastructure, help operators manage calls and customers in context, and make the experience accessible to both Arabic-speaking and English-speaking teams.

[Website](https://nexvary.com) · [Capabilities](#capabilities-and-current-evidence) · [Architecture](#architecture) · [Agora evaluation](#agora-rtc-evaluation) · [Getting started](#getting-started) · [Documentation](#documentation)

> **Development preview.** V1 acceptance remains open. Selected workflows have recorded laboratory evidence; this repository is not a production-qualified release. Use the [feature register](docs/FEATURE-PARITY.md), [V1 scope](docs/V1_RELEASE_SCOPE.md) and [active engineering queue](docs/engineering/INTEGRATION-BACKLOG.md) to assess readiness.

![NEXVARY CX Cloud dashboard in English, dark theme](docs/design/evidence/dashboard-en-desktop-night.png)

*A real application capture using synthetic data. The dashboard capture environment had FreeSWITCH offline, as shown by its status indicator. Visible modules represent navigation and do not establish end-to-end feature acceptance. See the [capture revisions and evidence index](docs/design/evidence/README.md).*

<details>
<summary>View the Arabic interface — right-to-left layout and light theme</summary>

![NEXVARY CX Cloud dashboard in Arabic, light theme](docs/design/evidence/dashboard-ar-desktop-day.png)

The Arabic and English captures demonstrate the application's language, layout and theme options. Their source revisions are recorded in the evidence index above.

</details>

## Interface screenshots

Screenshots from a development build in a test environment.

**Desktop dashboard**

![NEXVARY CX Cloud desktop dashboard in light mode](https://raw.githubusercontent.com/nexvary/NEXVARY-CX-Cloud/c369523ba46e6f395cde82d7ff1d00f2acf94835/docs/design/evidence/dashboard-en-desktop-day.png)

**Telephony administration**

![CX Cloud administration with SIP trunks, extensions, routing, voice menus, and call queues](https://raw.githubusercontent.com/nexvary/NEXVARY-CX-Cloud/c369523ba46e6f395cde82d7ff1d00f2acf94835/docs/design/evidence/pbx-management-en-desktop-night.png)

**Mobile dashboard**

<img src="https://raw.githubusercontent.com/nexvary/NEXVARY-CX-Cloud/c369523ba46e6f395cde82d7ff1d00f2acf94835/docs/design/evidence/dashboard-en-mobile-night.png" alt="NEXVARY CX Cloud mobile dashboard in dark mode" width="360">

## Why NEXVARY CX Cloud

- **Control your deployment.** Run the application and PBX on your own Linux infrastructure, with documented installation, backup and recovery procedures.
- **Connect telephony to daily work.** Bring extensions, trunks, call routing and call records into a common administrative workspace, with customer and billing workflows developing alongside them.
- **Serve bilingual teams.** The web interface supports Arabic and English, right-to-left and left-to-right layouts, responsive screens, and light and dark themes.
- **Extend operations to Android.** A native application shares selected tenant and PBX management workflows with the web application; the remaining parity work is tracked explicitly.
- **Keep integrations optional.** The core PBX architecture operates independently of AI providers. Additional real-time media and AI services can be evaluated around that foundation.

The intended users are organizations managing their own business communications, teams operating multiple customer workspaces, and developers building integrated communications workflows.

## Capabilities and current evidence

The table below separates recorded behavior from work still being completed. Acceptance applies to the specific scenarios and revisions in the linked evidence.

| Area | Recorded implementation and evidence | Remaining scope |
| --- | --- | --- |
| Deployment and recovery | Native Linux installation and recovery procedures with documented lab runs | Installer entry-point consistency and remaining release qualification gates |
| Workspaces and administration | Tenant/workspace lifecycle and selected authorization checks | Remaining authorization boundaries and complete device/session lifecycle |
| Core telephony | SIP registration, extensions, gateways, internal calls, synthetic trunk calls, measured RTP and tenant-scoped call records | Broader secure-media, NAT, carrier and operational acceptance |
| Call handling | Selected hold/resume, DND, blacklist and authorized hangup cases; recorded IVR, ring-group and queue scenarios | Remaining transfer, agent, fallback and native management workflows |
| Billing and recordings | Selected call-rating, usage reporting and recording-access scenarios | Complete billing lifecycle and broader retention/access acceptance |
| Native Android | Selected tenant, extension and gateway controls with emulator and live-lab evidence | Full web/mobile parity, softphone and signed physical-device qualification |
| Browser communications | Node.js bridge scaffold and partial ICE configuration | Authorization containment and complete browser calling acceptance |
| Customer operations | CRM, tickets, messaging, email and fax have different implementation depths in the feature register | Complete provider delivery and end-to-end customer workflows |
| Voice AI | Optional integration roadmap; core PBX operates without AI | Provider evaluation, complete call workflows and operational acceptance |

The [full feature register](docs/FEATURE-PARITY.md) preserves the scope of each requirement. The [web/Android parity register](docs/WEB-ANDROID-PARITY.md) records mobile coverage. A successful CI run or a visible screen does not close a broader feature automatically.

## Architecture

The web application manages configuration, permissions and business workflows. FreeSWITCH handles the SIP telephony and media functions. PostgreSQL stores application data; Redis supports caching, queues and sessions. Browser signaling and the Android client form separate integration surfaces with their own acceptance requirements.

| Layer | Technology | Role |
| --- | --- | --- |
| Application | PHP 8.3, Laravel 12 | APIs, authorization, provisioning and business services |
| Web interface | React 18, TypeScript, Inertia.js, Tailwind CSS | Bilingual administration and operator workflows |
| Telephony | FreeSWITCH, SIP, RTP, Event Socket | Call routing, call control and media processing |
| Data and background work | PostgreSQL, Redis | Persistent records, cache, jobs and sessions |
| Browser signaling | Node.js WebSocket bridge | WebRTC integration under development |
| Mobile | Native Android application | Selected management workflows and planned calling parity |
| Host operations | Linux, Nginx, systemd | Deployment and service management |

See the [architecture document](docs/ARCHITECTURE.md) for the broader design and the feature register for implementation status. The architecture includes intended capabilities as well as completed components.

## Agora RTC evaluation

**Agora is a proposed integration direction. This repository does not currently ship an Agora RTC SDK integration.**

We want to explore how Agora's real-time voice and video capabilities could extend the web and Android experience while keeping the existing PBX responsibilities clear. The evaluation will start with a small, reproducible prototype and measurable acceptance criteria.

| Evaluation stage | Proposed deliverable | Acceptance focus |
| --- | --- | --- |
| Web voice prototype | An isolated two-party calling demo using Agora RTC | Join/leave behavior, microphone permissions, audio and reconnect handling |
| Android prototype | A corresponding native calling workflow | Device permissions, lifecycle changes and network interruption recovery |
| Application integration | Server-issued, short-lived access tokens tied to authorized workspaces | Tenant boundaries, token expiry and server-side credential handling |
| PBX interoperability study | A documented boundary between Agora media sessions and the FreeSWITCH/SIP system | Supported integration paths, call lifecycle, limitations and test evidence |
| Developer learning material | Reproducible demos, integration notes, and Arabic/English tutorials | Clear setup, transparent results and practical guidance for other developers |

Voice AI can be evaluated after the underlying calling and authorization flows are established. Any external service evaluation will also document data handling, recording consent, service costs and failure behavior.

This roadmap supports our interest in the [Agora Ambassador Program](https://www.agora.io/en/developers/ambassador-program/) through practical developer education and shared implementation experience. It does not represent an accepted ambassador appointment, an official partnership, or a completed integration.

Reference: [Agora real-time voice and video SDK quickstart](https://docs.agora.io/en/realtime-media/rtc/get-started-sdk).

## Getting started

### Explore the active development branch

Current integration work is on `feature/cx-engineering-integration`. Review [Draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10) alongside the source; the repository's default branch may represent a different checkpoint.

```bash
git clone --branch feature/cx-engineering-integration --single-branch \
  https://github.com/nexvary/NEXVARY-CX-Cloud.git
cd NEXVARY-CX-Cloud
```

### Build the application source

Use PHP 8.3 with the extensions required by `composer.json`, Composer, and Node.js 22, matching the current frontend CI. PostgreSQL and Redis are required to run the application.

```bash
composer install
npm ci
npm run typecheck
npm run build
```

These commands install dependencies and validate/build frontend assets. They do not provision a PBX, configure runtime secrets, or establish a working telephony deployment.

### Run an isolated lab

The fresh installer targets Debian 13.8 (Trixie) and Debian 12 (Bookworm)
amd64 with systemd. Provide at least 2 vCPUs, 2 GB RAM (at least 1,800,000 KiB
effective under cgroup limits) and 20 GiB free on each installation filesystem.
These are installation minimums. Call capacity requires separate load testing.
The domain must resolve locally. Certbot also needs public DNS, inbound TCP 80
and a valid email. The default profile requires an unused host. Only select
`--profile=debian-base` for supported stock Debian services.

Follow the [private lab procedure](docs/engineering/UNIVERSAL-INSTALLER-HANDOFF.md#fresh-native-installation)
to verify the bootstrap and archive before installing on an isolated guest.

The existing deployment domain is `cx.erthi.org`. Use that domain only during
an authorized installation after the native acceptance gates close.

Use the [V1 operator guide](docs/V1_OPERATOR_GUIDE.md) for setup, synthetic SIP
tests and recovery. Use the [installer handoff](docs/engineering/UNIVERSAL-INSTALLER-HANDOFF.md)
for existing deployments, the approved release procedure and diagnostics.

Before installation, verify the bundle checksums and its recorded source revision. Use a disposable host, dedicated test data and explicitly configured network access. On a fresh standalone install, the first owner signs in as `nexvary.com` with the generated password from the installation terminal. The operator guide documents the setup token for deployments that use the web setup wizard.

For a new development environment, use `.env.example` as a template and generate unique local secrets. Preserve existing application keys and encrypted settings when working with an installed system; key rotation and recovery require a deliberate procedure. Never commit `.env` files or runtime credentials.

## Engineering and validation

The repository includes CI for frontend types/builds, backend tests, localization, installer checks and security checks, with separate Docker/media and Android workflows. Individual jobs have different scopes: skipped device or carrier steps remain unverified.

Evidence is recorded against source revisions and includes synthetic SIP/RTP scenarios, tenant-boundary checks, native installation/recovery runs and bilingual browser captures. The [current acceptance checkpoint](docs/engineering/CURRENT-ACCEPTANCE.md), [integration evidence ledger](docs/engineering/INTEGRATION-EVIDENCE.md) and [development log](docs/DEVELOPMENT-LOG.md) preserve the results and their limits.

For development work, read [AGENTS.md](AGENTS.md) first. Complete one bounded workflow, validate its success and rejection paths, record the tested revision, and update the applicable evidence before marking a requirement verified.

## Roadmap

The [active engineering queue](docs/engineering/INTEGRATION-BACKLOG.md) defines the detailed order. The main workstreams are:

1. **Security and deployment closure:** finish incident evidence, authorization boundaries and installer/release gates.
2. **Reliable telephony:** complete call-control, routing, secure-media and recovery workflows with reproducible acceptance.
3. **Contact center and mobile parity:** finish native management, agent operations, transfers and browser/mobile calling.
4. **Customer operations:** complete messaging, fax, CRM, billing and reporting workflows.
5. **Optional real-time and AI services:** evaluate Agora RTC and other provider integrations with bounded prototypes, documented costs and explicit operational limits.

The Agora evaluation is a proposed extension. It does not change the existing feature register or remove unfinished requirements from V1.

## Security and release readiness

CX Cloud handles communications infrastructure and sensitive operational data. Keep FreeSWITCH Event Socket and internal data services private, configure access deliberately, and use synthetic data for development evidence.

The [application-key incident record](docs/security/APP-KEY-INCIDENT-2026-12-01.md) distinguishes completed repository containment from unresolved runtime-key, historical-artifact and exposure verification. Those remaining checks are release blockers. This README does not declare the incident closed or the system ready for production.

Consult the [threat model](docs/security/THREAT-MODEL.md), [source review](docs/engineering/SOURCE-AUDIT-2026-12-01.md) and active queue before enabling externally reachable integrations. Report suspected vulnerabilities privately to the maintainers through a verified contact channel; do not publish credentials or customer data in issues.

## Documentation

| Start here | Purpose |
| --- | --- |
| [Current acceptance](docs/engineering/CURRENT-ACCEPTANCE.md) | Latest scoped integration checkpoint |
| [V1 release scope](docs/V1_RELEASE_SCOPE.md) | Acceptance boundary and remaining release gates |
| [Operator guide](docs/V1_OPERATOR_GUIDE.md) | Installation, PBX checks, backup and recovery |
| [Feature register](docs/FEATURE-PARITY.md) | Requirement-by-requirement implementation and evidence |
| [Web/Android parity](docs/WEB-ANDROID-PARITY.md) | Shared workflows and remaining native coverage |
| [Architecture](docs/ARCHITECTURE.md) | System responsibilities and intended design |
| [Engineering queue](docs/engineering/INTEGRATION-BACKLOG.md) | Ordered implementation and closure work |
| [Source review](docs/engineering/SOURCE-AUDIT-2026-12-01.md) | Concrete implementation findings and security gaps |
| [Browser evidence](docs/design/evidence/README.md) | Real screenshots, source revisions and capture conditions |
| [Third-party notices](docs/OPEN_SOURCE_COMPONENTS.md) | Component references and licensing review inputs |

## نبذة بالعربية

**NEXVARY CX Cloud** منصة اتصالات أعمال ذاتية الاستضافة، تجمع إدارة النظام الهاتفي وعمليات العملاء في واجهة عربية وإنجليزية. تعتمد على FreeSWITCH وLaravel وReact، ويجري تطوير تطبيق Android أصلي إلى جانب واجهة الويب.

المشروع قيد التطوير، وقد اجتازت مسارات محددة اختبارات معملية موثقة. تبقى متطلبات أمنية وتشغيلية واعتماد الإصدار مفتوحة. يشمل الاتجاه المقترح تقييم Agora للصوت والفيديو وإعداد أمثلة وشروحات للمطورين بالعربية والإنجليزية؛ ولا يوجد حاليًا تكامل Agora مكتمل أو اعتماد معلن بصفة سفير.

## Project and licensing

Developed by **NEXVARY**. Visit [nexvary.com](https://nexvary.com) or the [NEXVARY GitHub organization](https://github.com/nexvary) for project information. Use [repository issues](https://github.com/nexvary/NEXVARY-CX-Cloud/issues) for non-sensitive, reproducible technical feedback.

The project manifest declares a **proprietary** license. Public repository visibility does not grant an open-source license. A root `LICENSE` document remains an owner-approved release task; contact the maintainers about usage or contribution permissions. Third-party components retain their own licenses, as tracked in the [component notices](docs/OPEN_SOURCE_COMPONENTS.md).

© Nexvary Inc. All rights reserved.

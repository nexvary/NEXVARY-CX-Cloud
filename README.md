# NEXVARY CX Cloud

**نظام اتصالات موحدة ذاتي الاستضافة**
**Self-Hosted Unified Communications Platform**

[![CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/workflows/ci.yml/badge.svg)](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/workflows/ci.yml)
![Declared project license](https://img.shields.io/badge/license-Proprietary-red.svg)
[![PHP](https://img.shields.io/badge/PHP-8.3+-blue.svg)](https://php.net)
[![Node.js](https://img.shields.io/badge/Node.js-20+-green.svg)](https://nodejs.org)

---

NEXVARY CX Cloud is a professional, self-hosted unified communications platform combining PBX management, call center operations, CRM, billing, SMS, email, and Voice AI — all in one Nexvary-branded interface.

**Nexvary Inc. — Wyoming, USA — [nexvary.com](https://nexvary.com)**

---

## Quick Install

**Development status:** use the [current source review](docs/engineering/SOURCE-AUDIT-2026-12-01.md), [module closure queue](docs/engineering/INTEGRATION-BACKLOG.md) and [V1 acceptance scope](docs/V1_RELEASE_SCOPE.md) for actual verified behavior and release gates. The repository is under development. Platform/stage labels below describe architecture, not complete production qualification.

The alternate bootstrap wrapper's advertised `nexvary install` command has a confirmed argument-parser defect at the reviewed revision. Use the documented versioned installer procedure in [the operator guide](docs/V1_OPERATOR_GUIDE.md); bootstrap closure remains in the active queue. Do not run privileged install commands on a production host as part of source review.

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

For an existing FusionPBX-managed switch, see the [FusionPBX integration and lab acceptance guide](docs/FUSIONPBX-LAB.md).

## Platform Components

| Component | Technology | Status |
|-----------|-----------|--------|
| Web Management | Laravel 12 / PHP 8.3 | ✅ Stage 1 |
| Frontend UI | React 18 + TypeScript + Inertia.js | ✅ Stage 1 |
| Telephony Engine | FreeSWITCH | ✅ Stage 1 |
| PBX Config | FreeSWITCH XML | ✅ Stage 1 |
| Database | PostgreSQL 16 | ✅ Stage 1 |
| Cache / Queue | Redis | ✅ Stage 1 |
| WebRTC Bridge | Node.js WebSocket | Partial; signaling/client and authorization gates remain open |
| SIP Provider | Telnyx / Generic SIP | 🔄 Stage 4 |
| SMS Center | Telnyx SMS | 🔄 Stage 5 |
| Email Server | Postfix / Dovecot | 🔄 Stage 5 |
| CRM | Built-in | 🔄 Stage 5 |
| Billing Engine | Custom Rating | 🔄 Stage 6 |
| Voice AI | OpenAI / Pluggable | 🔄 Stage 7 |

---

## System Requirements

| Resource | Minimum | Recommended |
|----------|---------|-------------|
| OS | Debian 12+ / Ubuntu 22.04+ | Debian 13 |
| CPU | 2 cores | 4+ cores |
| RAM | 2 GB | 4-8 GB |
| Disk | 20 GB | 40+ GB SSD |
| Architecture | x86_64 | x86_64 |

**Required ports:** 80, 443, 5060 (SIP UDP), 5061 (SIP TLS), 16384-32767 (RTP)

---

## Development Setup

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

## Architecture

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

## Documentation

- [ARCHITECTURE.md](docs/ARCHITECTURE.md) — System design
- [Operator guide](docs/V1_OPERATOR_GUIDE.md) — Supported installation, PBX and recovery procedures
- [Threat model](docs/security/THREAT-MODEL.md) — Security boundaries and acceptance
- [Feature register](docs/FEATURE-PARITY.md) — Current telephony, messaging, CRM and billing evidence
- [Source review](docs/engineering/SOURCE-AUDIT-2026-12-01.md) — Concrete open implementation and authorization gaps
- [Module closure queue](docs/engineering/INTEGRATION-BACKLOG.md) — Ordered continuation for Codex and Work
- [Third-party notices](docs/OPEN_SOURCE_COMPONENTS.md) — Component references and release-review inputs

The package manifest declares a proprietary project license; a top-level `LICENSE` file is not present in the reviewed source. Owner-approved release licensing text remains a release task.

---

## Security

This platform is internet-facing telecom infrastructure. Before production deployment:

- Change all default credentials
- Enable HTTPS with valid certificate
- Configure firewall (only required ports open)
- Enable MFA for all administrators
- Review outbound calling restrictions
- Never expose FreeSWITCH ESL (port 8021) to internet

Report security issues to: security@nexvary.com

---

## About

**NEXVARY CX Cloud** is developed and maintained by **Nexvary Inc.**, Wyoming, USA.

- Website: [nexvary.com](https://nexvary.com)
- GitHub: [github.com/nexvary](https://github.com/nexvary)

This software includes components from:
- [FreeSWITCH](https://freeswitch.com) — MPL 1.1
- [Laravel](https://laravel.com) — MIT
- [React](https://react.dev) — MIT
- [FusionPBX](https://www.fusionpbx.com) — MPL 1.1 (configuration format reference)

---

*NEXVARY CX Cloud is proprietary software. All rights reserved. © Nexvary Inc.*

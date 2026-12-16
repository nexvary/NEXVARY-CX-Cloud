# NEXVARY CX Cloud — Architecture

## Overview

NEXVARY CX Cloud is a self-hosted unified communications platform. Each customer deploys an independent instance on their own Linux server. No central Nexvary SaaS account is required.

## Component Architecture

```
┌─────────────────────────────────────────────────────────────┐
│                      Customer VPS / Server                   │
│                                                              │
│  ┌──────────────┐  ┌──────────────────────────────────────┐ │
│  │   Browser    │  │        NEXVARY CX Cloud              │ │
│  │  (Admin UI)  │◄─┤  Laravel 12 + React 18 + Inertia     │ │
│  │  WebRTC      │  │  PHP 8.3  │  PostgreSQL  │  Redis     │ │
│  └──────────────┘  └────────────┬─────────────────────────┘ │
│                                  │ ESL (port 8021, internal) │
│  ┌────────────────────────────── ▼ ─────────────────────────┐│
│  │                   FreeSWITCH                              ││
│  │  SIP  │  RTP  │  IVR  │  Queues  │  Voicemail            ││
│  │  mod_verto (WebRTC)  │  mod_xml_curl                      ││
│  └────────────────────────────────────────────────────────── ┘│
│                                  │                            │
│  ┌───────────────┐  ┌────────────▼──────────────────────────┐│
│  │  RTC Bridge   │  │        SIP Provider                    ││
│  │  Node.js WS   │  │  Telnyx / Generic SIP Trunk            ││
│  └───────────────┘  └────────────────────────────────────────┘│
│                                                              │
│  ┌─────────────────────────────────────────────────────────┐ │
│  │  Optional Services                                       │ │
│  │  Postfix/Dovecot (email)  │  OpenAI (Voice AI)          │ │
│  └─────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────┘
```

## Technology Stack

| Layer | Technology | Justification |
|-------|-----------|--------------|
| Backend | PHP 8.3 / Laravel 12 | FusionPBX compatibility, mature ecosystem |
| Frontend | React 18 + TypeScript | Component model, TypeScript safety |
| SPA bridge | Inertia.js 2 | Laravel-React integration without API duplication |
| CSS framework | Tailwind CSS 4 + Nexvary tokens | Custom design system |
| Database | PostgreSQL 16 | ACID compliance, UUID support, JSON operators |
| Cache/Queue | Redis 7 | Real-time session state, background jobs |
| PBX | FreeSWITCH | Production-grade, ESL API, WebRTC support |
| PBX config format | FusionPBX XML layout | Proven configuration structure |
| WebRTC signaling | Node.js + ws | Lightweight tunnel between browser ↔ FreeSWITCH |
| Web server | Nginx | Reverse proxy, TLS termination, WebSocket support |
| Process manager | systemd | Service lifecycle management |
| SSL | Certbot / Let's Encrypt | Automated certificate management |

## Module Boundaries

Each module is independently toggleable. Core PBX operates without SMS, Email, or AI modules.

```
┌──────────────────────────────────────────────────────────────┐
│ Core Platform                                                 │
│  ├── Identity & Auth (Laravel Sanctum + RBAC + MFA)         │
│  ├── Organization Settings                                   │
│  └── Audit Logs                                             │
├──────────────────────────────────────────────────────────────┤
│ PBX Module                                                   │
│  ├── Extensions & SIP accounts                              │
│  ├── Trunks & Gateways                                      │
│  ├── Dialplan (inbound/outbound routes)                     │
│  ├── IVR builder                                             │
│  ├── Call queues & ring groups                              │
│  ├── Voicemail                                               │
│  └── FreeSWITCH ESL integration                             │
├──────────────────────────────────────────────────────────────┤
│ WebRTC Module (optional, default: enabled)                   │
│  ├── Node.js signaling bridge                               │
│  └── SIP.js browser softphone                               │
├──────────────────────────────────────────────────────────────┤
│ SMS Module (requires Telnyx)                                 │
├──────────────────────────────────────────────────────────────┤
│ Email Module (requires Postfix/Dovecot)                      │
├──────────────────────────────────────────────────────────────┤
│ CRM Module                                                   │
│  ├── Contacts & Companies                                   │
│  └── Support Tickets                                         │
├──────────────────────────────────────────────────────────────┤
│ Billing Module                                               │
│  ├── Rating Engine                                           │
│  ├── Rate Tables                                             │
│  └── Invoicing                                              │
├──────────────────────────────────────────────────────────────┤
│ Voice AI Module (requires AI provider key)                   │
│  ├── Speech-to-Text                                         │
│  ├── Text-to-Speech                                         │
│  └── Conversation Engine                                    │
└──────────────────────────────────────────────────────────────┘
```

## FreeSWITCH Integration

NEXVARY writes FreeSWITCH XML configuration under the configured `FREESWITCH_CONF_DIR`:

- Extensions: `directory/{sip-domain}/{extension}.xml`
- Gateways: `sip_profiles/external/nexvary-trunk-{id}.xml`
- Dialplan: `dialplan/{sip-domain}/` and `dialplan/public/`
- IVR: `ivr_menus/nexvary-ivr-{id}.xml` and `dialplan/{sip-domain}/nexvary-ivr-{id}.xml`

Extension provisioning requests `reloadxml` over the private FreeSWITCH Event Socket and checks the expected account state with `user_exists`. Disable and delete require the account to be absent before flushing the tenant-qualified registration on each active Sofia profile. An unsuccessful check fails the operation and triggers XML compensation.

The IVR web editor saves digit routes to an enabled extension, another enabled IVR in the same tenant, or call termination. Menu changes are serialized by the tenant row lock. The server rejects routing cycles and rejects deletion or disabling while another menu references the target. A rejected FreeSWITCH reload restores the previous menu and dialplan files.

يتيح محرر الرد الآلي في الويب توجيه كل رقم إلى امتداد مفعّل أو قائمة مفعّلة للعميل نفسه أو إنهاء المكالمة. تُرتّب تعديلات القوائم بقفل سجل العميل. يرفض الخادم حلقات التوجيه وحذف أو تعطيل قائمة تشير إليها قائمة أخرى. إذا رفض FreeSWITCH إعادة التحميل، تُستعاد ملفات القائمة وخطة الاتصال السابقة.

ESL must listen on a private interface and remain accessible only to authorized application components. The Compose deployment uses the restricted internal path described in its configuration.

The queue editor can send a timed-out FIFO caller to an enabled extension number in the same tenant. FreeSWITCH transfers the caller into a tenant- and queue-scoped overflow dialplan after removing the caller from FIFO. The queue can also end the call at timeout.

Managed queues use FreeSWITCH `longest-idle-agent`. Its eligible agents are ordered by tier level, oldest last bridge end, then tier position. NEXVARY publishes one tier level and maps lower membership priority numbers to earlier positions. Position breaks an idle-time tie. FreeSWITCH does not promise a specific winner when all ordering fields are equal. Queue presence, agent status, minimum skill, extension availability and FreeSWITCH's running state and wrap-up window determine eligibility for a given offer.

يستطيع محرر الطوابير توجيه المتصل إلى رقم امتداد مفعّل في نطاق العميل عند انتهاء المهلة. يخرج المتصل من الطابور قبل التحويل. يمكن إنهاء المكالمة بدلًا من التحويل عند انتهاء المهلة.

### Call detail ingress

An administrator can configure `mod_xml_cdr` to POST to `/webhooks/freeswitch/cdr` over HTTPS. Set `NEXVARY_CDR_SECRET` in the Laravel environment and the same secret in FreeSWITCH's `cred` parameter as `nexvary:<secret>`. The integration supports raw XML and legacy URL-encoded `cdr` form posts. Basic credentials are checked before parsing, and the configuration writer enables certificate-chain and hostname verification. On the receiving side, a SIP domain supplies the tenant. Any explicit tenant identifier must agree with it. PostgreSQL's unique channel UUID makes retried delivery idempotent.

Use `php artisan nexvary:pbx:prune-cdr TENANT_UUID --days=30` to count completed, expired records eligible for removal. Add `--apply` to delete them. Records linked to billing or recordings require their corresponding retention workflow.

يمكن للمسؤول إعداد `mod_xml_cdr` لإرسال سجلات المكالمات إلى `/webhooks/freeswitch/cdr` عبر HTTPS. استخدم القيمة نفسها في `NEXVARY_CDR_SECRET` وفي بيانات اعتماد FreeSWITCH باسم `nexvary`. يتحقق الخادم من بيانات الاعتماد قبل قراءة XML. يحدد نطاق SIP العميل وتُمنع السجلات المكرّرة بمفتاح UUID لقناة المكالمة.

## Security Architecture

- All web traffic over HTTPS (nginx → php-fpm)
- SIP over TLS (port 5061) for SIP clients where supported
- SRTP for media where supported
- Strong authentication + MFA for administrators
- Role-based access: superadmin, admin, supervisor, agent
- fail2ban for SIP brute-force and HTTP abuse
- ufw firewall blocking ESL (8021) from internet
- Encrypted storage for SIP credentials and API keys
- Audit log for all administrative actions

## Data Flow: Inbound Call

```
PSTN → SIP Provider → FreeSWITCH (port 5060/5061)
  → Dialplan lookup (inbound route)
  → IVR / Queue / Extension
  → Agent's SIP phone or browser WebRTC
     (Browser ↔ RTC Bridge (ws:3000) ↔ FreeSWITCH mod_verto)
  → Call record written to PostgreSQL via ESL event handler
  → Real-time dashboard update via Redis pub/sub → WebSocket → browser
```

## Configuration Source of Truth

The application writes individual extension XML files. Each tenant needs a loaded FreeSWITCH directory domain that includes `directory/{sip-domain}/*.xml`, plus the matching dialplan context for tenant calls. Sofia must preserve the tenant’s registration domain. Fresh standalone Docker installs set `FREESWITCH_MANAGE_TENANT_XML=true`. FreeSWITCH startup preserves the registration realm on a new volume and the application creates missing tenant manifests. Fresh installer-managed Linux hosts use the same tenant-aware Sofia settings with a dedicated Unix group. Existing installations and operator manifests retain their configuration. The [Docker integration workflow](../.github/workflows/docker-integration-test.yml) exercises the managed path.

Extension XML contains the SIP secret and requires mode 0640 on a shared configuration volume. The application user needs write access to its tenant directory and the PBX process needs read access. Keep legacy directory entries until their tenant ownership has been verified. A database rollback or XML restoration cannot re-create a registration already removed from Sofia. The endpoint must register again.

For a legacy ownership inventory, run `php artisan nexvary:pbx:inventory-legacy-extensions /path/to/copied/directory` against the matching database in the isolated lab. It inventories the shared root and `default` directory, prints a verified record ID only when ownership is unique, and leaves ambiguous entries for review. It neither writes the copy nor reloads FreeSWITCH.


## CX13-CID development record (2026-12-15)

The identity registry binds encrypted tenant revisions to reviewed outbound choices. Existing FreeSWITCH admission revalidates the choice and tariff, then links the single spending hold to a decision and the existing CDR. See [architecture and API](engineering/CALLER-IDENTITY-ARCHITECTURE.md).


## CX13-CID-B qualification follow-up

Web review now verifies the persisted login at admission. Caller identity remains inside the existing hold and settlement path. See [CID-B](engineering/CALLER-IDENTITY-CX13-CID-B.md).

## CX13-CID-C · 2026-12-16

[Carrier diagnostics](engineering/CARRIER-RECORD-CORRELATION.md) are read-only with respect to settlement. The provider permission probe is isolated from the tenant UI. External display and SIP status have independent provenance.

# Navigation architecture and function inventory

Baseline 0ac9846. Cross-check the route files, AppLayout, Android screens
and [existing feature register](../FEATURE-PARITY.md). A screen is
implementation evidence only. The table assigns ownership and identifies
unproved work. The register retains the verification decisions.

| Home | Existing web surface | Native evidence or gap | Remaining acceptance |
| --- | --- | --- | --- |
| Dashboard | /dashboard | Server status is partial | Tenant metrics, stale indicators, resource and notification coverage |
| Calls | /call-center/live, records, recordings, /rtc/browser, voicemail | Dialer, ActiveCall, Recordings, Voicemail | Browser registration flag, transfer, missed calls, physical background audio |
| PBX | /pbx/extensions, trunks, DIDs, profiles, routes, provisioning, hours, translations, media, codes | Extensions and Gateways partial | Verify NAT, RTP, TLS, SRTP, managed gateway subset and registration states |
| Contact Center | Agents, IVR, queues, groups and flows | Operator, Ivr, RingGroups, CallFlows | Supervisor coverage, performance, queue distribution, graph validation |
| Messaging | /sms | SmsInbox is read-only | Profile ID disconnected from dispatch, new sender policy and mobile commands |
| Fax Center | /pbx/fax and outbox | Web only | Mobile documents, service dashboard, number and T.38 workflow, field tests |
| Email Center | /email | Web only | Owner SMTP verified in lab. Inbound mail, templates and delivery history need separate qualification |
| CRM | /crm/contacts and tickets | CrmContacts partial | Companies, unified timeline, identity collisions, notes and follow-up |
| Meetings | /pbx/conference | No native meetings screen found | Video, participants, schedule, room history |
| AI | /voice-ai | Web configuration | Consent, replaceable engines, summary review and latency |
| Reports | Billing accounts, invoices, rates and usage | Billing partial | Traffic, channel costs, quality and PDF, CSV and workbook exports |
| Security | /settings/security, MFA, administrative controls, call freeze | Pairing and token controls differ | Session management, devices, access review and alerts |
| Server | /settings/server, backup and owner operations | Server status partial | Dependency diagnostics, certificates, history and authorized repair |
| Settings | Organization, users, administrators, integrations and pairing | Organizations and QR scanning | Check roles, timezone, language and profile changes on devices |
| Information | /info pages | External links do not count as native | Verify version, licensing, support and help links |

The prior menu listed agents twice. Keep the guarded Contact Center entry
and preserve /pbx/agents. Keep /reports as a bookmark redirect to records,
with one menu destination for that task. Billing reports remain distinct.
The verified route and tenant policy stays on the server. Filter the
original parent roles, child roles, tenant, owner and FusionPBX flags
before grouping links. Derive search, recent items, saved shortcuts and
breadcrumbs from the same permitted set. Hide empty groups. Never persist
record IDs, search terms, credentials or customer details in shortcuts.

Run node scripts/check-navigation.mjs for duplicate and alias checks.
Use [design rules](DESIGN-SYSTEM.md) for visual acceptance.

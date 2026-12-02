# NEXVARY CX Cloud feature parity

CX01–CX13 retains the requirement IDs and scoped engineering status. See the [current acceptance](engineering/CURRENT-ACCEPTANCE.md), [module queue](engineering/INTEGRATION-BACKLOG.md) and [release gates](ACCEPTANCE-BLOCKERS.md).

**55 / 226 = 24.34%** engineering verification.

| Status | Count |
| --- | ---: |
| Missing | 69 |
| Partial | 98 |
| Implemented | 0 |
| Verified | 55 |
| Blocked | 4 |

## CX01 — Installation

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX01-001 | Reproducible Debian/Ubuntu installer | Verified | Accepted for scoped tests | [I7], [L68], [L95], [L96] | — |
| CX01-002 | Existing-install detection | Verified | Accepted for scoped tests | [I7] | — |
| CX01-003 | Safe upgrades | Partial | In progress | [L70], [L90] | Complete acceptance. |
| CX01-004 | HTTPS domain access | Partial | In progress | [L68], [L91] | Complete acceptance. |
| CX01-005 | Setup wizard | Verified | Accepted for scoped tests | [Q8] | — |
| CX01-006 | Initial administrator creation | Verified | Accepted for scoped tests | [Q8] | — |
| CX01-007 | Database / Redis / ESL connectivity checks | Verified | Accepted for scoped tests | [Q8] | — |
| CX01-008 | Certificate reuse | Verified | Accepted for scoped tests | [L68], [L26] | — |
| CX01-009 | Rollback | Verified | Accepted for scoped tests | [L70] | — |
| CX01-010 | Migration and recovery | Verified | Accepted for scoped tests | [L56], [L70] | — |
| CX01-011 | Clean install test | Verified | Accepted for scoped tests | [L68] | — |
| CX01-012 | Failed-install recovery test | Verified | Accepted for scoped tests | [L68], [L76] | — |
| CX01-013 | Dependency validation and service package installation | Verified | Accepted for scoped tests | [L68] | — |
| CX01-014 | Service health after reboot and upgrade | Verified | Accepted for scoped tests | [L70], [L77], [L78] | — |
| CX01-015 | Uninstall with explicit preservation policy | Missing | — | [T] | Implement and verify. |
| CX01-016 | Backup before native upgrade | Verified | Accepted for scoped tests | [L70] | — |
| CX01-017 | Docker runtime storage and configuration persistence | Verified | Accepted for scoped tests | [D4] | — |
| CX01-018 | Standalone tenant profile and operating-system permissions | Verified | Accepted for scoped tests | [L72], [L73], [L74] | — |

## CX02 — Core PBX

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX02-001 | Extensions | Partial | In progress | [D7], [L84], [L87] | Complete acceptance. |
| CX02-002 | SIP credentials | Verified | Accepted for scoped tests | [L78], [L84] | — |
| CX02-003 | Registration | Verified | Accepted for scoped tests | [D9] | — |
| CX02-004 | Gateways / trunks | Partial | In progress | [D9], [L84] | Complete acceptance. |
| CX02-005 | Provider presets (Telnyx + generic SIP) | Verified | Accepted for scoped tests | [A9], [Q5] | — |
| CX02-006 | DIDs | Verified | Accepted for scoped tests | [L85] | — |
| CX02-007 | Inbound / outbound routing | Partial | In progress | [L49], [L85], [L88], [L93], [L94] | Complete acceptance. |
| CX02-008 | Caller ID / privacy | Partial | In progress | [A9] | Complete acceptance. |
| CX02-009 | Number translation | Partial | In progress | [A9], [L88], [R1] | Complete acceptance. |
| CX02-010 | Codecs | Verified | Accepted for scoped tests | [L24] | — |
| CX02-011 | SIP profiles | Partial | In progress | [A9], [L97] | Complete acceptance. |
| CX02-012 | NAT | Partial | In progress | [L90], [L98] | Complete acceptance. |
| CX02-013 | TLS / SRTP | Partial | In progress | [L89], [L98] | Complete acceptance. |
| CX02-014 | Device provisioning | Partial | In progress | [A9], [L98] | Complete acceptance. |
| CX02-015 | Dialplan editor | Verified | Accepted for scoped tests | [A8], [L8], [L27] | — |
| CX02-016 | Validation | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX02-017 | Configuration activation and rollback | Partial | In progress | [A9], [D9], [L97] | Complete acceptance. |
| CX02-018 | SIP calls and bidirectional RTP | Verified | Accepted for scoped tests | [D9] | — |
| CX02-019 | Extension registration revocation and rotated credentials | Verified | Accepted for scoped tests | [D7] | — |
| CX02-020 | Extension worker interruption and transactional recovery | Verified | Accepted for scoped tests | [A7], [D7] | — |
| CX02-021 | Legacy extension ownership and reversible migration | Blocked | External prerequisite | [A7] | Requires an authorized external test. |
| CX02-022 | Tenant SIP directory and dialplan manifests in Docker | Verified | Accepted for scoped tests | [D7] | — |
| CX02-023 | Gateway non-secret edits preserving existing credentials | Verified | Accepted for scoped tests | [D9], [L36] | — |
| CX02-024 | Gateway reactivation with preserved Digest credentials | Verified | Accepted for scoped tests | [D9] | — |
| CX02-025 | Gateway credential rotation and rejected Digest credentials | Verified | Accepted for scoped tests | [L10] | — |

## CX03 — Call Features

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX03-001 | Transfer | Partial | In progress | [L18], [L38], [L40] | Complete acceptance. |
| CX03-002 | Hold / resume | Verified | Accepted for scoped tests | [L19] | — |
| CX03-003 | Call waiting | Partial | In progress | [T] | Complete acceptance. |
| CX03-004 | Parking | Verified | Accepted for scoped tests | [L14] | — |
| CX03-005 | Pickup | Partial | In progress | [L39], [L44] | Complete acceptance. |
| CX03-006 | DND | Verified | Accepted for scoped tests | [L35] | — |
| CX03-007 | Forwarding / Follow Me | Partial | In progress | [A9], [L99] | Complete acceptance. |
| CX03-008 | Blacklist | Verified | Accepted for scoped tests | [L42] | — |
| CX03-009 | Business hours / holidays | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX03-010 | Day / night mode | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX03-011 | Dial by name | Missing | — | [T] | Implement and verify. |
| CX03-012 | Hot desking | Missing | — | [T] | Implement and verify. |
| CX03-013 | Feature codes | Partial | In progress | [A9] | Complete acceptance. |
| CX03-014 | Music on hold | Verified | Accepted for scoped tests | [L34] | — |
| CX03-015 | Announcements and audio management | Missing | — | [T] | Implement and verify. |

## CX04 — Contact Center

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX04-001 | IVR | Partial | In progress | [L16], [L20], [L28], [L46] | Complete acceptance. |
| CX04-002 | Ring groups | Partial | In progress | [L20], [L31], [L37] | Complete acceptance. |
| CX04-003 | Queues | Partial | In progress | [L15], [L25], [L32] | Complete acceptance. |
| CX04-004 | Agents | Partial | In progress | [A9], [L41], [L52] | Complete acceptance. |
| CX04-005 | Distribution strategies | Partial | In progress | [L17], [L20] | Complete acceptance. |
| CX04-006 | Operator panel / live calls | Partial | In progress | [L12], [L3] | Complete acceptance. |
| CX04-007 | Authorized hangup | Verified | Accepted for scoped tests | [L12] | — |
| CX04-008 | CDR | Verified | Accepted for scoped tests | [L22], [L24], [L51] | — |
| CX04-009 | Consent-aware recording | Partial | In progress | [L101] | Complete acceptance. |
| CX04-010 | Recording access and retention | Partial | In progress | [L101] | Complete acceptance. |
| CX04-011 | Audio / video conferences | Missing | — | [T] | Implement and verify. |
| CX04-012 | Voicemail | Partial | In progress | [T] | Complete acceptance. |
| CX04-013 | Voicemail-to-email | Missing | — | [T] | Implement and verify. |
| CX04-014 | Skills, availability and agent state | Partial | In progress | [A9] | Complete acceptance. |
| CX04-015 | Authorized live monitoring | Missing | — | [T] | Implement and verify. |
| CX04-016 | Queue statistics and agent performance reports | Missing | — | [T] | Implement and verify. |
| CX04-017 | Service-level reports | Missing | — | [T] | Implement and verify. |

## CX05 — Fax

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX05-001 | Fax extensions | Missing | — | [T] | Implement and verify. |
| CX05-002 | PDF send / receive | Missing | — | [T] | Implement and verify. |
| CX05-003 | Inbox / outbox | Missing | — | [T] | Implement and verify. |
| CX05-004 | Delivery status and retry | Missing | — | [T] | Implement and verify. |
| CX05-005 | Fax-to-email | Missing | — | [T] | Implement and verify. |
| CX05-006 | T.38 and G.711 fallback | Missing | — | [T] | Implement and verify. |
| CX05-007 | Authorized downloads | Missing | — | [T] | Implement and verify. |
| CX05-008 | Interoperability tests | Missing | — | [T] | Implement and verify. |
| CX05-009 | Tenant-scoped storage and audit of fax documents | Missing | — | [T] | Implement and verify. |

## CX06 — Messaging and Email

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX06-001 | SMS / MMS provider integration | Partial | In progress | [A9] | Complete acceptance. |
| CX06-002 | Inbound signature-verified webhooks | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX06-003 | Outbound messaging | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX06-004 | Conversations UI | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX06-005 | Delivery status | Partial | In progress | [T], [R1] | Complete acceptance. |
| CX06-006 | Consent and rate limits | Partial | In progress | [T] | Complete acceptance. |
| CX06-007 | SMTP / IMAP integration | Missing | — | [T] | Implement and verify. |
| CX06-008 | Email management | Missing | — | [T] | Implement and verify. |
| CX06-009 | Provider adapters and retry handling | Partial | In progress | [A9] | Complete acceptance. |
| CX06-010 | Webhook idempotency and replay protection | Partial | In progress | [A9] | Complete acceptance. |
| CX06-011 | Email attachments and tenant isolation | Missing | — | [T] | Implement and verify. |
| CX06-012 | External messaging delivery | Blocked | External prerequisite | [A9] | Requires an authorized external test. |

## CX07 — Administration

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX07-001 | Tenants / domains | Verified | Accepted for scoped tests | [L82], [L86] | — |
| CX07-002 | Users / groups | Verified | Accepted for scoped tests | [L61], [L64] | — |
| CX07-003 | Granular RBAC / ACLs | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX07-004 | MFA / recovery | Verified | Accepted for scoped tests | [L30] | — |
| CX07-005 | Device management | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX07-006 | System variables | Missing | — | [T] | Implement and verify. |
| CX07-007 | FreeSWITCH modules | Missing | — | [T] | Implement and verify. |
| CX07-008 | Menu configuration | Missing | — | [T] | Implement and verify. |
| CX07-009 | Service health | Partial | In progress | [L76], [L83] | Complete acceptance. |
| CX07-010 | Authorized service restart | Verified | Accepted for scoped tests | [L75] | — |
| CX07-011 | Audit | Partial | In progress | [A9] | Complete acceptance. |
| CX07-012 | Logs | Missing | — | [T] | Implement and verify. |
| CX07-013 | Backup / restore | Verified | Accepted for scoped tests | [L78] | — |
| CX07-014 | Updates | Partial | In progress | [L67], [L70], [L80] | Complete acceptance. |
| CX07-015 | Monitoring / alerts | Partial | In progress | [L3] | Complete acceptance. |
| CX07-016 | Fraud controls / destination restrictions | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX07-017 | Emergency call freeze | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX07-018 | Session expiry, rotation and privilege changes | Partial | In progress | [L43], [L45] | Complete acceptance. |
| CX07-019 | Read-only externally managed PBX monitoring | Partial | In progress | [A3], [L3] | Complete acceptance. |

## CX08 — CRM and Billing

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX08-001 | Contacts | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX08-002 | Tickets | Partial | In progress | [R1] | Complete acceptance. |
| CX08-003 | Call / message linkage | Missing | — | [T] | Implement and verify. |
| CX08-004 | Rate tables | Verified | Accepted for scoped tests | [L33] | — |
| CX08-005 | Billing / balances / invoices | Partial | In progress | [A9] | Complete acceptance. |
| CX08-006 | Usage reports | Verified | Accepted for scoped tests | [L29] | — |
| CX08-007 | Reconciliation | Missing | — | [T] | Implement and verify. |
| CX08-008 | Configurable plans | Missing | — | [T] | Implement and verify. |
| CX08-009 | Companies and customer profiles | Missing | — | [T] | Implement and verify. |
| CX08-010 | Ticket replies, assignment, priorities and status | Partial | In progress | [R1] | Complete acceptance. |
| CX08-011 | CRM notes, tags and customer timeline | Missing | — | [T] | Implement and verify. |
| CX08-012 | CRM search, filters, export and import | Partial | In progress | [T] | Complete acceptance. |
| CX08-013 | CRM reports and communication history | Missing | — | [T] | Implement and verify. |
| CX08-014 | Prefix rating, increments and connection fees | Verified | Accepted for scoped tests | [L23] | — |
| CX08-015 | Prepaid/postpaid credit limits and adjustments | Missing | — | [T] | Implement and verify. |
| CX08-016 | Commercial spending limits and billing fraud alerts | Missing | — | [T] | Implement and verify. |

## CX09 — WebRTC and Optional Voice AI

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX09-001 | Browser calling | Partial | Local inbound and outbound calls accepted | [R1], [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-incoming-browser-calls) | Verify externally routed browser calls. |
| CX09-002 | Secure signaling / media | Partial | Secure registration and two-way browser audio accepted | [R1], [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-outbound-browser-calling) | Verify broader call flows and immediate access revocation. |
| CX09-003 | Opt-in transcription / translation | Missing | — | [T] | Implement and verify. |
| CX09-004 | Voice assistance and analytics | Missing | — | [T] | Implement and verify. |
| CX09-005 | Consent / retention controls | Missing | — | [T] | Implement and verify. |
| CX09-006 | Provider abstraction | Missing | — | [T] | Implement and verify. |
| CX09-007 | Core PBX without AI | Verified | Accepted for scoped tests | [D9] | — |
| CX09-008 | SDP, ICE, STUN, TURN, DTLS and SRTP | Partial | Local browser relay accepted | [R1], [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-incoming-browser-calls) | Verify external network compatibility. |
| CX09-009 | Microphone permissions and audio device selection | Missing | — | [T] | Implement and verify. |
| CX09-010 | Browser incoming/outgoing, hold, mute, transfer and hangup | Partial | Incoming and outgoing calls, mute, keypad, hold and hangup accepted | [T], [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-hold-and-resume) | Verify transfer. |
| CX09-011 | Browser reconnection, registration and call quality metrics | Partial | Registration and reconnect accepted | [T], [Current acceptance](engineering/CURRENT-ACCEPTANCE.md#m13-browser-reconnect) | Verify call quality reporting. |
| CX09-012 | Optional AI speech output, summaries and agent assistance | Missing | — | [T] | Implement and verify. |
| CX09-013 | Optional AI isolation, secure credentials, cost and usage limits | Missing | — | [T] | Implement and verify. |

## CX10 — Android Full Administration

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX10-001 | Native Android app | Verified | Accepted for scoped tests | [M9] | — |
| CX10-002 | Versioned mobile API | Verified | Accepted for scoped tests | [A9], [D9] | — |
| CX10-003 | All web admin functions via mobile | Partial | In progress | [D7], [D9] | Complete acceptance. |
| CX10-004 | Multi-server profiles | Partial | In progress | [T] | Complete acceptance. |
| CX10-005 | QR pairing | Verified | Accepted for scoped tests | [D9] | — |
| CX10-006 | Secure manual connection | Partial | In progress | [M9], [D9] | Complete acceptance. |
| CX10-007 | Android Keystore token storage | Partial | In progress | [T] | Complete acceptance. |
| CX10-008 | Arabic RTL / English LTR | Partial | In progress | [M9] | Complete acceptance. |
| CX10-009 | Notifications | Partial | In progress | [T] | Complete acceptance. |
| CX10-010 | Scoped token enforcement | Verified | Accepted for scoped tests | [A9], [D9] | — |
| CX10-011 | MFA for elevated mobile administration | Verified | Accepted for scoped tests | [A9] | — |
| CX10-012 | Mobile revocation, expiration and role-change enforcement | Partial | In progress | [A9], [L43] | Complete acceptance. |
| CX10-013 | Native server dashboard and health | Partial | In progress | [M9] | Complete acceptance. |
| CX10-014 | Native extension lifecycle against Laravel and FreeSWITCH | Verified | Accepted for scoped tests | [D7] | — |
| CX10-015 | Native gateway lifecycle against Laravel and Sofia | Verified | Accepted for scoped tests | [D9] | — |
| CX10-016 | Native DIDs, routes and SIP profiles | Missing | — | [T] | Implement and verify. |
| CX10-017 | Native IVR, ring groups, queues and agents | Partial | In progress | [C1] | Complete acceptance. |
| CX10-018 | Native active calls and call records | Partial | In progress | [T] | Complete acceptance. |
| CX10-019 | Native recording, voicemail, fax and messaging | Partial | In progress | [T] | Complete acceptance. |
| CX10-020 | Native CRM and billing | Missing | — | [T] | Implement and verify. |
| CX10-021 | Native provider and security settings | Partial | In progress | [D9] | Complete acceptance. |
| CX10-022 | Native audit, backups, services and logs | Missing | — | [T] | Implement and verify. |
| CX10-023 | Native mobile capability discovery and role-aware navigation | Partial | In progress | [D9] | Complete acceptance. |
| CX10-024 | Native support and diagnostics with consent | Missing | — | [T] | Implement and verify. |
| CX10-025 | Native full Web–Android acceptance coverage | Partial | In progress | [D7], [D9] | Complete acceptance. |
| CX10-026 | Signed release and physical-device acceptance | Blocked | External prerequisite | [M9] | Requires an authorized external test. |

## CX11 — Visual PBX Builder

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX11-001 | Web graphical workflow editor | Missing | — | [T] | Implement and verify. |
| CX11-002 | Android workflow editor | Missing | — | [T] | Implement and verify. |
| CX11-003 | Reusable templates | Missing | — | [T] | Implement and verify. |
| CX11-004 | Trigger / condition / time rules | Missing | — | [T] | Implement and verify. |
| CX11-005 | IVR / queue / destination nodes | Missing | — | [T] | Implement and verify. |
| CX11-006 | Preview / simulation | Missing | — | [T] | Implement and verify. |
| CX11-007 | Schema validation / loop detection | Missing | — | [T] | Implement and verify. |
| CX11-008 | Revision history | Missing | — | [T] | Implement and verify. |
| CX11-009 | Safe publish and rollback | Missing | — | [T] | Implement and verify. |
| CX11-010 | Compile to PBX configuration | Missing | — | [T] | Implement and verify. |
| CX11-011 | Drag/drop nodes and connections | Missing | — | [T] | Implement and verify. |
| CX11-012 | Extension, gateway, voicemail and announcement nodes | Missing | — | [T] | Implement and verify. |
| CX11-013 | Draft lifecycle and tenant-safe publish review | Missing | — | [T] | Implement and verify. |

## CX12 — Product UX

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX12-001 | Glossy deep black / metallic silver | Partial | In progress | [Q8] | Complete acceptance. |
| CX12-002 | Meaningful multicolor icons | Partial | In progress | [L21] | Complete acceptance. |
| CX12-003 | Neon green / red status accents | Partial | In progress | [Q8] | Complete acceptance. |
| CX12-004 | Accessible contrast | Missing | — | [T] | Implement and verify. |
| CX12-005 | Responsive desktop / mobile | Partial | In progress | [Q8], [Q5] | Complete acceptance. |
| CX12-006 | Bilingual Arabic / English RTL / LTR | Partial | In progress | [L21] | Complete acceptance. |
| CX12-007 | Guided setup | Verified | Accepted for scoped tests | [Q8] | — |
| CX12-008 | Contextual help | Partial | In progress | [T] | Complete acceptance. |
| CX12-009 | About System page | Verified | Accepted for scoped tests | [L21] | — |
| CX12-010 | About Developer page | Verified | Accepted for scoped tests | [L21] | — |
| CX12-011 | Contact Developer function | Partial | In progress | [T] | Complete acceptance. |
| CX12-012 | Day / Night UI themes | Partial | In progress | [Q8] | Complete acceptance. |
| CX12-013 | Real operational data in dashboard | Partial | In progress | [A9], [L24] | Complete acceptance. |
| CX12-014 | Empty / loading / error states | Partial | In progress | [Q8], [D9] | Complete acceptance. |
| CX12-015 | Navigation order, roles, breadcrumbs and search | Partial | In progress | [Q8] | Complete acceptance. |
| CX12-016 | Keyboard navigation, focus and non-color cues | Partial | In progress | [Q8] | Complete acceptance. |
| CX12-017 | Confirmation and destructive action states | Partial | In progress | [D9] | Complete acceptance. |
| CX12-018 | Independent branding and third-party acknowledgements | Partial | In progress | [T] | Complete acceptance. |

## CX13 — Provider Ecosystem and Advanced Operations

| ID | Requirement | Status | Engineering checkpoint | Evidence | Remaining acceptance |
| --- | --- | --- | --- | --- | --- |
| CX13-001 | 25 documented provider presets | Verified | Accepted for scoped tests | [A9], [Q5] | — |
| CX13-002 | Generic custom SIP | Partial | In progress | [D9] | Complete acceptance. |
| CX13-003 | Encrypted credentials | Partial | In progress | [A9], [D9] | Complete acceptance. |
| CX13-004 | Provider-specific capabilities documented | Partial | In progress | [A9] | Complete acceptance. |
| CX13-005 | Gateway Center (health, reconnect, stats) | Partial | In progress | [D9], [R1] | Complete acceptance. |
| CX13-006 | Call Quality Analyzer | Missing | — | [T] | Implement and verify. |
| CX13-007 | SIP Diagnostic Center | Missing | — | [T] | Implement and verify. |
| CX13-008 | Fraud Protection Center | Partial | In progress | [A9], [R1] | Complete acceptance. |
| CX13-009 | Legacy PBX Migration Wizard | Partial | In progress | [A7] | Complete acceptance. |
| CX13-010 | Disaster Recovery Center | Partial | In progress | [T] | Complete acceptance. |
| CX13-011 | SIP QR Provisioning | Missing | — | [T] | Implement and verify. |
| CX13-012 | Multi-Server Control Center | Missing | — | [T] | Implement and verify. |
| CX13-013 | Nexvary Update Center | Partial | In progress | [I7] | Complete acceptance. |
| CX13-014 | Nexvary Academy | Missing | — | [T] | Implement and verify. |
| CX13-015 | Web / mobile admin parity for CX13 | Partial | In progress | [D9] | Complete acceptance. |
| CX13-016 | Provider capability matrix and configurable templates | Partial | In progress | [A9] | Complete acceptance. |
| CX13-017 | Measured packet loss, jitter and latency | Missing | — | [T] | Implement and verify. |
| CX13-018 | Redacted SIP traces and tenant-restricted diagnostics | Missing | — | [T] | Implement and verify. |
| CX13-019 | Failover, least-cost/quality routing and loop prevention | Missing | — | [T] | Implement and verify. |
| CX13-020 | Concurrent limits and automated fraud notifications | Missing | — | [T] | Implement and verify. |
| CX13-021 | Migration dry run and conflict resolution | Partial | In progress | [A7] | Complete acceptance. |
| CX13-022 | Encrypted scheduled backups and restore drills | Missing | — | [T] | Implement and verify. |
| CX13-023 | Signed staged updates and health-based rollback | Missing | — | [T] | Implement and verify. |
| CX13-024 | Bilingual knowledge and guided support workflows | Partial | In progress | [T] | Complete acceptance. |
| CX13-025 | External carrier verification | Blocked | External prerequisite | [Q5], [D9] | Requires an authorized external test. |

## Evidence index

Evidence labels correspond to the [versioned register](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/4220b838be23b549c5ba1c0e6b13491f8af5e577/docs/FEATURE-PARITY.md#evidence-index). Current results are recorded in [engineering acceptance](engineering/CURRENT-ACCEPTANCE.md).

<a id="c1"></a>C1 <a id="t"></a>T <a id="a7"></a>A7 <a id="d7"></a>D7 <a id="i7"></a>I7 <a id="a8"></a>A8 <a id="q8"></a>Q8 <a id="l8"></a>L8 <a id="d4"></a>D4 <a id="a3"></a>A3 <a id="l3"></a>L3 <a id="q5"></a>Q5
<a id="a9"></a>A9 <a id="d9"></a>D9 <a id="m9"></a>M9 <a id="l10"></a>L10 <a id="l11"></a>L11 <a id="l12"></a>L12 <a id="l13"></a>L13 <a id="l14"></a>L14 <a id="l15"></a>L15 <a id="l16"></a>L16 <a id="l17"></a>L17 <a id="l18"></a>L18
<a id="l19"></a>L19 <a id="l20"></a>L20 <a id="l21"></a>L21 <a id="l22"></a>L22 <a id="l23"></a>L23 <a id="l24"></a>L24 <a id="l25"></a>L25 <a id="l26"></a>L26 <a id="l27"></a>L27 <a id="l28"></a>L28 <a id="l29"></a>L29 <a id="l30"></a>L30
<a id="l31"></a>L31 <a id="l32"></a>L32 <a id="l33"></a>L33 <a id="l34"></a>L34 <a id="l35"></a>L35 <a id="l36"></a>L36 <a id="l37"></a>L37 <a id="l38"></a>L38 <a id="l39"></a>L39 <a id="l40"></a>L40 <a id="l41"></a>L41 <a id="l42"></a>L42
<a id="l43"></a>L43 <a id="l44"></a>L44 <a id="l45"></a>L45 <a id="l46"></a>L46 <a id="l47"></a>L47 <a id="l48"></a>L48 <a id="l49"></a>L49 <a id="l50"></a>L50 <a id="l51"></a>L51 <a id="l52"></a>L52 <a id="l53"></a>L53 <a id="l54"></a>L54
<a id="l55"></a>L55 <a id="l56"></a>L56 <a id="l57"></a>L57 <a id="l58"></a>L58 <a id="l59"></a>L59 <a id="l60"></a>L60 <a id="l61"></a>L61 <a id="l62"></a>L62 <a id="l63"></a>L63 <a id="l64"></a>L64 <a id="l65"></a>L65 <a id="l66"></a>L66
<a id="l67"></a>L67 <a id="l68"></a>L68 <a id="l69"></a>L69 <a id="l70"></a>L70 <a id="l71"></a>L71 <a id="l72"></a>L72 <a id="l73"></a>L73 <a id="l74"></a>L74 <a id="l75"></a>L75 <a id="l76"></a>L76 <a id="l77"></a>L77 <a id="l78"></a>L78
<a id="l79"></a>L79 <a id="l80"></a>L80 <a id="l81"></a>L81 <a id="l82"></a>L82 <a id="l83"></a>L83 <a id="l84"></a>L84 <a id="l85"></a>L85 <a id="l86"></a>L86 <a id="l87"></a>L87 <a id="l88"></a>L88 <a id="l89"></a>L89 <a id="l90"></a>L90
<a id="l91"></a>L91 <a id="l92"></a>L92 <a id="l93"></a>L93 <a id="l94"></a>L94 <a id="l95"></a>L95 <a id="l96"></a>L96 <a id="l97"></a>L97 <a id="l98"></a>L98 <a id="l99"></a>L99 <a id="l100"></a>L100 <a id="l101"></a>L101 <a id="r1"></a>R1

[C1]: #c1
[T]: #t
[A7]: #a7
[D7]: #d7
[I7]: #i7
[A8]: #a8
[Q8]: #q8
[L8]: #l8
[D4]: #d4
[A3]: #a3
[L3]: #l3
[Q5]: #q5
[A9]: #a9
[D9]: #d9
[M9]: #m9
[L10]: #l10
[L11]: #l11
[L12]: #l12
[L13]: #l13
[L14]: #l14
[L15]: #l15
[L16]: #l16
[L17]: #l17
[L18]: #l18
[L19]: #l19
[L20]: #l20
[L21]: #l21
[L22]: #l22
[L23]: #l23
[L24]: #l24
[L25]: #l25
[L26]: #l26
[L27]: #l27
[L28]: #l28
[L29]: #l29
[L30]: #l30
[L31]: #l31
[L32]: #l32
[L33]: #l33
[L34]: #l34
[L35]: #l35
[L36]: #l36
[L37]: #l37
[L38]: #l38
[L39]: #l39
[L40]: #l40
[L41]: #l41
[L42]: #l42
[L43]: #l43
[L44]: #l44
[L45]: #l45
[L46]: #l46
[L47]: #l47
[L48]: #l48
[L49]: #l49
[L50]: #l50
[L51]: #l51
[L52]: #l52
[L53]: #l53
[L54]: #l54
[L55]: #l55
[L56]: #l56
[L57]: #l57
[L58]: #l58
[L59]: #l59
[L60]: #l60
[L61]: #l61
[L62]: #l62
[L63]: #l63
[L64]: #l64
[L65]: #l65
[L66]: #l66
[L67]: #l67
[L68]: #l68
[L69]: #l69
[L70]: #l70
[L71]: #l71
[L72]: #l72
[L73]: #l73
[L74]: #l74
[L75]: #l75
[L76]: #l76
[L77]: #l77
[L78]: #l78
[L79]: #l79
[L80]: #l80
[L81]: #l81
[L82]: #l82
[L83]: #l83
[L84]: #l84
[L85]: #l85
[L86]: #l86
[L87]: #l87
[L88]: #l88
[L89]: #l89
[L90]: #l90
[L91]: #l91
[L92]: #l92
[L93]: #l93
[L94]: #l94
[L95]: #l95
[L96]: #l96
[L97]: #l97
[L98]: #l98
[L99]: #l99
[L100]: #l100
[L101]: #l101
[R1]: #r1

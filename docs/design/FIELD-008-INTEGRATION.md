# FIELD-008 NEXVARY-Design RC.3 integration

Source revision f31bfce2969a2425921903b1793fe3094e41f181. Template identifiers
come from the [RC.3 catalog](https://github.com/nexvary/NEXVARY-Design/blob/f31bfce2969a2425921903b1793fe3094e41f181/packages/admin/templates/catalog.ts).
“Existing” means a related CX service was found during inventory. “Open”
means a service or adapter is missing or requires validation. The template
matrix records compatibility. Existing routes are evidence of implementation,
not evidence of a new RC.3 visual integration.

| RC.3 template | CX compatibility | Backend or field dependency | Integration evidence |
|---|---|---|---|
| dashboard | Direct | DashboardController and dashboard metrics | Shared shell and icons tested |
| users | Direct | Settings UserController | Existing with shared icons |
| user-details | Partial | Authenticated ProfileController | Own profile tested. Other-user detail stays in admin scope |
| roles | Partial | Spatie role and permission records | Own roles visible in profile |
| organizations | Direct | Settings OrganizationController | Existing authorizations kept |
| workspaces | Partial | Tenant organization context | Existing organization scope |
| teams | Partial | Settings user groups | Existing |
| members | Partial | Settings membership | Existing |
| activity | Partial | CX audit log and system alerts | Diagnostic audit connected |
| security-logs | Partial | CX audit records | Diagnostic audit connected. OS journal gate open |
| audit | Direct | CX audit retention and exports | Existing plus diagnostic records |
| sessions | Partial | PlatformBrowserSession | Own tracked sessions and scoped revocation tested |
| notifications | Partial | CX flash and PBX alerts | Existing, no sample notifications installed |
| integrations | Direct | ServerController and SIP provider catalogue | Existing with brand marks in SIP gateway form |
| api-keys | Partial | Existing scoped API-token mechanisms | No new generic credential UI |
| webhooks | Partial | Existing provider-specific services | Generic management open |
| billing | Direct | Billing account, rate and invoice controllers | Existing with shared feature icons |
| subscriptions | Limited | Billing accounts and tariffs | No new subscription lifecycle |
| licenses | Limited | Release and third-party licensing records | No product licensing backend |
| system-settings | Direct | Organization, locale and server preferences | Shared shell, Cairo clock and runtime status |
| security-settings | Direct | MFA, RBAC, App audit | RC.3 account security and diagnostics |
| languages | Direct | LocaleController and i18next | Arabic and English verified in Chromium |
| files | Partial | Existing recordings and attachment workflows | No generic document manager |
| reports | Direct | Existing call and billing reports | Existing report services |
| analytics | Direct | Dashboard metrics and Recharts | Existing data and charts |
| support | Partial | CRM tickets and developer contact | Existing with sourced social links |
| content | Limited | Existing info and developer pages | Bundled branding. No generic CMS |
| deployments | Partial | Installed revision marker and native installer | Revision reporting only |
| updates | Partial | Public GitHub index and package links | RC.3 UI connected. Signed install and rollback open |
| backups | Partial | Existing encrypted backup and recovery CLI | Owner web backup runner open |
| recovery | Partial | MFA recovery and native installer snapshots | Existing MFA workflow. Privileged recovery adapter open |
| system-health | Direct | Host metrics, service availability and PBX monitoring | Connected. Container views are runtime-scoped |
| service-status | Direct | ServerController, monitor and alerts | PHP-FPM and Nginx shown where the runtime supplies evidence |
| maintenance | Partial | Owner-scoped local diagnostics and existing PBX action | Bounded inspection. Managed host actions and certificate renewal open |

## Shared components and permissions

- The shell uses the RC.3 seal and day/night backgrounds together with
  the pinned icon library. CX retains its existing sidebar, header,
  table, card, form and chart contracts.
- NxDigitalClock uses Cairo by default. Its optional server sample comes
  from an authenticated, uncached endpoint. The preference is local to
  the browser. Server and browser timestamps are separate.
- Runtime totals are cumulative for the process network namespace, excluding
  loopback. PostgreSQL and FreeSWITCH use the existing live probes. Redis is
  listed when selected by session, cache or queue configuration. The page uses
  the existing SIP gateway and alert snapshots. Unsupported sensors are shown
  as unavailable.
- The RC.3 diagnostics client is connected to same-origin, owner-only
  presets. It reports Linux uptime, local kernel TCP listener counts,
  fixed application file permissions and the web runtime privilege check.
  The SSH preset reports unavailable when the host has no approved key
  metadata adapter. The audit stores owner, preset, outcome and time.
- Account security uses CX's own authenticated identity, MFA enrollment,
  roles and tracked platform browser sessions. No separate identity
  service or trust store is configured. Tenant login and password-reset
  services keep their existing contracts.
- The update center reads the approved repository's release index and a
  deployed revision marker where available. Public archive downloads do
  not authorize installation. An authenticated release signer, trusted
  key, managed-layout upgrade runner, encrypted backup and rollback
  rehearsal are still required before enabling deployment from the browser.
  The engineering review bundle is not an in-place installer for the
  legacy-managed host. No server daemon or sudo rule is installed by this change.

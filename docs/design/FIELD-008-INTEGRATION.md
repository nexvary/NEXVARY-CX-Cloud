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
| user-details | Partial | Authenticated ProfileController | Own profile, preferences, private avatar and password changes tested. Other-user detail remains in admin scope |
| roles | Partial | Spatie role and permission records | Own roles visible in profile |
| organizations | Direct | Settings OrganizationController | Existing authorizations kept |
| workspaces | Partial | Tenant organization context | Existing organization scope |
| teams | Partial | Settings user groups | Existing |
| members | Partial | Settings membership | Existing |
| activity | Partial | CX audit log and system alerts | Diagnostic audit connected |
| security-logs | Partial | CX audit records | Diagnostic audit connected. OS journal gate open |
| audit | Direct | CX audit retention and exports | Existing plus diagnostic records |
| sessions | Partial | PlatformBrowserSession | Own tracked sessions and scoped revocation tested |
| notifications | Partial | CX flash and PBX alerts | Existing alerts and account-mail outcome audit. Unified preferences pending |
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
| updates | Partial | Public GitHub index and package links | RC.3 UI connected. CLI interruption recovery tested. Owner write runner pending |
| backups | Partial | Existing encrypted backup and recovery CLI | Owner web backup runner open |
| recovery | Partial | MFA recovery and native installer snapshots | Existing MFA workflow. Privileged recovery adapter open |
| system-health | Direct | Host metrics, service availability and PBX monitoring | Connected. Container views are runtime-scoped |
| service-status | Direct | ServerController, monitor and alerts | PHP-FPM and Nginx shown where the runtime supplies evidence |
| maintenance | Partial | Owner-scoped local diagnostics and existing PBX action | Bounded inspection and verified loopback HTTPS lifetime. Managed actions and renewal pending |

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
  The certificate preset verifies the configured HTTPS host against the loopback listener and shows the remaining certificate lifetime when available. The SSH preset reports unavailable when the host has no approved key
  metadata adapter. The audit stores owner, preset, outcome and time.
- Account security uses CX's own authenticated identity, MFA enrollment,
  roles and tracked platform browser sessions. No separate identity
  service or trust store is configured. Tenant login and password-reset services retain their existing user-facing contracts. Recovery messages use the recipient’s Arabic or English preference and the configured mail transport.
- The update center reads the approved repository's release index and a
  deployed revision marker where available. Public archive downloads do
  not authorize installation. An authenticated release signer, trusted
  key, managed-layout upgrade runner, encrypted backup and rollback
  rehearsal are still required before enabling deployment from the browser.
  The engineering review bundle is not an in-place installer for the
  legacy-managed host. No server daemon or sudo rule is installed by this change.


The [managed acceptance record](../engineering/FINAL-MANAGED-ACCEPTANCE.md)
tracks the tested environment and current gates for the update and maintenance
templates.

## RC.4 locale and appearance in the CX application

Use a separate authorized NEXVARY-Design checkout at `0cc5f2b665674cd1d7d92a9b48f250b927da72a9`. Run `npm ci` and `npm run build:packages` there. From CX run the following with the actual absolute checkout path.

```sh
npm ci
NEXVARY_DESIGN_ROOT=/path/to/NEXVARY-Design npm run build
QA_CHROMIUM_PATH=/usr/bin/chromium node scripts/qa-navigation.mjs
```

Vite checks each package name, version 1.0.0-rc.4 and compiled JavaScript SHA-256 before use. Update hashes only after reviewing and testing a new build. The i18n entry supplies locale selection and direction on initial load and navigation. The tokens entry validates imported light and dark preferences. The CX shell keeps its day and night values and system fallback. This path uses the actual Inertia application. It loads no Design CSS, showcase storage, second React runtime or new charting stack.

Without the environment variable public builds use the small CX adapters. The test runs both legacy theme names and serialized preferences. A specified but missing or mismatched Design build must fail. Do not commit private packages or output assets to this repository.

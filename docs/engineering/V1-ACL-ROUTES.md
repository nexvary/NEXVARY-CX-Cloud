# CX07-003 route inventory

Intake route definitions at `e56d9ff501058946051c19770a2d7afcf73ce36f`, enumerated with `php artisan route:list --json`. Each entry names the Laravel route and HTTP method. Android uses the same mobile API gates. This inventory records guard configuration and points to focused verification. It does not certify controller behavior for every action.

- **Admin** means current `admin` or `superadmin` role. **Platform owner** is an unbound `superadmin` where the controller requires that boundary. A regular session uses the signed-in role and verified session. Local switch operations require standalone mode where indicated.
- **Ownership and organization** are enforced after authentication by organization-scoped route bindings and controller queries. Extension, gateway, DID, route, queue, agent, IVR, ring group, flow, billing, recording, and voicemail resources are organization-scoped. Device reads and revocation are actor-owned. Web organization selection validates an active tenant for a platform administrator. Consultations check the saved actor and organization; call controls additionally check the channel domain and its affected peer through ESL. Broad index and diagnostics scopes still need per-action verification.
- Android requires the listed explicit bearer grants, with `or` denoting a documented legacy alternative. The status capability fields and extension control flags use the same explicit-grant predicate as the middleware. Enrollment grants remain distinct from device grants.

| Surface and group | Role | Grant | Standalone gate | Named routes |
| --- | --- | --- | --- | --- |
| API · call-controls | Admin | `calls.manage` for bearer | Required | `GET calls.consultation.status`, `POST calls.consultation.cancel`, `POST calls.consultation.complete`, `GET calls.parking`, `POST calls.pickup`, `POST calls.consultation.start`, `POST calls.hold`, `DELETE calls.resume`, `POST calls.park`, `POST calls.transfer` |
| API · call-controls | Member | Sanctum | Required | `GET calls.index` |
| API · calls | Member | Sanctum | Required | `GET api.calls.active` |
| API · metrics | Member | Sanctum | Required | `GET api.metrics.live` |
| API · pbx | Member | Sanctum | Required | `GET api.pbx_status` |
| Android · alerts | Member | `mobile` | Required | `GET mobile.alerts` |
| Android · billing | Admin | `mobile` and `mobile.billing.manage` | Route dependent | `GET mobile.billing.accounts.index`, `GET mobile.billing.accounts.show`, `POST mobile.billing.accounts.adjust`, `PATCH mobile.billing.accounts.extensions`, `PATCH mobile.billing.accounts.limits`, `GET mobile.billing.invoices.index`, `POST mobile.billing.invoices.draft`, `GET mobile.billing.invoices.show` |
| Android · call-flows | Admin | `mobile` and `mobile.call-flows.manage` | Required | `GET mobile.call-flows.index`, `POST mobile.call-flows.store`, `GET mobile.call-flows.resources`, `GET mobile.call-flows.show`, `PATCH mobile.call-flows.update`, `POST mobile.call-flows.preview`, `POST mobile.call-flows.publish`, `GET mobile.call-flows.revisions`, `POST mobile.call-flows.checkpoint`, `GET mobile.call-flows.revision` |
| Android · calls | Member | `mobile` | Route dependent | `GET mobile.calls` |
| Android · calls | Member | `mobile` | Required | `GET mobile.calls.active` |
| Android · crm | Member | `mobile` | Route dependent | `GET mobile.contacts.index`, `POST mobile.contacts.create`, `GET mobile.contacts.show`, `PATCH mobile.contacts.update` |
| Android · device-provisions | Admin | `mobile` and `mobile.provisioning.manage` | Required | `GET mobile.device-provisions.index`, `POST mobile.device-provisions.store`, `PATCH mobile.device-provisions.update`, `DELETE mobile.device-provisions.destroy`, `POST mobile.device-provisions.regenerate` |
| Android · devices | Admin | `mobile` and `mobile.devices.manage` or `mobile.admin` | Route dependent | `GET mobile.devices`, `DELETE mobile.devices.revoke` |
| Android · extensions | Admin | `mobile` and `mobile.extensions.manage` or `mobile.admin` | Required | `POST mobile.extensions.enabled`, `POST mobile.extensions.forward` |
| Android · extensions | Member | `mobile` | Required | `GET mobile.extensions` |
| Android · ivr | Admin | `mobile` and `mobile.ivr.manage` | Required | `GET mobile.ivr.index`, `POST mobile.ivr.store`, `PATCH mobile.ivr.update`, `DELETE mobile.ivr.destroy` |
| Android · operator | Admin | `mobile` and `mobile.calls.manage` | Required | `GET mobile.operator.calls`, `POST mobile.operator.consultation.start`, `GET mobile.operator.consultation.status`, `POST mobile.operator.consultation.cancel`, `POST mobile.operator.consultation.complete` |
| Android · organizations | Platform owner | `mobile` and `mobile.organizations.manage` | Route dependent | `GET mobile.organizations.index`, `POST mobile.organizations.store`, `PATCH mobile.organizations.rename`, `POST mobile.organizations.lifecycle` |
| Android · pair | Member | `mobile.pair` | Route dependent | `POST mobile.pair.exchange` |
| Android · recordings | Admin | `mobile` and `mobile.recordings.read` | Required | `GET mobile.recordings.index`, `GET mobile.recordings.media` |
| Android · ring-groups | Admin | `mobile` and `mobile.ring-groups.manage` | Required | `GET mobile.ring-groups.index`, `POST mobile.ring-groups.store`, `PATCH mobile.ring-groups.update`, `DELETE mobile.ring-groups.destroy` |
| Android · sip-profiles | Admin | `mobile` and `mobile.sip-profiles.manage` | Required | `GET mobile.sip-profiles.index`, `POST mobile.sip-profiles.store`, `PATCH mobile.sip-profiles.update`, `DELETE mobile.sip-profiles.destroy`, `POST mobile.sip-profiles.activate`, `POST mobile.sip-profiles.deactivate`, `GET mobile.sip-profiles.status` |
| Android · sms | Member | `mobile` | Route dependent | `GET mobile.sms`, `GET mobile.sms.messages` |
| Android · status | Member | `mobile` | Route dependent | `GET mobile.status` |
| Android · trunks | Admin | `mobile` and `mobile.trunks.manage` or `mobile.admin` | Required | `GET mobile.trunks.index`, `POST mobile.trunks.store`, `PATCH mobile.trunks.update`, `DELETE mobile.trunks.destroy`, `POST mobile.trunks.activate`, `POST mobile.trunks.deactivate`, `GET mobile.trunks.health` |
| Android · voicemail | Admin | `mobile` and `mobile.voicemail.manage` | Required | `GET mobile.voicemail.index`, `GET mobile.voicemail.show`, `DELETE mobile.voicemail.destroy`, `GET mobile.voicemail.audio`, `PATCH mobile.voicemail.read` |
| Web · admin | Admin | Session | Route dependent | `GET admin.index`, `GET admin.call_freeze`, `POST admin.contacts.store`, `GET admin.diagnostics.export`, `GET admin.audit.export`, `POST admin.select_tenant`, `GET admin.show`, `POST admin.draft.store` |
| Web · admin | Admin | Session | Required | `POST admin.call_freeze.gateway`, `POST admin.call_freeze.tenant`, `POST admin.call_freeze.deactivate`, `PATCH admin.fraud_protection.policy` |
| Web · admin | Platform owner | Session | Route dependent | `PATCH admin.audit.retention` |
| Web · billing/accounts | Admin | Session | Route dependent | `GET billing.accounts.index`, `POST billing.accounts.store`, `GET billing.accounts.create`, `GET billing.accounts.show`, `PUT/PATCH billing.accounts.update`, `DELETE billing.accounts.destroy`, `POST billing.accounts.adjust`, `GET billing.accounts.edit`, `PATCH billing.accounts.extensions` |
| Web · billing/invoices | Admin | Session | Route dependent | `GET billing.invoices`, `POST billing.invoices.draft`, `GET billing.invoices.show` |
| Web · billing/rates | Admin | Session | Route dependent | `GET billing.rates.index`, `POST billing.rates.store`, `GET billing.rates.create`, `GET billing.rates.show`, `PUT/PATCH billing.rates.update`, `DELETE billing.rates.destroy`, `GET billing.rates.edit` |
| Web · billing/reports | Admin | Session | Route dependent | `GET billing.reports` |
| Web · call-center | Admin | Session | Route dependent | `PATCH call_center.recordings.retention`, `DELETE call_center.recordings.delete`, `GET call_center.recordings.media` |
| Web · call-center | Admin | Session | Required | `GET call_center.consultation.status`, `POST call_center.consultation.cancel`, `POST call_center.consultation.complete`, `DELETE call_center.hangup`, `POST call_center.consultation.start`, `POST call_center.recordings.consent` |
| Web · call-center | Member | Session | Route dependent | `GET call_center.recordings`, `GET call_center.records`, `GET call_center.records.export` |
| Web · call-center | Member | Session | Required | `GET call_center.live` |
| Web · email | Admin | Session | Route dependent | `GET email` |
| Web · pbx/agents | Admin | Session | Required | `GET pbx.agents.index`, `POST pbx.agents.store`, `GET pbx.agents.create`, `GET pbx.agents.show`, `PUT/PATCH pbx.agents.update`, `DELETE pbx.agents.destroy`, `GET pbx.agents.edit`, `POST pbx.agents.set-status` |
| Web · pbx/announcements | Admin | Session | Required | `GET pbx.announcements.index`, `POST pbx.announcements.store`, `GET pbx.announcements.audio` |
| Web · pbx/blacklist | Admin | Session | Required | `GET pbx.blacklist.index`, `POST pbx.blacklist.store`, `GET pbx.blacklist.create`, `GET pbx.blacklist.show`, `PUT/PATCH pbx.blacklist.update`, `DELETE pbx.blacklist.destroy`, `GET pbx.blacklist.edit` |
| Web · pbx/business-hours | Admin | Session | Required | `GET pbx.business-hours.index`, `POST pbx.business-hours.store`, `GET pbx.business-hours.create`, `POST pbx.business-hours.store-day-night`, `PATCH pbx.business-hours.update-day-night`, `DELETE pbx.business-hours.destroy-day-night`, `POST pbx.business-hours.toggle-day-night`, `PUT/PATCH pbx.business-hours.update`, `DELETE pbx.business-hours.destroy`, `GET pbx.business-hours.edit` |
| Web · pbx/conference | Admin | Session | Required | `GET pbx.conference.index`, `PATCH pbx.conference.update` |
| Web · pbx/device-provisions | Admin | Session | Required | `GET pbx.device-provisions.index`, `POST pbx.device-provisions.store`, `GET pbx.device-provisions.create`, `GET pbx.device-provisions.show`, `PUT/PATCH pbx.device-provisions.update`, `DELETE pbx.device-provisions.destroy`, `GET pbx.device-provisions.edit`, `POST pbx.device-provisions.regenerate` |
| Web · pbx/dialplan-rules | Admin | Session | Required | `GET pbx.dialplan-rules.index`, `POST pbx.dialplan-rules.store`, `GET pbx.dialplan-rules.create`, `GET pbx.dialplan-rules.show`, `PUT/PATCH pbx.dialplan-rules.update`, `DELETE pbx.dialplan-rules.destroy`, `GET pbx.dialplan-rules.edit` |
| Web · pbx/dids | Admin | Session | Required | `GET pbx.dids.index`, `POST pbx.dids.store`, `GET pbx.dids.create`, `GET pbx.dids.show`, `PUT/PATCH pbx.dids.update`, `DELETE pbx.dids.destroy`, `GET pbx.dids.edit` |
| Web · pbx/extensions | Admin | Session | Required | `GET pbx.extensions.index`, `POST pbx.extensions.store`, `GET pbx.extensions.create`, `GET pbx.extensions.show`, `PUT/PATCH pbx.extensions.update`, `DELETE pbx.extensions.destroy`, `POST pbx.extensions.dnd`, `GET pbx.extensions.edit`, `POST pbx.extensions.enabled`, `POST pbx.extensions.forward`, `GET pbx.extensions.status` |
| Web · pbx/fax | Admin | Session | Required | `GET pbx.fax.index`, `POST pbx.fax.store`, `GET pbx.fax.outbox`, `POST pbx.fax.outbox.store`, `POST pbx.fax.outbox.retry`, `GET pbx.fax.show`, `PATCH pbx.fax.update`, `PATCH pbx.fax.email`, `GET pbx.fax.download`, `GET pbx.fax.pdf` |
| Web · pbx/feature-codes | Admin | Session | Required | `GET pbx.feature-codes.index` |
| Web · pbx/flow-data | Admin | Session | Required | `GET pbx.flow-data.index`, `POST pbx.flow-data.store`, `GET pbx.flow-data.resources`, `GET pbx.flow-data.show`, `PATCH pbx.flow-data.update`, `POST pbx.flow-data.preview`, `POST pbx.flow-data.publish`, `GET pbx.flow-data.revisions`, `POST pbx.flow-data.checkpoint`, `GET pbx.flow-data.revision` |
| Web · pbx/flows | Admin | Session | Required | `GET pbx.flows.index` |
| Web · pbx/inbound-routes | Admin | Session | Required | `GET pbx.inbound_routes.index`, `POST pbx.inbound_routes.store`, `GET pbx.inbound_routes.create`, `GET pbx.inbound_routes.show`, `PATCH pbx.inbound_routes.update`, `DELETE pbx.inbound_routes.destroy`, `GET pbx.inbound_routes.edit` |
| Web · pbx/ivr | Admin | Session | Required | `GET pbx.ivr.index`, `POST pbx.ivr.store`, `GET pbx.ivr.create`, `GET pbx.ivr.show`, `PUT/PATCH pbx.ivr.update`, `DELETE pbx.ivr.destroy`, `GET pbx.ivr.edit` |
| Web · pbx/moh | Admin | Session | Required | `GET pbx.moh.index`, `POST pbx.moh.store`, `PATCH pbx.moh.update`, `DELETE pbx.moh.destroy` |
| Web · pbx/number-translations | Admin | Session | Required | `GET pbx.number-translations.index`, `POST pbx.number-translations.store`, `GET pbx.number-translations.create`, `GET pbx.number-translations.show`, `PUT/PATCH pbx.number-translations.update`, `DELETE pbx.number-translations.destroy`, `GET pbx.number-translations.edit` |
| Web · pbx/outbound-routes | Admin | Session | Required | `GET pbx.outbound_routes.index`, `POST pbx.outbound_routes.store`, `GET pbx.outbound_routes.create`, `GET pbx.outbound_routes.show`, `PATCH pbx.outbound_routes.update`, `DELETE pbx.outbound_routes.destroy`, `GET pbx.outbound_routes.edit` |
| Web · pbx/queues | Admin | Session | Required | `GET pbx.queues.index`, `POST pbx.queues.store`, `GET pbx.queues.create`, `GET pbx.queues.show`, `PUT/PATCH pbx.queues.update`, `DELETE pbx.queues.destroy`, `PATCH pbx.queues.agent-availability`, `GET pbx.queues.edit` |
| Web · pbx/ring-groups | Admin | Session | Required | `GET pbx.ring-groups.index`, `POST pbx.ring-groups.store`, `GET pbx.ring-groups.create`, `GET pbx.ring-groups.show`, `PUT/PATCH pbx.ring-groups.update`, `DELETE pbx.ring-groups.destroy`, `GET pbx.ring-groups.edit` |
| Web · pbx/sip-profiles | Admin | Session | Required | `GET pbx.sip-profiles.index`, `POST pbx.sip-profiles.store`, `GET pbx.sip-profiles.create`, `GET pbx.sip-profiles.show`, `PUT/PATCH pbx.sip-profiles.update`, `DELETE pbx.sip-profiles.destroy`, `POST pbx.sip_profiles.activate`, `POST pbx.sip_profiles.deactivate`, `GET pbx.sip-profiles.edit`, `GET pbx.sip_profiles.status` |
| Web · pbx/trunks | Admin | Session | Required | `GET pbx.trunks.index`, `POST pbx.trunks.store`, `GET pbx.trunks.create`, `GET pbx.trunks.presets`, `GET pbx.trunks.show`, `PUT/PATCH pbx.trunks.update`, `DELETE pbx.trunks.destroy`, `POST pbx.trunks.activate`, `POST pbx.trunks.deactivate`, `GET pbx.trunks.edit`, `GET pbx.trunks.health`, `POST pbx.trunks.reload` |
| Web · pbx/voicemail | Admin | Session | Required | `GET pbx.voicemail.index`, `GET pbx.voicemail.show`, `PATCH pbx.voicemail.email`, `DELETE pbx.voicemail.destroy`, `GET pbx.voicemail.audio`, `PATCH pbx.voicemail.read` |
| Web · settings/backup | Admin | Session | Route dependent | `GET settings.backup` |
| Web · settings/devices | Admin | Session | Route dependent | `GET settings.devices.inventory`, `GET settings.devices.pair.page`, `POST settings.devices.pair`, `POST settings.devices.pair.billing`, `POST settings.devices.pair.devices`, `POST settings.devices.pair.organizations`, `DELETE settings.devices.revoke` |
| Web · settings/devices | Admin | Session | Required | `POST settings.devices.pair.call-flows`, `POST settings.devices.pair.calls`, `POST settings.devices.pair.extensions`, `POST settings.devices.pair.ivr`, `POST settings.devices.pair.provisioning`, `POST settings.devices.pair.recordings`, `POST settings.devices.pair.ring-groups`, `POST settings.devices.pair.sip-profiles`, `POST settings.devices.pair.trunks`, `POST settings.devices.pair.voicemail` |
| Web · settings/integrations | Admin | Session | Route dependent | `GET settings.integrations` |
| Web · settings/organization | Admin | Session | Route dependent | `GET settings.organization`, `POST settings.organization.save` |
| Web · settings/organization | Platform owner | Session | Route dependent | `POST settings.organization.tenants.store`, `PATCH settings.organization.tenants.rename`, `POST settings.organization.tenants.lifecycle` |
| Web · settings/security | Admin | Session | Route dependent | `GET settings.security` |
| Web · settings/server | Admin | Session | Route dependent | `GET settings.server` |
| Web · settings/server | Platform owner | Session | Required | `POST settings.server.fs_restart` |
| Web · settings/users | Admin | Session | Route dependent | `GET settings.users` |
| Web · settings/users | Platform owner | Session | Route dependent | `POST settings.users.store`, `POST settings.users.groups.store`, `PATCH settings.users.groups.update`, `DELETE settings.users.groups.destroy`, `PATCH settings.users.membership` |
| Web · voice-ai | Admin | Session | Route dependent | `GET voice-ai`, `PATCH voice-ai.update` |

## Verified in this continuation

The PostgreSQL HTTP cases compare Android extension flags with the response to denied writes and verify that the organization rows stay unchanged and that the switch-writing extension service is not invoked. The existing positive forward test uses the explicit extension grant. Call-control and consultation regressions run alongside these checks. Remaining work includes per-action controller policies, cross-tenant and same-tenant foreign-owner cases, and observation of the loaded FreeSWITCH state in the live lab.

## Resource view regression

The route inventory exposed seven declared web resource views with no controller handler. The views now use the existing authorized resource form. The same tenant and administrator checks apply to both URLs.

| Web named routes | Allowed actor and data | Denial and side effects |
| --- | --- | --- |
| `pbx.agents.show`, `pbx.agents.edit` | Tenant administrator, own agent | Member 403 and foreign administrator 404. |
| `pbx.blacklist.show`, `pbx.blacklist.edit` | Tenant administrator, own blacklist entry | Member 403 and foreign administrator 404. |
| `pbx.device-provisions.show`, `pbx.device-provisions.edit` | Tenant administrator, own provisioning record | Member 403 and foreign administrator 404. |
| `pbx.dialplan-rules.show`, `pbx.dialplan-rules.edit` | Tenant administrator, own dialplan rule | Member 403 and foreign administrator 404. |
| `pbx.number-translations.show`, `pbx.number-translations.edit` | Tenant administrator, own number translation | Member 403 and foreign administrator 404. |
| `pbx.ring-groups.show`, `pbx.ring-groups.edit` | Tenant administrator, own ring group | Member 403 and foreign administrator 404. |
| `pbx.sip-profiles.show`, `pbx.sip-profiles.edit` | Tenant administrator, own SIP profile | Member 403 and foreign administrator 404. |

The owner read returned HTTP 200 and the expected resource ID for every view. No view invoked FreeSWITCH or the configuration writer. The local PostgreSQL regression suite passed 553 tests and 6,388 assertions. Android continues to use the separate scoped mobile routes above. CX07-003 remains Partial pending the remaining administrative action cases.

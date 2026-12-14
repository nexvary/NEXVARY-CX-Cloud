package com.nexvary.cx.data.model

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class ServerStatus(
    val server: ServerInfo,
    val services: ServicesInfo,
    val pbx: PbxInfo,
    @SerialName("checked_at") val checkedAt: String,
    val capabilities: ServerCapabilities = ServerCapabilities(),
    val monitoring: ServiceMonitoring? = null,
)

@Serializable
data class ServiceMonitoring(
    val stale: Boolean,
    val services: Map<String, MonitoredService>,
    @SerialName("checked_at") val checkedAt: String? = null,
    val history: List<ServiceIncident> = emptyList(),
)

@Serializable
data class ServiceIncident(
    val service: String,
    @SerialName("opened_at") val openedAt: String,
    @SerialName("recovered_at") val recoveredAt: String? = null,
)

@Serializable
data class MonitoredService(val up: Boolean, val alert: ServiceAlert? = null)

@Serializable
data class ServiceAlert(
    @SerialName("opened_at") val openedAt: String,
    @SerialName("recovered_at") val recoveredAt: String? = null,
)

@Serializable
data class ManagementOrganization(val name: String, val context: String)

@Serializable
data class ServerCapabilities(
    @SerialName("management_organizations") val managementOrganizations: List<ManagementOrganization> = emptyList(),
    @SerialName("extension_access") val extensionAccess: Boolean? = null,
    @SerialName("gateway_access") val gatewayAccess: Boolean? = null,
    @SerialName("organization_management") val organizationManagement: Boolean = false,
    @SerialName("device_management") val deviceManagement: Boolean = false,
    @SerialName("ring_group_management") val ringGroupManagement: Boolean = false,
    @SerialName("ivr_management") val ivrManagement: Boolean = false,
    @SerialName("sip_profile_management") val sipProfileManagement: Boolean = false,
    @SerialName("provisioning_management") val provisioningManagement: Boolean = false,
    @SerialName("call_management") val callManagement: Boolean = false,
    @SerialName("queues_management") val queuesManagement: Boolean = false,
    @SerialName("fax_management") val faxManagement: Boolean = false,
    @SerialName("voicemail_management") val voicemailManagement: Boolean = false,
    @SerialName("call_flow_management") val callFlowManagement: Boolean = false,
    @SerialName("billing_management") val billingManagement: Boolean = false,
    @SerialName("recording_playback") val recordingPlayback: Boolean = false,
    @SerialName("sms_inbox") val smsInbox: Boolean = false,
    @SerialName("crm_contacts") val crmContacts: Boolean = false,
    @SerialName("server_operations") val serverOperations: Boolean = false,
    @SerialName("platform_administrators") val platformAdministrators: Boolean = false,
    @SerialName("tenant_administration") val tenantAdministration: Boolean = false,
    @SerialName("native_pbx") val nativePbx: Boolean = false,
    @SerialName("owner_tools") val ownerTools: Boolean = false,
    @SerialName("platform_diagnostics") val platformDiagnostics: Boolean = false,
)

@Serializable
data class ServerInfo(
    @SerialName("ram_percent") val ramPercent: Int,
    @SerialName("disk_percent") val diskPercent: Int,
    @SerialName("load_avg") val loadAvg: List<Double>? = null,
    val uptime: Long? = null,
)

@Serializable
data class ServicesInfo(
    val postgresql: String,
    val freeswitch: String,
    @SerialName("freeswitch_version") val freeswitchVersion: String? = null,
)

@Serializable
data class PbxInfo(
    @SerialName("active_calls") val activeCalls: Int,
    val registrations: Int,
)

@Serializable
data class PairExchangeRequest(
    @SerialName("device_name") val deviceName: String,
    @SerialName("device_id") val deviceId: String,
)

@Serializable
data class PairExchangeResponse(
    val token: String,
    @SerialName("expires_at") val expiresAt: String,
    @SerialName("server_url") val serverUrl: String,
    @SerialName("api_version") val apiVersion: String,
)

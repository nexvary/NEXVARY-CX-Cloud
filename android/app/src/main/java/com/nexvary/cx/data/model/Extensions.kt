package com.nexvary.cx.data.model

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class ExtensionsResponse(
    val data: List<MobileExtension>,
    @SerialName("can_manage") val canManage: Boolean = false,
    @SerialName("can_manage_routing") val canManageRouting: Boolean = false,
)

@Serializable
data class MobileExtension(
    val id: String,
    val number: String,
    val description: String? = null,
    val enabled: Boolean,
    val registered: Boolean,
    @SerialName("forward_enabled") val forwardEnabled: Boolean = false,
    @SerialName("forward_destination") val forwardDestination: String? = null,
    @SerialName("follow_me_destinations") val followMeDestinations: List<String> = emptyList(),
)

@Serializable
data class ExtensionChange(
    val enabled: Boolean,
    @SerialName("sip_password") val sipPassword: String? = null,
)

@Serializable
data class ExtensionRouting(
    val enabled: Boolean,
    val number: String?,
    @SerialName("follow_me") val followMe: List<String>,
)

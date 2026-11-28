package com.nexvary.cx.data.model

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class ExtensionsResponse(
    val data: List<MobileExtension>,
    @SerialName("can_manage") val canManage: Boolean = false,
)

@Serializable
data class MobileExtension(
    val id: String,
    val number: String,
    val description: String? = null,
    val enabled: Boolean,
    val registered: Boolean,
)

@Serializable
data class ExtensionChange(
    val enabled: Boolean,
    @SerialName("sip_password") val sipPassword: String? = null,
)

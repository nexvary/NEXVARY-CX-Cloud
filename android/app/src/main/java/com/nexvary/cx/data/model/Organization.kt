package com.nexvary.cx.data.model

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class Organization(val id: String, val name: String, val slug: String, val sipDomain: String, val status: String)

@Serializable
data class Organizations(val data: List<Organization>, val lifecycle: Boolean)

@Serializable
data class OrganizationCreate(val name: String, val slug: String, @SerialName("sip_domain") val sipDomain: String? = null)

@Serializable
data class OrganizationRename(val name: String)

@Serializable
data class OrganizationLifecycle(
    val action: String,
    val confirmation: String? = null,
    @SerialName("current_password") val currentPassword: String? = null,
)

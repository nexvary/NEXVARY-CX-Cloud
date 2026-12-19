package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.Path

@Serializable
data class PairedDevice(
    val id: Long,
    val name: String,
    val label: String? = null,
    val current: Boolean = false,
    @SerialName("last_used_at") val lastUsedAt: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
)

@Serializable
data class PairedDevices(val data: List<PairedDevice>)

@Serializable
data class DeviceRevocation(val revoked: Boolean)

interface DeviceApiService {
    @GET("api/mobile/v1/devices")
    suspend fun devices(): PairedDevices

    @DELETE("api/mobile/v1/devices/{id}")
    suspend fun revoke(@Path("id") id: Long): DeviceRevocation
}

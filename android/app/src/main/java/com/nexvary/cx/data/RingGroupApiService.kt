package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class RingGroupMember(val number: String)

@Serializable
data class RingGroupOption(val value: String, val label: String)

@Serializable
data class RingGroupOptions(
    @SerialName("extension") val extensions: List<RingGroupOption> = emptyList(),
    val voicemail: List<RingGroupOption> = emptyList(),
    val ivr: List<RingGroupOption> = emptyList(),
)

@Serializable
data class MobileRingGroup(
    val id: String,
    val name: String,
    val extension: String,
    val strategy: String,
    val timeout: Int,
    val enabled: Boolean,
    val destination: String? = null,
    @SerialName("destination_type") val destinationType: String? = null,
    @SerialName("pickup_enabled") val pickupEnabled: Boolean = false,
    val members: List<RingGroupMember> = emptyList(),
)

@Serializable
data class RingGroupPage(
    val data: List<MobileRingGroup>,
    @SerialName("last_page") val lastPage: Int,
    val options: RingGroupOptions,
)

@Serializable
data class RingGroupSettings(
    val name: String,
    val extension: String,
    val strategy: String,
    val timeout: Int,
    val enabled: Boolean,
    val destination: String?,
    @SerialName("destination_type") val destinationType: String?,
    @SerialName("pickup_enabled") val pickupEnabled: Boolean,
    val members: List<String>,
)

@Serializable
data class RingGroupEnabled(val enabled: Boolean)

@Serializable
data class RingGroupDeletion(val id: String)

interface RingGroupApiService {
    @GET("api/mobile/v1/ring-groups")
    suspend fun ringGroups(@Query("page") page: Int): RingGroupPage

    @POST("api/mobile/v1/ring-groups")
    suspend fun create(@Body settings: RingGroupSettings): MobileRingGroup

    @PATCH("api/mobile/v1/ring-groups/{id}")
    suspend fun update(@Path("id") id: String, @Body settings: RingGroupSettings): MobileRingGroup

    @PATCH("api/mobile/v1/ring-groups/{id}")
    suspend fun setEnabled(@Path("id") id: String, @Body change: RingGroupEnabled): MobileRingGroup

    @DELETE("api/mobile/v1/ring-groups/{id}")
    suspend fun delete(@Path("id") id: String): RingGroupDeletion
}

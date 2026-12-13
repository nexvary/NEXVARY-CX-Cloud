package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST

@Serializable
data class OwnerOverview(
    val installed: String?,
    val channel: String,
    val maintenance: Boolean,
    @SerialName("access_until") val accessUntil: Long?,
    val browsers: BrowserTrust,
    val sessions: BrowserSessions? = null,
)

@Serializable
data class BrowserSessions(
    @SerialName("idle_minutes") val idleMinutes: Int,
    val more: Boolean,
    val items: List<WebSession>,
)

@Serializable
data class WebSession(
    val ref: String,
    val device: String,
    val seen: Long,
)

@Serializable
data class BrowserTrust(
    val count: Int,
    @SerialName("next_expiry") val nextExpiry: Long?,
    val revision: String,
)

@Serializable
data class SessionSelection(val ref: String)

@Serializable
data class TrustConfirmation(val revision: String)

@Serializable
data class QuickReport(val checks: List<OwnerCheck>)

@Serializable
data class OwnerCheck(val id: String, val status: String, val evidence: Map<String, Long?>)

interface OwnerApiService {
    @GET("api/mobile/v1/owner/overview")
    suspend fun overview(): OwnerOverview

    @POST("api/mobile/v1/owner/quick-check")
    suspend fun quickCheck(): QuickReport

    @POST("api/mobile/v1/owner/end-session")
    suspend fun endSession(@Body selection: SessionSelection): DeviceRevocation

    @POST("api/mobile/v1/owner/forget-browsers")
    suspend fun forgetBrowsers(@Body confirmation: TrustConfirmation): DeviceRevocation
}

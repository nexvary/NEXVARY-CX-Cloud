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
data class SipListener(
    val id: String,
    val name: String,
    val type: String,
    val enabled: Boolean,
    @SerialName("sip_port") val sipPort: Int? = null,
    @SerialName("sip_ip") val sipIp: String? = null,
    @SerialName("rtp_ip") val rtpIp: String? = null,
    @SerialName("ext_sip_ip") val externalSipIp: String? = null,
    @SerialName("ext_rtp_ip") val externalRtpIp: String? = null,
    @SerialName("nat_enabled") val nat: Boolean = false,
    @SerialName("rtp_timeout") val rtpTimeout: Int = 300,
    @SerialName("rtp_hold_timeout") val holdTimeout: Int = 1800,
    val codecs: List<String>? = null,
    @SerialName("tls_enabled") val tls: Boolean = false,
    @SerialName("tls_port") val tlsPort: Int? = null,
    @SerialName("srtp_mode") val srtpMode: String = "disabled",
    @SerialName("aggressive_nat_detection") val aggressiveNat: Boolean = false,
)

@Serializable
data class SipListenerSettings(
    val name: String,
    val type: String,
    @SerialName("sip_port") val sipPort: Int?,
    @SerialName("sip_ip") val sipIp: String?,
    @SerialName("rtp_ip") val rtpIp: String?,
    @SerialName("ext_sip_ip") val externalSipIp: String?,
    @SerialName("ext_rtp_ip") val externalRtpIp: String?,
    @SerialName("nat_enabled") val nat: Boolean,
    @SerialName("rtp_timeout") val rtpTimeout: Int,
    @SerialName("rtp_hold_timeout") val holdTimeout: Int,
    val codecs: List<String>,
    @SerialName("tls_enabled") val tls: Boolean,
    @SerialName("tls_port") val tlsPort: Int?,
    @SerialName("srtp_mode") val srtpMode: String,
    @SerialName("aggressive_nat_detection") val aggressiveNat: Boolean,
)

@Serializable
data class SipListenerPage(
    val data: List<SipListener>,
    @SerialName("last_page") val lastPage: Int,
    @SerialName("default_codecs") val defaultCodecs: List<String> = emptyList(),
)

@Serializable
data class SipListenerStatus(
    val running: Boolean,
    val status: String,
    @SerialName("listener_matches") val listenerMatches: Boolean? = null,
)

interface SipProfileApiService {
    @GET("api/mobile/v1/sip-profiles")
    suspend fun profiles(@Query("page") page: Int): SipListenerPage

    @POST("api/mobile/v1/sip-profiles")
    suspend fun create(@Body settings: SipListenerSettings): SipListener

    @PATCH("api/mobile/v1/sip-profiles/{id}")
    suspend fun update(@Path("id") id: String, @Body settings: SipListenerSettings): SipListener

    @GET("api/mobile/v1/sip-profiles/{id}/status")
    suspend fun status(@Path("id") id: String): SipListenerStatus

    @POST("api/mobile/v1/sip-profiles/{id}/activate")
    suspend fun activate(@Path("id") id: String)

    @POST("api/mobile/v1/sip-profiles/{id}/deactivate")
    suspend fun deactivate(@Path("id") id: String)

    @DELETE("api/mobile/v1/sip-profiles/{id}")
    suspend fun delete(@Path("id") id: String)
}

@Serializable
data class ProvisionExtension(val id: String, val number: String, val description: String? = null)

@Serializable
data class PhoneProvision(
    val id: String,
    @SerialName("device_type") val deviceType: String,
    @SerialName("mac_address") val macAddress: String? = null,
    @SerialName("extension_id") val extensionId: String? = null,
    val extension: ProvisionExtension? = null,
    val enabled: Boolean,
    @SerialName("last_provisioned_at") val lastProvisionedAt: String? = null,
)

@Serializable
data class PhoneProvisionPage(
    val data: List<PhoneProvision>,
    @SerialName("last_page") val lastPage: Int,
    val extensions: List<ProvisionExtension>,
    @SerialName("device_types") val deviceTypes: List<String>,
)

@Serializable
data class PhoneProvisionSettings(
    @SerialName("device_type") val deviceType: String,
    @SerialName("mac_address") val macAddress: String?,
    @SerialName("extension_id") val extensionId: String?,
    val enabled: Boolean,
)

@Serializable
data class PhoneProvisionLink(@SerialName("provisioning_url") val url: String)

@Serializable
data class PhoneProvisionEnabled(val enabled: Boolean)

interface PhoneProvisionApiService {
    @GET("api/mobile/v1/device-provisions")
    suspend fun provisions(@Query("page") page: Int): PhoneProvisionPage

    @POST("api/mobile/v1/device-provisions")
    suspend fun create(@Body settings: PhoneProvisionSettings): PhoneProvisionLink

    @PATCH("api/mobile/v1/device-provisions/{id}")
    suspend fun update(@Path("id") id: String, @Body settings: PhoneProvisionSettings): PhoneProvision

    @PATCH("api/mobile/v1/device-provisions/{id}")
    suspend fun setEnabled(@Path("id") id: String, @Body change: PhoneProvisionEnabled): PhoneProvision

    @POST("api/mobile/v1/device-provisions/{id}/regenerate-token")
    suspend fun rotateLink(@Path("id") id: String): PhoneProvisionLink

    @DELETE("api/mobile/v1/device-provisions/{id}")
    suspend fun delete(@Path("id") id: String)
}

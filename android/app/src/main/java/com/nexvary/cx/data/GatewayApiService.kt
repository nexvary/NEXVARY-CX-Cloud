package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class GatewayPage(
    val data: List<Gateway>,
    @SerialName("last_page") val lastPage: Int,
)

@Serializable
data class Gateway(
    val id: String,
    val enabled: Boolean,
    val name: String,
    @SerialName("sip_host") val host: String,
    @SerialName("sip_port") val port: Int = 5060,
    @SerialName("auth_mode") val authMode: String = "credential",
    val transport: String = "udp",
    val username: String? = null,
    val proxy: String? = null,
    val realm: String? = null,
    @SerialName("caller_id_name") val callerIdName: String? = null,
    @SerialName("caller_id_number") val callerIdNumber: String? = null,
    @SerialName("caller_id_in_from") val callerIdInFrom: Boolean = false,
    val register: Boolean = true,
)

@Serializable
data class GatewaySettings(
    val name: String,
    @SerialName("sip_host") val host: String,
    @SerialName("sip_port") val port: Int,
    @SerialName("auth_mode") val authMode: String,
    val transport: String,
    val username: String?,
    val proxy: String?,
    val realm: String?,
    @SerialName("caller_id_name") val callerIdName: String?,
    @SerialName("caller_id_number") val callerIdNumber: String?,
    @SerialName("caller_id_in_from") val callerIdInFrom: Boolean,
    val register: Boolean,
    @SerialName("sip_password") val password: String?,
)

@Serializable
data class GatewayStatus(val status: String, @SerialName("esl_killgw") val removed: Boolean? = null)

@Serializable class IdentitySummary(val id:String,val label:String,val number:String,val state:String)
@Serializable class IdentityRegister(val organization:String,val revision:Int,val items:List<IdentitySummary>)
@Serializable class IdentitySuspension(val organization:String,val revision:Int,val id:String,val operation:String,
    val code:String,@SerialName("current_password") val password:String,val action:String,val confirmed:Boolean)

interface GatewayApiService {
    @GET("api/mobile/v1/trunks/identity-center")
    suspend fun identityRegister(): IdentityRegister

    @POST("api/mobile/v1/trunks/identity-center/suspend")
    suspend fun suspendIdentity(@Body change:IdentitySuspension): Response<Unit>

    @GET("api/mobile/v1/trunks")
    suspend fun gateways(@Query("page") page: Int): GatewayPage

    @POST("api/mobile/v1/trunks")
    suspend fun create(@Body settings: GatewaySettings): Response<Unit>

    @PATCH("api/mobile/v1/trunks/{id}")
    suspend fun update(@Path("id") id: String, @Body settings: GatewaySettings): Response<Unit>

    @DELETE("api/mobile/v1/trunks/{id}")
    suspend fun delete(@Path("id") id: String): Response<Unit>

    @GET("api/mobile/v1/trunks/{id}/health")
    suspend fun health(@Path("id") id: String): GatewayStatus

    @POST("api/mobile/v1/trunks/{id}/activate")
    suspend fun activate(@Path("id") id: String): GatewayStatus

    @POST("api/mobile/v1/trunks/{id}/deactivate")
    suspend fun deactivate(@Path("id") id: String): GatewayStatus
}

package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Path

@Serializable
data class OperatorCall(
    val id: String,
    @SerialName("peer_id") val peerId: String,
    val caller: String = "",
    val destination: String = "",
)

@Serializable
data class OperatorInventory(val calls: List<OperatorCall>, val extensions: List<ProvisionExtension>)

@Serializable
data class ConsultationDestination(@SerialName("extension_id") val extensionId: String)

@Serializable
data class OperatorConsultation(val id: String, val state: String, val destination: String)

interface OperatorApiService {
    @GET("api/mobile/v1/operator/calls")
    suspend fun calls(): OperatorInventory

    @POST("api/mobile/v1/operator/calls/{id}/consultations")
    suspend fun start(@Path("id") operatorId: String, @Body destination: ConsultationDestination): OperatorConsultation

    @GET("api/mobile/v1/operator/consultations/{id}")
    suspend fun observe(@Path("id") id: String): OperatorConsultation

    @POST("api/mobile/v1/operator/consultations/{id}/cancel")
    suspend fun cancel(@Path("id") id: String): OperatorConsultation

    @POST("api/mobile/v1/operator/consultations/{id}/complete")
    suspend fun complete(@Path("id") id: String): OperatorConsultation
}

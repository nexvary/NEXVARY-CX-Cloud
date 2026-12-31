package com.nexvary.cx.data

import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.POST
import retrofit2.http.Path

@Serializable data class AlertClaim(val lease: String?)
@Serializable data class AlertOffer(val event: String, val kind: String)
@Serializable data class AlertResult(val state: String)

interface BalanceDeliveryApi {
    @POST("api/mobile/v1/billing/accounts/{id}/low-balance/claim")
    suspend fun claim(@Path("id") id: String): AlertClaim

    @POST("api/mobile/v1/billing/accounts/{id}/low-balance/{lease}/receive")
    suspend fun receive(@Path("id") id: String, @Path("lease") lease: String): AlertOffer

    @POST("api/mobile/v1/billing/accounts/{id}/low-balance/{lease}/result")
    suspend fun result(@Path("id") id: String, @Path("lease") lease: String, @Body result: AlertResult): AlertResult
}

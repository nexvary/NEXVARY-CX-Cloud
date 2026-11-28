package com.nexvary.cx.data

import com.nexvary.cx.data.model.ExtensionChange
import com.nexvary.cx.data.model.ExtensionsResponse
import com.nexvary.cx.data.model.PairExchangeRequest
import com.nexvary.cx.data.model.PairExchangeResponse
import com.nexvary.cx.data.model.ServerStatus
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Path

interface MobileApiService {
    @GET("api/mobile/v1/status")
    suspend fun serverStatus(): ServerStatus

    @GET("api/mobile/v1/extensions")
    suspend fun extensions(): ExtensionsResponse

    @POST("api/mobile/v1/extensions/{id}/enabled")
    suspend fun updateExtension(@Path("id") id: String, @Body change: ExtensionChange): retrofit2.Response<Unit>

    @POST("api/mobile/v1/pair/exchange")
    suspend fun exchangePairingToken(@Body request: PairExchangeRequest): PairExchangeResponse
}

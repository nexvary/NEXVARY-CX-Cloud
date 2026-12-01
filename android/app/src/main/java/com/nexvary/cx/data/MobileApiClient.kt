package com.nexvary.cx.data

import com.nexvary.cx.data.model.ExtensionChange
import com.nexvary.cx.data.model.ExtensionRouting
import com.nexvary.cx.data.model.ExtensionsResponse
import com.nexvary.cx.data.model.OrganizationCreate
import com.nexvary.cx.data.model.OrganizationLifecycle
import com.nexvary.cx.data.model.OrganizationRename
import com.nexvary.cx.data.model.Organizations
import com.nexvary.cx.data.model.PairExchangeRequest
import com.nexvary.cx.data.model.PairExchangeResponse
import com.nexvary.cx.data.model.ServerStatus
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Path

interface MobileApiService {
    @GET("api/mobile/v1/status?include=details")
    suspend fun serverStatus(): ServerStatus

    @GET("api/mobile/v1/extensions")
    suspend fun extensions(): ExtensionsResponse

    @POST("api/mobile/v1/extensions/{id}/enabled")
    suspend fun updateExtension(@Path("id") id: String, @Body change: ExtensionChange): retrofit2.Response<Unit>

    @POST("api/mobile/v1/extensions/{id}/forward")
    suspend fun updateExtensionRouting(@Path("id") id: String, @Body change: ExtensionRouting): retrofit2.Response<Unit>

    @POST("api/mobile/v1/pair/exchange")
    suspend fun exchangePairingToken(@Body request: PairExchangeRequest): PairExchangeResponse
}

interface OrganizationApiService {
    @GET("api/mobile/v1/organizations")
    suspend fun organizations(): Organizations

    @POST("api/mobile/v1/organizations")
    suspend fun createOrganization(@Body organization: OrganizationCreate)

    @PATCH("api/mobile/v1/organizations/{id}")
    suspend fun renameOrganization(@Path("id") id: String, @Body change: OrganizationRename)

    @POST("api/mobile/v1/organizations/{id}/lifecycle")
    suspend fun changeOrganizationLifecycle(@Path("id") id: String, @Body change: OrganizationLifecycle)
}

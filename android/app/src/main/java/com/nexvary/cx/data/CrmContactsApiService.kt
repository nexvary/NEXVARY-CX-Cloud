package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class CrmContact(
    val id: String,
    val name: String,
    val email: String? = null,
    val phone: String? = null,
    val company: String? = null,
    val notes: String? = null,
    val enabled: Boolean = true,
)

@Serializable
data class CrmContactsPage(
    val data: List<CrmContact>,
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
)

@Serializable
data class CrmContactChange(
    val name: String,
    val email: String,
    val phone: String,
    val company: String,
    val notes: String,
    val enabled: Boolean,
)

interface CrmContactsApiService {
    @GET("api/mobile/v1/crm/contacts")
    suspend fun contacts(@Query("search") search: String, @Query("page") page: Int): CrmContactsPage

    @GET("api/mobile/v1/crm/contacts/{id}")
    suspend fun contact(@Path("id") id: String): CrmContact

    @POST("api/mobile/v1/crm/contacts")
    suspend fun create(@Body change: CrmContactChange): CrmContact

    @PATCH("api/mobile/v1/crm/contacts/{id}")
    suspend fun update(@Path("id") id: String, @Body change: CrmContactChange): CrmContact
}

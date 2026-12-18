package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import okhttp3.MultipartBody
import okhttp3.RequestBody
import okhttp3.ResponseBody
import retrofit2.http.*

@Serializable data class FaxBox(val id: String, val name: String)
@Serializable data class FaxLine(val id: String, val number: String)
@Serializable data class FaxReceipt(
    val id: String, val received: Boolean, val pages: Int?, @SerialName("finished_at") val finished: String?,
)
@Serializable data class FaxAttempt(
    val pages: Int? = null, @SerialName("result_code") val code: Int? = null,
    @SerialName("started_at") val started: String, val reason: Map<String, String>? = null,
)
@Serializable data class FaxJob(
    val id: String, val destination: String?, val pages: Int, val state: String, val retryable: Boolean,
    @SerialName("created_at") val created: String, @SerialName("available_at") val scheduled: String?, val attempts: List<FaxAttempt> = emptyList(),
    val delayed: Boolean = false,
    @SerialName("confirmed_at") val confirmedAt: String? = null,
)
@Serializable data class FaxPage<T>(val data: List<T>, @SerialName("last_page") val last: Int)
@Serializable data class FaxOutbox(val jobs: FaxPage<FaxJob>, val lines: List<FaxLine>)
@Serializable data class FaxAccepted(val id: String)

interface FaxApiService {
    @GET("api/mobile/v1/fax")
    suspend fun boxes(@Query("page") page: Int): FaxPage<FaxBox>

    @GET("api/mobile/v1/fax/inboxes/{box}")
    suspend fun receipts(@Path("box") box: String, @Query("page") page: Int): FaxPage<FaxReceipt>

    @Streaming @GET("api/mobile/v1/fax/inboxes/{box}/{id}/pdf")
    suspend fun pdf(@Path("box") box: String, @Path("id") id: String): ResponseBody

    @GET("api/mobile/v1/fax/jobs")
    suspend fun outbox(@Query("page") page: Int, @Query("filter") filter: String?): FaxOutbox

    @POST("api/mobile/v1/fax/jobs/{id}/retry")
    suspend fun retry(@Path("id") id: String): FaxAccepted

    @Multipart @POST("api/mobile/v1/fax/jobs")
    suspend fun send(@Part("extension_id") line: RequestBody, @Part("delay") delay: RequestBody,
                     @Part document: MultipartBody.Part): FaxAccepted
}

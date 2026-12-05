package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.GET
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class SmsInboxPage(
    val data: List<SmsThread>,
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
)

@Serializable
data class SmsThread(
    val id: String,
    @SerialName("did_number") val senderNumber: String,
    @SerialName("contact_number") val contactNumber: String,
    val status: String,
)

@Serializable
data class SmsThreadDetail(
    val conversation: SmsThread,
    val messages: List<SmsInboxMessage>,
)

@Serializable
data class SmsInboxMessage(
    val id: String,
    val body: String,
    val direction: String,
    val status: String,
)

interface SmsInboxApiService {
    @GET("api/mobile/v1/sms")
    suspend fun threads(@Query("page") page: Int): SmsInboxPage

    @GET("api/mobile/v1/sms/{thread}")
    suspend fun messages(@Path("thread") thread: String): SmsThreadDetail
}

package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Body
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class SmsInboxPage(
    val data: List<SmsThread>,
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
    val senders: List<String> = emptyList(),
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
    @POST("api/mobile/v1/sms/preview")
    suspend fun preview(@Body draft: SmsDraft): SmsQuote

    @POST("api/mobile/v1/sms/send")
    suspend fun send(@Body draft: SmsDraft): SmsAccepted

    @GET("api/mobile/v1/sms")
    suspend fun threads(@Query("page") page: Int): SmsInboxPage

    @GET("api/mobile/v1/sms/{thread}")
    suspend fun messages(@Path("thread") thread: String): SmsThreadDetail
}

@Serializable
data class SmsDraft(
    val from: String,
    val to: String,
    val body: String,
    @SerialName("dispatch_id") val dispatchId: String,
    val confirmation: String? = null,
)

@Serializable
data class SmsQuote(
    val parts: Int,
    val encoding: String,
    @SerialName("usd_micros") val micros: Long?,
    val permitted: Boolean,
    val confirmation: String?,
)

@Serializable
data class SmsAccepted(@SerialName("conversation_id") val conversationId: String, val status: String)

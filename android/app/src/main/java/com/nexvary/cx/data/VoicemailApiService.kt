package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import okhttp3.ResponseBody
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.Streaming

@Serializable
data class MobileMailbox(
    val id: String,
    val extension: String,
    val description: String? = null,
    val enabled: Boolean,
    @SerialName("message_count") val messageCount: Int? = null,
    @SerialName("saved_count") val savedCount: Int? = null,
    @SerialName("unread_count") val unreadCount: Int? = null,
    @SerialName("read_count") val readCount: Int? = null,
)

@Serializable
data class MobileMailboxPage(
    val data: List<MobileMailbox>,
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
)

@Serializable
data class MobileMailboxes(val mailboxes: MobileMailboxPage, val unavailable: Boolean)

@Serializable
data class MobileMailboxMessage(
    val id: String,
    @SerialName("created_at") val createdAt: String,
    val read: Boolean,
    @SerialName("duration_seconds") val durationSeconds: Int,
    @SerialName("caller_name") val callerName: String,
    @SerialName("caller_number") val callerNumber: String,
    val revision: String? = null,
    val folder: String? = null,
)

@Serializable
data class MobileMailboxDetail(val mailbox: MobileMailbox, val messages: List<MobileMailboxMessage>)

@Serializable
data class VoicemailRead(val read: Boolean, val revision: String? = null)

@Serializable
data class VoicemailSaved(val saved: Boolean)

@Serializable
data class VoicemailMove(val folder: String, val revision: String)

interface VoicemailApiService {
    @PATCH("api/mobile/v1/voicemail/{box}/{message}/folder")
    suspend fun move(@Path("box") box: String, @Path("message") message: String, @Body body: VoicemailMove): VoicemailSaved

    @GET("api/mobile/v1/voicemail")
    suspend fun mailboxes(@Query("page") page: Int): MobileMailboxes

    @GET("api/mobile/v1/voicemail/{box}")
    suspend fun mailbox(@Path("box") box: String): MobileMailboxDetail

    @Streaming
    @GET("api/mobile/v1/voicemail/{box}/{message}/audio")
    suspend fun audio(@Path("box") box: String, @Path("message") message: String, @Query("download") download: Boolean = false): ResponseBody

    @PATCH("api/mobile/v1/voicemail/{box}/{message}/read")
    suspend fun setRead(@Path("box") box: String, @Path("message") message: String, @Body read: VoicemailRead): VoicemailSaved

    @DELETE("api/mobile/v1/voicemail/{box}/{message}")
    suspend fun delete(@Path("box") box: String, @Path("message") message: String, @Query("revision") revision: String? = null): VoicemailSaved
}

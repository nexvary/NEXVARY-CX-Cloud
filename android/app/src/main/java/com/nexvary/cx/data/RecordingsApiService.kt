package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import okhttp3.ResponseBody
import retrofit2.http.GET
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.Streaming

@Serializable
data class PrivateRecording(
    val id: String,
    @SerialName("caller_id_number") val caller: String,
    @SerialName("destination_number") val destination: String,
    @SerialName("duration_seconds") val durationSeconds: Int,
    @SerialName("started_at") val startedAt: String,
)

@Serializable
data class PrivateRecordingPage(
    val data: List<PrivateRecording>,
    @SerialName("has_more") val hasMore: Boolean,
)

@Serializable
data class RecordingSearch(val term: String, val page: Int)

interface RecordingsApiService {
    @retrofit2.http.POST("api/mobile/v1/recordings/search")
    suspend fun search(@retrofit2.http.Body filter: RecordingSearch): PrivateRecordingPage

    @GET("api/mobile/v1/recordings")
    suspend fun list(@Query("page") page: Int): PrivateRecordingPage

    @Streaming
    @GET("api/mobile/v1/recordings/{id}/media")
    suspend fun audio(@Path("id") id: String, @Query("download") download: Boolean = false): ResponseBody
}

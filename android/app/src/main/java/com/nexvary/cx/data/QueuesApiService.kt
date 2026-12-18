package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.*

@Serializable data class QueueAgent(val id: String, val name: String, val enabled: Boolean)
@Serializable data class QueueMember(val id: String, val available: Boolean, val state: String? = null)
@Serializable data class ManagedQueue(
    val id: String, val name: String, val extension: String?, val managed: Boolean, val members: List<QueueMember>,
)
@Serializable data class QueuePage<T>(val data: List<T>, @SerialName("last_page") val last: Int)
@Serializable data class QueueDirectory(val queues: QueuePage<ManagedQueue>, val agents: QueuePage<QueueAgent>)
@Serializable data class QueueDaily(val answered: Int, val missed: Int, val sla: Double?, val due: Int)
@Serializable data class QueueStats(val active: Int, val waiting: Int, @SerialName("longest_seconds") val longest: Int, val daily: QueueDaily? = null)
@Serializable data class QueueLogin(val available: Boolean, val state: String? = null)
@Serializable data class QueueAssignment(val assigned: Boolean)

interface QueuesApiService {
    @GET("api/mobile/v1/queues")
    suspend fun index(@Query("page") page: Int, @Query("agents_page") agents: Int): QueueDirectory

    @GET("api/mobile/v1/queues/{q}/snapshot?daily=1")
    suspend fun stats(@Path("q") queue: String): QueueStats

    @PUT("api/mobile/v1/queues/{q}/members/{id}")
    suspend fun assign(@Path("q") queue: String, @Path("id") agent: String, @Body body: QueueAssignment): QueueAssignment

    @PATCH("api/mobile/v1/queues/{q}/agents/{id}")
    suspend fun login(@Path("q") queue: String, @Path("id") agent: String, @Body body: QueueLogin): QueueLogin
}

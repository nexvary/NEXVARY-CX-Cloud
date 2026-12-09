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
data class FlowPage<T>(
    val data: List<T>,
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
)

@Serializable
data class MobileFlowSummary(
    val id: String,
    val name: String,
    @SerialName("draft_version") val draftVersion: Int,
    @SerialName("applied_version") val appliedVersion: Int? = null,
)

@Serializable
data class MobileCallFlow(
    val id: String,
    val name: String,
    val draft: MobileFlowGraph,
    @SerialName("draft_version") val draftVersion: Int,
    @SerialName("applied_version") val appliedVersion: Int? = null,
    @SerialName("draft_reviewed") val draftReviewed: Boolean = false,
)

@Serializable
data class MobileFlowGraph(val version: Int, val start: String, val nodes: List<MobileFlowNode>)

@Serializable
data class MobileFlowNode(
    val id: String,
    val type: String,
    val next: String? = null,
    val otherwise: String? = null,
    val resource: String? = null,
    val x: Int? = null,
    val y: Int? = null,
)

@Serializable
data class MobileFlowName(val name: String)

@Serializable
data class MobileFlowChange(val name: String, val version: Int, val graph: MobileFlowGraph)

@Serializable
data class MobileFlowVersion(val version: Int)

@Serializable
data class MobileFlowResource(val id: String, val label: String)

@Serializable
data class MobileFlowPreviewRequest(val arrival: String? = null)

@Serializable
data class MobileFlowPreview(val path: List<String>, val destination: String)

@Serializable
data class MobileFlowHistory(val version: Int, val name: String, @SerialName("was_published") val wasPublished: Boolean = false)

@Serializable
data class MobileFlowRevision(val version: Int, val name: String, val graph: MobileFlowGraph)

@Serializable
data class MobileFlowPublicationRequest(
    val version: Int,
    val rollback: Boolean,
    val operation: String,
    @SerialName("current_password") val password: String,
    val code: String,
)

@Serializable
data class MobileFlowPublication(val id: String, val state: String, val version: Int)

interface CallFlowApiService {
    @GET("api/mobile/v1/call-flows")
    suspend fun flows(@Query("page") page: Int): FlowPage<MobileFlowSummary>

    @POST("api/mobile/v1/call-flows")
    suspend fun create(@Body name: MobileFlowName): MobileCallFlow

    @GET("api/mobile/v1/call-flows/{id}")
    suspend fun flow(@Path("id") id: String): MobileCallFlow

    @PATCH("api/mobile/v1/call-flows/{id}")
    suspend fun save(@Path("id") id: String, @Body change: MobileFlowChange): MobileCallFlow

    @GET("api/mobile/v1/call-flows/resources")
    suspend fun resources(@Query("type") type: String, @Query("search") search: String, @Query("page") page: Int): FlowPage<MobileFlowResource>

    @POST("api/mobile/v1/call-flows/{id}/preview")
    suspend fun preview(@Path("id") id: String, @Body request: MobileFlowPreviewRequest): MobileFlowPreview

    @GET("api/mobile/v1/call-flows/{id}/revisions")
    suspend fun history(@Path("id") id: String, @Query("page") page: Int): FlowPage<MobileFlowHistory>

    @GET("api/mobile/v1/call-flows/{id}/revisions/{version}")
    suspend fun revision(@Path("id") id: String, @Path("version") version: Int): MobileFlowRevision

    @POST("api/mobile/v1/call-flows/{id}/revisions")
    suspend fun checkpoint(@Path("id") id: String, @Body version: MobileFlowVersion): MobileFlowRevision

    @POST("api/mobile/v1/call-flows/{id}/publication")
    suspend fun publish(@Path("id") id: String, @Body request: MobileFlowPublicationRequest): MobileFlowPublication
}

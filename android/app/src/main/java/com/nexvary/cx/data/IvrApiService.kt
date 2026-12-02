package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class IvrEntry(val digit: String, val action: String, val param: String? = null)

@Serializable
data class IvrExtension(val number: String, val description: String? = null)

@Serializable
data class IvrDestination(val id: String, val name: String)

@Serializable
data class IvrOptions(
    val extensions: List<IvrExtension> = emptyList(),
    val menus: List<IvrDestination> = emptyList(),
    val ringGroups: List<IvrDestination> = emptyList(),
    val queues: List<IvrDestination> = emptyList(),
)

@Serializable
data class MobileIvrMenu(
    val id: String,
    val name: String,
    val enabled: Boolean,
    @SerialName("prompt_locale") val promptLocale: String = "en",
    @SerialName("greeting_file") val greetingFile: String? = null,
    @SerialName("invalid_file") val invalidFile: String? = null,
    @SerialName("exit_file") val exitFile: String? = null,
    @SerialName("timeout_ms") val timeoutMs: Int = 10000,
    @SerialName("max_retries") val maxRetries: Int = 3,
    val entries: List<IvrEntry> = emptyList(),
)

@Serializable
data class IvrPage(val data: List<MobileIvrMenu>, @SerialName("last_page") val lastPage: Int, val options: IvrOptions)

@Serializable
data class IvrSettings(
    val name: String,
    val enabled: Boolean,
    @SerialName("prompt_locale") val promptLocale: String,
    @SerialName("greeting_file") val greetingFile: String?,
    @SerialName("invalid_file") val invalidFile: String?,
    @SerialName("exit_file") val exitFile: String?,
    @SerialName("timeout_ms") val timeoutMs: Int,
    @SerialName("max_retries") val maxRetries: Int,
    val entries: List<IvrEntry>? = null,
)

@Serializable
data class IvrEnabled(val enabled: Boolean)

interface IvrApiService {
    @GET("api/mobile/v1/ivr")
    suspend fun menus(@Query("page") page: Int): IvrPage

    @POST("api/mobile/v1/ivr")
    suspend fun create(@Body settings: IvrSettings): MobileIvrMenu

    @PATCH("api/mobile/v1/ivr/{id}")
    suspend fun update(@Path("id") id: String, @Body settings: IvrSettings): MobileIvrMenu

    @PATCH("api/mobile/v1/ivr/{id}")
    suspend fun setEnabled(@Path("id") id: String, @Body change: IvrEnabled): MobileIvrMenu

    @DELETE("api/mobile/v1/ivr/{id}")
    suspend fun delete(@Path("id") id: String)
}

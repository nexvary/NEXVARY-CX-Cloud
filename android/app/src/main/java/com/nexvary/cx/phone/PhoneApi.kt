package com.nexvary.cx.phone

import com.jakewharton.retrofit2.converter.kotlinx.serialization.asConverterFactory
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.http.*
import java.util.concurrent.TimeUnit

const val HOME = "https://cx.erthi.org"

@Serializable class Login(val number: String, val password: String)
@Serializable class Grant(val id: String, val token: String, val realm: String, val name: String, val expires: Long, val tlsPort: Int = 5061)
@Serializable class Account(val number: String, val password: String, val grant: Grant)
@Serializable data class Line(val id: String, val number: String, val name: String, val online: Boolean? = null, val latest: Long? = null)
@Serializable class Directory(val lines: List<Line>)
@Serializable data class Target(val number: String, val mode: String, val flexible: Boolean? = null, val privacy: Boolean? = null, val identity: String? = null)
@Serializable data class Preview(val target: String, val label: String, val id: String, val dial: String? = null, val route: String? = null, val estimate: String? = null, val privacy: Boolean = false,
    val identity: String? = null, val caller: String? = null, val provider: String? = null,
    val ticket: String? = null, val revision: Int? = null, val rule: String? = null, val extension: String? = null)

@Serializable data class IdentityOption(val id:String, val label:String, val number:String, val kind:String)
@Serializable data class IdentityOptions(val items:List<IdentityOption>, val privacy:String, val required:Boolean)

internal fun Preview.checkedDial(request: Target): String? {
    if (request.identity != null) {
        if (request.mode != "external" || ticket?.matches(Regex("[a-f0-9]{32}")) != true ||
            caller?.matches(Regex("[+][1-9][0-9]{6,14}")) != true || provider != "Telnyx" || revision == null ||
            identity == null || (request.identity !in setOf("default","company","extension","route") && request.identity != identity)) return null
    } else if (ticket != null || identity != null) return null
    if (privacy != (request.privacy == true) || (privacy && route?.matches(Regex("[a-f0-9-]{36}")) != true)) return null
    if (target != request.number) return null
    val actual = dial ?: target
    if (request.mode == "internal") return actual.takeIf { it == target && validNumber(it, false) }
    if (request.mode != "external" || !validNumber(target, true)) return null
    if (id.isBlank() || label.isBlank() || route?.isBlank() == true) return null
    val digits = target.removePrefix("+")
    return actual.takeIf { it == target || (request.flexible == true && (it == digits || it == "+$digits")) }
}
@Serializable class Message(val id: Long, val text: String, val mine: Boolean, val photo: Boolean, val time: String)
@Serializable class ThreadPage(val messages: List<Message>)
@Serializable class Draft(val nonce: String, val text: String, val photo: String? = null)
@Serializable class Picture(val photo: String)

internal fun normalizeNumber(raw: String) = raw.map { it.digitToIntOrNull()?.digitToChar() ?: it }.joinToString("")
// Accept a single literal international pattern from the route editor, never a general regex.
internal fun externalEntry(raw: String): String? {
    val text = normalizeNumber(raw.trim()).filterNot { it in "\u200e\u200f\u061c\u2066\u2069" }
    Regex("""\^?\\\+([1-9][0-9]{6,14})\$?""").matchEntire(text)?.let { return "+" + it.groupValues[1] }
    return text.filterNot { it in " -()\u00a0\u202f" }.takeIf { it.matches(Regex("[+]?[0-9]{0,15}")) }
}

internal fun validNumber(value: String, external: Boolean) =
    (if (external) Regex("[+]?[1-9][0-9]{6,14}") else Regex("[0-9]{1,20}")).matches(value)

interface PhoneApi {
    @GET("identities") suspend fun identities(@Header("Authorization") auth: String): IdentityOptions
    @POST("login") suspend fun login(@Body login: Login): Grant
    @POST("logout") suspend fun logout(@Header("Authorization") auth: String)
    @GET("directory") suspend fun directory(@Header("Authorization") auth: String): Directory
    @GET("calls") suspend fun calls(@Header("Authorization") auth: String, @Query("page") page: Int): CallPage
    @POST("preview") suspend fun preview(@Header("Authorization") auth: String, @Body target: Target): retrofit2.Response<Preview>
    @GET("chat/{peer}") suspend fun history(@Header("Authorization") auth: String, @Path("peer") peer: String,
        @Query("before") before: Long? = null): ThreadPage
    @POST("chat/{peer}") suspend fun send(@Header("Authorization") auth: String, @Path("peer") peer: String, @Body draft: Draft)
    @GET("photo/{message}") suspend fun photo(@Header("Authorization") auth: String, @Path("message") id: Long): Picture
}

// Separate from administration. Neither the QR host nor its bearer can override this origin.
internal fun phoneApi() = Retrofit.Builder().baseUrl("$HOME/api/mobile/v1/phone/")
    .client(OkHttpClient.Builder().followRedirects(false).followSslRedirects(false)
        .addInterceptor { chain ->
            chain.proceed(chain.request().newBuilder().header("Accept", "application/json").build())
        }
        .retryOnConnectionFailure(false).callTimeout(15, TimeUnit.SECONDS).build())
    .addConverterFactory(Json { ignoreUnknownKeys = true }.asConverterFactory("application/json".toMediaType()))
    .build().create(PhoneApi::class.java)

enum class LineFailure { AUTH, DISABLED, CONFIG, LIMIT, SERVICE, NETWORK, TLS, CLIENT }

internal fun lineFailure(status: Int) = when (status) {
    401, 422 -> LineFailure.AUTH
    403 -> LineFailure.DISABLED
    404, 409 -> LineFailure.CONFIG
    429 -> LineFailure.LIMIT
    else -> LineFailure.SERVICE
}

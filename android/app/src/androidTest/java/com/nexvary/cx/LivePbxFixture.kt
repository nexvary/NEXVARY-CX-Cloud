package com.nexvary.cx

import androidx.test.platform.app.InstrumentationRegistry
import com.jakewharton.retrofit2.converter.kotlinx.serialization.asConverterFactory
import com.nexvary.cx.data.PairingClient
import com.nexvary.cx.data.PairingException
import java.security.KeyStore
import java.security.cert.CertificateFactory
import java.util.Base64
import javax.net.ssl.SSLContext
import javax.net.ssl.TrustManagerFactory
import javax.net.ssl.X509TrustManager
import kotlinx.coroutines.runBlocking
import kotlinx.serialization.json.Json
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import org.junit.Assume.assumeTrue
import retrofit2.Retrofit

internal class LivePbxFixture {
    private val arguments = InstrumentationRegistry.getArguments()

    fun argument(key: String): String = requireNotNull(arguments.getString(key))

    inline fun <reified T : Any> pair(scope: String): T = pairedRetrofit(scope).create(T::class.java)

    val url: String get() = argument("pbxUrl")
    val json = Json { ignoreUnknownKeys = true }

    private val trust by lazy {
        assumeTrue("The isolated PBX is supplied by integration CI", arguments.containsKey("pbxUrl"))
        val certificate = CertificateFactory.getInstance("X.509").generateCertificate(
            Base64.getDecoder().decode(argument("pbxCertificate")).inputStream(),
        )
        val store = KeyStore.getInstance(KeyStore.getDefaultType()).apply {
            load(null)
            setCertificateEntry("ci-pbx", certificate)
        }
        val manager = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm()).apply {
            init(store)
        }.trustManagers.single() as X509TrustManager
        val tls = SSLContext.getInstance("TLS").apply { init(null, arrayOf(manager), null) }
        tls.socketFactory to manager
    }

    private fun trustedClient() = OkHttpClient.Builder().sslSocketFactory(trust.first, trust.second)

    fun pairingClient(): PairingClient = object : PairingClient(json) {
        override fun buildHttpClient() = trustedClient()
    }

    fun pairingToken(tokenArgument: String = "pbxPairingToken"): String =
        Base64.getDecoder().decode(argument(tokenArgument)).toString(Charsets.UTF_8)

    fun pairedRetrofit(scope: String, tokenArgument: String = "pbxPairingToken"): Retrofit {
        assumeTrue("The isolated PBX is supplied by integration CI", arguments.containsKey("pbxUrl"))
        val pairing = pairingClient()

        val token = pairingToken(tokenArgument)
        val paired = runBlocking {
            val result = pairing.exchange(url, token, "live-$scope-test")
            try {
                pairing.exchange(url, token, "live-$scope-replay")
                throw AssertionError("Pairing token was accepted twice")
            } catch (_: PairingException.TokenExpiredOrRejected) {
                // The actual server consumed the pairing token.
            }
            result
        }
        return retrofit { paired.token }
    }

    fun retrofit(token: () -> String?): Retrofit = Retrofit.Builder().baseUrl(url)
            .client(trustedClient().addInterceptor { chain ->
                chain.proceed(chain.request().newBuilder()
                    .apply { token()?.let { header("Authorization", "Bearer $it") } }
                    .header("Accept", "application/json").build())
            }.build())
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
}

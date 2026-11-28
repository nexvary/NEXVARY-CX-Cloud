package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextInput
import androidx.test.platform.app.InstrumentationRegistry
import com.jakewharton.retrofit2.converter.kotlinx.serialization.asConverterFactory
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.data.PairingClient
import com.nexvary.cx.data.PairingException
import com.nexvary.cx.ui.server.ExtensionsScreen
import com.nexvary.cx.ui.server.ExtensionsViewModel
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
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Rule
import org.junit.Test
import retrofit2.Retrofit

class LiveExtensionTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun pairsAndManagesAnExtensionOnTheIsolatedPbx() {
        val arguments = InstrumentationRegistry.getArguments()
        val url = arguments.getString("pbxUrl")
        assumeTrue("The isolated PBX is supplied by integration CI", url != null)
        requireNotNull(url)
        val certificate = CertificateFactory.getInstance("X.509").generateCertificate(
            Base64.getDecoder().decode(requireNotNull(arguments.getString("pbxCertificate"))).inputStream(),
        )
        val store = KeyStore.getInstance(KeyStore.getDefaultType()).apply {
            load(null)
            setCertificateEntry("ci-pbx", certificate)
        }
        val manager = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm()).apply {
            init(store)
        }.trustManagers.single() as X509TrustManager
        val tls = SSLContext.getInstance("TLS").apply { init(null, arrayOf(manager), null) }
        fun trustedClient() = OkHttpClient.Builder().sslSocketFactory(tls.socketFactory, manager)
        val json = Json { ignoreUnknownKeys = true }
        val pairing = object : PairingClient(json) {
            override fun buildHttpClient() = trustedClient()
        }

        val token = Base64.getDecoder().decode(requireNotNull(arguments.getString("pbxPairingToken")))
            .toString(Charsets.UTF_8)
        val paired = runBlocking {
            val result = pairing.exchange(url, token, "live-extensions-test")
            try {
                pairing.exchange(url, token, "live-extensions-replay")
                throw AssertionError("Pairing token was accepted twice")
            } catch (_: PairingException.TokenExpiredOrRejected) {
                // The actual server consumed the pairing token.
            }
            result
        }
        val api = Retrofit.Builder().baseUrl(url)
            .client(trustedClient().addInterceptor { chain ->
                chain.proceed(chain.request().newBuilder()
                    .header("Authorization", "Bearer ${paired.token}")
                    .header("Accept", "application/json").build())
            }.build())
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build().create(MobileApiService::class.java)

        val initial = runBlocking { api.extensions() }
        assertTrue(initial.canManage && initial.data.single().number == "7766" && initial.data.single().enabled)
        compose.setContent { ExtensionsScreen(onBack = {}, viewModel = ExtensionsViewModel(api)) }
        awaitLabel("Disable")
        compose.onNodeWithText("Disable").performClick()
        compose.onNodeWithTag("extension-confirm").performClick()
        awaitLabel("Disabled")
        compose.onNodeWithText("Enable").performClick()
        compose.onNode(hasSetTextAction()).performTextInput(requireNotNull(arguments.getString("pbxReplacement")))
        compose.onNodeWithTag("extension-confirm").performClick()
        awaitLabel("Enabled · not registered")
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }
}

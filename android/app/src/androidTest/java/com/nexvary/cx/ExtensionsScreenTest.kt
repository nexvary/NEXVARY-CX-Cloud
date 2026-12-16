package com.nexvary.cx

import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.test.assertCountEquals
import androidx.compose.ui.test.captureToImage
import androidx.compose.ui.test.onRoot
import androidx.compose.ui.graphics.asAndroidBitmap
import androidx.compose.ui.test.assertIsNotEnabled
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextReplacement
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.phone.*
import com.nexvary.cx.ui.theme.PhoneTheme
import com.nexvary.cx.data.CredentialStore
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.data.model.ExtensionChange
import com.nexvary.cx.data.model.ExtensionsResponse
import com.nexvary.cx.data.model.MobileExtension
import com.nexvary.cx.data.model.PairExchangeRequest
import com.nexvary.cx.ui.server.ExtensionsScreen
import com.nexvary.cx.ui.server.ExtensionsViewModel
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test
import retrofit2.Response
import com.nexvary.cx.sip.ReviewedLine
import com.nexvary.cx.sip.SipState
import kotlinx.coroutines.flow.MutableStateFlow
import okhttp3.ResponseBody.Companion.toResponseBody

class ExtensionsScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun extensionLoginSwitchesModesAndOpensFaxToolsWithoutNetwork() {
        val ctx = object : android.content.ContextWrapper(InstrumentationRegistry.getInstrumentation().targetContext) {
            override fun getApplicationContext(): android.content.Context = this
            override fun getSharedPreferences(name: String, mode: Int) = super.getSharedPreferences("test_calls_" + name, mode)
            override fun deleteSharedPreferences(name: String) = super.deleteSharedPreferences("test_calls_" + name)
        }
        var missingDirectory = false
        val previews = mutableListOf<com.nexvary.cx.phone.Target>()
        val invites = mutableListOf<Pair<String, ReviewedLine?>>()
        val api = object : PhoneApi {
            override suspend fun identities(auth: String) = com.nexvary.cx.phone.IdentityOptions(listOf(IdentityOption("synthetic","Lab","+12025550123","company")), "optional", false)
            override suspend fun calls(auth: String, page: Int) = com.nexvary.cx.phone.CallPage(emptyList(), false)
            override suspend fun login(login: Login): Grant {
                check(login.number in setOf("109", "110"))
                return Grant("line" + login.number, "a".repeat(64), "synthetic.pbx",
                    if (login.number == "109") "Support" else "Reception", System.currentTimeMillis() / 1000 + 600, 6091)
            }
            override suspend fun logout(auth: String) = Unit
            override suspend fun directory(auth: String): Directory {
                if (missingDirectory) throw retrofit2.HttpException(Response.error<Unit>(404, "".toResponseBody()))
                return Directory(listOf(Line("line110", "110", "Reception", true)))
            }
            override suspend fun preview(auth: String, target: com.nexvary.cx.phone.Target): Response<Preview> {
                previews += target
                val id = previews.size.toString().padStart(32, '0')
                val headers = okhttp3.Headers.Builder().add("X-Request-ID", id)
                if (previews.size == 1) {
                    val raw = okhttp3.Response.Builder().protocol(okhttp3.Protocol.HTTP_1_1)
                        .request(okhttp3.Request.Builder().url("https://synthetic.invalid/preview").build())
                        .headers(headers.add("X-Preview-Error", "destination_unmatched").build())
                        .code(404).message("Not Found").build()
                    return Response.error("".toResponseBody(), raw)
                }
                val route = if (previews.size == 2) "old" else "current"
                return Response.success(Preview(target.number, "Lab gateway", "gateway",
                    target.number.removePrefix("+"), route, "0.040000 USD"), headers.build())
            }
            override suspend fun history(auth: String, peer: String, before: Long?) = error("Unexpected chat")
            override suspend fun send(auth: String, peer: String, draft: Draft) = error("Unexpected send")
            override suspend fun photo(auth: String, id: Long) = error("Unexpected download")
        }
        // Test context uses a dedicated file, isolated from real phone lines.
        ctx.deleteSharedPreferences("cx_phone_lines")
        try {
            var configuredPort = 0
            val engine = object : com.nexvary.cx.sip.SipEngine by IdleSipEngine {
                override val state = MutableStateFlow(SipState())
                override fun configure(config: com.nexvary.cx.sip.SipConfig) {
                    configuredPort = config.port
                    state.value = SipState(extension = config.extension, registered = true)
                }
                override fun reset() { state.value = SipState() }
                override fun callPeer(number: String, video: Boolean, privateId: Boolean, line: ReviewedLine?) {
                    invites += number to line
                }
            }
            val model = PhoneModel(ctx, engine, CredentialStore(ctx), api)
            compose.setContent {
                CompositionLocalProvider(Arabic provides false) {
                    PhoneTheme(1) { PhoneShell(model, 1, {}, "en", {}) {} }
                }
            }
            compose.onAllNodes(hasSetTextAction()).assertCountEquals(2)
            compose.onAllNodes(hasSetTextAction())[0].performTextReplacement("١٠٩")
            compose.onAllNodes(hasSetTextAction())[1].performTextReplacement(java.util.UUID.randomUUID().toString())
            compose.onNodeWithText("Sign in").performScrollTo().performClick()
            compose.waitUntil(10000) { model.active != null }
            compose.runOnIdle { kotlinx.coroutines.runBlocking { model.refresh(checkNotNull(model.active)) } }
            compose.runOnIdle { assertEquals(6091, configuredPort) }
            compose.onNodeWithText("Calls").performClick()
            compose.onNodeWithText("History").assertIsDisplayed()
            compose.onNodeWithText("Caller ID · Gateway setting").performClick()
            compose.onNodeWithText("Company").performClick()
            compose.onNodeWithText("Caller ID · Company").assertIsDisplayed()
            java.io.File(ctx.cacheDir,"identity-picker.png").outputStream().use {
                compose.onRoot().captureToImage().asAndroidBitmap().compress(android.graphics.Bitmap.CompressFormat.PNG,100,it)
            }
            compose.onNodeWithTag("privacy-choice").performScrollTo().performClick()
            compose.onNodeWithTag("privacy-status").performScrollTo().assertIsDisplayed()
            java.io.File(ctx.cacheDir,"privacy-selector.png").outputStream().use {
                compose.onRoot().captureToImage().asAndroidBitmap().compress(android.graphics.Bitmap.CompressFormat.PNG,100,it)
            }
            compose.onNodeWithTag("privacy-choice").performScrollTo().performClick()
            compose.onNodeWithText("Caller ID · Company").performClick()
            compose.onNodeWithText("Gateway setting").performClick()
            compose.onNodeWithText("Contacts").performClick()
            compose.onNodeWithText("Reception").assertIsDisplayed()
            compose.onNodeWithText("Keypad").performClick()
            compose.onNode(hasSetTextAction()).performTextReplacement("+١٢٠٢٥٥٥٠١٢٣")
            compose.onNodeWithText("+12025550123").assertExists()
            compose.onNode(hasSetTextAction()).performTextReplacement("+12025550123,+12025550124")
            compose.onNodeWithText("+12025550123").assertDoesNotExist()
            compose.onNodeWithText("Invalid input.", substring = true).assertExists()
            compose.onNodeWithTag("review-call").assertIsNotEnabled()
            compose.onNode(hasSetTextAction()).performTextReplacement("+١٢٠٢٥٥٥٠١٢٣")
            compose.runOnIdle {
                val selected = checkNotNull(model.active)
                missingDirectory = true
                kotlinx.coroutines.runBlocking { model.refresh(selected) }
                assertEquals(selected, model.active)
                assertEquals(true, engine.state.value.registered)
                assertEquals(false, model.reachable)
                missingDirectory = false
                kotlinx.coroutines.runBlocking { model.refresh(selected) }
            }
            if (android.os.Build.VERSION.SDK_INT >= 28) {
                InstrumentationRegistry.getInstrumentation().uiAutomation.grantRuntimePermission(
                    ctx.packageName, android.Manifest.permission.RECORD_AUDIO)
                fun review() {
                    compose.onNodeWithTag("review-call").performScrollTo().performClick()
                    compose.waitForIdle()
                }
                review()
                compose.onNodeWithText("HTTP 404", substring = true).assertExists()
                compose.onNodeWithText("1".padStart(32, '0'), substring = true).assertExists()
                compose.onNodeWithText("Close").performClick()
                review()
                compose.onNodeWithText("Lab gateway", substring = true).assertExists()
                compose.onNodeWithText("0.040000 USD", substring = true).assertExists()
                compose.onNodeWithText("Call").performClick()
                compose.onNodeWithText("Route or price changed", substring = true).assertExists()
                compose.onNodeWithText("Close").performClick()
                compose.runOnIdle { assertEquals(0, invites.size) }
                review()
                compose.onNodeWithText("Call").performClick()
                compose.runOnIdle {
                    assertEquals(5, previews.size)
                    assertEquals(setOf(com.nexvary.cx.phone.Target("+12025550123", "external", true)), previews.toSet())
                    assertEquals("12025550123", invites.single().first)
                    assertEquals(ReviewedLine("109", "synthetic.pbx", "5".padStart(32, '0')), invites.single().second)
                    assertEquals(true, engine.state.value.registered)
                }
            }
            compose.runOnIdle { model.login("110", java.util.UUID.randomUUID().toString()) {} }
            compose.waitUntil(10000) { model.active?.number == "110" }
            compose.onNodeWithText("From  110 · Reception").performClick()
            compose.onNodeWithText("109 · Support").performClick()
            compose.runOnIdle {
                assertEquals("109", model.active?.number)
                model.remove(model.accounts.last())
            }
            compose.onNodeWithText("Fax").performClick()
            compose.onNodeWithText("Inbox").assertIsDisplayed()
            compose.onNodeWithText("Send fax").assertIsDisplayed()
            compose.onNodeWithText("Settings").performClick()
            compose.onNodeWithText("Language").assertIsDisplayed()
            compose.onNodeWithText("Sign out").performScrollTo().performClick()
            compose.runOnIdle { assertEquals(null, model.active) }
        } finally {
            ctx.deleteSharedPreferences("cx_phone_lines")
        }
    }

    @Test
    fun administratorCanEnableRotateAndDisableAnExtension() {
        val api = InMemoryExtensionsApi(canManage = true)
        compose.setContent { ExtensionsScreen(onBack = {}, viewModel = ExtensionsViewModel(api)) }

        compose.onNodeWithText("Disabled").assertIsDisplayed()
        compose.onNodeWithText("Enable").performClick()
        compose.onNode(hasSetTextAction()).performTextInput("synthetic-enable-password")
        compose.onNodeWithTag("extension-confirm").performClick()
        compose.onNodeWithText("Enabled · not registered").assertIsDisplayed()
        assertEquals(ExtensionChange(true, "synthetic-enable-password"), api.lastChange)

        compose.onNodeWithText("Change SIP password").performClick()
        compose.onNode(hasSetTextAction()).performTextInput("synthetic-rotated-password")
        compose.onNodeWithTag("extension-confirm").performClick()
        assertEquals(ExtensionChange(true, "synthetic-rotated-password"), api.lastChange)

        compose.onNodeWithText("Disable").performClick()
        compose.onNodeWithTag("extension-confirm").performClick()
        compose.onNodeWithText("Disabled").assertIsDisplayed()
        assertEquals(ExtensionChange(false), api.lastChange)
    }

    @Test
    fun ordinaryPairingShowsExtensionStatusWithoutWriteControls() {
        val api = InMemoryExtensionsApi(canManage = false)
        compose.setContent { ExtensionsScreen(onBack = {}, viewModel = ExtensionsViewModel(api)) }

        compose.onNodeWithText("Disabled").assertIsDisplayed()
        compose.onNodeWithText("Enable").assertDoesNotExist()
    }

    private class InMemoryExtensionsApi(private val canManage: Boolean) : MobileApiService {
        private var extension = MobileExtension("test-extension", "1001", null, false, false)
        var lastChange: ExtensionChange? = null
            private set

        override suspend fun extensions() = ExtensionsResponse(listOf(extension), canManage)

        override suspend fun updateExtension(id: String, change: ExtensionChange): Response<Unit> {
            check(canManage && id == extension.id)
            lastChange = change
            extension = extension.copy(enabled = change.enabled)
            return Response.success(Unit)
        }

        override suspend fun serverStatus() = error("Not used in extension screen tests")

        override suspend fun updateExtensionRouting(id: String, change: com.nexvary.cx.data.model.ExtensionRouting) =
            error("Not used in extension lifecycle tests")

        override suspend fun exchangePairingToken(request: PairExchangeRequest) =
            error("Not used in extension screen tests")
    }
}

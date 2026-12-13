package com.nexvary.cx

import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.test.assertCountEquals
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

class ExtensionsScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun extensionLoginSwitchesModesAndOpensFaxToolsWithoutNetwork() {
        val ctx = object : android.content.ContextWrapper(InstrumentationRegistry.getInstrumentation().targetContext) {
            override fun getApplicationContext(): android.content.Context = this
            override fun getSharedPreferences(name: String, mode: Int) = super.getSharedPreferences("test_calls_" + name, mode)
            override fun deleteSharedPreferences(name: String) = super.deleteSharedPreferences("test_calls_" + name)
        }
        val api = object : PhoneApi {
            override suspend fun login(login: Login): Grant {
                check(login.number in setOf("109", "110"))
                return Grant("line" + login.number, "a".repeat(64), "synthetic.pbx",
                    if (login.number == "109") "Support" else "Reception", System.currentTimeMillis() / 1000 + 600, 6091)
            }
            override suspend fun logout(auth: String) = Unit
            override suspend fun directory(auth: String) = Directory(listOf(Line("line110", "110", "Reception", true)))
            override suspend fun preview(auth: String, target: com.nexvary.cx.phone.Target) = error("Unexpected call")
            override suspend fun history(auth: String, peer: String, before: Long?) = error("Unexpected chat")
            override suspend fun send(auth: String, peer: String, draft: Draft) = error("Unexpected send")
            override suspend fun photo(auth: String, id: Long) = error("Unexpected download")
        }
        // Test context uses a dedicated file, isolated from real phone lines.
        ctx.deleteSharedPreferences("cx_phone_lines")
        try {
            var configuredPort = 0
            val engine = object : com.nexvary.cx.sip.SipEngine by IdleSipEngine {
                override fun configure(config: com.nexvary.cx.sip.SipConfig) { configuredPort = config.port }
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
            compose.onNodeWithText("Internal").assertIsDisplayed()
            compose.onNodeWithText("Reception").assertIsDisplayed()
            compose.onNodeWithText("External").performClick()
            compose.onNode(hasSetTextAction()).performTextReplacement("+١٢٠٢٥٥٥٠١٢٣")
            compose.onNodeWithText("+12025550123").assertExists()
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

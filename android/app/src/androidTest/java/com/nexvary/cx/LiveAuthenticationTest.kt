package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextReplacement
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.data.CredentialStore
import com.nexvary.cx.data.DeviceApiService
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.sip.SipConfig
import com.nexvary.cx.sip.SipEngine
import com.nexvary.cx.sip.SipState
import com.nexvary.cx.ui.server.DeviceInventoryDialog
import com.nexvary.cx.ui.server.DeviceInventoryViewModel
import com.nexvary.cx.ui.server.ServerScreen
import com.nexvary.cx.ui.server.ServerUiState
import com.nexvary.cx.ui.server.ServerViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.runBlocking
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import retrofit2.HttpException
import java.util.concurrent.atomic.AtomicBoolean

class LiveAuthenticationTest {
    @get:Rule val compose = createComposeRule()
    private val lab = LivePbxFixture()
    private val context = InstrumentationRegistry.getInstrumentation().targetContext
    private val store by lazy { CredentialStore(context) }
    private val api by lazy { lab.retrofit { store.credentials.value?.deviceToken }.create(MobileApiService::class.java) }
    private lateinit var viewModel: ServerViewModel

    @Test
    fun enrollManagedDevice() {
        showServer()
        pairCurrentGrant()
        assertTrue(runBlocking { api.serverStatus().capabilities.deviceManagement })
    }

    @Test
    fun recoverRevokedManagedDevice() {
        val old = checkNotNull(store.credentials.value).deviceToken
        showServer()
        val failure = runBlocking { runCatching { api.serverStatus() }.exceptionOrNull() }
        assertEquals(401, (failure as? HttpException)?.code())
        compose.waitUntil(20_000) { viewModel.serverState.value is ServerUiState.RePairRequired }
        compose.onNodeWithText(context.getString(R.string.devices_repair_required)).assertExists()
        pairCurrentGrant()
        assertTrue(store.credentials.value?.deviceToken != old)
        val restored = runBlocking { api.serverStatus() }
        assertTrue(restored.capabilities.deviceManagement)
    }

    @Test
    fun enrollFromPairingScreen() {
        val before = store.credentials.value?.deviceToken
        showServer()
        compose.onNodeWithText("ربط عبر QR").performScrollTo().performClick()
        compose.onNodeWithText("Paste manually", substring = true).performClick()
        compose.onNode(hasSetTextAction()).performTextReplacement(pairingPayload())
        compose.onNodeWithText("ربط", substring = false).performClick()
        compose.waitUntil(20_000) { store.credentials.value?.deviceToken != before &&
            viewModel.serverState.value is ServerUiState.Success }
        val capabilities = runBlocking { api.serverStatus().capabilities }
        assertTrue(capabilities.deviceManagement && !capabilities.organizationManagement && !capabilities.ringGroupManagement)
    }

    @Test
    fun revokeCurrentDeviceFromInventory() {
        val devices = lab.retrofit { store.credentials.value?.deviceToken }.create(DeviceApiService::class.java)
        val before = runBlocking { devices.devices().data }
        assertTrue("The newest enrolled device is current", before.firstOrNull()?.current == true)
        assertEquals("NEXVARY CX Android", before.first().label)
        val accessChanged = AtomicBoolean(false)
        val inventory = DeviceInventoryViewModel(devices)
        compose.setContent {
            DeviceInventoryDialog(onClose = {}, onAccessChanged = { accessChanged.set(true) }, viewModel = inventory)
        }
        val current = context.getString(R.string.devices_current)
        compose.waitUntil(20_000) { compose.onAllNodesWithText(current).fetchSemanticsNodes().size == 1 }
        compose.onNodeWithText("NEXVARY CX Android").assertExists()
        // The server orders the inventory by descending creation time and token ID.
        compose.onAllNodesWithText(context.getString(R.string.devices_revoke), substring = false)[0].performClick()
        compose.onNodeWithText(context.getString(R.string.devices_confirm_revoke)).performClick()
        compose.waitUntil(20_000) { accessChanged.get() }
        val failure = runBlocking { runCatching { api.serverStatus() }.exceptionOrNull() }
        assertEquals(401, (failure as? HttpException)?.code())
    }

    private fun showServer() {
        assertTrue(store.isStorageAvailable)
        InstrumentationRegistry.getInstrumentation().runOnMainSync {
            viewModel = ServerViewModel(api, store, IdleSipEngine, lab.pairingClient(), lab.json)
        }
        compose.setContent { ServerScreen(onBack = {}, onExtensions = {}, onGateways = {}, viewModel = viewModel) }
        compose.waitForIdle()
    }

    private fun pairingPayload() = buildJsonObject {
        put("pairing_token", lab.pairingToken())
        put("server_url", lab.url)
    }.toString()

    private fun pairCurrentGrant() {
        val payload = pairingPayload()
        compose.runOnIdle { viewModel.pair(payload) }
        compose.waitUntil(20_000) { viewModel.serverState.value is ServerUiState.Success }
    }
}

private object IdleSipEngine : SipEngine {
    override val state = MutableStateFlow(SipState())
    override fun configure(config: SipConfig) = Unit
    override fun reset() = Unit
    override fun makeCall(number: String, hideNumber: Boolean) = Unit
    override fun answer() = Unit
    override fun hangUp() = Unit
    override fun mute(muted: Boolean) = Unit
    override fun setSpeaker(enabled: Boolean) = Unit
}

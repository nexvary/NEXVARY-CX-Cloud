package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextReplacement
import com.nexvary.cx.data.GatewayApiService
import com.nexvary.cx.data.GatewaySettings
import com.nexvary.cx.ui.server.GatewaysScreen
import com.nexvary.cx.ui.server.GatewaysViewModel
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withContext
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test
import retrofit2.HttpException

class LiveGatewayTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun editsAndManagesATenantGatewayOnTheIsolatedPbx() {
        val lab = LivePbxFixture()
        val api = lab.pair<GatewayApiService>("trunks")
        val foreignGateway = lab.argument("pbxForeignGateway")
        val gateway = runBlocking {
            val listed = api.gateways(1).data.single()
            val denied = runCatching { api.health(foreignGateway) }.exceptionOrNull()
            assertEquals(404, (denied as? HttpException)?.code() ?: 0)
            listed
        }
        assertEquals("Android lab gateway", gateway.name)

        // Resume live Retrofit responses on the main looper before publishing Compose snapshots.
        val uiApi = object : GatewayApiService {
            override suspend fun identityRegister() = error("unexpected identity read")
            override suspend fun suspendIdentity(change:com.nexvary.cx.data.IdentitySuspension) = error("unexpected identity write")
            override suspend fun gateways(page: Int) =
                withContext(Dispatchers.Main.immediate) { api.gateways(page) }

            override suspend fun create(settings: GatewaySettings) =
                withContext(Dispatchers.Main.immediate) { api.create(settings) }

            override suspend fun update(id: String, settings: GatewaySettings) =
                withContext(Dispatchers.Main.immediate) { api.update(id, settings) }

            override suspend fun delete(id: String) =
                withContext(Dispatchers.Main.immediate) { api.delete(id) }

            override suspend fun health(id: String) =
                withContext(Dispatchers.Main.immediate) { api.health(id) }

            override suspend fun activate(id: String) =
                withContext(Dispatchers.Main.immediate) { api.activate(id) }

            override suspend fun deactivate(id: String) =
                withContext(Dispatchers.Main.immediate) { api.deactivate(id) }
        }
        val viewModel = GatewaysViewModel(uiApi)
        compose.setContent { GatewaysScreen(onBack = {}, viewModel = viewModel) }
        awaitLabel(gateway.name)
        compose.onNodeWithText("Edit").performClick()
        compose.onNode(hasSetTextAction() and hasText("SIP port")).performTextReplacement("5099")
        compose.onNodeWithText("Save").performClick()
        awaitLabel("127.0.0.1:5099 · UDP")

        confirm("Enable")
        awaitLabel("Sofia status: NOREG")
        awaitLabel("Enabled")
        assertEquals("NOREG", runBlocking { api.health(gateway.id).status })
        confirm("Disable")
        awaitLabel("Sofia status: DISABLED")
        awaitLabel("Disabled")
        confirm("Enable")
        awaitLabel("Sofia status: NOREG")
        awaitLabel("Enabled")
        confirm("Delete")
        awaitLabel("No gateways configured")
        assertEquals(0, runBlocking { api.gateways(1).data.size })
    }

    private fun confirm(action: String) {
        compose.onNodeWithText(action).performClick()
        compose.onNodeWithText("Confirm").performClick()
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }
}

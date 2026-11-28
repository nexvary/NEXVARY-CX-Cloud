package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.nexvary.cx.data.Gateway
import com.nexvary.cx.data.GatewayApiService
import com.nexvary.cx.data.GatewayPage
import com.nexvary.cx.data.GatewaySettings
import com.nexvary.cx.data.GatewayStatus
import com.nexvary.cx.ui.server.GatewaysScreen
import com.nexvary.cx.ui.server.GatewaysViewModel
import org.junit.Rule
import org.junit.Test
import retrofit2.Response

class GatewaysScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun confirmsActivationDeactivationAndDeletion() {
        compose.setContent { GatewaysScreen(onBack = {}, viewModel = GatewaysViewModel(GatewayFixture())) }

        awaitLabel("Lab gateway")
        confirm("Enable")
        awaitLabel("Sofia status: NOREG")
        confirm("Disable")
        awaitLabel("Sofia status: DISABLED")
        confirm("Delete")
        awaitLabel("No gateways configured")
    }

    private fun confirm(action: String) {
        compose.onNodeWithText(action).performClick()
        compose.onNodeWithText("Confirm").performClick()
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class GatewayFixture : GatewayApiService {
        private var gateway: Gateway? = Gateway("test-gateway", false, "Lab gateway", "lab.example.invalid")

        override suspend fun gateways(page: Int) = GatewayPage(listOfNotNull(gateway), 1)
        override suspend fun create(settings: GatewaySettings) = error("Not used in lifecycle test")
        override suspend fun update(id: String, settings: GatewaySettings) = error("Not used in lifecycle test")
        override suspend fun delete(id: String): Response<Unit> {
            gateway = null
            return Response.success(Unit)
        }
        override suspend fun health(id: String) = GatewayStatus(if (gateway?.enabled == true) "NOREG" else "DISABLED")
        override suspend fun activate(id: String): GatewayStatus {
            gateway = requireNotNull(gateway).copy(enabled = true)
            return GatewayStatus("NOREG")
        }
        override suspend fun deactivate(id: String): GatewayStatus {
            gateway = requireNotNull(gateway).copy(enabled = false)
            return GatewayStatus("DISABLED", removed = true)
        }
    }
}

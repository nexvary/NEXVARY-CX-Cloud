package com.nexvary.cx

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.width
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.semantics.SemanticsProperties
import androidx.compose.ui.test.SemanticsMatcher
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import com.nexvary.cx.data.Gateway
import com.nexvary.cx.data.GatewayApiService
import com.nexvary.cx.data.GatewayPage
import com.nexvary.cx.data.GatewaySettings
import com.nexvary.cx.data.GatewayStatus
import com.nexvary.cx.ui.server.GatewaysScreen
import com.nexvary.cx.ui.server.GatewaysViewModel
import org.junit.Rule
import org.junit.Test
import okhttp3.ResponseBody.Companion.toResponseBody
import retrofit2.HttpException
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

    @Test
    fun populatedGatewayRemainsOperableInNarrowRtlAndClearsOnDeniedRefresh() {
        val api = GatewayFixture()
        val model = GatewaysViewModel(api)
        compose.setContent {
            val density = LocalDensity.current.density
            CompositionLocalProvider(
                LocalLayoutDirection provides LayoutDirection.Rtl,
                LocalDensity provides Density(density, fontScale = 1.45f),
            ) {
                Box(Modifier.width(280.dp)) { GatewaysScreen(onBack = {}, viewModel = model) }
            }
        }

        awaitLabel("Lab gateway")
        compose.onNode(SemanticsMatcher.keyIsDefined(SemanticsProperties.Heading)).assertIsDisplayed()
        compose.onNodeWithText("Edit").assertIsDisplayed()
        compose.runOnIdle { api.denyList = true }
        compose.onNodeWithText("Refresh").performClick()
        compose.waitUntil(10_000) { compose.onAllNodes(hasText("Lab gateway")).fetchSemanticsNodes().isEmpty() }
        compose.onNodeWithText("No gateways configured").assertDoesNotExist()
        compose.runOnIdle { api.denyList = false }
        compose.onNodeWithText("Refresh").performClick()
        awaitLabel("Lab gateway")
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
        var denyList = false

        override suspend fun gateways(page: Int): GatewayPage {
            if (denyList) throw HttpException(Response.error<Unit>(403, "".toResponseBody()))
            return GatewayPage(listOfNotNull(gateway), 1)
        }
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

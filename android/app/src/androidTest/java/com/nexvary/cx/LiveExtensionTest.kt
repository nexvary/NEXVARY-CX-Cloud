package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.data.model.ExtensionChange
import com.nexvary.cx.data.model.ExtensionRouting
import com.nexvary.cx.ui.server.ExtensionsScreen
import com.nexvary.cx.ui.server.ExtensionsViewModel
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withContext
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class LiveExtensionTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun pairsAndManagesAnExtensionOnTheIsolatedPbx() {
        val lab = LivePbxFixture()
        val api = lab.pair<MobileApiService>("extensions")

        val initial = runBlocking { api.extensions() }
        assertTrue(initial.canManage && initial.canManageRouting && initial.data.single { it.number == "7766" }.enabled)

        // Return live Retrofit responses on the main looper before Compose's test
        // continuation interceptor publishes the snapshot and starts lazy layout.
        val uiApi = object : MobileApiService by api {
            override suspend fun extensions() = withContext(Dispatchers.Main.immediate) {
                api.extensions()
            }

            override suspend fun updateExtension(id: String, change: ExtensionChange) =
                withContext(Dispatchers.Main.immediate) { api.updateExtension(id, change) }

            override suspend fun updateExtensionRouting(id: String, change: ExtensionRouting) =
                withContext(Dispatchers.Main.immediate) { api.updateExtensionRouting(id, change) }
        }
        val viewModel = ExtensionsViewModel(uiApi)
        compose.setContent { ExtensionsScreen(onBack = {}, viewModel = viewModel) }
        awaitLabel("Disable", count = 2)
        compose.onNodeWithTag("extension-state-7766").performClick()
        compose.onNodeWithTag("extension-confirm").performClick()
        awaitLabel("Disabled")
        compose.onNodeWithText("Enable").performClick()
        compose.onNode(hasSetTextAction()).performTextInput(lab.argument("pbxReplacement"))
        compose.onNodeWithTag("extension-confirm").performClick()
        awaitLabel("Enabled · not registered", count = 2)
        compose.onNodeWithTag("extension-routing-7766").performClick()
        compose.onNodeWithTag("extension-forward-enable").performClick()
        compose.onNodeWithTag("extension-forward-destination").performTextInput("7767")
        compose.onNodeWithTag("extension-follow-me").performTextInput("7767")
        compose.onNodeWithTag("extension-routing-save").performClick()
        awaitLabel("Forwarding to 7767")
        val configured = runBlocking { api.extensions() }.data.single { it.number == "7766" }
        assertTrue(configured.forwardEnabled && configured.forwardDestination == "7767" && configured.followMeDestinations == listOf("7767"))
    }

    private fun awaitLabel(label: String, count: Int = 1) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == count }
    }
}

package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.ui.server.ExtensionsScreen
import com.nexvary.cx.ui.server.ExtensionsViewModel
import kotlinx.coroutines.runBlocking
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
        assertTrue(initial.canManage && initial.data.single().number == "7766" && initial.data.single().enabled)
        compose.setContent { ExtensionsScreen(onBack = {}, viewModel = ExtensionsViewModel(api)) }
        awaitLabel("Disable")
        compose.onNodeWithText("Disable").performClick()
        compose.onNodeWithTag("extension-confirm").performClick()
        awaitLabel("Disabled")
        compose.onNodeWithText("Enable").performClick()
        compose.onNode(hasSetTextAction()).performTextInput(lab.argument("pbxReplacement"))
        compose.onNodeWithTag("extension-confirm").performClick()
        awaitLabel("Enabled · not registered")
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }
}

package com.nexvary.cx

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

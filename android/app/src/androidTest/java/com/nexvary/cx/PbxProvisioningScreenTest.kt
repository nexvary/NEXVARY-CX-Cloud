package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.nexvary.cx.data.PhoneProvision
import com.nexvary.cx.data.PhoneProvisionApiService
import com.nexvary.cx.data.PhoneProvisionEnabled
import com.nexvary.cx.data.PhoneProvisionLink
import com.nexvary.cx.data.PhoneProvisionPage
import com.nexvary.cx.data.PhoneProvisionSettings
import com.nexvary.cx.data.ProvisionExtension
import com.nexvary.cx.data.SipListener
import com.nexvary.cx.data.SipListenerPage
import com.nexvary.cx.data.SipListenerSettings
import com.nexvary.cx.data.SipListenerStatus
import com.nexvary.cx.data.SipProfileApiService
import com.nexvary.cx.ui.server.PhoneProvisionViewModel
import com.nexvary.cx.ui.server.PhoneProvisioningScreen
import com.nexvary.cx.ui.server.SipProfilesScreen
import com.nexvary.cx.ui.server.SipProfilesViewModel
import org.junit.Rule
import org.junit.Test

class PbxProvisioningScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun displaysSavedProfileAndChecksObservedListenerBeforeRecoveringIt() {
        val model = SipProfilesViewModel(SipFixture())
        compose.setContent { SipProfilesScreen(onBack = {}, viewModel = model) }
        awaitLabel("Synthetic listener")
        awaitLabel("Saved as enabled")
        compose.onNodeWithText("Check listener").performClick()
        awaitLabel("Listener is down")
        compose.onNodeWithText("Activate").performClick()
        awaitLabel("Listener running")
    }

    @Test
    fun displaysReplacementProvisioningLinkAfterConfirmation() {
        val model = PhoneProvisionViewModel(ProvisionFixture())
        compose.setContent { PhoneProvisioningScreen(onBack = {}, viewModel = model) }
        awaitLabel("5718")
        compose.onNodeWithText("Regenerate download link").performClick()
        compose.onNodeWithText("Confirm").performClick()
        awaitLabel("Provisioning link")
        awaitLabel("https://pbx.example.test/provision/synthetic-link")
        compose.onNodeWithText("Cancel").performClick()
        compose.onNodeWithText("Provisioning link").assertDoesNotExist()
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class SipFixture : SipProfileApiService {
        private var running = false
        private val listener = SipListener("listener", "Synthetic listener", "internal", enabled = true, sipPort = 15678)
        override suspend fun profiles(page: Int) = SipListenerPage(listOf(listener), 1)
        override suspend fun create(settings: SipListenerSettings) = listener
        override suspend fun update(id: String, settings: SipListenerSettings) = listener
        override suspend fun status(id: String) = SipListenerStatus(running, if (running) "running" else "not_loaded", if (running) true else null)
        override suspend fun activate(id: String) { running = true }
        override suspend fun deactivate(id: String) { running = false }
        override suspend fun delete(id: String) = Unit
    }

    private class ProvisionFixture : PhoneProvisionApiService {
        private val extension = ProvisionExtension("extension", "5718")
        private val phone = PhoneProvision("phone", "generic", extensionId = extension.id, extension = extension, enabled = true)
        private val link = PhoneProvisionLink("https://pbx.example.test/provision/synthetic-link")
        override suspend fun provisions(page: Int) = PhoneProvisionPage(listOf(phone), 1, listOf(extension), listOf("generic"))
        override suspend fun create(settings: PhoneProvisionSettings) = link
        override suspend fun update(id: String, settings: PhoneProvisionSettings) = phone
        override suspend fun setEnabled(id: String, change: PhoneProvisionEnabled) = phone.copy(enabled = change.enabled)
        override suspend fun rotateLink(id: String) = link
        override suspend fun delete(id: String) = Unit
    }
}

package com.nexvary.cx

import android.os.SystemClock
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.compose.runtime.setValue
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.isEnabled
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextReplacement
import com.nexvary.cx.data.SipListenerSettings
import com.nexvary.cx.data.SipProfileApiService
import com.nexvary.cx.ui.server.SipProfilesScreen
import com.nexvary.cx.ui.server.SipProfilesViewModel
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withContext
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class LiveSipProfilesTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun activatesEditsAndReopensTwoTenantProfiles() {
        val fixture = LivePbxFixture()
        val clients = listOf("pbxPairingToken", "pbxSecondPairingToken").map {
            fixture.pairedRetrofit("sip-profiles", it).create(SipProfileApiService::class.java)
        }
        var selected by mutableStateOf(0)
        var opened by mutableStateOf<String?>(null)
        compose.setContent {
            if (opened != null) key(selected) {
                val model = viewModel<SipProfilesViewModel>(key = "$opened:$selected") { SipProfilesViewModel(onMain(clients[selected])) }
                SipProfilesScreen(onBack = { opened = null }, viewModel = model)
            } else {
                TextButton(onClick = { opened = java.util.UUID.randomUUID().toString() }) { Text("Open SIP profiles") }
            }
        }

        clients.forEachIndexed { index, api ->
            compose.runOnIdle { selected = index }
            click("Open SIP profiles")
            awaitText("No SIP profiles configured.")
            if (index == 0) {
                create("Android SIP lifecycle", 15671)
                click("Deactivate")
                awaitText("Saved as disabled")
                awaitText("Listener is down")
                click("Delete")
                click("Confirm")
                awaitText("No SIP profiles configured.")
            }
            val initialPort = if (index == 0) 15672 else 15682
            create("Android SIP acceptance", initialPort)
            val expectedPort = if (index == 0) 15673 else initialPort
            if (index == 0) {
                click("Edit")
                field("SIP port").performTextReplacement(expectedPort.toString())
                click("Save")
                compose.waitUntil(20_000) {
                    compose.onAllNodes(hasText("Save")).fetchSemanticsNodes().isEmpty()
                }
                click("Check listener")
                awaitText("Listener running")
            }
            click("Back")
            click("Open SIP profiles")
            awaitText("Saved as enabled")
            click("Edit")
            compose.onNode(hasSetTextAction() and hasText(expectedPort.toString())).assertExists()
            compose.onNode(hasSetTextAction() and hasText("PCMU")).assertExists()
            click("Cancel")
            click("Check listener")
            awaitText("Listener running")

            val profile = runBlocking { api.profiles(1).data.single() }
            assertEquals("Android SIP acceptance", profile.name)
            assertEquals("internal", profile.type)
            assertTrue(profile.sipPort == expectedPort)
            assertEquals(listOf("PCMU"), profile.codecs)
            assertTrue(profile.enabled)
            assertEquals(true, runBlocking { api.status(profile.id).listenerMatches })
            click("Back")
        }
    }

    private fun create(name: String, port: Int) {
        click("Create SIP profile")
        field("Name").performTextReplacement(name)
        field("SIP port").performTextReplacement(port.toString())
        field("Codecs separated by commas").performTextReplacement("PCMU")
        click("Save")
        awaitText("Saved as disabled")
        click("Activate")
        awaitText("Saved as enabled")
        awaitText("Listener running")
        // Sofia delays stopping or restarting a just-started listener.
        SystemClock.sleep(11_000)
    }

    private fun field(label: String) = compose.onNode(hasSetTextAction() and hasText(label)).performScrollTo()

    private fun click(label: String) {
        val ready = hasText(label) and isEnabled()
        compose.waitUntil(20_000) { compose.onAllNodes(ready).fetchSemanticsNodes().size == 1 }
        compose.onNode(ready).performClick()
    }

    private fun awaitText(label: String) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    // Keep Retrofit continuations on the Android main looper for the test's recomposer.
    private fun onMain(api: SipProfileApiService) = object : SipProfileApiService {
        override suspend fun profiles(page: Int) = withContext(Dispatchers.Main.immediate) { api.profiles(page) }
        override suspend fun create(settings: SipListenerSettings) = withContext(Dispatchers.Main.immediate) { api.create(settings) }
        override suspend fun update(id: String, settings: SipListenerSettings) =
            withContext(Dispatchers.Main.immediate) { api.update(id, settings) }
        override suspend fun status(id: String) = withContext(Dispatchers.Main.immediate) { api.status(id) }
        override suspend fun activate(id: String) = withContext(Dispatchers.Main.immediate) { api.activate(id) }
        override suspend fun deactivate(id: String) = withContext(Dispatchers.Main.immediate) { api.deactivate(id) }
        override suspend fun delete(id: String) = withContext(Dispatchers.Main.immediate) { api.delete(id) }
    }
}

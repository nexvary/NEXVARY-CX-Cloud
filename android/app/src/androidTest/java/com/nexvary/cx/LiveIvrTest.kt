package com.nexvary.cx

import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.compose.runtime.setValue
import androidx.compose.ui.test.hasAnyAncestor
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.isEnabled
import androidx.compose.ui.test.isPopup
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onLast
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextReplacement
import com.nexvary.cx.data.IvrApiService
import com.nexvary.cx.data.IvrEnabled
import com.nexvary.cx.data.IvrEntry
import com.nexvary.cx.data.IvrSettings
import com.nexvary.cx.ui.server.IvrScreen
import com.nexvary.cx.ui.server.IvrViewModel
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withContext
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class LiveIvrTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun publishesAndReopensTwoTenantIvrMenus() {
        val fixture = LivePbxFixture()
        val clients = listOf("pbxPairingToken", "pbxSecondPairingToken").map {
            fixture.pairedRetrofit("ivr", it).create(IvrApiService::class.java)
        }
        var selected by mutableStateOf(0)
        var opened by mutableStateOf<String?>(null)
        compose.setContent {
            if (opened != null) key(selected) {
                val model = viewModel<IvrViewModel>(key = "$opened:$selected") { IvrViewModel(onMain(clients[selected])) }
                IvrScreen(onBack = { opened = null }, viewModel = model)
            } else {
                TextButton(onClick = { opened = java.util.UUID.randomUUID().toString() }) { Text("Open IVR menus") }
            }
        }

        clients.forEachIndexed { index, api ->
            val initialPage = runBlocking { api.menus(1) }
            assertTrue("The dedicated IVR test tenant must start without menus", initialPage.data.isEmpty())
            compose.runOnIdle { selected = index }
            click("Open IVR menus")
            awaitText("No IVR menus configured.")
            if (index == 0) {
                click("Create IVR menu")
                field("Name").performTextReplacement("Android IVR lifecycle")
                click("Save")
                awaitText("Android IVR lifecycle")
                click("Publish")
                awaitText("Published")
                click("Disable")
                awaitText("Disabled")
                click("Delete")
                click("Confirm")
                awaitText("No IVR menus configured.")
            }
            val locale = if (index == 0) "ar" else "en"
            val language = if (index == 0) "Arabic" else "English"
            click("Create IVR menu")
            field("Name").performTextReplacement("Android IVR acceptance")
            if (locale == "ar") choose("English", language)
            field("Greeting WAV file").performTextReplacement("ivr/nexvary-qa-greeting.wav")
            field("Invalid entry WAV file").performTextReplacement("ivr/nexvary-qa-invalid.wav")
            field("Exit WAV file").performTextReplacement("ivr/nexvary-qa-exit.wav")
            field("Timeout in milliseconds").performTextReplacement("3500")
            field("Maximum retries").performTextReplacement("1")
            clickInEditor("Add digit route")
            field("Digit").performTextReplacement("1")
            choose("End call", "Extension")
            choose("Select destination", "7755 · Android IVR destination")
            clickInEditor("Add digit route")
            compose.onAllNodes(hasSetTextAction() and hasText("Digit")).onLast()
                .performScrollTo().performTextReplacement("0")
            click("Save")
            awaitText("Android IVR acceptance")
            click("Edit IVR menu")
            field("Timeout in milliseconds").performTextReplacement("2500")
            click("Save")
            awaitClosedEditor()
            click("Publish")
            awaitText("Published")
            click("Back")
            click("Open IVR menus")
            awaitText("Android IVR acceptance")
            click("Edit IVR menu")
            compose.onNodeWithText(language).performScrollTo().assertExists()
            for (text in listOf("Android IVR acceptance", "ivr/nexvary-qa-greeting.wav", "ivr/nexvary-qa-invalid.wav",
                          "ivr/nexvary-qa-exit.wav", "2500", "1", "0")) {
                // The retry field and the first route both contain 1.
                check(compose.onAllNodes(hasSetTextAction() and hasText(text)).fetchSemanticsNodes().isNotEmpty())
            }
            compose.onNodeWithText("7755 · Android IVR destination").performScrollTo().assertExists()
            click("Cancel")

            val stored = runBlocking { api.menus(1).data.single() }
            assertTrue(stored.enabled)
            assertEquals(locale, stored.promptLocale)
            assertEquals("ivr/nexvary-qa-greeting.wav", stored.greetingFile)
            assertEquals("ivr/nexvary-qa-invalid.wav", stored.invalidFile)
            assertEquals("ivr/nexvary-qa-exit.wav", stored.exitFile)
            assertEquals(2500, stored.timeoutMs)
            assertEquals(1, stored.maxRetries)
            assertEquals(listOf(IvrEntry("0", "hangup"), IvrEntry("1", "transfer", "7755")), stored.entries.sortedBy { it.digit })
            click("Back")
        }
    }

    private fun field(label: String) = compose.onNode(hasSetTextAction() and hasText(label)).performScrollTo()

    private fun click(label: String) {
        val ready = hasText(label) and isEnabled()
        compose.waitUntil(20_000) { compose.onAllNodes(ready).fetchSemanticsNodes().size == 1 }
        compose.onNode(ready).performClick()
    }

    private fun clickInEditor(label: String) = compose.onNodeWithText(label).performScrollTo().performClick()

    private fun choose(label: String, option: String) {
        clickInEditor(label)
        compose.onNode(hasText(option) and hasAnyAncestor(isPopup())).performClick()
    }

    private fun awaitText(label: String) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private fun awaitClosedEditor() {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText("Save")).fetchSemanticsNodes().isEmpty() }
    }

    // Deliver Retrofit continuations to the main looper before the test recomposer handles state.
    private fun onMain(api: IvrApiService) = object : IvrApiService {
        override suspend fun menus(page: Int) = withContext(Dispatchers.Main.immediate) { api.menus(page) }
        override suspend fun create(settings: IvrSettings) = withContext(Dispatchers.Main.immediate) { api.create(settings) }
        override suspend fun update(id: String, settings: IvrSettings) =
            withContext(Dispatchers.Main.immediate) { api.update(id, settings) }
        override suspend fun setEnabled(id: String, change: IvrEnabled) =
            withContext(Dispatchers.Main.immediate) { api.setEnabled(id, change) }
        override suspend fun delete(id: String) = withContext(Dispatchers.Main.immediate) { api.delete(id) }
    }
}

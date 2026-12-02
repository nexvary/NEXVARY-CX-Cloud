package com.nexvary.cx

import androidx.compose.ui.test.assertIsNotEnabled
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.IvrApiService
import com.nexvary.cx.data.IvrEnabled
import com.nexvary.cx.data.IvrPage
import com.nexvary.cx.data.IvrOptions
import com.nexvary.cx.data.IvrSettings
import com.nexvary.cx.data.MobileIvrMenu
import com.nexvary.cx.ui.server.IvrScreen
import com.nexvary.cx.ui.server.IvrViewModel
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

class IvrScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun savesArabicPromptsAndPublishesTheDraft() {
        val api = IvrFixture()
        val viewModel = IvrViewModel(api)
        compose.setContent { IvrScreen(onBack = {}, viewModel = viewModel) }
        awaitLabel("No IVR menus configured.")
        compose.onNodeWithText("Create IVR menu").performClick()
        enterText("Name", "Synthetic menu")
        compose.onNodeWithText("English").performClick()
        compose.onNodeWithText("Arabic").performClick()
        compose.onNodeWithText("Save").assertIsNotEnabled()
        enterText("Greeting WAV file", "ivr/greeting.wav")
        enterText("Invalid entry WAV file", "ivr/invalid.wav")
        enterText("Exit WAV file", "ivr/exit.wav")
        compose.onNodeWithText("Save").performClick()
        awaitLabel("Synthetic menu")
        compose.onNodeWithText("Publish").performClick()
        awaitLabel("Published")
        compose.runOnIdle {
            assertEquals("ar", api.menu?.promptLocale)
            assertEquals("ivr/greeting.wav", api.menu?.greetingFile)
            assertEquals("ivr/invalid.wav", api.menu?.invalidFile)
            assertEquals("ivr/exit.wav", api.menu?.exitFile)
        }
    }

    private fun enterText(label: String, value: String) {
        compose.onNode(hasSetTextAction() and hasText(label)).performScrollTo().performTextInput(value)
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class IvrFixture : IvrApiService {
        var menu: MobileIvrMenu? = null
            private set

        override suspend fun menus(page: Int) = IvrPage(listOfNotNull(menu), 1, IvrOptions())

        override suspend fun create(settings: IvrSettings) = update("synthetic-menu", settings)

        override suspend fun update(id: String, settings: IvrSettings): MobileIvrMenu {
            val update = MobileIvrMenu(id, settings.name, settings.enabled, settings.promptLocale,
                settings.greetingFile, settings.invalidFile, settings.exitFile, settings.timeoutMs, settings.maxRetries,
                settings.entries.orEmpty())
            menu = update
            return update
        }

        override suspend fun setEnabled(id: String, change: IvrEnabled): MobileIvrMenu {
            val update = checkNotNull(menu).copy(enabled = change.enabled)
            menu = update
            return update
        }

        override suspend fun delete(id: String) { menu = null }
    }
}

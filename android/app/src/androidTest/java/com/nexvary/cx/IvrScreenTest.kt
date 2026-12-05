package com.nexvary.cx

import android.content.res.Configuration
import android.view.View
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.test.assertIsDisplayed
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
import androidx.test.platform.app.InstrumentationRegistry
import java.util.Locale
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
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

    @Test
    fun rendersTheNativeArabicMenuAndCallNotificationCopy() {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        val configuration = Configuration(context.resources.configuration).apply {
            setLocale(Locale.forLanguageTag("ar"))
        }
        val arabicContext = context.createConfigurationContext(configuration)
        assertEquals(View.LAYOUT_DIRECTION_RTL, arabicContext.resources.configuration.layoutDirection)
        assertEquals("إنهاء المكالمة", arabicContext.getString(R.string.action_hangup))
        assertEquals("NEXVARY CX", arabicContext.getString(R.string.app_name))
        val viewModel = IvrViewModel(IvrFixture())
        compose.setContent {
            CompositionLocalProvider(
                LocalContext provides arabicContext,
                LocalConfiguration provides arabicContext.resources.configuration,
                LocalLayoutDirection provides LayoutDirection.Rtl,
            ) {
                IvrScreen(onBack = {}, viewModel = viewModel)
            }
        }
        val empty = arabicContext.getString(R.string.ivr_empty)
        awaitLabel(empty)
        assertEquals("لا توجد قوائم رد صوتي.", empty)
        compose.onNodeWithText(empty).assertIsDisplayed()
        val back = compose.onNodeWithText(arabicContext.getString(R.string.ring_groups_back)).fetchSemanticsNode()
        val refresh = compose.onNodeWithText(arabicContext.getString(R.string.ring_groups_refresh)).fetchSemanticsNode()
        assertTrue(back.boundsInRoot.center.x > refresh.boundsInRoot.center.x)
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

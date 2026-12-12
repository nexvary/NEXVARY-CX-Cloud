package com.nexvary.cx

import android.graphics.Bitmap
import androidx.compose.ui.graphics.asAndroidBitmap
import androidx.compose.ui.test.captureToImage
import androidx.compose.ui.test.onRoot
import androidx.test.platform.app.InstrumentationRegistry
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.performTextReplacement
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.nexvary.cx.data.SmsInboxApiService
import com.nexvary.cx.data.SmsInboxMessage
import com.nexvary.cx.data.SmsInboxPage
import com.nexvary.cx.data.SmsThread
import com.nexvary.cx.data.SmsThreadDetail
import com.nexvary.cx.ui.server.SmsInboxScreen
import com.nexvary.cx.ui.server.SmsInboxViewModel
import java.io.IOException
import org.junit.Rule
import org.junit.Test

class SmsInboxScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun showsScopedThreadsAndClearsDetailOnFailure() {
        val api = InboxFixture()
        compose.setContent { SmsInboxScreen(onBack = {}, viewModel = SmsInboxViewModel(api)) }
        awaitLabel("Could not load SMS.")
        compose.onNodeWithText("Retry").performClick()
        awaitLabel(api.first.contactNumber)
        compose.onNodeWithText(api.first.contactNumber).performClick()
        awaitLabel("Synthetic conversation")
        awaitLabel("Delivered")

        compose.onNodeWithText("Back").performClick()
        awaitLabel("Show more")
        compose.onNodeWithText("Show more").performClick()
        awaitLabel(api.second.contactNumber)
        compose.onNodeWithText(api.second.contactNumber).performClick()
        awaitLabel("Could not load SMS.")
        compose.onNodeWithText("Synthetic conversation").assertDoesNotExist()
    }

    @Test
    fun searchesOnlyLoadedNumbersAndMessagesAndRefreshesTheSelectedThread() {
        val api = InboxFixture()
        compose.setContent { SmsInboxScreen(onBack = {}, viewModel = SmsInboxViewModel(api)) }
        awaitLabel("Retry")
        compose.onNodeWithText("Retry").performClick()
        awaitLabel(api.first.contactNumber)
        compose.onNode(hasSetTextAction()).performTextReplacement("١٠٢")
        awaitLabel("No matches in loaded results")
        compose.onNode(hasSetTextAction()).performTextReplacement("١٠١")
        awaitLabel(api.first.contactNumber)
        compose.onNodeWithText(api.first.contactNumber).performClick()
        awaitLabel("Synthetic conversation")
        compose.onNode(hasSetTextAction()).performTextReplacement("missing")
        awaitLabel("No matches in loaded results")
        compose.onNode(hasSetTextAction()).performTextReplacement("SYNTHETIC")
        awaitLabel("Synthetic conversation")
        compose.onNodeWithText("Refresh status").performClick()
        compose.waitUntil(10_000) { api.detailRequests == 2 }
        awaitLabel("Delivered")
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        val image = compose.onRoot().captureToImage().asAndroidBitmap()
        context.openFileOutput("sms-search.png", android.content.Context.MODE_PRIVATE).use {
            check(image.compress(Bitmap.CompressFormat.PNG, 100, it))
        }
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class InboxFixture : SmsInboxApiService {
        val first = SmsThread("fixture-first", "+12025550100", "+12025550101", "new")
        val second = SmsThread("fixture-second", "+12025550100", "+12025550102", "read")
        @Volatile var detailRequests = 0
        private var listRequests = 0

        override suspend fun threads(page: Int): SmsInboxPage {
            if (listRequests++ == 0) throw IOException("Synthetic unavailable inbox")
            return SmsInboxPage(listOf(if (page == 1) first else second), page, 2)
        }

        override suspend fun messages(thread: String): SmsThreadDetail {
            detailRequests++
            if (thread != first.id) throw IOException("Synthetic unavailable thread")
            return SmsThreadDetail(first, listOf(SmsInboxMessage("fixture", "Synthetic conversation", "outbound", "delivered")))
        }
    }
}

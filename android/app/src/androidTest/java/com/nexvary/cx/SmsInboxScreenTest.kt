package com.nexvary.cx

import android.content.ContentValues
import android.graphics.Bitmap
import android.os.Build
import android.provider.MediaStore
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
import com.nexvary.cx.data.SmsAccepted
import com.nexvary.cx.data.SmsDraft
import com.nexvary.cx.data.SmsQuote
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
        // Only the isolated CI emulator exports this synthetic fixture.
        if (InstrumentationRegistry.getArguments().getString("captureSyntheticSms") == "true") {
            check(Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q)
            val resolver = InstrumentationRegistry.getInstrumentation().targetContext.contentResolver
            val image = compose.onRoot().captureToImage().asAndroidBitmap()
            val values = ContentValues().apply {
                put(MediaStore.Images.Media.DISPLAY_NAME, "nexvary-qa-sms-search.png")
                put(MediaStore.Images.Media.MIME_TYPE, "image/png")
                put(MediaStore.Images.Media.RELATIVE_PATH, "Pictures/")
                put(MediaStore.Images.Media.IS_PENDING, 1)
            }
            val uri = checkNotNull(resolver.insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values))
            checkNotNull(resolver.openOutputStream(uri)).use {
                check(image.compress(Bitmap.CompressFormat.PNG, 100, it))
            }
            values.clear()
            values.put(MediaStore.Images.Media.IS_PENDING, 0)
            check(resolver.update(uri, values, null, null) == 1)
        }
    }

    @Test
    fun confirmsAQuotedReplyOnlyOnceOnAmbiguousNetworkResult() {
        val api = InboxFixture(true)
        compose.setContent { SmsInboxScreen(onBack = {}, viewModel = SmsInboxViewModel(api)) }
        awaitLabel("Retry")
        compose.onNodeWithText("Retry").performClick()
        awaitLabel(api.first.contactNumber)
        compose.onNodeWithText(api.first.contactNumber).performClick()
        awaitLabel("Synthetic conversation")
        compose.onNodeWithText("Compose SMS").performClick()
        compose.onNodeWithText("Message").performTextReplacement("Synthetic reply")
        compose.onNodeWithText("Review SMS").performClick()
        awaitLabel("Estimated USD 0.005000")
        check(api.sent == 0)
        compose.onNodeWithText("Confirm send").performClick()
        awaitLabel("Result uncertain. Check the conversation before sending again.")
        compose.onNodeWithText("Confirm send").assertDoesNotExist()
        check(api.sent == 1)
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class InboxFixture(private val outbound: Boolean = false) : SmsInboxApiService {
        @Volatile var sent = 0
        private var previewed: SmsDraft? = null

        override suspend fun preview(draft: SmsDraft): SmsQuote {
            check(outbound && draft.confirmation == null)
            previewed = draft
            return SmsQuote(1, "GSM-7", 5000L, true, "synthetic-proof")
        }

        override suspend fun send(draft: SmsDraft): SmsAccepted {
            check(outbound && draft == previewed?.copy(confirmation = "synthetic-proof"))
            sent++
            throw IOException("Synthetic ambiguous response")
        }

        val first = SmsThread("fixture-first", "+12025550100", "+12025550101", "new")
        val second = SmsThread("fixture-second", "+12025550100", "+12025550102", "read")
        @Volatile var detailRequests = 0
        private var listRequests = 0

        override suspend fun threads(page: Int): SmsInboxPage {
            if (listRequests++ == 0) throw IOException("Synthetic unavailable inbox")
            return SmsInboxPage(listOf(if (page == 1) first else second), page, 2, if (outbound) listOf(first.senderNumber) else emptyList())
        }

        override suspend fun messages(thread: String): SmsThreadDetail {
            detailRequests++
            if (thread != first.id) throw IOException("Synthetic unavailable thread")
            return SmsThreadDetail(first, listOf(SmsInboxMessage("fixture", "Synthetic conversation", "outbound", "delivered")))
        }
    }
}

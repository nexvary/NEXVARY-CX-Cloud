package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import com.nexvary.cx.data.MobileMailbox
import com.nexvary.cx.data.MobileMailboxDetail
import com.nexvary.cx.data.MobileMailboxMessage
import com.nexvary.cx.data.MobileMailboxPage
import com.nexvary.cx.data.MobileMailboxes
import com.nexvary.cx.data.VoicemailApiService
import com.nexvary.cx.data.VoicemailRead
import com.nexvary.cx.data.VoicemailSaved
import com.nexvary.cx.ui.server.VoicemailContent
import okhttp3.ResponseBody
import org.junit.Rule
import org.junit.Test

class VoicemailScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun playsAndUpdatesASelectedMailboxMessage() {
        val intents = mutableListOf<android.content.Intent>()
        compose.setContent { VoicemailContent(MailboxFixture(), onBack = {}, openDialer = { intents.add(it) }) }
        for (blocked in listOf("anonymous", "*21*1234567#", "1234567,89", "110", "tel:12025550100")) {
            check(com.nexvary.cx.ui.server.voicemailDialIntent(blocked) == null)
        }
        awaitLabel("Mailbox 4101")
        awaitLabel("Enable periodic voicemail alerts")
        awaitLabel("Messages 1 · Unread 1")
        click("Mailbox 4101")
        awaitLabel("Synthetic voicemail caller")
        awaitLabel("12025550100")
        awaitLabel("2026-12-02T10:30:00+00:00 · 5 s")
        click("Play message")
        awaitLabel("Playing voicemail")
        click("Stop")
        click("Return call")
        compose.runOnIdle { check(intents.isEmpty()) }
        compose.onNodeWithText("Open phone dialer").performClick()
        compose.runOnIdle {
            check(intents.single().action == android.content.Intent.ACTION_DIAL)
            check(intents.single().dataString == "tel:12025550100")
        }
        click("Mark read")
        awaitLabel("Mark unread")
        click("Unread only")
        awaitLabel("No voicemail messages.")
        click("All messages")
        awaitLabel("Mark unread")
        click("Save message")
        awaitLabel("Saved")
        click("Folder · All folders")
        compose.onNodeWithText("Archived").performClick()
        awaitLabel("No voicemail messages.")
        click("Folder · Archived")
        compose.onNodeWithText("All folders").performClick()
        awaitLabel("Saved")
        click("Archive message")
        awaitLabel("Archived")
        click("Move to trash")
        awaitLabel("Trash")
        click("Restore to inbox")
        awaitLabel("Inbox")
        click("Move to trash")
        awaitLabel("Trash")
        click("Delete message")
        compose.onNodeWithText("Confirm deletion").performClick()
        awaitLabel("No voicemail messages.")
    }

    private fun click(label: String) = compose.onNodeWithText(label).performScrollTo().performClick()

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class MailboxFixture : VoicemailApiService {
        private val box = MobileMailbox("local-box", "4101", enabled = true)
        private var current: MobileMailboxMessage? = MobileMailboxMessage(
            "synthetic-voicemail", "2026-12-02T10:30:00+00:00", false, 5, "Synthetic voicemail caller", "12025550100", "first", "inbox",
        )

        override suspend fun mailboxes(page: Int): MobileMailboxes {
            val summary = box.copy(messageCount = if (current == null) 0 else 1, unreadCount = if (current?.read == false) 1 else 0)
            return MobileMailboxes(MobileMailboxPage(listOf(summary), page, 1), false)
        }

        override suspend fun mailbox(box: String): MobileMailboxDetail {
            check(box == this.box.id)
            return MobileMailboxDetail(this.box, listOfNotNull(current))
        }

        override suspend fun audio(box: String, message: String, download: Boolean): ResponseBody {
            check(box == this.box.id && message == current?.id)
            return syntheticPrivateWave()
        }

        override suspend fun setRead(box: String, message: String, read: VoicemailRead): VoicemailSaved {
            check(box == this.box.id && message == current?.id)
            check(read.revision == current?.revision)
            current = requireNotNull(current).copy(read = read.read, revision = "second")
            return VoicemailSaved(true)
        }

        override suspend fun move(box: String, message: String, body: com.nexvary.cx.data.VoicemailMove): VoicemailSaved {
            check(box == this.box.id && message == current?.id && body.revision == current?.revision)
            current = requireNotNull(current).copy(read = true, folder = body.folder, revision = body.revision + "x")
            return VoicemailSaved(true)
        }

        override suspend fun delete(box: String, message: String, revision: String?): VoicemailSaved {
            check(box == this.box.id && message == current?.id)
            check(revision == current?.revision)
            current = null
            return VoicemailSaved(true)
        }
    }
}

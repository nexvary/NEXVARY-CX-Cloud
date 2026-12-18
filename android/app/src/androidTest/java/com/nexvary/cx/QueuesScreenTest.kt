package com.nexvary.cx

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.data.*
import com.nexvary.cx.ui.server.QueuesScreen
import com.nexvary.cx.ui.server.QueuesViewModel
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

class QueuesScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test fun listsQueuesAndDropsControlsWhenMembershipAccessIsRevoked() {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        var assigned = false
        var state = "logged_out"
        var revoked = false
        var deny = false
        val actions = mutableListOf<String>()
        val api = object : QueuesApiService {
            override suspend fun index(page: Int, agents: Int): QueueDirectory {
                check(!revoked)
                val members = if (assigned) listOf(QueueMember("a", state == "available", state)) else emptyList()
                return QueueDirectory(
                    QueuePage(listOf(ManagedQueue("q", "Support", "3291", true, members)), 1),
                    QueuePage(listOf(QueueAgent("a", "Agent A", true), QueueAgent("b", "Agent B", false)), 1)
                )
            }

            override suspend fun stats(queue: String) = QueueStats(1, 2, 12, com.nexvary.cx.data.QueueDaily(5, 1, 80.0, 2))

            override suspend fun assign(queue: String, agent: String, body: QueueAssignment): QueueAssignment {
                actions.add("$queue/$agent/${body.assigned}")
                assigned = body.assigned
                return body
            }

            override suspend fun login(queue: String, agent: String, body: QueueLogin): QueueLogin {
                if (deny) {
                    revoked = true
                    error("Grant revoked")
                }
                state = body.state ?: if (body.available) "available" else "logged_out"
                actions.add(state)
                return body
            }
        }
        val vm = QueuesViewModel(api)
        compose.setContent { QueuesScreen(onBack = {}, viewModel = vm) }
        fun label(id: Int) = compose.onNodeWithText(context.getString(id))
        compose.onNodeWithText("3291 · Support").assertIsDisplayed().performClick()
        compose.onNodeWithText(context.getString(R.string.queues_stats, 2, 1, 12)).assertExists()
        compose.onNodeWithText(context.getString(R.string.queue_daily, 5, 1, "80.0%", 2)).assertExists()
        compose.onNode(hasText(context.getString(R.string.queues_add)) and isEnabled()).performClick()
        label(R.string.queues_out).assertExists()
        label(R.string.queues_login).performClick()
        label(R.string.queues_in).assertExists()
        label(R.string.queues_busy).performClick()
        label(R.string.queues_busy).assertExists()
        label(R.string.queues_break).performClick()
        label(R.string.queues_break).assertExists()
        label(R.string.queues_paused).performScrollTo().performClick()
        label(R.string.queues_paused).assertExists()
        label(R.string.queues_logout).performClick()
        label(R.string.queues_out).assertExists()
        label(R.string.queues_remove).performScrollTo().performClick()
        compose.onNodeWithTag("confirmQueueRemoval").performClick()
        compose.onNode(hasText(context.getString(R.string.queues_add)) and isEnabled()).performClick()
        compose.runOnIdle { deny = true }
        label(R.string.queues_login).performClick()
        label(R.string.queues_error).assertExists()
        label(R.string.queues_remove).assertDoesNotExist()
        compose.onNodeWithText("Agent A").assertDoesNotExist()
        compose.runOnIdle { assertEquals(listOf("q/a/true", "available", "busy", "break", "paused", "logged_out", "q/a/false", "q/a/true"), actions) }
    }
}

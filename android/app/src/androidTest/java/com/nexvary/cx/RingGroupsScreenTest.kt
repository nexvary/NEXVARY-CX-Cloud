package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.MobileRingGroup
import com.nexvary.cx.data.RingGroupApiService
import com.nexvary.cx.data.RingGroupDeletion
import com.nexvary.cx.data.RingGroupEnabled
import com.nexvary.cx.data.RingGroupMember
import com.nexvary.cx.data.RingGroupOption
import com.nexvary.cx.data.RingGroupOptions
import com.nexvary.cx.data.RingGroupPage
import com.nexvary.cx.data.RingGroupSettings
import com.nexvary.cx.ui.server.RingGroupsScreen
import com.nexvary.cx.ui.server.RingGroupsViewModel
import org.junit.Rule
import org.junit.Test

class RingGroupsScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun createsPublishesDisablesAndDeletesAGroup() {
        val model = RingGroupsViewModel(RingGroupFixture())
        compose.setContent { RingGroupsScreen(onBack = {}, viewModel = model) }
        awaitLabel("No ring groups configured.")
        compose.onNodeWithText("Create ring group").performClick()
        compose.onNode(hasSetTextAction() and hasText("Name")).performTextInput("Synthetic group")
        compose.onNode(hasSetTextAction() and hasText("Extension")).performTextInput("5680")
        compose.onNodeWithText("Save").performClick()
        awaitLabel("Synthetic group")
        compose.onNodeWithText("Publish").performClick()
        awaitLabel("5680 · Published")
        compose.onNodeWithText("Disable").performClick()
        awaitLabel("5680 · Disabled")
        compose.onNodeWithText("Delete").performClick()
        compose.onNodeWithText("Confirm").performClick()
        awaitLabel("No ring groups configured.")
        compose.waitForIdle()
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class RingGroupFixture : RingGroupApiService {
        private var group: MobileRingGroup? = null
        private val options = RingGroupOptions(extensions = listOf(RingGroupOption("5601", "5601")))

        override suspend fun ringGroups(page: Int) = RingGroupPage(listOfNotNull(group), 1, options)

        override suspend fun create(settings: RingGroupSettings) = update("synthetic-group", settings)

        override suspend fun update(id: String, settings: RingGroupSettings): MobileRingGroup {
            val updated = MobileRingGroup(
                id, settings.name, settings.extension, settings.strategy, settings.timeout, settings.enabled,
                settings.destination, settings.destinationType, settings.pickupEnabled, settings.members.map(::RingGroupMember),
            )
            group = updated
            return updated
        }

        override suspend fun setEnabled(id: String, change: RingGroupEnabled): MobileRingGroup {
            val updated = checkNotNull(group).copy(enabled = change.enabled)
            group = updated
            return updated
        }

        override suspend fun delete(id: String): RingGroupDeletion {
            group = null
            return RingGroupDeletion(id)
        }
    }
}

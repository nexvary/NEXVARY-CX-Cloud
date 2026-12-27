package com.nexvary.cx

import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.compose.runtime.setValue
import androidx.compose.ui.test.hasAnyAncestor
import androidx.compose.ui.test.hasScrollToIndexAction
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasTestTag
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.isPopup
import androidx.compose.ui.test.isEnabled
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performScrollToNode
import androidx.compose.ui.test.performTextReplacement
import com.nexvary.cx.data.RingGroupApiService
import com.nexvary.cx.data.RingGroupEnabled
import com.nexvary.cx.data.RingGroupSettings
import com.nexvary.cx.ui.server.RingGroupsScreen
import com.nexvary.cx.ui.server.RingGroupsViewModel
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withContext
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class LiveRingGroupsTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun publishesAndReopensRingGroupsForTwoIsolatedTenants() {
        val fixture = LivePbxFixture()
        val clients = listOf("pbxPairingToken", "pbxSecondPairingToken").map {
            fixture.pairedRetrofit("ring-groups", it).create(RingGroupApiService::class.java)
        }
        var site by mutableStateOf(0)
        var opened by mutableStateOf<String?>(null)
        compose.setContent {
            if (opened != null) key(site) {
                val model = viewModel<RingGroupsViewModel>(key = "$opened:$site") { RingGroupsViewModel(onMain(clients[site])) }
                RingGroupsScreen(onBack = { opened = null }, viewModel = model)
            } else {
                TextButton(onClick = { opened = java.util.UUID.randomUUID().toString() }) { Text("Open ring groups") }
            }
        }

        clients.forEachIndexed { index, api ->
            compose.runOnIdle { site = index }
            click("Open ring groups")
            await("No ring groups configured.")
            val first = if (index == 0) "1002" else "1001"
            val second = if (index == 0) "1001" else "1002"
            val plans = listOf(
                Plan("5690", "Simultaneous", listOf(first, second)),
                Plan("5691", "Sequential", listOf(first, second)),
                Plan("5692", "Sequential", listOf(first), second),
            )
            plans.forEach { plan ->
                create(plan, if (plan.fallback == null) "10" else "11")
                if (plan.fallback != null) {
                    groupAction(plan, "Edit")
                    field("Ring timeout in seconds").performTextReplacement("10")
                    click("Save")
                    compose.waitUntil(20_000) { compose.onAllNodes(hasText("Save")).fetchSemanticsNodes().isEmpty() }
                }
                groupAction(plan, "Publish")
                await("${plan.number} · Published")
            }
            click("Back")
            click("Open ring groups")
            val ready = hasText("Create ring group") and isEnabled()
            compose.waitUntil(20_000) { compose.onAllNodes(ready).fetchSemanticsNodes().size == 1 }
            for (plan in plans.reversed()) {
                groupAction(plan, "Edit")
                compose.onNode(hasSetTextAction() and hasText(plan.name)).assertExists()
                compose.onNode(hasSetTextAction() and hasText(plan.number)).assertExists()
                compose.onNode(hasSetTextAction() and hasText("10")).assertExists()
                compose.onNodeWithText(plan.strategy).performScrollTo().assertExists()
                plan.members.forEach { compose.onNodeWithText(it).performScrollTo().assertExists() }
                compose.onNodeWithText(plan.fallback ?: "No fallback").performScrollTo().assertExists()
                click("Cancel")
            }

            if (index == 0) {
                val disposable = Plan("5693", "Simultaneous", listOf(first))
                create(disposable)
                groupAction(disposable, "Publish")
                await("5693 · Published")
                groupAction(disposable, "Disable")
                await("5693 · Disabled")
                groupAction(disposable, "Delete")
                click("Confirm")
                compose.waitUntil(20_000) { compose.onAllNodes(hasText(disposable.name)).fetchSemanticsNodes().isEmpty() }
            }

            val persisted = runBlocking { api.ringGroups(1).data.associateBy { it.extension } }
            assertEquals(plans.map { it.number }.toSet(), persisted.keys)
            plans.forEach { plan ->
                val group = persisted.getValue(plan.number)
                assertEquals(plan.name, group.name)
                assertEquals(plan.strategy.lowercase(), group.strategy)
                assertEquals(10, group.timeout)
                assertEquals(plan.members, group.members.map { it.number })
                assertEquals(plan.fallback, group.destination)
                assertEquals(plan.fallback?.let { "extension" }, group.destinationType)
                assertTrue(group.enabled)
            }
            click("Back")
        }
    }

    private fun create(plan: Plan, timeout: String = "10") {
        click("Create ring group")
        field("Name").performTextReplacement(plan.name)
        field("Extension").performTextReplacement(plan.number)
        field("Ring timeout in seconds").performTextReplacement(timeout)
        if (plan.strategy != "Simultaneous") choose("Simultaneous", plan.strategy)
        plan.members.forEach { choose("Add member", it) }
        plan.fallback?.let {
            choose("No fallback", "Extension")
            choose("Select destination", it)
        }
        click("Save")
        await("${plan.number} · Disabled")
    }

    private fun field(label: String) = compose.onNode(hasSetTextAction() and hasText(label)).performScrollTo()

    private fun click(label: String) = compose.onNodeWithText(label).performClick()

    private fun groupAction(plan: Plan, action: String) {
        val group = hasTestTag("ring-group-${plan.number}")
        compose.onNode(hasScrollToIndexAction()).performScrollToNode(group)
        val ready = hasText(action) and hasAnyAncestor(group) and isEnabled()
        compose.waitUntil(20_000) { compose.onAllNodes(ready).fetchSemanticsNodes().size == 1 }
        compose.onNode(ready).performClick()
    }

    private fun choose(label: String, option: String) {
        compose.onNodeWithText(label).performScrollTo().performClick()
        compose.onNode(hasText(option) and hasAnyAncestor(isPopup())).performClick()
    }

    private fun await(label: String) {
        compose.waitUntil(20_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    // Compose test continuations must receive asynchronous responses on the Android main looper.
    private fun onMain(api: RingGroupApiService) = object : RingGroupApiService {
        override suspend fun ringGroups(page: Int) = withContext(Dispatchers.Main.immediate) { api.ringGroups(page) }
        override suspend fun create(settings: RingGroupSettings) = withContext(Dispatchers.Main.immediate) { api.create(settings) }
        override suspend fun update(id: String, settings: RingGroupSettings) =
            withContext(Dispatchers.Main.immediate) { api.update(id, settings) }
        override suspend fun setEnabled(id: String, change: RingGroupEnabled) =
            withContext(Dispatchers.Main.immediate) { api.setEnabled(id, change) }
        override suspend fun delete(id: String) = withContext(Dispatchers.Main.immediate) { api.delete(id) }
    }

    private data class Plan(val number: String, val strategy: String, val members: List<String>, val fallback: String? = null) {
        val name get() = "Android ring group $number"
    }
}

package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.isEnabled
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.CallFlowApiService
import com.nexvary.cx.data.FlowPage
import com.nexvary.cx.data.MobileCallFlow
import com.nexvary.cx.data.MobileFlowChange
import com.nexvary.cx.data.MobileFlowGraph
import com.nexvary.cx.data.MobileFlowHistory
import com.nexvary.cx.data.MobileFlowName
import com.nexvary.cx.data.MobileFlowNode
import com.nexvary.cx.data.MobileFlowPreview
import com.nexvary.cx.data.MobileFlowPreviewRequest
import com.nexvary.cx.data.MobileFlowPublication
import com.nexvary.cx.data.MobileFlowPublicationRequest
import com.nexvary.cx.data.MobileFlowResource
import com.nexvary.cx.data.MobileFlowRevision
import com.nexvary.cx.data.MobileFlowSummary
import com.nexvary.cx.data.MobileFlowVersion
import com.nexvary.cx.ui.server.CallFlowContent
import org.junit.Rule
import org.junit.Test

class CallFlowsScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun createsEditsAndSimulatesAnOrganizationWorkflow() {
        compose.setContent { CallFlowContent(WorkflowFixture(), onBack = {}) }
        awaitLabel("No workflow drafts.")
        compose.onNode(hasText("Workflow name") and hasSetTextAction()).performTextInput("Native workflow fixture")
        click("Create workflow draft")
        awaitLabel("Direct extension template")
        click("Direct extension template")
        compose.waitUntil(10_000) {
            compose.onAllNodes(hasText("Choose a destination resource") and isEnabled()).fetchSemanticsNodes().size == 1
        }
        click("Choose a destination resource")
        compose.onNodeWithText("4120").performClick()
        click("Save workflow draft")
        awaitLabel("Workflow draft saved.")
        click("Simulate saved workflow")
        awaitLabel("Destination Extension")
        click("Save workflow revision")
        awaitLabel("Workflow revision saved.")
    }

    private fun click(label: String) = compose.onNodeWithText(label).performScrollTo().performClick()

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class WorkflowFixture : CallFlowApiService {
        private var current: MobileCallFlow? = null

        override suspend fun flows(page: Int) = FlowPage(listOfNotNull(current?.let {
            MobileFlowSummary(it.id, it.name, it.draftVersion, it.appliedVersion)
        }), page, 1)

        override suspend fun create(name: MobileFlowName): MobileCallFlow {
            val graph = MobileFlowGraph(1, "start", listOf(MobileFlowNode("start", "trigger", next = "end"), MobileFlowNode("end", "hangup")))
            return MobileCallFlow("fixture-workflow", name.name, graph, 1).also { current = it }
        }

        override suspend fun flow(id: String) = requireNotNull(current?.takeIf { it.id == id })

        override suspend fun save(id: String, change: MobileFlowChange): MobileCallFlow {
            val draft = flow(id)
            check(change.version == draft.draftVersion && change.graph.nodes.any { it.type == "extension" && it.resource == "fixture-extension" })
            return draft.copy(name = change.name, draftVersion = draft.draftVersion + 1, draft = change.graph).also { current = it }
        }

        override suspend fun resources(type: String, search: String, page: Int) =
            FlowPage(listOf(MobileFlowResource("fixture-extension", "4120")).filter { type == "extension" && it.label.contains(search) }, page, 1)

        override suspend fun preview(id: String, request: MobileFlowPreviewRequest): MobileFlowPreview {
            check(flow(id).draft.nodes.any { it.resource == "fixture-extension" })
            return MobileFlowPreview(listOf("start", "staff"), "extension")
        }

        override suspend fun history(id: String, page: Int) = FlowPage(listOfNotNull(flow(id).takeIf { it.draftReviewed }?.let {
            MobileFlowHistory(it.draftVersion, it.name)
        }), page, 1)

        override suspend fun revision(id: String, version: Int): MobileFlowRevision = flow(id).let {
            check(it.draftVersion == version)
            MobileFlowRevision(version, it.name, it.draft)
        }

        override suspend fun checkpoint(id: String, version: MobileFlowVersion): MobileFlowRevision {
            current = flow(id).copy(draftReviewed = true)
            return revision(id, version.version)
        }

        override suspend fun publish(id: String, request: MobileFlowPublicationRequest): MobileFlowPublication = error("Unused")
    }
}

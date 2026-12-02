package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.nexvary.cx.data.ConsultationDestination
import com.nexvary.cx.data.OperatorApiService
import com.nexvary.cx.data.OperatorCall
import com.nexvary.cx.data.OperatorConsultation
import com.nexvary.cx.data.OperatorInventory
import com.nexvary.cx.data.ProvisionExtension
import com.nexvary.cx.ui.server.OperatorScreen
import com.nexvary.cx.ui.server.OperatorViewModel
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

class OperatorScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun waitsForAnAnsweredConsultationThenCompletesIt() {
        val fixture = CallFixture()
        compose.setContent { OperatorScreen(onBack = {}, viewModel = OperatorViewModel(fixture)) }
        awaitLabel("6101 → 6102")
        compose.onNodeWithText("Start consultation").performClick()
        compose.onNodeWithText("Select destination").performClick()
        compose.onNodeWithText("6103").performClick()
        compose.onNodeWithText("Confirm").performClick()
        awaitLabel("Consultation connected · 6103")
        compose.onNodeWithText("Complete transfer").performClick()
        awaitLabel("Transfer completed · 6103")
        compose.runOnIdle { assertEquals("operator", fixture.operatorChosen) }
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class CallFixture : OperatorApiService {
        var operatorChosen: String? = null
            private set

        override suspend fun calls() = OperatorInventory(
            listOf(OperatorCall("caller", "operator", "6101", "6102")),
            listOf(ProvisionExtension("destination", "6103")),
        )

        override suspend fun start(operatorId: String, destination: ConsultationDestination): OperatorConsultation {
            operatorChosen = operatorId
            return OperatorConsultation("synthetic-consultation", "starting", "6103")
        }

        override suspend fun observe(id: String) = OperatorConsultation(id, "consulting", "6103")
        override suspend fun cancel(id: String) = OperatorConsultation(id, "restored", "6103")
        override suspend fun complete(id: String) = OperatorConsultation(id, "completed", "6103")
    }
}

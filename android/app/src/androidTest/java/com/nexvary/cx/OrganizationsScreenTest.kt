package com.nexvary.cx

import androidx.compose.material3.MaterialTheme
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.data.OrganizationApiService
import com.nexvary.cx.data.model.Organization
import com.nexvary.cx.data.model.OrganizationCreate
import com.nexvary.cx.data.model.OrganizationLifecycle
import com.nexvary.cx.data.model.OrganizationRename
import com.nexvary.cx.data.model.Organizations
import com.nexvary.cx.ui.server.OrganizationsScreen
import com.nexvary.cx.ui.server.OrganizationsViewModel
import org.junit.Rule
import org.junit.Test

class OrganizationsScreenTest {
    @get:Rule val compose = createComposeRule()

    private fun label(id: Int) = InstrumentationRegistry.getInstrumentation().targetContext.getString(id)

    @Test
    fun suspendAndReactivateRefreshTheOrganizationState() {
        val viewModel = OrganizationsViewModel(Fixture())
        compose.setContent { MaterialTheme { OrganizationsScreen(onBack = {}, viewModel = viewModel) } }

        compose.onNodeWithText(label(R.string.organizations_active)).assertIsDisplayed()
        compose.onNodeWithText(label(R.string.organizations_suspend)).performClick()
        compose.onNodeWithText(label(R.string.organizations_keep_calls)).assertIsDisplayed()
        compose.onNodeWithText(label(R.string.gateways_confirm)).performClick()
        compose.onNodeWithText(label(R.string.organizations_suspended)).assertIsDisplayed()
        compose.onNodeWithText(label(R.string.organizations_reactivate)).performClick()
        compose.onNodeWithText(label(R.string.gateways_confirm)).performClick()
        compose.onNodeWithText(label(R.string.organizations_active)).assertIsDisplayed()
    }

    private class Fixture : OrganizationApiService {
        private var entry = Organization("fixture", "Acceptance organization", "acceptance", "acceptance.pbx", "active")

        override suspend fun organizations() = Organizations(listOf(entry), lifecycle = true)

        override suspend fun createOrganization(organization: OrganizationCreate) = error("Unexpected create")

        override suspend fun renameOrganization(id: String, change: OrganizationRename) = error("Unexpected rename")

        override suspend fun changeOrganizationLifecycle(id: String, change: OrganizationLifecycle) {
            check(id == entry.id)
            entry = entry.copy(status = when (change.action) {
                "suspend" -> "suspended"
                "reactivate" -> "active"
                else -> error("Unexpected lifecycle action")
            })
        }
    }
}

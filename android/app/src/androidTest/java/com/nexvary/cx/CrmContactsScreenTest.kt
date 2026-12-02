package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.CrmContact
import com.nexvary.cx.data.CrmContactChange
import com.nexvary.cx.data.CrmContactsApiService
import com.nexvary.cx.data.CrmContactsPage
import com.nexvary.cx.ui.server.CrmContactsScreen
import com.nexvary.cx.ui.server.CrmContactsViewModel
import org.junit.Rule
import org.junit.Test

class CrmContactsScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun createsAndEditsAnOrganizationContact() {
        compose.setContent { CrmContactsScreen(onBack = {}, viewModel = CrmContactsViewModel(ContactsFixture())) }
        awaitLabel("No contacts")
        compose.onNodeWithText("New contact").performClick()
        compose.onNode(hasText("Name") and hasSetTextAction()).performTextInput("Native CRM fixture")
        compose.onNodeWithText("Save contact").performScrollTo().performClick()
        awaitLabel("Native CRM fixture")

        compose.onNodeWithText("Edit contact").performClick()
        compose.onNode(hasText("Company") and hasSetTextAction()).performTextInput("Synthetic company")
        compose.onNodeWithText("Save contact").performScrollTo().performClick()
        awaitLabel("Synthetic company")
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class ContactsFixture : CrmContactsApiService {
        private var current: CrmContact? = null

        override suspend fun contacts(search: String, page: Int): CrmContactsPage =
            CrmContactsPage(listOfNotNull(current?.takeIf { it.name.contains(search, ignoreCase = true) }), page, 1)

        override suspend fun contact(id: String): CrmContact = requireNotNull(current?.takeIf { it.id == id })

        override suspend fun create(change: CrmContactChange): CrmContact = update("fixture-crm", change)

        override suspend fun update(id: String, change: CrmContactChange): CrmContact =
            CrmContact(id, change.name, change.email, change.phone, change.company, change.notes, change.enabled).also { current = it }
    }
}

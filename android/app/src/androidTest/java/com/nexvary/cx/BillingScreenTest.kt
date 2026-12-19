package com.nexvary.cx

import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTextInput
import com.nexvary.cx.data.BillingApiService
import com.nexvary.cx.data.BillingPage
import com.nexvary.cx.data.BillingSaved
import com.nexvary.cx.data.MobileBillingAccount
import com.nexvary.cx.data.MobileBillingAdjustment
import com.nexvary.cx.data.MobileBillingAssignment
import com.nexvary.cx.data.MobileBillingBudget
import com.nexvary.cx.data.MobileBillingDetail
import com.nexvary.cx.data.MobileBillingLimits
import com.nexvary.cx.data.MobileBillingReconciliation
import com.nexvary.cx.data.MobileInvoice
import com.nexvary.cx.data.MobileInvoiceDraft
import com.nexvary.cx.data.MobileInvoicePage
import com.nexvary.cx.ui.server.BillingContent
import org.junit.Rule
import org.junit.Test

class BillingScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun opensAnAccountAndSavesAnExactSpendingLimit() {
        compose.setContent { BillingContent(BillingFixture(), onBack = {}) }
        awaitLabel("Fixture account")
        compose.onNodeWithText("Fixture account").performClick()
        awaitLabel("Balance 12.345678 EUR")
        compose.onNodeWithText("Edit spending limits").performClick()
        compose.onNode(hasText("Daily spending limit") and hasSetTextAction()).performTextInput("1.25")
        compose.onNodeWithText("Save").performClick()
        awaitLabel("Daily spending limit 1.250000")
        awaitLabel("The daily spending limit has been reached.")
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class BillingFixture : BillingApiService {
        private var account = MobileBillingAccount("fixture-account", "Fixture account", "EUR", "12.345678", true)

        override suspend fun accounts(page: Int) = BillingPage(listOf(account), page, 1)

        override suspend fun account(id: String) = MobileBillingDetail(
            account = account.also { check(it.id == id) },
            budget = MobileBillingBudget(if (account.dailyLimit == null) "within" else "daily", "1.250000", "UTC"),
            ledger = emptyList(),
            reconciliation = MobileBillingReconciliation("balanced"),
            extensions = emptyList(),
            assignedExtensions = emptyList(),
        )

        override suspend fun updateLimits(id: String, limits: MobileBillingLimits): BillingSaved {
            check(id == account.id && limits.credit.isEmpty() && limits.daily == "1.25")
            account = account.copy(dailyLimit = "1.250000")
            return BillingSaved(true)
        }

        override suspend fun assign(id: String, assignment: MobileBillingAssignment): BillingSaved = error("Unused")
        override suspend fun adjust(id: String, adjustment: MobileBillingAdjustment): BillingSaved = error("Unused")
        override suspend fun invoices(page: Int) = MobileInvoicePage(BillingPage(emptyList(), page, 1))
        override suspend fun invoice(id: String): MobileInvoice = error("Unused")
        override suspend fun draft(period: MobileInvoiceDraft): MobileInvoice = error("Unused")
    }
}

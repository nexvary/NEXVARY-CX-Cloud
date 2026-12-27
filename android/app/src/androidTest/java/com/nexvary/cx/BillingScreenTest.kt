package com.nexvary.cx

import androidx.compose.runtime.mutableStateOf
import androidx.compose.ui.test.hasScrollToIndexAction
import androidx.compose.ui.test.performScrollToNode
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.data.MobileCharge
import org.json.JSONObject
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performScrollTo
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

    @Test
    fun savesMonthlyLimitAndSubtractsPendingHolds() {
        compose.setContent { BillingContent(BillingFixture(monthlySupported = true), onBack = {}) }
        awaitLabel("Fixture account")
        compose.onNodeWithText("Fixture account").performClick()
        awaitLabel("Balance 12.345678 EUR")
        awaitLabel("Prepaid balance after holds 11.595679 EUR")
        compose.onNodeWithText("Edit spending limits").performScrollTo().performClick()
        compose.onNode(hasText("Monthly spending limit") and hasSetTextAction()).performScrollTo().performTextInput("4.00")
        compose.onNodeWithText("Save").performClick()
        awaitLabel("Remaining monthly limit after holds 0.000001 EUR")
        awaitLabel("Monthly spending limit 4.000000")
    }

    @Test
    fun rendersTheSamePeriodBoundariesAsTheWebBudget() {
        val matrix = InstrumentationRegistry.getInstrumentation().context.assets
            .open("billing-periods.json").bufferedReader().use { JSONObject(it.readText()) }
        val fixture = BillingFixture(monthlySupported = true)
        compose.setContent { BillingContent(fixture, onBack = {}) }
        awaitLabel("Fixture account")
        compose.onNodeWithText("Fixture account").performClick()
        awaitLabel("Balance 12.345678 EUR")
        for (zone in listOf("America/New_York", "Europe/Berlin", "Asia/Kuwait")) {
            val rows = matrix.getJSONArray(zone)
            for (index in 0 until rows.length()) {
                val row = rows.getJSONArray(index)
                compose.runOnIdle {
                    fixture.account = fixture.account.copy(balance = "${99 - index}.000000")
                    fixture.budget = MobileBillingBudget("within", "${row.getInt(1)}.000000", zone,
                        reserved = "0.000000", weeklySpend = "${row.getInt(2)}.000000",
                        monthlySpend = "${row.getInt(3)}.000000")
                }
                compose.onNodeWithText("Refresh").performClick()
                awaitLabel("Balance ${99 - index}.000000 EUR")
                awaitLabel("Call debits posted today ${row.getInt(1)}.000000 EUR")
                awaitLabel("Call debits since Monday ${row.getInt(2)}.000000 EUR")
                awaitLabel("Call debits this month ${row.getInt(3)}.000000 EUR")
                awaitLabel("Billing time zone $zone")
            }
        }
    }

    @Test
    fun reconnectsWithoutStaleTenantDataOrDuplicatingDelayedCharges() {
        val first = BillingFixture(monthlySupported = true)
        val second = BillingFixture(monthlySupported = true)
        second.account = second.account.copy(name = "Other account", balance = "30.000000")
        val selected = mutableStateOf(first)
        compose.setContent { androidx.compose.runtime.key(selected.value) { BillingContent(selected.value, onBack = {}) } }
        awaitLabel("Fixture account")
        compose.onNodeWithText("Fixture account").performClick()
        awaitLabel("Balance 12.345678 EUR")
        compose.runOnIdle { first.offline = true }
        compose.onNodeWithText("Refresh").performClick()
        awaitLabel("Could not load billing data. Refresh to retry.")
        compose.onNodeWithText("Balance 12.345678 EUR").assertDoesNotExist()
        compose.runOnIdle {
            first.offline = false
            first.account = first.account.copy(balance = "11.745678")
            first.charges = List(2) { MobileCharge("call", "2026-12-01", 60, "0.600000", "EUR", "Backup", "INV-18") }
        }
        repeat(2) {
            compose.onNodeWithText("Refresh").performClick()
            awaitLabel("Balance 11.745678 EUR")
            val charge = "2026-12-01 · 60 billed seconds · 0.600000 EUR"
            compose.onNode(hasScrollToIndexAction()).performScrollToNode(hasText(charge))
            awaitLabel(charge)
            awaitLabel("Gateway used Backup")
            awaitLabel("Posted invoice INV-18")
            compose.onNode(hasScrollToIndexAction()).performScrollToNode(hasText("Refresh"))
        }
        compose.runOnIdle { selected.value = second }
        awaitLabel("Other account")
        compose.onNodeWithText("Other account").performClick()
        awaitLabel("Balance 30.000000 EUR")
        compose.onNodeWithText("Balance 11.745678 EUR").assertDoesNotExist()
    }

    @Test
    fun remainingLimitsIncludeOtherOpenHoldAndDisappearOnLegacyResponse() {
        val fixture = BillingFixture(monthlySupported = true)
        fixture.account = fixture.account.copy(balance = "9.399999", currency = "USD",
            dailyLimit = "5.000000", monthlyLimit = "12.000000")
        fixture.budget = MobileBillingBudget("within", "0.600001", "Asia/Kuwait",
            reserved = "0.600001", monthlySpend = "0.600001")
        compose.setContent { BillingContent(fixture, onBack = {}) }
        awaitLabel("Fixture account")
        compose.onNodeWithText("Fixture account").performClick()
        val daily = "Remaining daily limit after holds 3.799998 USD"
        val monthly = "Remaining monthly limit after holds 10.799998 USD"
        awaitLabel(daily)
        awaitLabel(monthly)
        compose.runOnIdle {
            fixture.budget = MobileBillingBudget("within", "0.600001", "UTC")
        }
        compose.onNodeWithText("Refresh").performClick()
        awaitLabel("Billing time zone UTC")
        compose.onNodeWithText(daily).assertDoesNotExist()
        compose.onNodeWithText(monthly).assertDoesNotExist()
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class BillingFixture(private val monthlySupported: Boolean = false) : BillingApiService {
        var offline = false
        var charges = emptyList<MobileCharge>()
        var budget: MobileBillingBudget? = null
        var account = MobileBillingAccount("fixture-account", "Fixture account", "EUR", "12.345678", true, type = if (monthlySupported) "prepaid" else null)

        override suspend fun accounts(page: Int) = BillingPage(listOf(account), page, 1)

        override suspend fun account(id: String) = MobileBillingDetail(
            account = account.also {
                if (offline) throw java.io.IOException("Offline")
                check(it.id == id)
            },
            charges = charges,
            budget = budget ?: MobileBillingBudget(if (account.dailyLimit == null) "within" else "daily", "1.250000", "UTC",
                reserved = if (monthlySupported) "0.749999" else null,
                monthlySpend = if (monthlySupported) "3.250000" else null),
            ledger = emptyList(),
            reconciliation = MobileBillingReconciliation("balanced"),
            extensions = emptyList(),
            assignedExtensions = emptyList(),
        )

        override suspend fun updateLimits(id: String, limits: MobileBillingLimits): BillingSaved {
            check(id == account.id && limits.credit.isEmpty())
            if (monthlySupported) {
                check(limits.monthly == "4.00" && limits.daily.isEmpty())
                account = account.copy(monthlyLimit = "4.000000")
            } else {
                check(limits.monthly == null && limits.daily == "1.25")
                account = account.copy(dailyLimit = "1.250000")
            }
            return BillingSaved(true)
        }

        override suspend fun assign(id: String, assignment: MobileBillingAssignment): BillingSaved = error("Unused")
        override suspend fun adjust(id: String, adjustment: MobileBillingAdjustment): BillingSaved = error("Unused")
        override suspend fun invoices(page: Int) = MobileInvoicePage(BillingPage(emptyList(), page, 1))
        override suspend fun invoice(id: String): MobileInvoice = error("Unused")
        override suspend fun draft(period: MobileInvoiceDraft): MobileInvoice = error("Unused")
    }
}

package com.nexvary.cx

import com.nexvary.cx.data.MobileBillingAccount
import com.nexvary.cx.data.MobileBillingBudget
import com.nexvary.cx.data.MobileBillingDetail
import com.nexvary.cx.data.MobileBillingReconciliation
import com.nexvary.cx.data.MobileCharge
import com.nexvary.cx.data.reviewedFor
import org.junit.Assert.assertEquals
import org.junit.Assert.assertThrows
import org.junit.Test

class SettlementSnapshotTest {
    private val charge = MobileCharge("call", "2026-12-01", 60, "0.60", "EUR")
    private val detail = MobileBillingDetail(
        MobileBillingAccount("account", "Test", "EUR", "10", true),
        MobileBillingBudget("within", "0.60", "UTC"), emptyList(),
        MobileBillingReconciliation("balanced"), emptyList(), emptyList(), listOf(charge)
    )

    @Test fun acceptsOnlyIdenticalReplayAndPreservesSeparateCharges() {
        val other = charge.copy(id = "other")
        val replay = detail.copy(charges = listOf(charge, other, charge))
        assertEquals(listOf(charge, other), replay.reviewedFor("account").charges)
        assertThrows(IllegalStateException::class.java) { detail.reviewedFor("foreign") }
        for (bad in listOf(charge.copy(amount = "1.00"), charge.copy(currency = "USD"), charge.copy(id = ""))) {
            assertThrows(IllegalStateException::class.java) {
                detail.copy(charges = listOf(charge, bad)).reviewedFor("account")
            }
        }
    }
}

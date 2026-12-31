package com.nexvary.cx

import com.nexvary.cx.data.*
import com.nexvary.cx.phone.PhoneCall
import com.nexvary.cx.phone.mergeHistory
import com.nexvary.cx.sip.registrationDelay
import com.nexvary.cx.ui.server.exportInvoice
import com.nexvary.cx.ui.server.remainingDaily
import kotlinx.coroutines.test.runTest
import org.junit.Assert.*
import org.junit.Test

class Update18Test {
    private val info = MobileBillingDetail(
        MobileBillingAccount("a", "Synthetic", "KWD", "2.000001", true, type = "prepaid"),
        MobileBillingBudget("within", "0.10", "Asia/Kuwait", "1.000001", "0.5", "0.8"),
        emptyList(), MobileBillingReconciliation("balanced"), emptyList(), emptyList()
    )

    @Test fun lowBalanceUsesExactNetFundsAndFailsClosed() {
        assertTrue(lowBalance(info, "a", "KWD", "1"))
        assertFalse(lowBalance(info, "a", "KWD", "0.999999"))
        assertFalse(lowBalance(info, "a", "USD", "2"))
        assertFalse(lowBalance(info, "b", "KWD", "2"))
        assertFalse(lowBalance(info.copy(account = info.account.copy(enabled = false)), "a", "KWD", "2"))
        assertFalse(lowBalance(info.copy(budget = info.budget.copy(reserved = null)), "a", "KWD", "2"))
        assertFalse(lowBalance(info.copy(reconciliation = MobileBillingReconciliation("mismatch")), "a", "KWD", "2"))
        assertFalse(lowBalance(info.copy(account = info.account.copy(type = "postpaid")), "a", "KWD", "2"))
    }

    @Test fun revokedGrantAndRestoredBalanceSuppressNotification() = runTest {
        for (revokeAt in 1..3) {
            var checks = 0
            assertFalse(verifyLowBalance("a", "KWD", "1", { ++checks != revokeAt }) { info })
        }
        var reads = 0
        assertFalse(verifyLowBalance("a", "KWD", "1", { true }) {
            if (++reads == 1) info else info.copy(budget = info.budget.copy(reserved = "0"))
        })
        assertTrue(verifyLowBalance("a", "KWD", "1", { true }) { info })
        val refused = runCatching {
            var first = true
            verifyLowBalance("a", "KWD", "1", { true }) {
                if (!first) throw SecurityException()
                first = false
                info
            }
        }
        assertTrue(refused.exceptionOrNull() is SecurityException)
    }

    @Test fun onlyTheStillAuthorizedReceiverPostsAndAcknowledges() = runTest {
        for (revoked in listOf(true, false)) {
            val key = java.util.UUID.randomUUID().toString()
            var allowed = true
            var posted = 0
            var acknowledgements = 0
            val endpoint = object : BalanceDeliveryApi {
                override suspend fun claim(id: String) = AlertClaim(key)
                override suspend fun receive(id: String, lease: String): AlertOffer {
                    assertEquals(key, lease)
                    allowed = !revoked
                    return AlertOffer(key, "low_balance")
                }
                override suspend fun result(id: String, lease: String, result: AlertResult): AlertResult {
                    assertEquals("acknowledged", result.state)
                    acknowledgements++
                    return result
                }
            }
            deliverVerifiedBalance(endpoint, "account", { allowed }, { true }) {
                assertEquals(key, it)
                posted++
                true
            }
            assertEquals(if (revoked) 0 else 1, posted)
            assertEquals(posted, acknowledgements)
        }
    }

    @Test fun delayedPostingAndGatewayReplaceOnePendingRow() {
        val pending = PhoneCall("cdr", outgoing = true, internal = false, status = "answered", time = 1L,
            duration = 31, talk = 31, settlement = "pending")
        val final = pending.copy(settlement = "posted", cost = "0.600000 USD", gateway = "Final leg")
        assertEquals(listOf(final), mergeHistory(listOf(pending), listOf(final, final)))
        assertEquals(listOf(final), mergeHistory(emptyList(), listOf(pending, final, final)))
        assertEquals("0.600000 USD", final.cost)
        assertEquals("Final leg", final.gateway)
    }

    @Test fun remainingLimitsUseTheSameHoldAndRefuseUnknownReservations() {
        assertEquals("0.899999", remainingDaily("2", info.budget.dailySpend, info.budget.reserved))
        assertEquals("1.199999", remainingDaily("3", info.budget.monthlySpend!!, info.budget.reserved))
        assertNull(remainingDaily("2", info.budget.dailySpend, null))
        assertEquals("0.899999", remainingDaily("2", "1.100001", "0"))
    }

    @Test fun changedDueDateCannotBeExported() = runTest {
        val invoice = MobileInvoice("i", "INV-i", status = "issued", total = "1.123", currency = "KWD", dueDate = "2030-02-10")
        var writes = 0
        val result = runCatching {
            exportInvoice(invoice, invoice, { byteArrayOf(1) }, { invoice.copy(dueDate = "2030-03-10") }) { writes++ }
        }
        assertTrue(result.isFailure)
        assertEquals(0, writes)
    }

    @Test fun registrationBackoffIsBoundedAndNeverRetriesCredentialFailures() {
        assertEquals(listOf(3000L, 6000L, 12000L, 24000L, 48000L), (0..4).map { registrationDelay(503, it) })
        assertNull(registrationDelay(408, 5))
        for (code in listOf(401, 403, 407, 404, 429)) assertNull(registrationDelay(code, 0))
    }
}

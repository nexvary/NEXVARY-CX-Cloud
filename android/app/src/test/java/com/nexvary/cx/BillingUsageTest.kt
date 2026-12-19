package com.nexvary.cx

import com.nexvary.cx.ui.server.remainingDaily
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class BillingUsageTest {
    @Test fun deductsOutstandingReservations() {
        assertEquals("0.000001", remainingDaily("5", "4.25", "0.749999"))
        assertEquals("0", remainingDaily("5", "4.25", "1"))
        assertNull(remainingDaily("5", "4.25", null))
        assertNull(remainingDaily("5", "4.25", "-1"))
    }

    @Test fun exactRemainingLimit() {
        assertEquals("9.999999", remainingDaily("20.00", "10.000000", "0.000001"))
        assertEquals("0.000001", remainingDaily("10000000.000001", "10000000.000000"))
        assertEquals("0", remainingDaily("1", "1.1"))
        assertNull(remainingDaily(null, "1"))
        assertNull(remainingDaily("20", "-1"))
    }
}

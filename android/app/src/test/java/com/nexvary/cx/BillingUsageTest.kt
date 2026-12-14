package com.nexvary.cx

import com.nexvary.cx.ui.server.remainingDaily
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class BillingUsageTest {
    @Test fun exactRemainingLimit() {
        assertEquals("0.000001", remainingDaily("10000000.000001", "10000000.000000"))
        assertEquals("0", remainingDaily("1", "1.1"))
        assertNull(remainingDaily(null, "1"))
        assertNull(remainingDaily("20", "-1"))
    }
}

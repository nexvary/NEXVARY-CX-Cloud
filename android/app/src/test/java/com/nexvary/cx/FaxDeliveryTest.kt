package com.nexvary.cx

import com.nexvary.cx.ui.server.faxInProgress
import com.nexvary.cx.ui.server.faxMayRetry
import com.nexvary.cx.ui.server.faxReviewed
import org.junit.Assert.*
import org.junit.Test

class FaxDeliveryTest {
    @Test fun requireEveryRenderedPageInTheCurrentDocument() {
        assertFalse(faxReviewed(0, emptySet()))
        assertFalse(faxReviewed(3, setOf(0, 2)))
        assertFalse(faxReviewed(2, setOf(0, 2)))
        assertTrue(faxReviewed(2, setOf(1, 0)))
    }

    @Test fun retryOnlyExplicitlyAuthorisedInternalFailures() {
        assertTrue(faxMayRetry("failed", true, null))
        assertFalse(faxMayRetry("failed", false, null))
        assertFalse(faxMayRetry("failed", true, "+12025550123"))
        for (state in listOf("uncertain", "delivered", "queued", "submitted", "dispatching", "unknown")) {
            assertFalse(faxMayRetry(state, true, null))
        }
    }

    @Test fun refreshOnlyPendingTransfers() {
        for (state in listOf("queued", "dispatching", "submitted")) assertTrue(faxInProgress(state))
        for (state in listOf("delivered", "failed", "uncertain", "unknown")) assertFalse(faxInProgress(state))
    }
}

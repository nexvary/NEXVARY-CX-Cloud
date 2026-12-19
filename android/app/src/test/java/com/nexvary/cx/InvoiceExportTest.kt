package com.nexvary.cx

import com.nexvary.cx.data.MobileInvoice
import com.nexvary.cx.ui.server.exportInvoice
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class InvoiceExportTest {
    private val invoice = MobileInvoice("fixture", "draft", status = "draft", total = "0.13", currency = "USD")

    @Test fun neverWritesRevokedChangedOrUnmatchedDocuments() = runTest {
        var writes = 0
        for (request in listOf(null, invoice.copy(id = "other"), invoice)) {
            val failure = runCatching {
                exportInvoice(request, invoice, { byteArrayOf(1) }, { invoice.copy(total = "0.14") }) { writes++ }
            }
            assertTrue(failure.exceptionOrNull() is IllegalStateException)
        }
        val revoked = runCatching {
            exportInvoice(invoice, invoice, { byteArrayOf(1) }, { throw SecurityException() }) { writes++ }
        }
        assertTrue(revoked.exceptionOrNull() is SecurityException)
        assertEquals(0, writes)
    }

    @Test fun rechecksAfterRenderingAndWritesOnlyTheReviewedInvoice() = runTest {
        val events = mutableListOf<String>()
        exportInvoice(invoice, invoice, { events.add("render"); byteArrayOf(1) }, {
            events.add(it)
            invoice
        }) { events.add("write") }
        assertEquals(listOf("render", "fixture", "write"), events)
    }
}

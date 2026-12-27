package com.nexvary.cx

import android.graphics.pdf.PdfRenderer
import android.os.ParcelFileDescriptor
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.data.MobileInvoice
import com.nexvary.cx.ui.server.exportInvoice
import com.nexvary.cx.ui.server.invoiceDocument
import kotlinx.coroutines.runBlocking
import org.junit.Test
import java.io.File

class InvoiceDeviceTest {
    @Test fun revokedGrantLeavesNoPdfAndAuthorizedExportOpens() = runBlocking {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        val entry = MobileInvoice("fixture", "INV-18", status = "issued", total = "1.20",
            currency = "EUR", subtotal = "1.00", tax = "0.20", dueDate = "2026-09-01")
        val file = File(context.cacheDir, "invoice-${java.util.UUID.randomUUID()}.pdf")
        val render = { invoiceDocument(context, entry, "Issued") }
        try {
            val failure = runCatching {
                exportInvoice(entry, entry, render, { throw SecurityException() }, file::writeBytes)
            }.exceptionOrNull()
            check(failure is SecurityException && !file.exists())
            exportInvoice(entry, entry, render, { entry }, file::writeBytes)
            PdfRenderer(ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY)).use {
                check(it.pageCount == 1)
                it.openPage(0).use { page -> check(page.width > 0 && page.height > 0) }
            }
        } finally {
            file.delete()
        }
    }
}

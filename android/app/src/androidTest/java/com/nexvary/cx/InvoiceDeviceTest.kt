package com.nexvary.cx

import android.graphics.Bitmap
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
            val changed = runCatching {
                exportInvoice(entry, entry, render, { entry.copy(total = "9.80") }, file::writeBytes)
            }.exceptionOrNull()
            check(changed is IllegalStateException && !file.exists())
            val approved = render()
            exportInvoice(entry, entry, { approved }, { entry }, file::writeBytes)
            check(file.readBytes().contentEquals(approved))
            val original = totalPixels(file)
            file.writeBytes(invoiceDocument(context, entry.copy(total = "9.80"), "Issued"))
            check(!original.contentEquals(totalPixels(file)))
            file.writeBytes(approved)
            PdfRenderer(ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY)).use {
                check(it.pageCount == 1)
                it.openPage(0).use { page -> check(page.width > 0 && page.height > 0) }
            }
        } finally {
            file.delete()
        }
    }

    private fun totalPixels(file: File): IntArray {
        val bitmap = Bitmap.createBitmap(595, 842, Bitmap.Config.ARGB_8888)
        try {
            PdfRenderer(ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY)).use { renderer ->
                renderer.openPage(0).use { page ->
                    page.render(bitmap, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY)
                }
            }
            return IntArray(595 * 40).also { bitmap.getPixels(it, 0, 595, 0, 455, 595, 40) }
        } finally {
            bitmap.recycle()
        }
    }
}

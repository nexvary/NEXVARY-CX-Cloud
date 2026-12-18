package com.nexvary.cx

import android.graphics.Bitmap
import android.graphics.Color
import android.graphics.pdf.PdfDocument
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.ui.server.boundedPdf
import com.nexvary.cx.ui.server.cameraPdf
import com.nexvary.cx.ui.server.renderFax
import java.io.ByteArrayOutputStream
import java.io.File
import org.junit.Assert.*
import org.junit.Test

class FaxDocumentTest {
    @Test fun cameraAndMultipageImport() {
        val cache = InstrumentationRegistry.getInstrumentation().targetContext.cacheDir
        val source = File.createTempFile("photo", ".jpg", cache)
        try {
            val image = Bitmap.createBitmap(320, 240, Bitmap.Config.ARGB_8888)
            image.eraseColor(Color.BLACK)
            source.outputStream().use { assertTrue(image.compress(Bitmap.CompressFormat.JPEG, 95, it)) }
            image.recycle()
            val (page, count) = renderFax(cache, cameraPdf(source), 0)
            assertEquals(1, count)
            assertEquals(Color.BLACK, page.getPixel(page.width / 2, page.height / 2))
            page.recycle()
        } finally { source.delete() }
        val bytes = ByteArrayOutputStream()
        val pdf = PdfDocument()
        try {
            for (i in 1..2) {
                val page = pdf.startPage(PdfDocument.PageInfo.Builder(612, 792, i).create())
                page.canvas.drawColor(if (i == 1) Color.WHITE else Color.BLACK)
                pdf.finishPage(page)
            }
            pdf.writeTo(bytes)
        } finally {
            pdf.close()
        }
        val imported = boundedPdf(bytes.toByteArray().inputStream(), bytes.size())
        val (second, count) = renderFax(cache, imported, 1)
        assertEquals(2, count)
        assertEquals(Color.BLACK, second.getPixel(100, 100))
        second.recycle()
        assertTrue(runCatching { boundedPdf(imported.inputStream(), imported.size - 1) }.isFailure)
    }
}

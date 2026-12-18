package com.nexvary.cx

import androidx.compose.runtime.mutableStateOf
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.assertIsNotEnabled
import androidx.compose.ui.test.performScrollTo
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.ui.Modifier
import com.nexvary.cx.ui.server.FaxPreview
import com.nexvary.cx.ui.server.faxReviewed
import org.junit.Rule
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
    @get:Rule val compose = createComposeRule()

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
        val first = renderFax(cache, imported, 0).first
        val pageIndex = mutableStateOf(0)
        val viewed = mutableStateOf(emptySet<Int>())
        compose.setContent {
            Column(Modifier.verticalScroll(rememberScrollState())) {
                FaxPreview(if (pageIndex.value == 0) first else second, pageIndex.value, count,
                    true, false, viewed.value, { pageIndex.value = it },
                    { viewed.value = viewed.value + pageIndex.value })
            }
        }
        val review = compose.onNodeWithText("Confirm this page")
        review.performScrollTo().performClick()
        review.assertIsNotEnabled()
        compose.runOnIdle { assertFalse(faxReviewed(count, viewed.value)) }
        compose.onNodeWithText("Next").performScrollTo().performClick()
        compose.onNodeWithText("2 / 2").assertExists()
        review.performScrollTo().performClick()
        compose.runOnIdle { assertTrue(faxReviewed(count, viewed.value)) }
        assertTrue(runCatching { boundedPdf(imported.inputStream(), imported.size - 1) }.isFailure)
    }
}

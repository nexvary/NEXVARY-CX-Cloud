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
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onAllNodesWithText
import com.nexvary.cx.ui.server.*
import com.nexvary.cx.data.*
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.ResponseBody.Companion.toResponseBody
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
    @org.junit.Test fun combinesTwoJpegsAndRejectsOversizedSelection() {
        val cache = androidx.test.platform.app.InstrumentationRegistry.getInstrumentation().targetContext.cacheDir
        val files = mutableListOf<File>()
        try {
            for (color in listOf(android.graphics.Color.RED, android.graphics.Color.BLUE)) {
                val file = File.createTempFile("page-", ".jpg", cache)
                files.add(file)
                val bitmap = android.graphics.Bitmap.createBitmap(120, 160, android.graphics.Bitmap.Config.ARGB_8888)
                bitmap.eraseColor(color)
                file.outputStream().use { check(bitmap.compress(android.graphics.Bitmap.CompressFormat.JPEG, 90, it)) }
                bitmap.recycle()
            }
            val bytes = com.nexvary.cx.ui.server.faxPhotos(files)
            for (i in files.indices) {
                val (image, count) = com.nexvary.cx.ui.server.renderFax(cache, bytes, i)
                check(count == 2)
                val pixel = image.getPixel(image.width / 2, image.height / 2)
                check((android.graphics.Color.red(pixel) > android.graphics.Color.blue(pixel)) == (i == 0))
                image.recycle()
            }
            check(runCatching { com.nexvary.cx.ui.server.faxPhotos(List(6) { files.first() }) }.isFailure)
        } finally { files.forEach { it.delete() } }
    }

    @get:Rule val compose = createComposeRule()

    @Test fun inboxDeliveryStatesAndExplicitRetry() {
        val retried = mutableListOf<String>()
        val api = object : FaxApiService {
            override suspend fun boxes(page: Int) = FaxPage(listOf(FaxBox("a", "Lab inbox")), 1)
            override suspend fun receipts(box: String, page: Int): FaxPage<FaxReceipt> {
                check(box == "a")
                return FaxPage(listOf(FaxReceipt("b", true, 2, "Lab receipt")), 1)
            }
            override suspend fun pdf(box: String, id: String): okhttp3.ResponseBody = error("unexpected download")
            override suspend fun send(line: okhttp3.RequestBody, delay: okhttp3.RequestBody,
                                      document: okhttp3.MultipartBody.Part): FaxAccepted = error("unexpected send")
            override suspend fun retry(id: String): FaxAccepted {
                retried.add(id)
                return FaxAccepted(id)
            }
            override suspend fun outbox(page: Int, filter: String?): FaxOutbox {
                val state = when (filter) {
                    null, "scheduled" -> "queued"
                    "sending" -> "submitted"
                    "archive" -> "delivered"
                    else -> requireNotNull(filter)
                }
                val job = FaxJob("lab-$filter", null, 2, state, state in listOf("failed", "uncertain"),
                    "created", "deadline", delayed = filter == "scheduled",
                    confirmedAt = if (state == "delivered" || state == "uncertain") "receipt-time" else null,
                    attempts = if (state == "failed") listOf(FaxAttempt(code = 6, started = "start",
                        reason = mapOf("en" to "Modem training failed"))) else emptyList())
                return FaxOutbox(FaxPage(listOf(job), 1), emptyList())
            }
        }
        val vm = FaxViewModel(api)
        compose.setContent { FaxScreen(onBack = {}, viewModel = vm) }
        fun waitForText(text: String) {
            compose.waitUntil(10000) {
                compose.onAllNodesWithText(text, substring = true).fetchSemanticsNodes().isNotEmpty()
            }
        }
        waitForText("Lab inbox")
        compose.onNodeWithText("Lab inbox").performClick()
        waitForText("Lab receipt")
        compose.onNodeWithText("Back").performClick()
        compose.onNodeWithText("Outbox").performClick()
        waitForText("lab-null")
        waitForText("Queued ·")
        for ((key, label) in listOf("sending" to "In progress", "scheduled" to "Scheduled",
            "archive" to "Delivered", "delivered" to "Delivered", "uncertain" to "Result unknown", "failed" to "Failed")) {
            compose.onNodeWithTag("faxFilter").performClick()
            compose.onNodeWithTag("faxFilter-$key").performClick()
            waitForText("lab-$key")
            waitForText("$label ·")
            if (key in listOf("archive", "delivered")) waitForText("Switch confirmed 2 pages · receipt-time")
            if (key == "uncertain") compose.onNodeWithText("Switch confirmed 2 pages · receipt-time").assertDoesNotExist()
            if (key != "failed") compose.onNodeWithText("Retry internal fax").assertDoesNotExist()
        }
        waitForText("T.30 6 · Modem training failed")
        compose.onNodeWithText("Retry internal fax").performScrollTo().performClick()
        compose.runOnIdle { assertTrue(retried.isEmpty()) }
        compose.onNodeWithTag("faxConfirm").performClick()
        waitForText("lab-null")
        compose.runOnIdle { assertEquals(listOf("lab-failed"), retried) }
    }

    @Test fun documentWritesRejectWrongTypeAndBrokenHeaders() {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        val resolver = context.contentResolver
        val dir = File(context.cacheDir, "fax-camera").also { it.mkdirs() }
        val file = File.createTempFile("export-", ".tmp", dir)
        try {
            val uri = androidx.core.content.FileProvider.getUriForFile(context, context.packageName + ".faxcamera", file)
            val wave = android.util.Base64.decode("UklGRigAAABXQVZFZm10IBAAAAABAAEAQB8AAIA+AAACABAAZGF0YQQAAAAAAAAA", 0)
            fun write(bytes: ByteArray, type: String) = kotlinx.coroutines.runBlocking {
                saveWave(resolver, uri, bytes.toResponseBody(type.toMediaType()))
            }
            assertTrue(runCatching { write(wave, "text/html") }.isFailure)
            assertTrue(runCatching { write(wave.copyOf(46), "audio/wav") }.isFailure)
            assertTrue(runCatching { write(ByteArray(48), "audio/wav") }.isFailure)
            assertEquals(0L, file.length())
            write(wave, "audio/wav")
            assertArrayEquals(wave, file.readBytes())
            val pdf = "%PDF-1.4\n%%EOF".toByteArray()
            assertTrue(runCatching { receivedPdf(pdf.toResponseBody("text/html".toMediaType())) }.isFailure)
            saveFax(resolver, uri, receivedPdf(pdf.toResponseBody("application/pdf".toMediaType())))
            assertArrayEquals(pdf, file.readBytes())
        } finally { file.delete() }
    }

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

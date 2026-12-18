package com.nexvary.cx.ui.server

import android.graphics.*
import android.graphics.pdf.PdfDocument
import android.graphics.pdf.PdfRenderer
import android.media.ExifInterface
import android.os.ParcelFileDescriptor
import java.io.ByteArrayOutputStream
import java.io.File
import java.io.InputStream

internal fun boundedPdf(input: InputStream, max: Int): ByteArray {
    val output = ByteArrayOutputStream()
    val chunk = ByteArray(16384)
    while (true) {
        val count = input.read(chunk)
        if (count < 0) break
        require(count > 0 && output.size() + count <= max)
        output.write(chunk, 0, count)
    }
    return output.toByteArray().also { require(it.take(5) == "%PDF-".toByteArray().toList()) }
}

internal fun cameraPdf(file: File): ByteArray {
    require(file.length() in 1..24000000L)
    val options = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    BitmapFactory.decodeFile(file.path, options)
    require(options.outWidth in 1..16000 && options.outHeight in 1..16000)
    while (maxOf(options.outWidth, options.outHeight) / options.inSampleSize.coerceAtLeast(1) > 2350)
        options.inSampleSize = options.inSampleSize.coerceAtLeast(1) * 2
    options.inJustDecodeBounds = false
    val angle = when (ExifInterface(file.path).getAttributeInt(ExifInterface.TAG_ORIENTATION, 1)) {
        6 -> 90f
        3 -> 180f
        8 -> 270f
        else -> 0f
    }
    val bitmap = requireNotNull(BitmapFactory.decodeFile(file.path, options))
    val pdf = PdfDocument()
    try {
        val page = pdf.startPage(PdfDocument.PageInfo.Builder(612, 792, 1).create())
        val rect = RectF(0f, 0f, bitmap.width.toFloat(), bitmap.height.toFloat())
        val matrix = Matrix().apply { setRotate(angle); mapRect(rect) }
        val fit = Matrix().apply { setRectToRect(rect, RectF(12f, 12f, 600f, 780f), Matrix.ScaleToFit.CENTER) }
        matrix.postConcat(fit)
        page.canvas.drawBitmap(bitmap, matrix, Paint(Paint.FILTER_BITMAP_FLAG))
        pdf.finishPage(page)
        return ByteArrayOutputStream().also { pdf.writeTo(it) }.toByteArray().also { require(it.size <= 4194304) }
    } finally { pdf.close(); bitmap.recycle() }
}

internal fun renderFax(cache: File, bytes: ByteArray, index: Int): Pair<Bitmap, Int> {
    val file = File.createTempFile("cx-fax-", ".pdf", cache)
    try {
        file.writeBytes(bytes)
        ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY).use { fd ->
            PdfRenderer(fd).use { renderer ->
                require(renderer.pageCount in 1..50)
                renderer.openPage(index).use { page ->
                    require(page.width > 0 && page.height > 0)
                    val scale = 1500f / maxOf(page.width, page.height)
                    val bitmap = Bitmap.createBitmap((page.width * scale).toInt().coerceAtLeast(1),
                        (page.height * scale).toInt().coerceAtLeast(1), Bitmap.Config.ARGB_8888)
                    bitmap.eraseColor(Color.WHITE)
                    page.render(bitmap, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY)
                    return bitmap to renderer.pageCount
                }
            }
        }
    } finally { file.delete() }
}

internal fun receivedPdf(body: okhttp3.ResponseBody): ByteArray = body.use {
    val type = it.contentType()
    require(type?.type == "application" && type.subtype == "pdf")
    val length = it.contentLength()
    require(length <= 16777216)
    boundedPdf(it.byteStream(), 16777216).also { bytes ->
        require(length == -1L || bytes.size.toLong() == length)
    }
}

internal fun saveFax(resolver: android.content.ContentResolver, uri: android.net.Uri, data: ByteArray) {
    require(uri.scheme == "content")
    requireNotNull(resolver.openOutputStream(uri, "wt")).use { it.write(data) }
}

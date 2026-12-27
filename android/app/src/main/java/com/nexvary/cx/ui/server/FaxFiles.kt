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

internal fun cameraPdf(file: File): ByteArray = faxPhotos(listOf(file))

internal fun faxPhotos(files: List<File>): ByteArray {
    require(files.size in 1..5)
    val pdf = PdfDocument()
    try {
        files.forEachIndexed { index, file -> appendPhoto(pdf, file, index + 1) }
        val bytes = ByteArrayOutputStream()
        val limited = object : java.io.OutputStream() {
            override fun write(b: Int) {
                require(bytes.size() < 4194304)
                bytes.write(b)
            }
            override fun write(b: ByteArray, off: Int, len: Int) {
                require(len <= 4194304 - bytes.size())
                bytes.write(b, off, len)
            }
        }
        pdf.writeTo(limited)
        return bytes.toByteArray()
    } finally { pdf.close() }
}

private fun appendPhoto(pdf: PdfDocument, file: File, number: Int) {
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
    try {
        val page = pdf.startPage(PdfDocument.PageInfo.Builder(612, 792, number).create())
        val rect = RectF(0f, 0f, bitmap.width.toFloat(), bitmap.height.toFloat())
        val matrix = Matrix().apply { setRotate(angle); mapRect(rect) }
        val fit = Matrix().apply { setRectToRect(rect, RectF(12f, 12f, 600f, 780f), Matrix.ScaleToFit.CENTER) }
        matrix.postConcat(fit)
        try {
            page.canvas.drawBitmap(bitmap, matrix, Paint(Paint.FILTER_BITMAP_FLAG))
        } finally { pdf.finishPage(page) }
    } finally { bitmap.recycle() }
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

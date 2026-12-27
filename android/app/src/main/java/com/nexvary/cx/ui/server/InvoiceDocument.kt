package com.nexvary.cx.ui.server

import android.content.Context
import android.graphics.Color
import android.graphics.Paint
import android.graphics.pdf.PdfDocument
import android.view.View
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import com.nexvary.cx.R
import com.nexvary.cx.data.BillingApiService
import com.nexvary.cx.data.MobileInvoice
import java.io.ByteArrayOutputStream
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.currentCoroutineContext
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

internal suspend fun exportInvoice(
    requested: MobileInvoice?,
    displayed: MobileInvoice,
    render: () -> ByteArray,
    refresh: suspend (String) -> MobileInvoice,
    write: (ByteArray) -> Unit,
) {
    check(requested == displayed)
    val bytes = render()
    // Recheck the server grant and the entire snapshot before opening a writable URI.
    check(refresh(displayed.id) == displayed)
    currentCoroutineContext().ensureActive()
    write(bytes)
}

@Composable
internal fun InvoiceDownload(api: BillingApiService, entry: MobileInvoice, status: String, onBusy: (Boolean) -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var saving by remember(entry.id) { mutableStateOf(false) }
    var result by remember(entry.id) { mutableStateOf<Int?>(null) }
    var pending by remember(entry) { mutableStateOf<MobileInvoice?>(null) }
    SideEffect { onBusy(saving || pending != null) }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument("application/pdf")) { uri ->
        val requested = pending
        pending = null
        if (uri != null) {
            saving = true
            scope.launch {
                try {
                    withContext(Dispatchers.IO) {
                        exportInvoice(requested, entry, { invoiceDocument(context, entry, status) }, api::invoice) { data ->
                            checkNotNull(context.contentResolver.openOutputStream(uri, "wt")).use { it.write(data) }
                        }
                    }
                    result = R.string.billing_download_ok
                } catch (cancelled: CancellationException) {
                    throw cancelled
                } catch (_: Exception) {
                    result = R.string.billing_download_failed
                } finally {
                    saving = false
                }
            }
        }
    }
    OutlinedButton(enabled = !saving && pending == null, onClick = {
        result = null
        try {
            pending = entry
            launcher.launch("NEXVARY-" + entry.id + ".pdf")
        } catch (_: android.content.ActivityNotFoundException) {
            pending = null
            result = R.string.billing_download_failed
        }
    }) { Text(stringResource(R.string.billing_download_pdf)) }
    result?.let { Text(stringResource(it)) }
}

internal fun invoiceDocument(context: Context, entry: MobileInvoice, status: String): ByteArray {
    val rtl = context.resources.configuration.layoutDirection == View.LAYOUT_DIRECTION_RTL
    val paint = Paint(Paint.ANTI_ALIAS_FLAG)
    val stream = ByteArrayOutputStream()
    val document = PdfDocument()
    try {
        val page = document.startPage(PdfDocument.PageInfo.Builder(595, 842, 1).create())
        try {
            val canvas = page.canvas
            fun line(text: String, y: Float, size: Float, color: String, bold: Boolean = false) {
                paint.color = Color.parseColor(color)
                paint.isFakeBoldText = bold
                paint.textSize = size
                paint.textAlign = if (rtl) Paint.Align.RIGHT else Paint.Align.LEFT
                require(text.length <= 120 && text.none { it.isISOControl() })
                while (paint.measureText(text) > 491f && paint.textSize > 9f) paint.textSize -= 1f
                require(paint.measureText(text) <= 491f)
                canvas.drawText(text, if (rtl) 543f else 52f, y, paint)
            }
            paint.color = Color.parseColor("#102945")
            canvas.drawRect(0f, 0f, 595f, 142f, paint)
            line("NEXVARY CX", 57f, 23f, "#FFFFFF", true)
            line(context.getString(R.string.billing_summary), 106f, 20f, "#A6E7DF")
            line(entry.number, 196f, 17f, "#102945", true)
            line(status, 230f, 16f, "#046D69", true)
            line(context.getString(R.string.billing_invoice_period, entry.from ?: "—", entry.to ?: "—"), 285f, 15f, "#102945")
            entry.dueDate?.let { line(context.getString(R.string.billing_due, it), 320f, 15f, "#102945") }
            entry.subtotal?.let { line(context.getString(R.string.billing_subtotal, it, entry.currency), 360f, 16f, "#102945") }
            entry.tax?.let { line(context.getString(R.string.billing_tax, it, entry.currency), 402f, 16f, "#102945") }
            paint.color = Color.parseColor("#E8F5F4")
            canvas.drawRect(32f, 440f, 563f, 515f, paint)
            line(context.getString(R.string.billing_invoice_total, entry.total, entry.currency), 485f, 21f, "#046D69", true)
            line(entry.id, 788f, 11f, "#53697A")
        } finally {
            document.finishPage(page)
        }
        document.writeTo(stream)
    } finally {
        document.close()
    }
    return stream.toByteArray()
}

package com.nexvary.cx.phone

import android.Manifest
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.*

internal fun previewFailure(status: Int, reason: String?, requestId: String?, arabic: Boolean): String {
    fun text(ar: String, en: String) = if (arabic) ar else en
    val message = when (status) {
        401 -> text("انتهت جلسة الخط. سجّل دخول الخط مجددًا.", "Line session expired. Sign in again.")
        403 -> text("رفض الخادم الاتصال. راجع صلاحيات الخط وقيود الوجهة والبوابة.", "Call denied. Check line, destination and gateway restrictions.")
        404 -> when (reason) {
            "destination_unmatched" -> text("الرقم لا يطابق أي مسار صادر مفعّل. تحقق من كل الخانات ومفتاح الدولة.", "No enabled outbound route matches this number. Check every digit and the country code.")
            "no_active_route" -> text("لا يوجد مسار صادر مفعّل.", "No outbound route is enabled.")
            "gateway_unavailable" -> text("البوابة المرتبطة بالمسار غير متاحة.", "The matching route’s gateway is unavailable.")
            "extension_unavailable" -> text("الامتداد غير متاح.", "Extension unavailable.")
            else -> text("تعذّرت مراجعة الوجهة. تحقق من الرقم وإعدادات الخدمة.", "Could not review this destination. Check the number and service settings.")
        }
        409 -> text("الوجهة تتعارض مع خط داخلي أو تحويل.", "Destination conflicts with an internal line or forwarding.")
        422 -> text("تحقّق من صيغة الرقم.", "Check the number format.")
        429 -> text("محاولات كثيرة. انتظر قليلًا.", "Too many attempts. Try again shortly.")
        else -> text("تعذّر على الخادم مراجعة الاتصال.", "Server could not review the call.")
    }
    val id = requestId?.takeIf { it.matches(Regex("[a-f0-9]{32}")) }
    val trace = if (id == null) "" else "\n" + text("معرّف الطلب ", "Request ID ") + "\u2066$id\u2069"
    return "$message (HTTP $status)$trace"
}

typealias StartCall = (String, Boolean, Boolean, Boolean) -> Unit
private data class Request(val target: Target, val video: Boolean, val privateId: Boolean, val quote: Preview? = null)

@Composable
fun callControl(model: PhoneModel, me: Account): StartCall {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var pending by remember(me) { mutableStateOf<Request?>(null) }
    var review by remember(me) { mutableStateOf<Request?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    val ar = Arabic.current
    fun message(arabic: String, english: String) = if (ar) arabic else english
    fun run(req: Request) {
        if (busy) return
        // Recheck after the network round trip in case the selected line changed.
        val line = model.sip.value
        if (model.active !== me || line.extension != me.number || !line.registered || line.inCall) {
            error = if (line.inCall) message("هناك مكالمة جارية.", "A call is already in progress.")
                else message("الخط غير مسجّل على خادم SIP. تحقق من حالة الخط المحدد.", "The selected SIP line is not registered.")
            return
        }
        busy = true
        scope.launch {
            try {
                val preview = model.api.preview(me.bearer(), req.target)
                val dial = preview.checkedDial(req.target)
                val state = model.sip.value
                val external = req.target.mode == "external"
                when {
                    model.active !== me || state.extension != me.number || !state.registered ->
                        error = message("الخط غير مسجّل على خادم SIP. تحقق من حالة الخط المحدد.", "The selected SIP line is not registered.")
                    state.inCall -> error = message("هناك مكالمة جارية.", "A call is already in progress.")
                    dial == null -> error = message("رقم الاتصال لا يطابق الرقم الذي أدخلته.", "Dialed destination mismatch.")
                    external && req.quote == null -> review = req.copy(quote = preview)
                    external && req.quote != preview -> error = message("تغيّر المسار أو السعر. راجع الاتصال مجددًا.", "Route or price changed. Review the call again.")
                    !external && model.lines.none { it.number == preview.target && it.id == preview.id } ->
                        error = message("تغيّر دليل الخطوط. حدّث الدليل.", "Refresh the directory.")
                    else -> model.engine.callPeer(dial, req.video, req.privateId)
                }
            } catch (e: CancellationException) { throw e }
            catch (e: retrofit2.HttpException) {
                val headers = e.response()?.headers()
                error = previewFailure(e.code(), headers?.get("X-Preview-Error"), headers?.get("X-Request-ID"), ar)
            } catch (_: java.io.IOException) {
                error = message("تعذّر الوصول إلى خدمة مراجعة الاتصال.", "Cannot reach the call review service.")
            } catch (_: Exception) {
                error = message("تعذّر إعداد المكالمة. تحقق من حالة الخط.", "Call setup failed. Check the selected line.")
            }
            finally { busy = false }
        }
    }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { results ->
        val request = pending
        pending = null
        if (request != null && results[Manifest.permission.RECORD_AUDIO] == true &&
            (!request.video || results[Manifest.permission.CAMERA] == true)) run(request)
        else error = message("اسمح باستخدام الميكروفون والكاميرا للفيديو عند الحاجة.", "Allow microphone access and camera access for video.")
    }
    if (busy) LinearProgressIndicator(Modifier.fillMaxWidth())
    error?.let { reason -> AlertDialog(onDismissRequest = { error = null },
        text = { Text(reason, Modifier.verticalScroll(rememberScrollState())) },
        confirmButton = { TextButton({ error = null }) { Text(tr("إغلاق","Close")) } }) }
    review?.let { req ->
        AlertDialog(onDismissRequest = { review = null }, title = { Text(tr("اتصال خارجي","External call")) },
            text = { Text(tr("من الخط ","From ") + me.number + "\n" + tr("البوابة المتوقعة ","Expected gateway ") +
                req.quote?.label + "\n\u2066" + req.target.number + "\u2069\n" +
                (req.quote?.estimate?.let { tr("تقدير أول دقيقة شامل رسوم الفتح ", "Estimated first minute incl. setup ") + "\u2066$it\u2069\n" } ?: "") +
                tr("قد تُحتسب رسوم.","Charges may apply."), Modifier.verticalScroll(rememberScrollState())) },
            confirmButton = { Button({ review = null; run(req) }) { Text(tr("اتصال","Call")) } },
            dismissButton = { TextButton({ review = null }) { Text(tr("إلغاء","Cancel")) } })
    }
    return { number, external, video, privateId ->
        if (!busy && pending == null && review == null && validNumber(number, external)) {
            pending = Request(Target(number, if (external) "external" else "internal", if (external) true else null), video, privateId)
            permission.launch(if (video) arrayOf(Manifest.permission.RECORD_AUDIO, Manifest.permission.CAMERA)
                else arrayOf(Manifest.permission.RECORD_AUDIO))
        }
    }
}

@Composable
fun DirectoryPage(model: PhoneModel, me: Account, chat: (Line) -> Unit) {
    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Text(tr("المحادثات","Conversations"), style = MaterialTheme.typography.headlineSmall)
        LineList(model, me, chat, null)
    }
}

@Composable
fun ColumnScope.LineList(model: PhoneModel, me: Account, chat: (Line) -> Unit, call: StartCall?) {
    var search by remember { mutableStateOf("") }
    val scope = rememberCoroutineScope()
    val rows = if (call == null) model.lines.sortedByDescending { it.latest } else model.lines
    val shown = rows.filter { it.id != me.grant.id && (it.number.contains(normalizeNumber(search)) || it.name.contains(search, true)) }
    OutlinedTextField(search, { search = it }, Modifier.fillMaxWidth(), singleLine = true,
        label = { Text(tr("الاسم أو الامتداد","Name or extension")) }, trailingIcon = {
            IconButton({ scope.launch { model.refresh(me) } }) { Icon(Icons.Default.Refresh, tr("تحديث","Refresh")) }
        })
    if (shown.isEmpty()) Text(when (model.reachable) {
        null -> tr("جارٍ التحميل…","Loading…")
        false -> tr("تعذر تحديث الدليل","Directory unavailable")
        true -> tr("لا توجد نتائج","No results")
    }, Modifier.padding(16.dp))
    LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp), contentPadding = PaddingValues(vertical = 12.dp)) {
        items(shown, key = { it.id }) { line ->
            ElevatedCard(onClick = { chat(line) }) {
                Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(line.name.ifBlank { line.number }, style = MaterialTheme.typography.titleMedium)
                        Text(line.number + " · " + when (line.online) {
                            true -> tr("متصل","Online")
                            false -> tr("غير متصل","Offline")
                            null -> tr("غير معروف","Unknown")
                        }, color = if (line.online == true) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    if (call != null) CallButtons(line, call)
                    else {
                        if (line.latest != null) Text(tr("محادثة", "History"), style = MaterialTheme.typography.labelSmall)
                        Icon(Icons.Default.ChatBubble, null, tint = Color(0xFF8E67D8))
                    }
                }
            }
        }
    }
}

@Composable
fun CallButtons(line: Line, call: StartCall) {
    IconButton({ call(line.number, false, false, false) }) { Icon(Icons.Default.Call, tr("صوت","Audio"), tint = Color(0xFF159B81)) }
    IconButton({ call(line.number, false, true, false) }) { Icon(Icons.Default.Videocam, tr("فيديو","Video"), tint = Color(0xFF4086DD)) }
}

package com.nexvary.cx.phone

import android.Manifest
import com.nexvary.cx.sip.ReviewedLine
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

typealias StartCall = (String, Boolean, Boolean, Boolean) -> Unit
private data class Request(val target: Target, val video: Boolean, val privateId: Boolean, val quote: Preview? = null)

@Composable
fun callControl(model: PhoneModel, me: Account, current: () -> Boolean = { true }, onExternal: () -> Unit = {}): StartCall {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var pending by remember(me) { mutableStateOf<Request?>(null) }
    var review by remember(me) { mutableStateOf<Request?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    val ar = Arabic.current
    fun message(arabic: String, english: String) = if (ar) arabic else english
    fun run(req: Request) {
        if (busy || !current()) return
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
                val response = model.api.preview(me.bearer(), req.target)
                ensureActive()
                if (!current() || model.active !== me) return@launch
                if (!response.isSuccessful) throw retrofit2.HttpException(response)
                val preview = checkNotNull(response.body())
                val dial = preview.checkedDial(req.target)
                val state = model.sip.value
                val external = req.target.mode == "external"
                when {
                    model.active !== me || state.extension != me.number || !state.registered ->
                        error = message("الخط غير مسجّل على خادم SIP. تحقق من حالة الخط المحدد.", "The selected SIP line is not registered.")
                    state.inCall -> error = message("هناك مكالمة جارية.", "A call is already in progress.")
                    external && req.privateId && !preview.privacy ->
                        error = previewFailure(403, "privacy_unsupported", response.headers()["X-Request-ID"], ar)
                    dial == null -> error = message("رقم الاتصال لا يطابق الرقم الذي أدخلته.", "Dialed destination mismatch.")
                    external && req.quote == null -> review = req.copy(quote = preview)
                    external && req.quote != preview -> error = message("تغيّر الحساب أو المسار أو السعر. راجع الاتصال مجددًا.", "Account, route or price changed. Review the call again.")
                    !external && model.lines.none { it.number == preview.target && it.id == preview.id } ->
                        error = message("تغيّر دليل الخطوط. حدّث الدليل.", "Refresh the directory.")
                    else -> {
                        model.engine.callPeer(dial, req.video, req.privateId,
                            ReviewedLine(me.number, me.grant.realm, response.headers()["X-Request-ID"].safeTrace(), preview.route.takeIf { req.privateId }))
                        if (external) onExternal()
                    }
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
            text = { Text(tr("نطاق المؤسسة ", "Organization domain ") + "\u2066" + me.grant.realm + "\u2069\n" + tr("من الخط ","From ") + me.number + "\n" +
                (if (req.privateId) tr("قُبل طلب الإخفاء محليًا. لم يُتحقق من عرض الرقم لدى المستلم.", "Privacy approved locally. Recipient display unverified.") + "\n" else tr("دون طلب إخفاء\n", "No privacy request\n")) + tr("البوابة المتوقعة ","Expected gateway ") + req.quote?.label + "\n\u2066" + req.target.number + "\u2069\n" +
                (req.quote?.dial?.takeIf { it != req.target.number }?.let { tr("الرقم المرسل ", "Dialed digits ") + "\u2066$it\u2069\n" } ?: "") +
                (req.quote?.estimate?.let { tr("تقدير أول دقيقة شامل رسوم الفتح ", "Estimated first minute incl. setup ") + "\u2066$it\u2069\n" } ?: tr("تقدير التكلفة غير متاح\n", "Cost estimate unavailable\n")) +
                (req.quote?.affordableSeconds?.let { tr("المدة المتاحة تقديريًا بالثواني ", "Estimated available seconds ") + it + "\n" } ?: "") +
                (req.quote?.holdEstimate?.let { tr("حجز مؤقت متوقع ", "Expected temporary hold ") + "\u2066$it\u2069\n" } ?: "") +
                (req.quote?.let { quote ->
                    if (quote.minimumSeconds != null && quote.incrementSeconds != null) {
                        tr("الحد الأدنى بالثواني ", "Minimum seconds ") + quote.minimumSeconds +
                            tr(" · وحدة التقريب بالثواني ", " · Billing increment in seconds ") + quote.incrementSeconds + "\n"
                    } else if (quote.estimate != null) tr("وحدة التقريب غير متاحة\n", "Billing increment unavailable\n") else ""
                } ?: "") +
                tr("قد تُحتسب رسوم.","Charges may apply."), Modifier.verticalScroll(rememberScrollState())) },
            confirmButton = { Button({ review = null; run(req) }) { Text(tr("اتصال","Call")) } },
            dismissButton = { TextButton({ review = null }) { Text(tr("إلغاء","Cancel")) } })
    }
    return { number, external, video, privateId ->
        if (current() && !busy && pending == null && review == null && validNumber(number, external)) {
            pending = Request(Target(number, if (external) "external" else "internal", if (external) true else null, if (external && privateId) true else null), video, privateId)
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

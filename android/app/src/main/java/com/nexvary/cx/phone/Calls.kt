package com.nexvary.cx.phone

import android.Manifest
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.*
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
fun callControl(model: PhoneModel, me: Account): StartCall {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var pending by remember { mutableStateOf<Request?>(null) }
    var review by remember { mutableStateOf<Request?>(null) }
    var error by remember { mutableStateOf(false) }
    fun run(req: Request) {
        if (busy) return
        busy = true
        scope.launch {
            try {
                val preview = model.api.preview(me.bearer(), req.target)
                check(model.active === me && preview.target == req.target.number)
                val state = model.sip.value
                check(state.registered && state.extension == me.number && !state.inCall)
                if (req.target.mode == "external" && req.quote == null) review = req.copy(quote = preview)
                else {
                    if (req.target.mode == "external") check(req.quote == preview)
                    else check(model.lines.any { it.number == preview.target && it.id == preview.id })
                    model.engine.callPeer(preview.target, req.video, req.privateId)
                }
            } catch (e: CancellationException) { throw e }
            catch (_: Exception) { error = true }
            finally { busy = false }
        }
    }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { results ->
        val request = pending
        pending = null
        if (request != null && results[Manifest.permission.RECORD_AUDIO] == true &&
            (!request.video || results[Manifest.permission.CAMERA] == true)) run(request)
        else error = true
    }
    if (busy) LinearProgressIndicator(Modifier.fillMaxWidth())
    if (error) AlertDialog(onDismissRequest = { error = false },
        text = { Text(tr("تعذر الاتصال. راجع تسجيل الخط والمسار وأذونات الهاتف.","Call unavailable. Check registration, routing and permissions.")) },
        confirmButton = { TextButton({ error = false }) { Text(tr("إغلاق","Close")) } })
    review?.let { req ->
        AlertDialog(onDismissRequest = { review = null }, title = { Text(tr("اتصال خارجي","External call")) },
            text = { Text(tr("من الخط ","From ") + me.number + "\n" + tr("البوابة المتوقعة ","Expected gateway ") +
                req.quote?.label + "\n\u2066" + req.target.number + "\u2069\n" + tr("قد تُحتسب رسوم.","Charges may apply.")) },
            confirmButton = { Button({ review = null; run(req) }) { Text(tr("اتصال","Call")) } },
            dismissButton = { TextButton({ review = null }) { Text(tr("إلغاء","Cancel")) } })
    }
    return { number, external, video, privateId ->
        if (!busy && pending == null && validNumber(number, external)) {
            pending = Request(Target(number, if (external) "external" else "internal"), video, privateId)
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

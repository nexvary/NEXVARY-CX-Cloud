package com.nexvary.cx.ui.call

import android.Manifest
import android.view.TextureView
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.nexvary.cx.phone.*

@Composable
fun ActiveCallScreen(model: PhoneModel) {
    val state by model.sip.collectAsState()
    var keypad by remember { mutableStateOf(false) }
    var video by remember { mutableStateOf(false) }
    var requestedCall by remember { mutableStateOf<String?>(null) }
    var denied by remember { mutableStateOf(false) }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { result ->
        val target = requestedCall
        requestedCall = null
        if (target == null || target != model.sip.value.callToken) return@rememberLauncherForActivityResult
        if (result[Manifest.permission.RECORD_AUDIO] == true && (!video || result[Manifest.permission.CAMERA] == true)) {
            if (model.sip.value.incoming) model.engine.accept(video)
        } else denied = true
    }
    BackHandler { keypad = false }
    CallFrame(onEnd = { model.engine.hangUp() }) {
    // Reserve the end-call action even in landscape and with large fonts.
    BoxWithConstraints(Modifier.fillMaxWidth().weight(1f)) {
        val viewport = maxHeight
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).heightIn(min = viewport),
            verticalArrangement = Arrangement.spacedBy(12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Text(if (state.incoming) tr("مكالمة واردة","Incoming call") else tr("مكالمة","Call"))
            Text(model.lines.firstOrNull { it.number == state.callNumber }?.name.orEmpty(), style = MaterialTheme.typography.titleLarge)
            Text(state.callNumber, style = MaterialTheme.typography.headlineMedium)
            if (state.hideMyNumber) Text(tr("طُلب إخفاء الرقم","Privacy requested"))
            if (state.video) {
                AndroidView(factory = { ctx -> TextureView(ctx).also { model.engine.videoSurface(it) } },
                    modifier = Modifier.fillMaxWidth().height((viewport - 240.dp).coerceAtLeast(128.dp)))
                DisposableEffect(Unit) { onDispose { model.engine.videoSurface(null) } }
            } else Spacer(Modifier.weight(1f))
            if (state.incoming) {
                if (denied) Text(tr("تحقق من الأذونات","Permission required"))
                Button({ requestedCall = state.callToken; video = false; permission.launch(arrayOf(Manifest.permission.RECORD_AUDIO)) }) { Text(tr("رد صوتي","Answer audio")) }
                if (state.offeredVideo) Button({
                    requestedCall = state.callToken; video = true; permission.launch(arrayOf(Manifest.permission.RECORD_AUDIO, Manifest.permission.CAMERA))
                }) { Text(tr("رد بالفيديو","Answer video")) }
            } else {
                if (keypad) listOf("123","456","789","*0#").forEach { row ->
                    Row { row.forEach { digit -> TextButton({ model.engine.digit(digit) }) { Text(digit.toString()) } } }
                }
                Row {
                    IconButton({ model.engine.mute(!state.muted) }) {
                        Icon(if (state.muted) Icons.Default.MicOff else Icons.Default.Mic, tr("الميكروفون","Microphone"))
                    }
                    IconButton({ keypad = !keypad }) { Icon(Icons.Default.Dialpad, tr("الأرقام","Keypad")) }
                    IconButton({ model.engine.setSpeaker(!state.speakerOn) }) {
                        Icon(if (state.speakerOn) Icons.Default.VolumeUp else Icons.Default.Phone, tr("مكبر الصوت","Speaker"))
                    }
                }
            }
        }
    }
    }
}

@Composable
internal fun CallFrame(
    onEnd: () -> Unit,
    insets: WindowInsets = WindowInsets.safeDrawing.union(WindowInsets.mandatorySystemGestures).union(WindowInsets.tappableElement),
    content: @Composable ColumnScope.() -> Unit,
) {
    // Some three-button Android builds report zero bottom inset. Keep the entire
    // button above that area even then, using max rather than stacking insets.
    val safe = insets.union(WindowInsets(bottom = 64.dp))
    Column(Modifier.fillMaxSize().windowInsetsPadding(safe).padding(horizontal = 16.dp, vertical = 12.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        content()
        Button(onEnd, Modifier.fillMaxWidth().heightIn(min = 56.dp), colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error, contentColor = MaterialTheme.colorScheme.onError)) {
            Icon(Icons.Default.CallEnd, null)
            Text(tr("إنهاء المكالمة","End call"))
        }
    }
}

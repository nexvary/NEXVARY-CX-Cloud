package com.nexvary.cx.ui.server

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import com.nexvary.cx.R
import kotlinx.coroutines.*
import okhttp3.ResponseBody

@Composable
internal fun SaveAudio(id: String, fetch: suspend () -> ResponseBody) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var saving by remember(id) { mutableStateOf(false) }
    var status by remember(id) { mutableIntStateOf(0) }
    val picker = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument("audio/wav")) { uri ->
        if (uri != null && uri.scheme == "content") {
            saving = true
            scope.launch {
                try {
                    withContext(Dispatchers.IO) {
                        fetch().use { body ->
                            check(body.contentType()?.type == "audio")
                            val length = body.contentLength()
                            check(length > 44)
                            requireNotNull(context.contentResolver.openOutputStream(uri, "wt")).use { out ->
                                val input = body.byteStream()
                                val buffer = ByteArray(32768)
                                var total = 0L
                                while (true) {
                                    ensureActive()
                                    val count = input.read(buffer)
                                    if (count < 0) break
                                    total += count
                                    check(total <= length)
                                    out.write(buffer, 0, count)
                                }
                                check(total == length)
                            }
                        }
                    }
                    status = R.string.wav_saved
                } catch (e: CancellationException) { throw e }
                catch (_: Exception) { status = R.string.wav_failed }
                finally { saving = false }
            }
        }
    }
    OutlinedButton(enabled = !saving, onClick = {
        status = 0
        try { picker.launch("audio-$id.wav") }
        catch (_: android.content.ActivityNotFoundException) { status = R.string.wav_failed }
    }) { Text(stringResource(R.string.wav_export)) }
    if (status != 0) Text(stringResource(status))
}

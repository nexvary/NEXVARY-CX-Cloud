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
                        saveWave(context.contentResolver, uri, fetch())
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

internal suspend fun saveWave(resolver: android.content.ContentResolver, uri: android.net.Uri, response: ResponseBody) {
    response.use { body ->
        require(uri.scheme == "content")
        val type = body.contentType()
        require(type?.type == "audio" && type.subtype in setOf("wav", "x-wav"))
        val length = body.contentLength()
        require(length in 45L..4294967303L)
        val header = body.source().peek()
        require(header.readUtf8(4) == "RIFF")
        require((header.readIntLe().toLong() and 0xffffffffL) + 8 == length)
        require(header.readUtf8(4) == "WAVE")
        currentCoroutineContext().ensureActive()
        requireNotNull(resolver.openOutputStream(uri, "wt")).use { out ->
            val input = body.byteStream()
            val buffer = ByteArray(32768)
            var total = 0L
            while (true) {
                currentCoroutineContext().ensureActive()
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

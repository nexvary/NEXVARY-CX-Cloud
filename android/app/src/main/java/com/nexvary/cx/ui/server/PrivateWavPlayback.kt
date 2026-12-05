package com.nexvary.cx.ui.server

import android.media.MediaPlayer
import java.io.File
import java.io.IOException
import java.io.RandomAccessFile
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.withContext
import okhttp3.ResponseBody

internal suspend fun preparePrivateWav(player: MediaPlayer, cache: File, load: suspend () -> ResponseBody) {
    withContext(Dispatchers.IO) {
        val path = File.createTempFile("private-audio-", ".wav", cache)
        try {
            RandomAccessFile(path, "rw").use { spool ->
                if (!path.delete()) throw IOException("Unable to unlink the private audio spool")
                load().use { response ->
                    val type = response.contentType() ?: throw IOException("Missing audio type")
                    if (type.type != "audio" || type.subtype != "wav") throw IOException("Unexpected audio type")
                    response.byteStream().use { input ->
                        val buffer = ByteArray(DEFAULT_BUFFER_SIZE)
                        while (true) {
                            ensureActive()
                            val count = input.read(buffer)
                            if (count < 0) break
                            spool.write(buffer, 0, count)
                        }
                    }
                }
                spool.seek(0)
                player.setDataSource(spool.fd)
            }
        } finally {
            path.delete()
        }
    }
}

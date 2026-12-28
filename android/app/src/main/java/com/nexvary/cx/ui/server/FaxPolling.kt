package com.nexvary.cx.ui.server

import java.io.IOException
import kotlinx.coroutines.currentCoroutineContext
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import retrofit2.HttpException

// Read-only status refresh. Never use this loop for a send, upload or user retry.
internal suspend fun pollFaxStatus(
    interval: Long,
    onFailure: () -> Unit,
    firstReadOnly: Boolean = false,
    refresh: suspend () -> Unit
) {
    require(interval in 1L..120_000L)
    var wait = if (firstReadOnly) 0L else interval
    while (currentCoroutineContext().isActive) {
        delay(wait)
        try {
            refresh()
            if (firstReadOnly) return
            wait = interval
            continue
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            onFailure()
            if (e !is IOException && !(e is HttpException && (e.code() == 408 || e.code() in 500..599))) return
        }
        wait = (if (wait == 0L) interval else wait * 2).coerceAtMost(120_000L)
    }
}

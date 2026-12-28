package com.nexvary.cx.ui.server

import java.io.IOException
import okhttp3.ResponseBody.Companion.toResponseBody
import retrofit2.HttpException
import retrofit2.Response
import kotlinx.coroutines.cancelAndJoin
import kotlinx.coroutines.launch
import kotlinx.coroutines.test.advanceTimeBy
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Test

@OptIn(kotlinx.coroutines.ExperimentalCoroutinesApi::class)
class FaxPollingTest {
    @Test fun reconnectsWithBoundedBackoffThenResetsAndStopsOnCancellation() = runTest {
        val reads = mutableListOf<Long>()
        var errors = 0
        val job = launch {
            pollFaxStatus(15_000L, { errors++ }) {
                reads.add(testScheduler.currentTime)
                if (reads.size <= 4) throw IOException()
            }
        }
        advanceTimeBy(361_000L)
        job.cancelAndJoin()
        advanceTimeBy(300_000L)
        assertEquals(4, errors)
        assertEquals(listOf(15_000L, 45_000L, 105_000L, 225_000L, 345_000L, 360_000L), reads)
    }

    @Test fun transientGatewayErrorRetriesButRevokedSessionsStop() = runTest {
        for (status in listOf(401, 403)) {
            val reads = mutableListOf<Long>()
            val start = testScheduler.currentTime
            pollFaxStatus(15_000L, {}) {
                reads.add(testScheduler.currentTime - start)
                val code = if (reads.size == 1) 502 else status
                throw HttpException(Response.error<Unit>(code, "".toResponseBody()))
            }
            assertEquals(listOf(15_000L, 45_000L), reads)
        }
    }

    @Test fun initialReadRecoversOnceWithoutStartingAnotherPoller() = runTest {
        var attempts = 0
        pollFaxStatus(15_000L, {}, firstReadOnly = true) {
            if (++attempts == 1) throw IOException()
        }
        assertEquals(2, attempts)
        assertEquals(15_000L, testScheduler.currentTime)
    }

    @Test fun readTimeoutRecoversButAnExpiredSessionEndsPolling() = runTest {
        var attempts = 0
        pollFaxStatus(15_000L, {}) {
            when (++attempts) {
                1 -> throw HttpException(Response.error<Unit>(408, "".toResponseBody()))
                3 -> throw HttpException(Response.error<Unit>(401, "".toResponseBody()))
                4 -> error("unexpected retry")
            }
        }
        assertEquals(3, attempts)
        assertEquals(60_000L, testScheduler.currentTime)
    }

    @Test fun stopsOnNonTransportErrors() = runTest {
        var errors = 0
        pollFaxStatus(30_000L, { errors++ }) { error("invalid response") }
        assertEquals(1, errors)
    }
}

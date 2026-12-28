package com.nexvary.cx.ui.server

import java.io.IOException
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

    @Test fun stopsOnNonTransportErrors() = runTest {
        var errors = 0
        pollFaxStatus(30_000L, { errors++ }) { error("invalid response") }
        assertEquals(1, errors)
    }
}

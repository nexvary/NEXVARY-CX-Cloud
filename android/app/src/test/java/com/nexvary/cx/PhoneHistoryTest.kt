package com.nexvary.cx

import com.nexvary.cx.phone.*
import org.junit.Assert.*
import org.junit.Test
import java.time.Instant
import java.time.ZonedDateTime

class PhoneHistoryTest {
    private val item = PhoneCall("one", "+12025550100", null, false, false, "missed", "NO_ANSWER", 1, 10, 0)

    @Test fun keepsPostedDecimalAndDoesNotInventAnAmountOnOlderServers() {
        val json = """{"id":"a","outgoing":true,"internal":false,"status":"answered","time":1,"duration":61,"talk":60}"""
        val codec = kotlinx.serialization.json.Json
        val legacy = codec.decodeFromString(PhoneCall.serializer(), json)
        assertNull(legacy.cost)
        assertNull(legacy.settlement)
        val posted = codec.decodeFromString(PhoneCall.serializer(),
            json.dropLast(1) + ""","settlement":"posted","cost":"0.600000 USD"}""")
        assertEquals("0.600000 USD", posted.cost)
        assertEquals("posted", posted.settlement)
    }

    @Test fun redialUsesReviewedPathAndKeepsIntent() {
        val requests = mutableListOf<List<Any>>()
        val start: StartCall = { n, external, video, privacy -> requests.add(listOf(n, external, video, privacy)) }
        item.redial(false, start)
        item.redial(true, start)
        val peer = item.copy(number="110", internal=true)
        peer.redial(false,start)
        peer.redial(true,start)
        assertEquals(listOf(listOf("+12025550100",true,false,false),listOf("+12025550100",true,false,true),
            listOf("110",false,false,false)),requests)
    }

    @Test fun refusesHiddenOrAmbiguousTargets() {
        for(n in listOf(null,"anonymous","private","112","+12345","*67+12025550100","sip:109@lab.invalid")) {
            item.copy(number=n).redial(false) { _,_,_,_->fail() }
            item.copy(number=n).redial(true) { _,_,_,_->fail() }
        }
    }

    @Test fun filtersByDirectionOutcomeAndScope() {
        assertEquals(listOf(0,1,3,6), (0..6).filter(item::matches))
        assertEquals(listOf(0,2,4,5), (0..6).filter(item.copy(outgoing=true,internal=true,status="failed")::matches))
    }

    @Test fun excludesAdjacentDaysWhenAnOlderServerReturnsUnfilteredRows() {
        for ((day, hours) in listOf("2026-03-08" to 23, "2026-11-01" to 25)) {
            val now = java.time.LocalDate.parse(day).atStartOfDay(java.time.ZoneId.of("America/New_York"))
            val window = checkNotNull(historyWindow(1, now))
            assertEquals(hours * 3600L, window.until - window.from)
            assertFalse(window.from - 1 in window)
            assertTrue(window.from in window)
            assertTrue(window.until - 1 in window)
            assertFalse(window.until in window)
        }
    }

    @Test fun dateFilterUsesLocalMidnightAcrossDaylightSavingChanges() {
        val now = ZonedDateTime.parse("2025-03-10T13:00:00-04:00[America/New_York]")
        val tomorrow = Instant.parse("2025-03-11T04:00:00Z").epochSecond
        assertNull(historyWindow(0, now))
        assertEquals(HistoryWindow(Instant.parse("2025-03-10T04:00:00Z").epochSecond, tomorrow), historyWindow(1, now))
        assertEquals(HistoryWindow(Instant.parse("2025-03-04T05:00:00Z").epochSecond, tomorrow), historyWindow(7, now))
    }
}

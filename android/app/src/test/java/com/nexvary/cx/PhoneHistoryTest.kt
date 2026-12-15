package com.nexvary.cx

import com.nexvary.cx.phone.*
import org.junit.Assert.*
import org.junit.Test

class PhoneHistoryTest {
    private val item = PhoneCall("one", "+12025550100", null, false, false, "missed", "NO_ANSWER", 1, 10, 0)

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
}

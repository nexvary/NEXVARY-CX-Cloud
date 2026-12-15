package com.nexvary.cx

import com.nexvary.cx.phone.*
import org.junit.Assert.*
import org.junit.Test

class IdentitySelectionTest {
    private val request = Target("+201000000000","external",true,true,"company")
    private val quote = Preview(request.number,"Gateway","id","201000000000","a".repeat(36),"0.05",true,
        "choice","+12025550123","Telnyx","a".repeat(32),1,"rule","109")
    @Test fun requiresApprovedIdentityAndPrivacy() {
        assertEquals("201000000000",quote.checkedDial(request))
        assertNull(quote.copy(ticket=null).checkedDial(request))
        assertNull(quote.copy(privacy=false).checkedDial(request))
        assertNull(quote.copy(caller="anonymous").checkedDial(request))
        assertNull(quote.copy(ticket="x\r\nHeader: test").checkedDial(request))
        assertNull(quote.checkedDial(request.copy(identity="other")))
        assertNull(quote.checkedDial(request.copy(identity=null)))
    }
    @Test fun comparesAllButRotatingProof() {
        val first = quote.copy(ticket=null)
        assertEquals(first,quote.copy(ticket="b".repeat(32)).copy(ticket=null))
        assertNotEquals(first,first.copy(revision=2))
        assertNotEquals(first,first.copy(caller="+12025550124"))
    }
}

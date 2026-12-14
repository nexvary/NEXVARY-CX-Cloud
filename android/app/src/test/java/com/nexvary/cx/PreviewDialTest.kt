package com.nexvary.cx

import com.nexvary.cx.phone.*
import org.junit.Assert.*
import org.junit.Test

class PreviewDialTest {
    private val target = Target("+12025550100", "external", true)
    private val quote = Preview(target.number, "Demo", "1")

    @Test fun acceptsExistingAndDigitsRoutes() {
        assertEquals(target.number, quote.checkedDial(target))
        assertEquals("12025550100", quote.copy(dial = "12025550100").checkedDial(target))
    }

    @Test fun rejectsRedirectsAndInternalCollisions() {
        for (dial in listOf("110", "+12025550101", "12025550100@invalid", ""))
            assertNull(quote.copy(dial = dial).checkedDial(target))
        assertNull(quote.copy(target = "110").checkedDial(target))
        assertNull(quote.copy(dial = "12025550100").checkedDial(target.copy(flexible = null)))
        assertNull(Preview("110", "Desk", "2", "109").checkedDial(Target("110", "internal")))
    }
}

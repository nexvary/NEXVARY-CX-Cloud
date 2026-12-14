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

    @Test fun rejectsIncompleteGatewayIdentity() {
        assertNull(quote.copy(id = "").checkedDial(target))
        assertNull(quote.copy(label = " ").checkedDial(target))
        assertNull(quote.copy(route = " ").checkedDial(target))
    }

    @Test fun rejectsRedirectsAndInternalCollisions() {
        for (dial in listOf("110", "+12025550101", "12025550100@invalid", ""))
            assertNull(quote.copy(dial = dial).checkedDial(target))
        assertNull(quote.copy(target = "110").checkedDial(target))
        assertNull(quote.copy(dial = "12025550100").checkedDial(target.copy(flexible = null)))
        assertNull(Preview("110", "Desk", "2", "109").checkedDial(Target("110", "internal")))
    }

    @Test fun arabicInternationalEntryPreservesEveryDigitThroughReview() {
        val number = "+201000000001"
        val input = "\u2066+\u0662\u0660 (\u0661\u0660) 0000-0001\u2069"
        assertEquals(number, externalEntry(input))
        val request = Target(requireNotNull(externalEntry(input)), "external", true)
        val match = Preview(number, "Synthetic", "test", dial = number.drop(1))
        assertEquals(number.drop(1), match.checkedDial(request))
        assertNull(match.copy(dial = "201000000002").checkedDial(request))
        assertNull(externalEntry(input + "x123"))
    }
}

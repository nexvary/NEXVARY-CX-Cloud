package com.nexvary.cx

import com.nexvary.cx.phone.*
import org.junit.Assert.*
import org.junit.Test

class PhoneRulesTest {
    @Test fun distinguishConfigurationFromCredentials() {
        assertEquals(LineFailure.AUTH, lineFailure(401))
        assertEquals(LineFailure.CONFIG, lineFailure(404))
        assertEquals(LineFailure.DISABLED, lineFailure(403))
        assertEquals(LineFailure.LIMIT, lineFailure(429))
        assertEquals(LineFailure.SERVICE, lineFailure(503))
    }

    @Test fun normalizeLocalDigitsWithoutDroppingTheInternationalPrefix() {
        assertEquals("+201234567890", normalizeNumber("+٢٠١٢٣٤٥٦٧٨٩٠"))
        assertEquals("109", normalizeNumber("۱۰۹"))
    }

    @Test fun separateInternationalAndLocalTargets() {
        assertFalse(validNumber("109", true))
        assertTrue(validNumber("109", false))
        assertTrue(validNumber("+12025550100", true))
        assertFalse(validNumber("+12025550100", false))
        for (invalid in listOf("sip:109", "109@another.example", "*72", "++1", "+012345678", "+1234567890123456")) {
            assertFalse(validNumber(invalid, true))
            assertFalse(validNumber(invalid, false))
        }
    }
}

package com.nexvary.cx

import com.nexvary.cx.phone.*
import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.Json
import org.junit.Assert.*
import org.junit.Test

class PhonePreviewContractTest {
    @Test fun fundedDurationIsOptionalAndBoundToTheReviewedHold() {
        val target = Target("+12025550123", "external", true)
        val quote = Json.decodeFromString<Preview>("""{"target":"+12025550123","label":"Test","id":"g","holdEstimate":"0.10 USD","affordableSeconds":10}""")
        assertEquals(10, quote.affordableSeconds)
        assertEquals(target.number, quote.checkedDial(target))
        assertNotEquals(quote, quote.copy(affordableSeconds = 9))
        assertNull(quote.copy(affordableSeconds = 0).checkedDial(target))
        assertNull(quote.copy(holdEstimate = null).checkedDial(target))
    }

    @Test fun tariffChangesInvalidateAnOtherwiseIdenticalEstimate() {
        val old = Json.decodeFromString<Preview>("""{"target":"1234567","label":"Test","id":"g","estimate":"0.60 USD"}""")
        assertNull(old.incrementSeconds)
        val review = old.copy(incrementSeconds = 6, minimumSeconds = 30, tariffReview = "a")
        assertNotEquals(review, review.copy(incrementSeconds = 30))
        assertNotEquals(review, review.copy(tariffReview = "b"))
    }

    @Test fun entryPreservesLiteralDigitsAndClearsInvalidPastes() {
        for (input in listOf("\\+12025550123", "^\\+12025550123$", "\u200f+١ (٢٠٢) ٥٥٥-٠١٢٣", "+12025550123")) {
            val number = requireNotNull(externalEntry(input))
            assertEquals("+12025550123", number)
            assertEquals("""{"number":"+12025550123","mode":"external","flexible":true}""",
                Json.encodeToString(Target(number, "external", true)))
        }
        for (input in listOf("\\+1202.*", "+12025550123\n+12025550124", "tel:12345678", "1234567890123456", "+12\u202e345678")) {
            assertNull(externalEntry(input))
        }
    }

    @Test fun rejectsAnySingleDigitSubstitutionAtEverySupportedLength() {
        for (length in 7..15) {
            val number = "+" + "120255501234567".take(length)
            val target = Target(number, "external", true)
            val quote = Preview(number, "Lab", "gateway", number, "route")
            assertEquals(number, quote.checkedDial(target))
            for (index in 1..length) {
                val changed = number.replaceRange(index, index + 1, if (number[index] == '8') "9" else "8")
                assertNull(quote.copy(dial = changed).checkedDial(target))
                assertNull(quote.copy(target = changed).checkedDial(target))
            }
        }
    }

    @Test fun permitsOnlyEquivalentInternationalRepresentations() {
        val target = Target("12025550123", "external", true)
        val quote = Preview(target.number, "Demo", "a", "+12025550123", "one")
        assertEquals(quote.dial, quote.checkedDial(target))
        assertNull(quote.checkedDial(target.copy(flexible = false)))
        assertNull(quote.copy(dial = "+12025550124").checkedDial(target))
        assertNull(quote.copy(dial = "2025550123").checkedDial(target))
        val priced = quote.copy(estimate = "0.063000 GBP")
        assertNotEquals(priced, priced.copy(estimate = "0.070000 GBP"))
        assertNotEquals(priced, quote)
        assertEquals(quote.dial, priced.checkedDial(target))
        assertNotEquals(quote, quote.copy(route = "two"))
    }

    @Test fun errorsDoNotReflectArbitraryHeadersOrBlameTheGatewayForAMismatch() {
        val id = "ab12".repeat(8)
        assertTrue(previewFailure(404, "destination_unmatched", id, true).contains("لا يطابق"))
        assertTrue(previewFailure(404, "destination_unmatched", id, false).contains(id))
        assertTrue(previewFailure(404, "gateway_unavailable", id, false).contains("gateway"))
        assertFalse(previewFailure(404, "unsafe", "unsafe", false).contains("unsafe"))
        assertFalse(previewFailure(403, "gateway_unavailable", null, false).contains("matching route"))
    }
}

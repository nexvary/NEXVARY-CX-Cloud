package com.nexvary.cx

import com.nexvary.cx.phone.previewFailure
import com.nexvary.cx.phone.sipFailure
import com.nexvary.cx.phone.localizedHangupCause
import com.nexvary.cx.phone.revokeAfterDirectoryFailure
import com.nexvary.cx.sip.ReviewedLine
import org.junit.Assert.*
import org.junit.Test

class PhoneFailureTest {
    private val id = "ab01".repeat(8)
    private val line = ReviewedLine("109", "synthetic.pbx", id)

    @Test fun refusalBusyTimeoutAndUnavailableAreDistinctInBothLanguages() {
        for (ar in listOf(true, false)) {
            val messages = listOf(403,408,480,486,484,488,502,503,504).map { code ->
                val result = sipFailure(code, id, ar, true)
                assertTrue("SIP $code" in result && id in result)
                result.substringBefore(" (SIP")
            }
            assertEquals(9, messages.distinct().size)
            for (code in listOf(401,403,404,502)) {
                val result = previewFailure(code, "privacy_denied", id, ar)
                assertTrue("HTTP $code" in result && id in result)
            }
        }
    }

    @Test fun mapsEveryReviewedStatusWithoutLeakingUntrustedTraceData() {
        val codes = listOf(403, 404, 408, 480, 486, 487, 488, 500, 502, 503, 504, 603)
        for (ar in listOf(false, true)) {
            val labels = codes.map {
                val label = sipFailure(it, "unsafe-trace", ar)
                assertTrue(label.contains("SIP $it"))
                assertFalse(label.contains("unsafe-trace"))
                label.substringBefore(" (SIP")
            }
            assertEquals(codes.size, labels.distinct().size)
            assertNotEquals(sipFailure(603, id, ar), sipFailure(603, id, ar, true))
        }
    }

    @Test fun missingTariffAndServiceErrorsAreActionable() {
        assertTrue(previewFailure(403, "tariff_unavailable", id, true).contains("تعريفة"))
        assertTrue(previewFailure(403, "tariff_unavailable", id, false).contains("tariff"))
        assertTrue(previewFailure(403, "spending_unavailable", id, false).contains("hold"))
        for (ar in listOf(true, false)) {
            for (status in listOf(419, 502, 503)) {
                val message = previewFailure(status, null, id, ar)
                assertTrue(message.contains(id) && message.contains("HTTP $status"))
                assertNotEquals(previewFailure(500, null, id, ar).substringBefore(" (HTTP"), message.substringBefore(" (HTTP"))
            }
        }
    }

    @Test fun directoryOutageKeepsTheLineButAuthenticationFailureRevokesIt() {
        for (status in listOf(404, 429, 500, 503)) assertFalse(revokeAfterDirectoryFailure(status))
        for (status in listOf(401, 403)) assertTrue(revokeAfterDirectoryFailure(status))
    }

    @Test fun onlyTheReviewedSipIdentityMayInvite() {
        assertTrue(line.matches("109", "SYNTHETIC.PBX"))
        assertFalse(line.matches("110", "synthetic.pbx"))
        assertFalse(line.matches("109", "other.pbx"))
        assertFalse(line.matches(null, "synthetic.pbx"))
        assertFalse(line.matches("109", null))
    }

    @Test fun separatesHttpAndSipNotFoundInBothLanguages() {
        for (arabic in listOf(false, true)) {
            val http = previewFailure(404, "destination_unmatched", id, arabic)
            val setup = previewFailure(404, "preview_unavailable", id, arabic)
            val missing = previewFailure(404, null, null, arabic)
            val failure = requireNotNull(line.failure(404, true))
            val sip = sipFailure(failure.code, failure.previewId, arabic)
            assertTrue(http.contains("HTTP 404") && http.contains(id))
            assertNotEquals(http, setup)
            assertNotEquals(previewFailure(404, "preview_unavailable", null, arabic), missing)
            assertTrue(sip.contains("SIP 404") && sip.contains(id))
            assertFalse(sip.contains("HTTP"))
            assertFalse(http.contains("SIP 404"))
        }
    }

    @Test fun noFailureOnCancellationOrNormalEndAndNoRawDiagnostics() {
        assertNull(line.failure(487, true))
        assertNull(line.failure(200, false))
        assertNull(line.failure(0, false))
        assertEquals(0, line.failure(0, true)?.code)
        assertEquals(486, line.failure(486, false)?.code)
        assertFalse(sipFailure(404, "untrusted", false).contains("untrusted"))
        assertFalse(sipFailure(900, id, false).contains("900"))
    }

    @Test fun terminalResponsesAreLocalizedAndSanitized() {
        for (code in listOf(400, 401, 403, 404, 408, 480, 484, 486, 487, 488, 500, 502, 503, 504, 600, 603)) {
            val en = sipFailure(code, "sip:user@example.invalid", false)
            val ar = sipFailure(code, id, true)
            assertTrue(en.contains("(SIP $code)") && ar.contains(id))
            assertFalse(en.contains("example.invalid") || en.startsWith("SIP call setup failed"))
            assertTrue(ar.any { it in '\u0600'..'\u06ff' })
        }
        assertFalse(sipFailure(403, id, false).contains("No public retry"))
        assertTrue(sipFailure(403, id, false, true).contains("No public retry"))
    }

    @Test fun cdrHangupCausesAreLocalizedAndUnknownValuesAreNotShownRaw() {
        val cases = listOf(
            "SUBSCRIBER_ABSENT" to ("المشترك غير متاح." to "The subscriber is unavailable."),
            "INVALID_NUMBER_FORMAT" to ("صيغة الرقم غير صالحة." to "The number format is invalid."),
            "NO_ROUTE_DESTINATION" to ("لا يوجد مسار إلى الوجهة." to "No route is available to the destination."),
            "GATEWAY_DOWN" to ("تعذر الوصول إلى بوابة الاتصال." to "The calling gateway is unavailable.")
        )
        for ((cause, labels) in cases) {
            assertEquals(labels.first, localizedHangupCause(cause, true))
            assertEquals(labels.second, localizedHangupCause(cause, false))
        }
        assertEquals("The call could not be completed.", localizedHangupCause("PRIVATE_PROVIDER_TEXT", false))
    }
}

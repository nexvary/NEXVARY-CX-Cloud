package com.nexvary.cx

import com.nexvary.cx.data.FaxOutbox
import com.nexvary.cx.data.model.ServerCapabilities
import com.nexvary.cx.ui.server.boundedPdf
import kotlinx.serialization.decodeFromString
import kotlinx.serialization.json.Json
import org.junit.Assert.*
import org.junit.Test

class FaxContractTest {
    @Test fun rejectOversizeAndNonPdf() {
        val bytes = "%PDF-test".toByteArray()
        assertArrayEquals(bytes, boundedPdf(bytes.inputStream(), bytes.size))
        assertTrue(runCatching { boundedPdf(bytes.inputStream(), bytes.size - 1) }.isFailure)
        assertTrue(runCatching { boundedPdf("wrong".byteInputStream(), 10) }.isFailure)
    }

    @Test fun readOnlyStatusDoesNotImplyPermissionToRetry() {
        assertFalse(Json.decodeFromString<ServerCapabilities>("{}").faxManagement)
        val result = Json.decodeFromString<FaxOutbox>("""{"jobs":{"last_page":1,"data":[{
            "id":"j","destination":null,"pages":2,"state":"uncertain","created_at":"2026-12-14",
            "available_at":null,"retryable":false}]},"lines":[]}""")
        assertFalse(result.jobs.data.single().retryable)
    }
}

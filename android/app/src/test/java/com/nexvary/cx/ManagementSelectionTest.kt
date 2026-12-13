package com.nexvary.cx

import com.nexvary.cx.data.model.ServerCapabilities
import kotlinx.serialization.decodeFromString
import kotlinx.serialization.json.Json
import org.junit.Assert.*
import org.junit.Test

class ManagementSelectionTest {
    @Test fun legacyCapabilitiesRemainReadable() {
        val legacy = Json.decodeFromString<ServerCapabilities>("{}")
        assertNull(legacy.extensionAccess)
        assertNull(legacy.gatewayAccess)
        assertTrue(legacy.managementOrganizations.isEmpty())
    }

    @Test fun ownerCanDistinguishAnUnselectedOrganizationFromMissingPairing() {
        val status = Json.decodeFromString<ServerCapabilities>(
            """{"owner_tools":true,"extension_access":false,"gateway_access":false,
                "management_organizations":[{"name":"Example","context":"synthetic"}]}"""
        )
        assertTrue(status.ownerTools)
        assertEquals(false, status.extensionAccess)
        assertEquals(false, status.gatewayAccess)
        assertEquals("synthetic", status.managementOrganizations.single().context)
    }
}

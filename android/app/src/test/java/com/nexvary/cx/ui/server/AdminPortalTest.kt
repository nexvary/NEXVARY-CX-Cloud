package com.nexvary.cx.ui.server

import com.nexvary.cx.data.model.ServerCapabilities
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Assert.assertNull
import org.junit.Test

class AdminPortalTest {
    @Test
    fun `opens known admin paths on the paired HTTPS origin`() {
        assertEquals("https://cx.example.com/dashboard", adminPortalUrl("https://cx.example.com/", AdminPage.Dashboard))
        assertEquals("https://cx.example.com:8443/settings/integrations",
            adminPortalUrl("https://cx.example.com:8443", AdminPage.Telephony))
    }

    @Test
    fun `server controls follow role and PBX capabilities`() {
        val tenant = ServerCapabilities(tenantAdministration = true, nativePbx = true)
        assertTrue(AdminPage.Fax in adminPages(tenant))
        assertFalse(AdminPage.Operations in adminPages(tenant))
        assertFalse(AdminPage.Administrators in adminPages(tenant))
        assertFalse(AdminPage.Fax in adminPages(tenant.copy(nativePbx = false)))
        val owner = ServerCapabilities(serverOperations = true, platformDiagnostics = true,
            platformAdministrators = true, nativePbx = true)
        assertEquals(AdminPage.values().toSet(), adminPages(owner).toSet())
        assertEquals(listOf(AdminPage.Dashboard, AdminPage.Mfa, AdminPage.Contact), adminPages(null))
        adminPages(owner).forEach { page ->
            assertEquals("https://cx.example.com" + page.path, adminPortalUrl("https://cx.example.com", page))
        }
    }

    @Test
    fun `rejects invalid origins and credentials in URLs`() {
        listOf("http://cx.example.com", "https://user:password@cx.example.com",
            "https://cx.example.com/?token=test", "https://cx.example.com/path", "https://cx.example.com/#token", "javascript:alert(1)").forEach {
            assertNull(adminPortalUrl(it, AdminPage.Users))
        }
    }
}

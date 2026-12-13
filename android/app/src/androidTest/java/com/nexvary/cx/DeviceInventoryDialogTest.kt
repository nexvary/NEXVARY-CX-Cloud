package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performScrollToNode
import androidx.compose.ui.test.onNodeWithTag
import com.nexvary.cx.data.BrowserTrust
import com.nexvary.cx.data.BrowserSessions
import com.nexvary.cx.data.WebSession
import com.nexvary.cx.data.SessionSelection
import com.nexvary.cx.data.model.ServiceIncident
import com.nexvary.cx.data.model.ServiceMonitoring
import com.nexvary.cx.ui.server.IncidentHistory
import com.nexvary.cx.data.OwnerApiService
import com.nexvary.cx.data.OwnerCheck
import com.nexvary.cx.data.OwnerOverview
import com.nexvary.cx.data.QuickReport
import com.nexvary.cx.data.TrustConfirmation
import com.nexvary.cx.ui.server.OwnerToolsDialog
import com.nexvary.cx.ui.server.OwnerToolsViewModel
import com.nexvary.cx.data.DeviceApiService
import com.nexvary.cx.data.DeviceRevocation
import com.nexvary.cx.data.PairedDevice
import com.nexvary.cx.data.PairedDevices
import com.nexvary.cx.ui.server.DeviceInventoryDialog
import com.nexvary.cx.ui.server.DeviceInventoryViewModel
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test
import java.util.concurrent.atomic.AtomicBoolean

class DeviceInventoryDialogTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun currentDeviceRevocationRequestsAnAccessRefresh() {
        val accessChanged = AtomicBoolean(false)
        val viewModel = DeviceInventoryViewModel(object : DeviceApiService {
            override suspend fun devices() = PairedDevices(listOf(PairedDevice(
                id = 42L, name = "Synthetic phone", current = true,
            )))

            override suspend fun revoke(id: Long): DeviceRevocation {
                assertEquals(42L, id)
                return DeviceRevocation(revoked = true)
            }
        })
        compose.setContent {
            DeviceInventoryDialog(onClose = {}, onAccessChanged = { accessChanged.set(true) }, viewModel = viewModel)
        }
        compose.waitUntil(10_000) { compose.onAllNodes(hasText("Synthetic phone")).fetchSemanticsNodes().size == 1 }
        compose.onNodeWithText("This device").assertExists()
        compose.onNodeWithText("Revoke", substring = false).performClick()
        compose.onNodeWithText("Confirm revocation", substring = false).performClick()
        compose.waitUntil(10_000) { accessChanged.get() }
        compose.waitForIdle()
    }

    @Test
    fun ownerReviewsQuickCheckAndConfirmsOnlyTheDisplayedBrowserSet() {
        val sent = AtomicBoolean(false)
        val ended = AtomicBoolean(false)
        val viewModel = OwnerToolsViewModel(object : OwnerApiService {
            override suspend fun overview() = OwnerOverview(
                null, "development", false, null, BrowserTrust(if (sent.get()) 0 else 2, null, "snapshot"),
                BrowserSessions(60, false, if (ended.get()) emptyList() else listOf(
                    WebSession("single-selection", "Chrome · Android", 1800000000L),
                )),
            )
            override suspend fun endSession(selection: SessionSelection): DeviceRevocation {
                assertEquals("single-selection", selection.ref)
                assertEquals(true, ended.compareAndSet(false, true))
                return DeviceRevocation(true)
            }
            override suspend fun quickCheck() = QuickReport(listOf(
                OwnerCheck("system-health", "completed", mapOf("uptimeSeconds" to 900L)),
                OwnerCheck("network-baseline", "unavailable", mapOf("tcpListenerCount" to null)),
                OwnerCheck("file-permissions", "review", mapOf("worldWritableAppFiles" to 1L)),
            ))
            override suspend fun forgetBrowsers(confirmation: TrustConfirmation): DeviceRevocation {
                assertEquals("snapshot", confirmation.revision)
                assertEquals(true, sent.compareAndSet(false, true))
                return DeviceRevocation(true)
            }
        })
        compose.setContent { OwnerToolsDialog(onClose = {}, onAccessChanged = {}, viewModel = viewModel) }
        fun waitFor(label: String) {
            compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
        }
        waitFor("My trusted browsers · 2")
        compose.onNodeWithText("End this session").performScrollTo().performClick()
        compose.onNodeWithText("Cancel").performClick()
        compose.waitForIdle()
        assertEquals(false, ended.get())
        compose.onNodeWithText("End this session").performScrollTo().performClick()
        compose.onNodeWithText("Confirm sign out").performClick()
        waitFor("No active web sessions")
        assertEquals(true, ended.get())
        compose.onNodeWithText("My trusted browsers · 2").assertExists()
        compose.onNodeWithText("Run quick check").performScrollTo().performClick()
        waitFor("Uptime in seconds · 900")
        compose.onNodeWithText("TCP listeners · Unavailable").assertExists()
        compose.onNodeWithText("Review needed", substring = true).assertExists()
        compose.onNodeWithText("Forget trusted browsers").performScrollTo().performClick()
        compose.onNodeWithText("Cancel").performClick()
        compose.waitForIdle()
        assertEquals(false, sent.get())
        compose.onNodeWithText("Forget trusted browsers").performScrollTo().performClick()
        compose.onNodeWithText("Confirm removal").performClick()
        waitFor("My trusted browsers · 0")
        compose.onNodeWithText("Forget trusted browsers").assertDoesNotExist()
        assertEquals(true, sent.get())
    }

    @Test
    fun incidentFilterKeepsUnconfirmedRecoveryDistinctFromCurrentStatus() {
        val sample = ServiceMonitoring(true, emptyMap(), "2026-12-12T11:00:00+00:00", listOf(
            ServiceIncident("web_application", "2026-12-12T10:00:00+00:00"),
            ServiceIncident("sip_gateways", "2026-12-12T09:00:00Z", "2026-12-12T09:03:00Z"),
        ))
        compose.setContent { IncidentHistory(sample) }
        compose.onNodeWithText("Service incident history").performClick()
        compose.onNodeWithText("The monitoring sample is unavailable or stale.").assertExists()
        compose.onNodeWithText("Show only incidents without recovery").performClick()
        compose.onNodeWithText("Web application").assertExists()
        compose.onNodeWithText("No recorded recovery").assertExists()
        compose.onNodeWithText("SIP gateways").assertDoesNotExist()
        compose.onNodeWithText("Show all incidents").performClick()
        compose.onNodeWithTag("incident-list").performScrollToNode(hasText("SIP gateways"))
        compose.onNodeWithText("SIP gateways").assertExists()
    }
}

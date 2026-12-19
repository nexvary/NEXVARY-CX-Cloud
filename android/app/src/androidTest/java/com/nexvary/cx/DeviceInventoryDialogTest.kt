package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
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
}

package com.nexvary.cx

import com.nexvary.cx.data.DeviceApiService
import com.nexvary.cx.data.DeviceRevocation
import com.nexvary.cx.data.PairedDevice
import com.nexvary.cx.data.PairedDevices
import com.nexvary.cx.ui.server.DeviceInventoryViewModel
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.StandardTestDispatcher
import kotlinx.coroutines.test.advanceUntilIdle
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import okhttp3.ResponseBody.Companion.toResponseBody
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import retrofit2.HttpException
import retrofit2.Response

@OptIn(ExperimentalCoroutinesApi::class)
class DeviceInventoryViewModelTest {
    private val dispatcher = StandardTestDispatcher()
    private val local = PairedDevice(id = 1L, name = "Local test device", current = true)
    private val other = PairedDevice(id = 2L, name = "Other test device")

    @Before
    fun useTestDispatcher() {
        Dispatchers.setMain(dispatcher)
    }

    @After
    fun restoreDispatcher() {
        Dispatchers.resetMain()
    }

    @Test
    fun `only a confirmed revocation updates inventory and current access`() = runTest {
        var allowRevocation = false
        val viewModel = DeviceInventoryViewModel(object : DeviceApiService {
            override suspend fun devices() = PairedDevices(listOf(local, other))
            override suspend fun revoke(id: Long) = DeviceRevocation(revoked = allowRevocation)
        })
        viewModel.refresh()
        advanceUntilIdle()
        viewModel.revoke(other)
        advanceUntilIdle()
        assertEquals(listOf(local, other), viewModel.state.value.devices)
        assertFalse(viewModel.state.value.accessChanged)

        allowRevocation = true
        viewModel.revoke(other)
        advanceUntilIdle()
        assertEquals(listOf(local), viewModel.state.value.devices)

        viewModel.revoke(local)
        advanceUntilIdle()
        assertEquals(emptyList<PairedDevice>(), viewModel.state.value.devices)
        assertTrue(viewModel.state.value.accessChanged)
    }

    @Test
    fun `expired authorization requests a fresh access check`() = runTest {
        val viewModel = DeviceInventoryViewModel(object : DeviceApiService {
            override suspend fun devices(): PairedDevices =
                throw HttpException(Response.error<PairedDevices>(401, "".toResponseBody()))
            override suspend fun revoke(id: Long) = error("Unexpected revocation")
        })
        viewModel.refresh()
        advanceUntilIdle()
        assertTrue(viewModel.state.value.accessChanged)
        assertFalse(viewModel.state.value.busy)
    }
}

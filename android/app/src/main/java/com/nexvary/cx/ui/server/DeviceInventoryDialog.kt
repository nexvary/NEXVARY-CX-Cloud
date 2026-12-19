package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.nexvary.cx.R
import com.nexvary.cx.data.DeviceApiService
import com.nexvary.cx.data.PairedDevice
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import retrofit2.HttpException
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle
import javax.inject.Inject

data class DeviceInventoryState(
    val devices: List<PairedDevice> = emptyList(),
    val busy: Boolean = true,
    val message: Int? = null,
    val accessChanged: Boolean = false,
)

@HiltViewModel
class DeviceInventoryViewModel @Inject constructor(private val api: DeviceApiService) : ViewModel() {
    private val _state = MutableStateFlow(DeviceInventoryState(busy = false))
    val state = _state.asStateFlow()

    fun refresh() {
        if (_state.value.busy) return
        _state.value = DeviceInventoryState()
        viewModelScope.launch {
            try {
                _state.value = DeviceInventoryState(devices = api.devices().data, busy = false)
            } catch (failure: Exception) {
                reportFailure(failure, R.string.devices_load_failed)
            }
        }
    }

    fun revoke(device: PairedDevice) {
        val before = _state.value
        if (before.busy) return
        _state.value = before.copy(busy = true, message = null)
        viewModelScope.launch {
            try {
                check(api.revoke(device.id).revoked)
                _state.value = DeviceInventoryState(
                    devices = before.devices.filterNot { it.id == device.id },
                    busy = false,
                    message = R.string.devices_revoked,
                    accessChanged = device.current,
                )
            } catch (failure: Exception) {
                reportFailure(failure, R.string.devices_revoke_failed)
            }
        }
    }

    fun clearAccessChanged() {
        _state.value = _state.value.copy(accessChanged = false)
    }

    private fun reportFailure(failure: Exception, message: Int) {
        if (failure is CancellationException) throw failure
        val staleAccess = failure is HttpException && failure.code() in listOf(401, 403)
        _state.value = _state.value.copy(busy = false, message = message, accessChanged = staleAccess)
    }
}

@Composable
fun DeviceInventoryDialog(
    onClose: () -> Unit,
    onAccessChanged: () -> Unit,
    viewModel: DeviceInventoryViewModel = hiltViewModel(),
) {
    val state by viewModel.state.collectAsState()
    var selected by remember { mutableStateOf<PairedDevice?>(null) }
    LaunchedEffect(Unit) { viewModel.refresh() }
    LaunchedEffect(state.accessChanged) {
        if (state.accessChanged) {
            viewModel.clearAccessChanged()
            onAccessChanged()
        }
    }

    val pending = selected
    AlertDialog(
        onDismissRequest = { if (pending == null) onClose() else selected = null },
        title = { Text(stringResource(if (pending == null) R.string.devices_title else R.string.devices_revoke)) },
        text = {
            if (pending != null) {
                Text(stringResource(R.string.devices_confirm, pending.label ?: pending.name))
            } else {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    state.message?.let { Text(stringResource(it)) }
                    if (state.busy) CircularProgressIndicator()
                    if (!state.busy && state.message == null && state.devices.isEmpty()) {
                        Text(stringResource(R.string.devices_empty))
                    }
                    LazyColumn(Modifier.heightIn(max = 320.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        items(state.devices, key = { it.id }) { device ->
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Column(Modifier.weight(1f)) {
                                    Text(device.label ?: device.name)
                                    if (device.current) Text(stringResource(R.string.devices_current), style = MaterialTheme.typography.labelSmall)
                                    device.lastUsedAt?.let {
                                        Text(stringResource(R.string.devices_last_used, deviceDate(it)), style = MaterialTheme.typography.labelSmall)
                                    }
                                    device.expiresAt?.let {
                                        Text(stringResource(R.string.devices_expires, deviceDate(it)), style = MaterialTheme.typography.labelSmall)
                                    }
                                }
                                TextButton(enabled = !state.busy, onClick = { selected = device }) {
                                    Text(stringResource(R.string.devices_revoke))
                                }
                            }
                        }
                    }
                }
            }
        },
        confirmButton = {
            if (pending == null) {
                TextButton(onClick = onClose) { Text(stringResource(R.string.devices_close)) }
            } else {
                TextButton(onClick = {
                    selected = null
                    viewModel.revoke(pending)
                }) { Text(stringResource(R.string.devices_confirm_revoke)) }
            }
        },
        dismissButton = {
            if (pending == null) {
                TextButton(onClick = viewModel::refresh, enabled = !state.busy) {
                    Text(stringResource(R.string.devices_refresh))
                }
            } else {
                TextButton(onClick = { selected = null }) { Text(stringResource(R.string.devices_close)) }
            }
        },
    )
}

private fun deviceDate(value: String): String = runCatching {
    OffsetDateTime.parse(value).atZoneSameInstant(ZoneId.systemDefault())
        .format(DateTimeFormatter.ofLocalizedDateTime(FormatStyle.SHORT))
}.getOrDefault(value)

package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.nexvary.cx.R
import com.nexvary.cx.data.MobileRingGroup
import com.nexvary.cx.data.RingGroupApiService
import com.nexvary.cx.data.RingGroupEnabled
import com.nexvary.cx.data.RingGroupOptions
import com.nexvary.cx.data.RingGroupPage
import com.nexvary.cx.data.RingGroupSettings
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import retrofit2.HttpException
import javax.inject.Inject

data class RingGroupsState(
    val groups: RingGroupPage? = null,
    val page: Int = 1,
    val loading: Boolean = false,
    val error: Int? = null,
)

@HiltViewModel
class RingGroupsViewModel @Inject constructor(private val api: RingGroupApiService) : ViewModel() {
    private val _state = MutableStateFlow(RingGroupsState())
    val state = _state.asStateFlow()

    fun load(page: Int = _state.value.page) {
        if (_state.value.loading) return
        _state.value = _state.value.copy(loading = true, error = null)
        viewModelScope.launch {
            try {
                val result = api.ringGroups(page)
                _state.value = if (page > result.lastPage) {
                    RingGroupsState(groups = api.ringGroups(result.lastPage), page = result.lastPage)
                } else {
                    RingGroupsState(groups = result, page = page)
                }
            } catch (failure: Exception) {
                _state.value = _state.value.copy(loading = false, error = ringGroupError(failure))
            }
        }
    }

    suspend fun save(id: String?, settings: RingGroupSettings) {
        if (id == null) api.create(settings) else api.update(id, settings)
        load(1)
    }

    suspend fun changeEnabled(group: MobileRingGroup) {
        api.setEnabled(group.id, RingGroupEnabled(!group.enabled))
        load()
    }

    suspend fun delete(group: MobileRingGroup) {
        api.delete(group.id)
        load()
    }
}

@Composable
fun RingGroupsScreen(
    onBack: () -> Unit,
    viewModel: RingGroupsViewModel = hiltViewModel(),
) {
    val state by viewModel.state.collectAsState()
    val coroutine = rememberCoroutineScope()
    var editing by remember { mutableStateOf(false) }
    var selected by remember { mutableStateOf<MobileRingGroup?>(null) }
    var deleting by remember { mutableStateOf<MobileRingGroup?>(null) }
    var pending by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Int?>(null) }

    LaunchedEffect(Unit) { viewModel.load() }

    fun mutate(action: suspend () -> Unit, complete: () -> Unit = {}) {
        if (pending || state.loading) return
        pending = true
        error = null
        coroutine.launch {
            try {
                action()
                complete()
            } catch (failure: Exception) {
                error = ringGroupError(failure)
            } finally {
                pending = false
            }
        }
    }

    Column(
        Modifier.fillMaxSize().systemBarsPadding().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            TextButton(onClick = onBack) { Text(stringResource(R.string.ring_groups_back)) }
            TextButton(onClick = { viewModel.load() }, enabled = !state.loading && !pending) {
                Text(stringResource(R.string.ring_groups_refresh))
            }
        }
        Text(stringResource(R.string.ring_groups_title), style = MaterialTheme.typography.headlineSmall)
        Button(enabled = !state.loading && !pending && state.groups != null, onClick = {
            selected = null
            error = null
            editing = true
        }) { Text(stringResource(R.string.ring_groups_create)) }
        if (state.loading) CircularProgressIndicator()
        val visibleError = if (!editing && deleting == null) error ?: state.error else state.error
        visibleError?.let { Text(stringResource(it), color = MaterialTheme.colorScheme.error) }
        val page = state.groups
        if (page != null && page.data.isEmpty()) Text(stringResource(R.string.ring_groups_empty))
        LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            items(page?.data.orEmpty(), key = { it.id }) { group ->
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text(group.name, style = MaterialTheme.typography.titleMedium)
                    val status = if (group.enabled) R.string.ring_groups_published else R.string.ring_groups_disabled
                    Text(stringResource(R.string.ring_groups_number_status, group.extension, stringResource(status)))
                    Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                        TextButton(enabled = !pending && !state.loading, onClick = {
                            selected = group
                            error = null
                            editing = true
                        }) { Text(stringResource(R.string.ring_groups_edit)) }
                        TextButton(enabled = !pending && !state.loading, onClick = {
                            mutate({ viewModel.changeEnabled(group) })
                        }) {
                            val action = if (group.enabled) R.string.ring_groups_disable else R.string.ring_groups_publish
                            Text(stringResource(action))
                        }
                        TextButton(enabled = !pending && !state.loading, onClick = {
                            error = null
                            deleting = group
                        }) { Text(stringResource(R.string.ring_groups_delete)) }
                    }
                }
            }
        }
        if (page != null && page.lastPage > 1) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                TextButton(enabled = !pending && !state.loading && state.page > 1, onClick = { viewModel.load(state.page - 1) }) {
                    Text(stringResource(R.string.ring_groups_previous))
                }
                TextButton(enabled = !pending && !state.loading && state.page < page.lastPage, onClick = { viewModel.load(state.page + 1) }) {
                    Text(stringResource(R.string.ring_groups_next))
                }
            }
        }
    }

    if (editing) {
        RingGroupEditor(
            group = selected,
            options = state.groups?.options ?: RingGroupOptions(),
            pending = pending,
            error = error,
            onClose = { editing = false },
            onSave = { changes -> mutate({ viewModel.save(selected?.id, changes) }, { editing = false }) },
        )
    }
    deleting?.let { group ->
        AlertDialog(
            onDismissRequest = { if (!pending) deleting = null },
            title = { Text(stringResource(R.string.ring_groups_delete)) },
            text = {
                Column {
                    Text(stringResource(R.string.ring_groups_confirm_delete, group.name))
                    error?.let { Text(stringResource(it), color = MaterialTheme.colorScheme.error) }
                }
            },
            confirmButton = {
                TextButton(enabled = !pending, onClick = { mutate({ viewModel.delete(group) }, { deleting = null }) }) {
                    Text(stringResource(R.string.ring_groups_confirm))
                }
            },
            dismissButton = {
                TextButton(enabled = !pending, onClick = { deleting = null }) { Text(stringResource(R.string.ring_groups_cancel)) }
            },
        )
    }
}

@Composable
private fun RingGroupEditor(
    group: MobileRingGroup?,
    options: RingGroupOptions,
    pending: Boolean,
    error: Int?,
    onClose: () -> Unit,
    onSave: (RingGroupSettings) -> Unit,
) {
    var name by remember { mutableStateOf(group?.name.orEmpty()) }
    var extension by remember { mutableStateOf(group?.extension.orEmpty()) }
    var timeout by remember { mutableStateOf((group?.timeout ?: 30).toString()) }
    var strategy by remember { mutableStateOf(group?.strategy ?: "simultaneous") }
    var members by remember { mutableStateOf(group?.members.orEmpty().map { it.number }) }
    var destinationType by remember { mutableStateOf(group?.destinationType) }
    var destination by remember { mutableStateOf(group?.destination) }
    var pickupEnabled by remember { mutableStateOf(group?.pickupEnabled ?: false) }
    val strategyLabels = mapOf(
        "simultaneous" to stringResource(R.string.ring_groups_simultaneous),
        "sequential" to stringResource(R.string.ring_groups_sequential),
        "ordered" to stringResource(R.string.ring_groups_ordered),
    )
    val fallbackLabels = mapOf(
        "" to stringResource(R.string.ring_groups_no_fallback),
        "extension" to stringResource(R.string.ring_groups_extension),
        "ivr" to stringResource(R.string.ring_groups_ivr),
        "voicemail" to stringResource(R.string.ring_groups_voicemail),
    )
    val fallbackChoices = when (destinationType) {
        "extension" -> options.extensions
        "ivr" -> options.ivr
        "voicemail" -> options.voicemail
        else -> emptyList()
    }
    val timeoutSeconds = timeout.toIntOrNull()

    AlertDialog(
        onDismissRequest = { if (!pending) onClose() },
        title = { Text(stringResource(if (group == null) R.string.ring_groups_create else R.string.ring_groups_edit)) },
        text = {
            Column(Modifier.heightIn(max = 480.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.ring_groups_name)) }, singleLine = true)
                OutlinedTextField(extension, { extension = it }, label = { Text(stringResource(R.string.ring_groups_extension)) }, singleLine = true)
                OutlinedTextField(timeout, { timeout = it }, label = { Text(stringResource(R.string.ring_groups_timeout)) }, singleLine = true)
                Text(stringResource(R.string.ring_groups_strategy))
                RingGroupChoices(strategyLabels[strategy] ?: strategy, strategyLabels) { strategy = it }

                Text(stringResource(R.string.ring_groups_members))
                members.forEachIndexed { index, number ->
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(number, Modifier.weight(1f))
                        TextButton(enabled = index > 0, onClick = {
                            members = members.toMutableList().apply { add(index - 1, removeAt(index)) }
                        }) { Text(stringResource(R.string.ring_groups_move_up)) }
                        TextButton(onClick = { members = members.filterNot { it == number } }) {
                            Text(stringResource(R.string.ring_groups_remove_member))
                        }
                    }
                }
                RingGroupChoices(
                    stringResource(R.string.ring_groups_add_member),
                    options.extensions.filterNot { it.value in members }.associate { it.value to it.label },
                ) { members = members + it }

                Text(stringResource(R.string.ring_groups_fallback))
                RingGroupChoices(fallbackLabels[destinationType.orEmpty()] ?: destinationType.orEmpty(), fallbackLabels) {
                    if (destinationType.orEmpty() != it) {
                        destinationType = it.ifEmpty { null }
                        destination = null
                    }
                }
                if (destinationType != null) {
                    RingGroupChoices(
                        fallbackChoices.firstOrNull { it.value == destination }?.label ?: stringResource(R.string.ring_groups_select_destination),
                        fallbackChoices.associate { it.value to it.label },
                    ) { destination = it }
                }
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
                    Text(stringResource(R.string.ring_groups_pickup))
                    Switch(checked = pickupEnabled, onCheckedChange = { pickupEnabled = it })
                }
                error?.let { Text(stringResource(it), color = MaterialTheme.colorScheme.error) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !pending && name.isNotBlank() && extension.isNotBlank() && timeoutSeconds != null && timeoutSeconds in 10..300
                    && (destinationType == null || destination != null),
                onClick = {
                    onSave(RingGroupSettings(
                        name.trim(), extension.trim(), strategy, checkNotNull(timeoutSeconds), group?.enabled ?: false,
                        destination, destinationType, pickupEnabled, members,
                    ))
                },
            ) { Text(stringResource(R.string.ring_groups_save)) }
        },
        dismissButton = {
            TextButton(enabled = !pending, onClick = onClose) { Text(stringResource(R.string.ring_groups_cancel)) }
        },
    )
}

@Composable
private fun RingGroupChoices(
    label: String,
    options: Map<String, String>,
    onSelect: (String) -> Unit,
) {
    var open by remember { mutableStateOf(false) }
    Box {
        TextButton(onClick = { open = true }, enabled = options.isNotEmpty()) { Text(label) }
        DropdownMenu(expanded = open, onDismissRequest = { open = false }) {
            options.forEach { (value, title) ->
                DropdownMenuItem(text = { Text(title) }, onClick = {
                    open = false
                    onSelect(value)
                })
            }
        }
    }
}

private fun ringGroupError(failure: Exception): Int {
    if (failure is CancellationException) throw failure
    return when ((failure as? HttpException)?.code()) {
        401, 403 -> R.string.ring_groups_access_denied
        422 -> R.string.ring_groups_invalid
        503 -> R.string.ring_groups_apply_failed
        else -> R.string.ring_groups_request_failed
    }
}

package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.ExperimentalLayoutApi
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
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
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
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.nexvary.cx.R
import com.nexvary.cx.data.IvrApiService
import com.nexvary.cx.data.IvrEnabled
import com.nexvary.cx.data.IvrEntry
import com.nexvary.cx.data.IvrOptions
import com.nexvary.cx.data.IvrPage
import com.nexvary.cx.data.IvrSettings
import com.nexvary.cx.data.MobileIvrMenu
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import retrofit2.HttpException
import javax.inject.Inject

internal data class IvrScreenState(
    val result: IvrPage? = null,
    val page: Int = 1,
    val loading: Boolean = false,
    val error: Int? = null,
)

@HiltViewModel
class IvrViewModel @Inject constructor(private val api: IvrApiService) : ViewModel() {
    private val _state = MutableStateFlow(IvrScreenState())
    internal val state = _state.asStateFlow()

    fun load(page: Int = _state.value.page) {
        if (_state.value.loading) return
        _state.value = _state.value.copy(loading = true, error = null)
        viewModelScope.launch {
            try {
                val result = api.menus(page)
                _state.value = if (page > result.lastPage) {
                    IvrScreenState(api.menus(result.lastPage), result.lastPage)
                } else {
                    IvrScreenState(result, page)
                }
            } catch (failure: Exception) {
                _state.value = _state.value.copy(loading = false, error = ivrError(failure))
            }
        }
    }

    suspend fun save(id: String?, settings: IvrSettings) {
        if (id == null) api.create(settings) else api.update(id, settings)
        load(if (id == null) 1 else _state.value.page)
    }

    suspend fun changeEnabled(menu: MobileIvrMenu) {
        api.setEnabled(menu.id, IvrEnabled(!menu.enabled))
        load()
    }

    suspend fun delete(menu: MobileIvrMenu) {
        api.delete(menu.id)
        load()
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun IvrScreen(onBack: () -> Unit, viewModel: IvrViewModel = hiltViewModel()) {
    val state by viewModel.state.collectAsState()
    val coroutine = rememberCoroutineScope()
    var editing by remember { mutableStateOf(false) }
    var selected by remember { mutableStateOf<MobileIvrMenu?>(null) }
    var deleting by remember { mutableStateOf<MobileIvrMenu?>(null) }
    var pending by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Int?>(null) }
    val busy = pending || state.loading
    val result = state.result

    LaunchedEffect(Unit) { viewModel.load() }

    fun mutate(action: suspend () -> Unit, complete: () -> Unit = {}) {
        if (pending || state.loading) return
        error = null
        pending = true
        coroutine.launch {
            try {
                action()
                complete()
            } catch (failure: Exception) {
                error = ivrError(failure)
            } finally {
                pending = false
            }
        }
    }

    Column(
        Modifier.fillMaxSize().systemBarsPadding().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        FlowRow(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(4.dp)) {
            TextButton(onClick = onBack) { Text(stringResource(R.string.ring_groups_back)) }
            TextButton(enabled = !busy, onClick = { viewModel.load() }) { Text(stringResource(R.string.ring_groups_refresh)) }
        }
        ManagementHeading(R.string.ivr_title)
        Button(enabled = !busy && result != null, onClick = {
            selected = null
            error = null
            editing = true
        }) { Text(stringResource(R.string.ivr_create)) }
        if (state.loading) ManagementLoading()
        val visibleError = if (!editing && deleting == null) error ?: state.error else state.error
        visibleError?.let { ManagementFeedback(stringResource(it), isError = true) }
        if (result?.data?.isEmpty() == true) Text(stringResource(R.string.ivr_empty))
        LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            items(result?.data.orEmpty(), key = { it.id }) { menu ->
                Column {
                    Text(menu.name, style = MaterialTheme.typography.titleMedium)
                    Text(stringResource(if (menu.enabled) R.string.ring_groups_published else R.string.ring_groups_disabled))
                    FlowRow {
                        TextButton(enabled = !busy, onClick = {
                            selected = menu
                            error = null
                            editing = true
                        }) { Text(stringResource(R.string.ivr_edit)) }
                        TextButton(enabled = !busy, onClick = { mutate({ viewModel.changeEnabled(menu) }) }) {
                            Text(stringResource(if (menu.enabled) R.string.ring_groups_disable else R.string.ring_groups_publish))
                        }
                        TextButton(enabled = !busy, onClick = {
                            deleting = menu
                            error = null
                        }) { Text(stringResource(R.string.ring_groups_delete)) }
                    }
                }
            }
        }
        if (result != null && result.lastPage > 1) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                TextButton(enabled = !busy && state.page > 1, onClick = { viewModel.load(state.page - 1) }) {
                    Text(stringResource(R.string.ring_groups_previous))
                }
                TextButton(enabled = !busy && state.page < result.lastPage, onClick = { viewModel.load(state.page + 1) }) {
                    Text(stringResource(R.string.ring_groups_next))
                }
            }
        }
    }

    if (editing && result != null) {
        IvrEditor(selected, result.options, pending, error, onClose = { editing = false }) { settings ->
            mutate({ viewModel.save(selected?.id, settings) }, { editing = false })
        }
    }
    deleting?.let { menu ->
        AlertDialog(
            onDismissRequest = { if (!pending) deleting = null },
            title = { Text(stringResource(R.string.ring_groups_delete)) },
            text = {
                Column {
                    Text(stringResource(R.string.ring_groups_confirm_delete, menu.name))
                    error?.let { ManagementFeedback(stringResource(it), isError = true) }
                }
            },
            confirmButton = {
                TextButton(enabled = !pending, onClick = { mutate({ viewModel.delete(menu) }, { deleting = null }) }) {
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
private fun IvrEditor(
    menu: MobileIvrMenu?,
    options: IvrOptions,
    pending: Boolean,
    error: Int?,
    onClose: () -> Unit,
    onSave: (IvrSettings) -> Unit,
) {
    var name by remember { mutableStateOf(menu?.name.orEmpty()) }
    var locale by remember { mutableStateOf(menu?.promptLocale ?: "en") }
    var greeting by remember { mutableStateOf(menu?.greetingFile.orEmpty()) }
    var invalid by remember { mutableStateOf(menu?.invalidFile.orEmpty()) }
    var exit by remember { mutableStateOf(menu?.exitFile.orEmpty()) }
    var timeout by remember { mutableStateOf((menu?.timeoutMs ?: 10000).toString()) }
    var retries by remember { mutableStateOf((menu?.maxRetries ?: 3).toString()) }
    var entries by remember { mutableStateOf(menu?.entries.orEmpty()) }
    val entryPayload = entries.takeUnless { it == menu?.entries }
    val timeoutMs = timeout.toIntOrNull()
    val maxRetries = retries.toIntOrNull()
    val locales = mapOf("en" to stringResource(R.string.ivr_english), "ar" to stringResource(R.string.ivr_arabic))
    val actions = mapOf(
        "hangup" to stringResource(R.string.ivr_hangup),
        "transfer" to stringResource(R.string.ring_groups_extension),
        "ivr" to stringResource(R.string.ivr_submenu),
        "ring_group" to stringResource(R.string.ring_groups_title),
        "queue" to stringResource(R.string.ivr_queue),
    )
    val targetOptions = mapOf(
        "transfer" to options.extensions.associate { it.number to (it.description?.let { label -> "${it.number} · $label" } ?: it.number) },
        "ivr" to options.menus.filterNot { it.id == menu?.id }.associate { it.id to it.name },
        "ring_group" to options.ringGroups.associate { it.id to it.name },
        "queue" to options.queues.associate { it.id to it.name },
    )
    val routesValid = entryPayload == null || (entryPayload.map { it.digit }.distinct().size == entryPayload.size &&
        entryPayload.all { entry -> entry.digit.matches(IVR_DIGIT) && (entry.action == "hangup" || entry.param in targetOptions[entry.action].orEmpty()) })

    AlertDialog(
        onDismissRequest = { if (!pending) onClose() },
        title = { Text(stringResource(if (menu == null) R.string.ivr_create else R.string.ivr_edit)) },
        text = {
            Column(Modifier.heightIn(max = 520.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.ring_groups_name)) }, singleLine = true)
                Text(stringResource(R.string.ivr_prompt_language))
                ManagementChoices(locales[locale] ?: locale, locales) { locale = it }
                OutlinedTextField(greeting, { greeting = it }, label = { Text(stringResource(R.string.ivr_greeting)) }, singleLine = true)
                if (locale == "ar" && greeting.isBlank()) Text(stringResource(R.string.ivr_arabic_greeting_required))
                OutlinedTextField(invalid, { invalid = it }, label = { Text(stringResource(R.string.ivr_invalid_prompt)) }, singleLine = true)
                OutlinedTextField(exit, { exit = it }, label = { Text(stringResource(R.string.ivr_exit_prompt)) }, singleLine = true)
                OutlinedTextField(timeout, { timeout = it }, label = { Text(stringResource(R.string.ivr_timeout)) }, singleLine = true)
                OutlinedTextField(retries, { retries = it }, label = { Text(stringResource(R.string.ivr_retries)) }, singleLine = true)
                Text(stringResource(R.string.ivr_routes))
                entries.forEachIndexed { index, entry ->
                    IvrRouteEditor(entry, actions, targetOptions[entry.action].orEmpty(), onRemove = {
                        entries = entries.filterIndexed { at, _ -> at != index }
                    }) { update -> entries = entries.mapIndexed { at, previous -> if (at == index) update else previous } }
                }
                TextButton(enabled = entries.size < 20, onClick = { entries = entries + IvrEntry("", "hangup") }) {
                    Text(stringResource(R.string.ivr_add_route))
                }
                error?.let { ManagementFeedback(stringResource(it), isError = true) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !pending && name.isNotBlank() && timeoutMs != null && timeoutMs in 1000..60000 &&
                    maxRetries != null && maxRetries in 1..10 && routesValid && (locale != "ar" || greeting.isNotBlank()),
                onClick = {
                    onSave(IvrSettings(
                        name.trim(), menu?.enabled ?: false, locale, greeting.trim().ifEmpty { null },
                        invalid.trim().ifEmpty { null }, exit.trim().ifEmpty { null }, checkNotNull(timeoutMs),
                        checkNotNull(maxRetries), entryPayload,
                    ))
                },
            ) { Text(stringResource(R.string.ring_groups_save)) }
        },
        dismissButton = {
            TextButton(enabled = !pending, onClick = onClose) { Text(stringResource(R.string.ring_groups_cancel)) }
        },
    )
}

private val IVR_DIGIT = Regex("[0-9]{1,2}")

@Composable
private fun IvrRouteEditor(
    entry: IvrEntry,
    actions: Map<String, String>,
    destinations: Map<String, String>,
    onRemove: () -> Unit,
    onChange: (IvrEntry) -> Unit,
) {
    OutlinedTextField(entry.digit, { onChange(entry.copy(digit = it)) }, label = { Text(stringResource(R.string.ivr_digit)) }, singleLine = true)
    ManagementChoices(actions[entry.action] ?: entry.action, actions) { action ->
        if (action != entry.action) onChange(entry.copy(action = action, param = null))
    }
    if (entry.action != "hangup") {
        val label = destinations[entry.param] ?: stringResource(
            if (destinations.isEmpty() || entry.param != null) R.string.ivr_target_unavailable else R.string.ring_groups_select_destination,
        )
        ManagementChoices(label, destinations) { onChange(entry.copy(param = it)) }
    }
    TextButton(onClick = onRemove) { Text(stringResource(R.string.ivr_remove_route)) }
}

private fun ivrError(failure: Exception): Int {
    if (failure is CancellationException) throw failure
    return when ((failure as? HttpException)?.code()) {
        401, 403 -> R.string.ivr_access_denied
        404 -> R.string.ivr_missing
        422 -> R.string.ivr_invalid
        503 -> R.string.ivr_apply_failed
        else -> R.string.ivr_request_failed
    }
}

package com.nexvary.cx.ui.server

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.CallFlowApiService
import com.nexvary.cx.data.FlowPage
import com.nexvary.cx.data.MobileCallFlow
import com.nexvary.cx.data.MobileFlowChange
import com.nexvary.cx.data.MobileFlowGraph
import com.nexvary.cx.data.MobileFlowHistory
import com.nexvary.cx.data.MobileFlowName
import com.nexvary.cx.data.MobileFlowNode
import com.nexvary.cx.data.MobileFlowPreview
import com.nexvary.cx.data.MobileFlowPreviewRequest
import com.nexvary.cx.data.MobileFlowPublicationRequest
import com.nexvary.cx.data.MobileFlowResource
import com.nexvary.cx.data.MobileFlowSummary
import com.nexvary.cx.data.MobileFlowVersion
import dagger.hilt.android.lifecycle.HiltViewModel
import java.util.UUID
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import retrofit2.HttpException

@HiltViewModel
class CallFlowsViewModel @Inject constructor(internal val api: CallFlowApiService) : ViewModel()

private val nodeKinds = listOf("extension", "voicemail", "announcement", "fax", "ivr", "ring_group", "queue", "schedule", "hangup")
private val resourceKinds = nodeKinds.filterNot { it == "hangup" }.toSet()
private data class PublicationTarget(val version: Int, val rollback: Boolean, val operation: String = UUID.randomUUID().toString())

@Composable
fun CallFlowsScreen(onBack: () -> Unit, viewModel: CallFlowsViewModel = hiltViewModel()) = CallFlowContent(viewModel.api, onBack)

@Composable
internal fun CallFlowContent(api: CallFlowApiService, onBack: () -> Unit) {
    var opened by remember { mutableStateOf<MobileCallFlow?>(null) }
    if (opened != null) {
        val draft = requireNotNull(opened)
        BackHandler { opened = null }
        CallFlowEditor(api, draft, onBack = { opened = null })
        return
    }
    val jobs = rememberCoroutineScope()
    var page by remember { mutableIntStateOf(1) }
    var reload by remember { mutableIntStateOf(0) }
    var drafts by remember { mutableStateOf<FlowPage<MobileFlowSummary>?>(null) }
    var name by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var loadFailed by remember { mutableStateOf(false) }
    var actionFailed by remember { mutableStateOf(false) }
    LaunchedEffect(page, reload) {
        loadFailed = false
        try {
            drafts = api.flows(page)
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            loadFailed = true
        }
    }
    fun open(load: suspend () -> MobileCallFlow) {
        if (busy) return
        busy = true
        actionFailed = false
        jobs.launch {
            try {
                opened = load()
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (_: Exception) {
                actionFailed = true
            } finally {
                busy = false
            }
        }
    }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(9.dp)) {
        TextButton(onClick = onBack, enabled = !busy) { Text(stringResource(R.string.ring_groups_back)) }
        Text(stringResource(R.string.call_flows_title), style = MaterialTheme.typography.headlineSmall)
        OutlinedTextField(name, { name = it.take(128) }, Modifier.fillMaxWidth(), singleLine = true, enabled = !busy,
            label = { Text(stringResource(R.string.call_flow_name)) })
        Button(onClick = { open { api.create(MobileFlowName(name.trim())) } }, enabled = !busy && name.isNotBlank()) {
            Text(stringResource(R.string.call_flow_create))
        }
        if (busy || (drafts?.currentPage != page && !loadFailed)) CircularProgressIndicator()
        if (actionFailed) FlowError(R.string.call_flow_error)
        if (loadFailed) {
            FlowError(R.string.call_flow_load_error)
            TextButton(onClick = { reload++ }) { Text(stringResource(R.string.ring_groups_refresh)) }
        }
        drafts?.takeIf { !loadFailed && it.currentPage == page }?.let { result ->
            if (result.data.isEmpty()) Text(stringResource(R.string.call_flow_empty))
            result.data.forEach { item ->
                OutlinedButton(onClick = { open { api.flow(item.id).also { check(it.id == item.id) } } },
                    modifier = Modifier.fillMaxWidth(), enabled = !busy) { Text(item.name) }
            }
            FlowPaging(result, !busy) { page = it }
        }
    }
}

@Composable
private fun CallFlowEditor(api: CallFlowApiService, opened: MobileCallFlow, onBack: () -> Unit) {
    val jobs = rememberCoroutineScope()
    var saved by remember { mutableStateOf(opened) }
    var graph by remember { mutableStateOf(opened.draft) }
    var name by remember { mutableStateOf(opened.name) }
    var selected by remember { mutableStateOf(opened.draft.start) }
    var choice by remember { mutableStateOf("extension") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableIntStateOf(0) }
    var notice by remember { mutableIntStateOf(0) }
    var arrival by remember { mutableStateOf("") }
    var preview by remember { mutableStateOf<MobileFlowPreview?>(null) }
    var history by remember { mutableStateOf<FlowPage<MobileFlowHistory>?>(null) }
    var publication by remember { mutableStateOf<PublicationTarget?>(null) }
    val node = graph.nodes.find { it.id == selected }
    val dirty = graph != saved.draft || name != saved.name
    BackHandler(enabled = busy || publication != null) { if (!busy) publication = null }

    fun work(action: suspend () -> Unit) {
        if (busy) return
        busy = true
        error = 0
        notice = 0
        jobs.launch {
            try {
                action()
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (failure: HttpException) {
                error = if (failure.code() == 409) R.string.call_flow_changed else R.string.call_flow_error
            } catch (_: Exception) {
                error = R.string.call_flow_error
            } finally {
                busy = false
            }
        }
    }

    fun edit(id: String, change: (MobileFlowNode) -> MobileFlowNode) {
        if (busy) return
        graph = graph.copy(nodes = graph.nodes.map { if (it.id == id) change(it) else it })
        preview = null
        notice = 0
    }

    fun remove(id: String) {
        graph = graph.copy(nodes = graph.nodes.filterNot { it.id == id }.map { item ->
            item.copy(next = item.next?.takeUnless { it == id }, otherwise = item.otherwise?.takeUnless { it == id })
        })
        selected = graph.start
        preview = null
        notice = 0
    }

    fun template(schedule: Boolean) {
        val start = MobileFlowNode("start", "trigger", next = if (schedule) "hours" else "staff", x = 18, y = 32)
        val staff = MobileFlowNode("staff", "extension", x = if (schedule) 402 else 211, y = 20)
        val nodes = if (schedule) {
            listOf(start, MobileFlowNode("hours", "schedule", next = "staff", otherwise = "end", x = 211, y = 32),
                staff, MobileFlowNode("end", "hangup", x = 402, y = 142))
        } else listOf(start, staff)
        graph = MobileFlowGraph(1, start.id, nodes)
        selected = if (schedule) "hours" else "staff"
        preview = null
        notice = 0
    }

    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        TextButton(onClick = onBack, enabled = !busy) { Text(stringResource(R.string.ring_groups_back)) }
        Text(stringResource(R.string.call_flows_title), style = MaterialTheme.typography.headlineSmall)
        if (error != 0) FlowError(error)
        if (notice != 0) Text(stringResource(notice))
        if (busy) CircularProgressIndicator()
        OutlinedTextField(name, { name = it.take(128) }, Modifier.fillMaxWidth(), singleLine = true, enabled = !busy,
            label = { Text(stringResource(R.string.call_flow_name)) })
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Button(onClick = { work {
                val current = api.save(saved.id, MobileFlowChange(name.trim(), saved.draftVersion, graph))
                check(current.id == saved.id)
                saved = current
                graph = current.draft
                name = current.name
                notice = R.string.call_flow_saved
            } }, enabled = dirty && !busy && name.isNotBlank()) { Text(stringResource(R.string.call_flow_save)) }
        }
        if (graph.nodes.size == 2 && graph.nodes.all { it.type == "trigger" || it.type == "hangup" }) {
            OutlinedButton(onClick = { template(false) }, enabled = !busy) { Text(stringResource(R.string.call_flow_template_direct)) }
            OutlinedButton(onClick = { template(true) }, enabled = !busy) { Text(stringResource(R.string.call_flow_template_hours)) }
        }
        CallFlowCanvas(graph, selected, !busy, { selected = it }) { id, x, y -> edit(id) { it.copy(x = x, y = y) } }
        Text(stringResource(R.string.call_flow_node_type))
        ManagementChoices(stringResource(flowNodeLabel(choice)), nodeKinds.associateWith { stringResource(flowNodeLabel(it)) }) {
            if (!busy) choice = it
        }
        OutlinedButton(onClick = {
            val added = MobileFlowNode("node-${UUID.randomUUID().toString().take(12)}", choice)
            graph = graph.copy(nodes = graph.nodes + added)
            selected = added.id
            preview = null
            notice = 0
        }, enabled = graph.nodes.size < 64 && !busy) { Text(stringResource(R.string.call_flow_add_node)) }
        node?.let { item ->
            Text(stringResource(flowNodeLabel(item.type)), style = MaterialTheme.typography.titleMedium)
            if (item.type in resourceKinds) {
                FlowResources(api, item, !busy) { resource -> edit(item.id) { it.copy(resource = resource) } }
            }
            val options = graph.nodes.filterNot { it.id == item.id || it.id == graph.start }
            val choices = options.associate { it.id to (stringResource(flowNodeLabel(it.type)) + " · " + it.id) }
            if (item.type == "trigger" || item.type == "schedule" || item.type == "announcement") {
                Text(stringResource(R.string.call_flow_next_branch))
                ManagementChoices(item.next?.let(choices::get) ?: stringResource(R.string.call_flow_choose_node), choices) { target ->
                    edit(item.id) { it.copy(next = target) }
                }
            }
            if (item.type == "schedule") {
                Text(stringResource(R.string.call_flow_closed_branch))
                ManagementChoices(item.otherwise?.let(choices::get) ?: stringResource(R.string.call_flow_choose_node), choices) { target ->
                    edit(item.id) { it.copy(otherwise = target) }
                }
            }
            if (item.id != graph.start) {
                OutlinedButton(onClick = { remove(item.id) }, enabled = !busy) { Text(stringResource(R.string.call_flow_remove_node)) }
            }
        }
        Text(stringResource(R.string.call_flow_simulation), style = MaterialTheme.typography.titleMedium)
        OutlinedTextField(arrival, { arrival = it.take(40); preview = null }, Modifier.fillMaxWidth(), singleLine = true, enabled = !busy,
            label = { Text(stringResource(R.string.call_flow_arrival)) })
        OutlinedButton(onClick = { work { preview = api.preview(saved.id, MobileFlowPreviewRequest(arrival.trim().ifBlank { null })) } },
            enabled = !busy && !dirty) { Text(stringResource(R.string.call_flow_preview)) }
        preview?.let { result ->
            Text(stringResource(R.string.call_flow_result, stringResource(flowNodeLabel(result.destination))))
            Text(result.path.joinToString(" → "))
        }
        Text(stringResource(R.string.call_flow_revisions), style = MaterialTheme.typography.titleMedium)
        Text(saved.appliedVersion?.let { stringResource(R.string.call_flow_applied, it) } ?: stringResource(R.string.call_flow_unpublished))
        OutlinedButton(onClick = { work { history = api.history(saved.id, 1) } }, enabled = !busy) { Text(stringResource(R.string.call_flow_show_revisions)) }
        OutlinedButton(onClick = { work {
            val record = api.checkpoint(saved.id, MobileFlowVersion(saved.draftVersion))
            check(record.version == saved.draftVersion)
            saved = saved.copy(draftReviewed = true)
            history = api.history(saved.id, 1)
            notice = R.string.call_flow_reviewed
        } }, enabled = !busy && !dirty) { Text(stringResource(R.string.call_flow_checkpoint)) }
        Button(onClick = { publication = PublicationTarget(saved.draftVersion, false) }, enabled = !busy && !dirty && saved.draftReviewed) {
            Text(stringResource(R.string.call_flow_publish))
        }
        history?.let { result ->
            result.data.forEach { version ->
                Text(stringResource(R.string.call_flow_version_name, version.version, version.name))
                OutlinedButton(onClick = { work {
                    val revision = api.revision(saved.id, version.version)
                    check(revision.version == version.version)
                    graph = revision.graph
                    name = revision.name
                    selected = graph.start
                    preview = null
                } }, enabled = !busy && !dirty) { Text(stringResource(R.string.call_flow_load_revision)) }
                if (version.wasPublished && version.version != saved.appliedVersion) {
                    OutlinedButton(onClick = { publication = PublicationTarget(version.version, true) }, enabled = !busy && !dirty) {
                        Text(stringResource(R.string.call_flow_rollback))
                    }
                }
            }
            FlowPaging(result, !busy) { page -> work { history = api.history(saved.id, page) } }
        }
    }
    publication?.let { target ->
        FlowPublicationDialog(target, busy, error, onClose = { publication = null; error = 0 }) { password, code ->
            work {
                val result = api.publish(saved.id, MobileFlowPublicationRequest(target.version, target.rollback, target.operation, password, code))
                check(result.state == "applied" && target.version == result.version)
                saved = saved.copy(appliedVersion = result.version)
                publication = null
                notice = R.string.call_flow_verified
                history = api.history(saved.id, 1)
            }
        }
    }
}

@Composable
private fun FlowResources(api: CallFlowApiService, node: MobileFlowNode, enabled: Boolean, onPick: (String) -> Unit) {
    var input by remember(node.id) { mutableStateOf("") }
    var page by remember(node.id) { mutableIntStateOf(1) }
    var options by remember(node.id) { mutableStateOf<FlowPage<MobileFlowResource>?>(null) }
    var failed by remember(node.id) { mutableStateOf(false) }
    val choices = options?.data?.associate { it.id to it.label }.orEmpty()
    LaunchedEffect(node.id, node.type, page, input) {
        delay(170)
        try {
            options = api.resources(node.type, input, page)
            failed = false
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            failed = true
        }
    }
    OutlinedTextField(input, { input = it.take(80); page = 1; options = null }, Modifier.fillMaxWidth(), singleLine = true, enabled = enabled,
        label = { Text(stringResource(R.string.call_flow_search_resource)) })
    if (failed) FlowError(R.string.call_flow_load_error)
    Text(stringResource(R.string.call_flow_resource))
    ManagementChoices(node.resource?.let(choices::get) ?: stringResource(if (node.resource == null) R.string.call_flow_choose_resource else R.string.call_flow_current_resource),
        if (failed) emptyMap() else choices) { if (enabled) onPick(it) }
    options?.let { result -> FlowPaging(result, enabled) { page = it; options = null } }
}

@Composable
private fun FlowPublicationDialog(target: PublicationTarget, busy: Boolean, error: Int, onClose: () -> Unit, onSubmit: (String, String) -> Unit) {
    var password by remember(target.operation) { mutableStateOf("") }
    var code by remember(target.operation) { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = { if (!busy) onClose() },
        title = { Text(stringResource(if (target.rollback) R.string.call_flow_confirm_rollback else R.string.call_flow_confirm_publish, target.version)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(password, { password = it }, singleLine = true, enabled = !busy,
                    label = { Text(stringResource(R.string.call_flow_password)) }, visualTransformation = PasswordVisualTransformation())
                OutlinedTextField(code, { code = it.filter { digit -> digit in '0'..'9' }.take(6) }, singleLine = true, enabled = !busy,
                    label = { Text(stringResource(R.string.call_flow_mfa)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword))
                if (error != 0) FlowError(error)
            }
        },
        confirmButton = {
            Button(enabled = !busy && password.isNotEmpty() && code.length == 6, onClick = {
                onSubmit(password, code)
                password = ""
                code = ""
            }) { Text(stringResource(R.string.call_flow_apply)) }
        },
        dismissButton = { TextButton(onClick = onClose, enabled = !busy) { Text(stringResource(R.string.ring_groups_cancel)) } },
    )
}

@Composable
private fun FlowError(message: Int) {
    Text(stringResource(message), color = MaterialTheme.colorScheme.error)
}

@Composable
private fun FlowPaging(result: FlowPage<*>, enabled: Boolean, onChange: (Int) -> Unit) {
    if (result.lastPage > 1) {
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            TextButton(onClick = { onChange(result.currentPage - 1) }, enabled = enabled && result.currentPage > 1) {
                Text(stringResource(R.string.ring_groups_previous))
            }
            TextButton(onClick = { onChange(result.currentPage + 1) }, enabled = enabled && result.currentPage < result.lastPage) {
                Text(stringResource(R.string.ring_groups_next))
            }
        }
    }
}

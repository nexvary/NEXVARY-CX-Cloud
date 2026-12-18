package com.nexvary.cx.ui.server

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import com.nexvary.cx.R
import com.nexvary.cx.data.*
import dagger.hilt.android.lifecycle.HiltViewModel
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@HiltViewModel
class QueuesViewModel @Inject constructor(internal val api: QueuesApiService) : ViewModel()

@Composable
fun QueuesScreen(onBack: () -> Unit, viewModel: QueuesViewModel = hiltViewModel()) {
    val api = viewModel.api
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val jobs = rememberCoroutineScope()
    var page by remember { mutableIntStateOf(1) }
    var agents by remember { mutableIntStateOf(1) }
    var selected by remember { mutableStateOf<String?>(null) }
    var directory by remember { mutableStateOf<QueueDirectory?>(null) }
    var revision by remember { mutableIntStateOf(0) }
    var failed by remember { mutableStateOf(false) }
    var loading by remember { mutableStateOf(true) }
    var changing by remember { mutableStateOf(false) }
    var remove by remember { mutableStateOf<QueueAgent?>(null) }
    val queue = directory?.queues?.data?.find { it.id == selected }
    var stats by remember(selected, revision) { mutableStateOf<QueueStats?>(null) }
    fun back() {
        if (!changing) {
            if (selected == null) onBack() else { selected = null; agents = 1; remove = null }
        }
    }
    BackHandler { back() }
    LaunchedEffect(page, agents, revision) {
        loading = true
        directory = null
        try {
            directory = api.index(page, agents)
            if (selected != null && directory?.queues?.data?.none { it.id == selected } == true) selected = null
        } catch (e: CancellationException) { throw e }
        catch (_: Exception) { failed = true }
        finally { loading = false }
    }
    LaunchedEffect(queue?.id, queue?.managed, lifecycle, revision) {
        if (queue?.managed == true) lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
            try {
                while (true) {
                    stats = try { api.stats(queue.id) }
                    catch (e: CancellationException) { throw e }
                    catch (_: Exception) { null }
                    delay(6000)
                }
            } finally { stats = null }
        }
    }
    fun update(action: suspend () -> Unit) {
        if (changing || loading) return
        changing = true
        failed = false
        jobs.launch {
            try { action() }
            catch (e: CancellationException) { throw e }
            catch (_: Exception) { failed = true }
            finally { changing = false; revision++ }
        }
    }
    Column(Modifier.fillMaxSize().safeDrawingPadding().padding(16.dp)) {
        Row {
            TextButton(onClick = { back() }, enabled = !changing) { Text(stringResource(R.string.queues_back)) }
            TextButton(onClick = { failed = false; revision++ }, enabled = !changing && !loading) {
                Text(stringResource(R.string.queues_refresh))
            }
        }
        Text(queue?.name ?: stringResource(R.string.queues_title), style = MaterialTheme.typography.headlineSmall)
        if (loading || changing) LinearProgressIndicator(Modifier.fillMaxWidth())
        if (failed) Text(stringResource(R.string.queues_error), color = MaterialTheme.colorScheme.error)
        directory?.let { data ->
            if (queue == null) {
                QueuePager(page, data.queues.last, !changing) { page = it }
                if (data.queues.data.isEmpty()) Text(stringResource(R.string.queues_empty))
                LazyColumn {
                    items(data.queues.data, key = { it.id }) { q ->
                        OutlinedButton(onClick = { selected = q.id }, modifier = Modifier.fillMaxWidth()) {
                            Text(listOfNotNull(q.extension, q.name).joinToString(" · "))
                        }
                    }
                }
            } else if (!queue.managed) {
                Text(stringResource(R.string.queues_disabled))
            } else {
                val current = stats
                Text(if (current == null) stringResource(R.string.queues_unknown)
                    else stringResource(R.string.queues_stats, current.waiting, current.active, current.longest))
                current?.daily?.let { daily ->
                    Text(stringResource(R.string.queue_daily, daily.answered, daily.missed,
                        daily.sla?.let { "$it%" } ?: "—", daily.due))
                }
                QueuePager(agents, data.agents.last, !changing) { agents = it }
                if (data.agents.data.isEmpty()) Text(stringResource(R.string.queues_empty))
                LazyColumn {
                    items(data.agents.data, key = { it.id }) { agent ->
                        val member = queue.members.find { it.id == agent.id }
                        Text(agent.name, style = MaterialTheme.typography.titleMedium)
                        if (member != null) {
                            Text(stringResource(when (member.state) {
                                "paused" -> R.string.queues_paused
                                "break" -> R.string.queues_break
                                "busy" -> R.string.queues_busy
                                else -> if (member.available) R.string.queues_in else R.string.queues_out
                            }))
                            OutlinedButton(enabled = !changing && (agent.enabled || member.available),
                                onClick = { update { api.login(queue.id, agent.id, QueueLogin(!member.available)) } }) {
                                Text(stringResource(if (member.available) R.string.queues_logout else R.string.queues_login))
                            }
                            Row {
                                listOf("busy" to R.string.queues_busy, "break" to R.string.queues_break,
                                    "paused" to R.string.queues_paused, "logged_out" to R.string.queues_logout).forEach { (state, label) ->
                                    if (state != member.state && (state != "logged_out" || (!member.available && member.state in listOf("busy", "break", "paused")))) {
                                        TextButton(enabled = !changing, onClick = {
                                            update { api.login(queue.id, agent.id, QueueLogin(false, state)) }
                                        }) { Text(stringResource(label)) }
                                    }
                                }
                            }
                            TextButton(enabled = !changing, onClick = { remove = agent }) { Text(stringResource(R.string.queues_remove)) }
                        } else {
                            OutlinedButton(enabled = !changing && agent.enabled,
                                onClick = { update { api.assign(queue.id, agent.id, QueueAssignment(true)) } }) {
                                Text(stringResource(R.string.queues_add))
                            }
                        }
                        HorizontalDivider()
                    }
                }
                remove?.let { agent ->
                    AlertDialog(onDismissRequest = { remove = null },
                        title = { Text(stringResource(R.string.queues_remove)) },
                        text = { Text(queue.name + " · " + agent.name) },
                        confirmButton = { Button(modifier = Modifier.testTag("confirmQueueRemoval"), onClick = {
                            remove = null
                            update { api.assign(queue.id, agent.id, QueueAssignment(false)) }
                        }) { Text(stringResource(R.string.queues_remove)) } },
                        dismissButton = { TextButton(onClick = { remove = null }) { Text(stringResource(R.string.queues_back)) } })
                }
            }
        }
    }
}

@Composable
private fun QueuePager(page: Int, last: Int, enabled: Boolean, move: (Int) -> Unit) {
    if (last > 1 || page > 1) Row {
        TextButton(enabled = enabled && page > 1, onClick = { move(page - 1) }) { Text(stringResource(R.string.queues_prev)) }
        TextButton(enabled = enabled && page < last, onClick = { move(page + 1) }) { Text(stringResource(R.string.queues_next)) }
    }
}

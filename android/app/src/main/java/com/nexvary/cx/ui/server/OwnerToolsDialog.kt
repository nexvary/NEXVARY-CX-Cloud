package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.OwnerApiService
import com.nexvary.cx.data.OwnerCheck
import com.nexvary.cx.data.OwnerOverview
import com.nexvary.cx.data.TrustConfirmation
import com.nexvary.cx.data.SessionSelection
import com.nexvary.cx.data.WebSession
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch
import retrofit2.HttpException
import java.text.DateFormat
import java.util.Date
import javax.inject.Inject

@HiltViewModel
class OwnerToolsViewModel @Inject constructor(private val api: OwnerApiService) : ViewModel() {
    suspend fun overview() = api.overview()
    suspend fun checkServer() = api.quickCheck().checks
    suspend fun endSession(session: WebSession) {
        check(api.endSession(SessionSelection(session.ref)).revoked)
    }
    suspend fun forget(snapshot: OwnerOverview) {
        check(api.forgetBrowsers(TrustConfirmation(snapshot.browsers.revision)).revoked)
    }
}

private fun localDate(seconds: Long): String =
    DateFormat.getDateTimeInstance(DateFormat.MEDIUM, DateFormat.MEDIUM).format(Date(seconds * 1000L))

@Composable
private fun CheckResult(check: OwnerCheck) {
    val (label, value) = when (check.id) {
        "system-health" -> R.string.owner_uptime to check.evidence["uptimeSeconds"]
        "network-baseline" -> R.string.owner_tcp to check.evidence["tcpListenerCount"]
        "file-permissions" -> R.string.owner_files to check.evidence["worldWritableAppFiles"]
        else -> return
    }
    val result = if (check.status in listOf("completed", "review") && value != null) {
        value.toString()
    } else stringResource(R.string.owner_unknown)
    val warning = check.status == "review"
    Text(
        stringResource(label, result) + if (warning) stringResource(R.string.owner_review) else "",
        color = if (warning) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurface,
    )
}

@Composable
fun OwnerToolsDialog(
    onClose: () -> Unit,
    onAccessChanged: () -> Unit,
    viewModel: OwnerToolsViewModel = hiltViewModel(),
) {
    // Never persist the browser revision or resume a confirmation across dialog sessions.
    val scope = rememberCoroutineScope()
    var overview by remember { mutableStateOf<OwnerOverview?>(null) }
    var checks by remember { mutableStateOf(emptyList<OwnerCheck>()) }
    var busy by remember { mutableStateOf(false) }
    var confirming by remember { mutableStateOf(false) }
    var selected by remember { mutableStateOf<WebSession?>(null) }
    var feedback by remember { mutableStateOf<Int?>(null) }
    var error by remember { mutableStateOf<Int?>(null) }
    fun submit(action: suspend () -> Unit) {
        if (busy) return
        busy = true
        error = null
        confirming = false
        selected = null
        feedback = null
        checks = emptyList()
        scope.launch {
            try {
                action()
            } catch (cancel: CancellationException) {
                throw cancel
            } catch (failure: Exception) {
                overview = null
                when ((failure as? HttpException)?.code()) {
                    401, 403 -> onAccessChanged()
                    409 -> error = R.string.owner_stale
                    429 -> error = R.string.owner_limit
                    else -> error = R.string.owner_error
                }
            } finally {
                busy = false
            }
        }
    }
    fun refresh() = submit { overview = viewModel.overview() }
    LaunchedEffect(Unit) { refresh() }
    val current = overview
    val target = selected
    if (target != null && current != null) {
        AlertDialog(
            onDismissRequest = { selected = null },
            title = { Text(stringResource(R.string.owner_end_title)) },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    SessionDetail(target)
                    Text(stringResource(R.string.owner_end_info))
                }
            },
            confirmButton = {
                TextButton(onClick = {
                    submit {
                        overview = null
                        viewModel.endSession(target)
                        feedback = R.string.owner_ended
                        overview = viewModel.overview()
                    }
                }) { Text(stringResource(R.string.owner_end_confirm), color = MaterialTheme.colorScheme.error) }
            },
            dismissButton = {
                TextButton(onClick = { selected = null }) { Text(stringResource(R.string.server_ui_cancel)) }
            },
        )
        return
    }
    if (confirming && current != null) {
        AlertDialog(
            onDismissRequest = { confirming = false },
            title = { Text(stringResource(R.string.owner_confirm_title, current.browsers.count)) },
            text = { Text(stringResource(R.string.owner_warning)) },
            confirmButton = {
                TextButton(onClick = {
                    submit {
                        overview = null
                        viewModel.forget(current)
                        feedback = R.string.owner_done
                        overview = viewModel.overview()
                    }
                }) { Text(stringResource(R.string.owner_confirm), color = MaterialTheme.colorScheme.error) }
            },
            dismissButton = {
                TextButton(onClick = { confirming = false }) { Text(stringResource(R.string.server_ui_cancel)) }
            },
        )
        return
    }

    AlertDialog(
        onDismissRequest = onClose,
        title = { Text(stringResource(R.string.owner_title)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (busy) ManagementLoading()
                feedback?.let { ManagementFeedback(stringResource(it)) }
                error?.let { ManagementFeedback(stringResource(it), isError = true) }
                if (current != null) {
                    Text(stringResource(R.string.owner_build, current.installed?.take(12) ?: stringResource(R.string.owner_unknown)))
                    Text(stringResource(R.string.owner_channel, current.channel))
                    Text(stringResource(if (current.maintenance) R.string.owner_down else R.string.owner_up))
                    current.accessUntil?.let { Text(stringResource(R.string.owner_until, localDate(it))) }
                    Button(onClick = { submit { checks = viewModel.checkServer() } },
                        enabled = !busy, modifier = Modifier.fillMaxWidth()) {
                        Text(stringResource(R.string.owner_check))
                    }
                    checks.forEach { CheckResult(it) }
                    Text(stringResource(R.string.owner_browsers, current.browsers.count),
                        style = MaterialTheme.typography.titleMedium)
                    current.browsers.nextExpiry?.let { Text(stringResource(R.string.owner_expiry, localDate(it))) }
                    if (current.browsers.count > 0) {
                        OutlinedButton(onClick = { confirming = true }, enabled = !busy, modifier = Modifier.fillMaxWidth()) {
                            Text(stringResource(R.string.owner_forget))
                        }
                    }
                    current.sessions?.let { sessions ->
                        Text(stringResource(R.string.owner_sessions), style = MaterialTheme.typography.titleMedium)
                        Text(stringResource(R.string.owner_idle, sessions.idleMinutes))
                        if (sessions.more) Text(stringResource(R.string.owner_limit_sessions))
                        if (sessions.items.isEmpty()) Text(stringResource(R.string.owner_no_sessions))
                        sessions.items.forEach { item ->
                            Card(modifier = Modifier.fillMaxWidth()) {
                                Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                    SessionDetail(item)
                                    OutlinedButton(
                                        onClick = { selected = item }, enabled = !busy,
                                        modifier = Modifier.fillMaxWidth(),
                                    ) { Text(stringResource(R.string.owner_end)) }
                                }
                            }
                        }
                    }
                }
            }
        },
        confirmButton = {
            TextButton(onClick = { refresh() }, enabled = !busy) { Text(stringResource(R.string.owner_refresh)) }
        },
        dismissButton = {
            TextButton(onClick = onClose) { Text(stringResource(R.string.server_ui_close)) }
        },
    )
}

@Composable
private fun SessionDetail(item: WebSession) {
    val unknown = stringResource(R.string.owner_other_browser)
    Text(item.device.ifBlank { unknown }, style = MaterialTheme.typography.titleSmall)
    Text(stringResource(R.string.owner_seen, localDate(item.seen)))
}

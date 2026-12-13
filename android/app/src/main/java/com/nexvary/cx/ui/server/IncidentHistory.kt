package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Card
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.nexvary.cx.R
import com.nexvary.cx.data.model.ServiceMonitoring
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle

@Composable
internal fun serviceLabel(service: String): String = when (service) {
    "postgresql" -> "PostgreSQL"
    "redis" -> "Redis"
    "freeswitch" -> "FreeSWITCH ESL"
    "queue_worker" -> stringResource(R.string.history_queue)
    "web_application" -> stringResource(R.string.history_web)
    "sip_gateways" -> stringResource(R.string.history_gateways)
    "cdr_delivery" -> stringResource(R.string.history_cdr)
    else -> stringResource(R.string.history_other)
}

internal fun localEventTime(raw: String): String = runCatching {
    DateTimeFormatter.ofLocalizedDateTime(FormatStyle.MEDIUM)
        .withZone(ZoneId.systemDefault()).format(Instant.parse(raw))
}.getOrDefault(raw)

@Composable
internal fun IncidentHistory(monitoring: ServiceMonitoring) {
    var show by remember { mutableStateOf(false) }
    OutlinedButton(onClick = { show = true }, modifier = Modifier.fillMaxWidth()) {
        Text(stringResource(R.string.history_title))
    }
    if (!show) return
    var unresolvedOnly by remember { mutableStateOf(false) }
    val incidents = monitoring.history.take(50).filter { !unresolvedOnly || it.recoveredAt == null }
    AlertDialog(
        onDismissRequest = { show = false },
        title = { Text(stringResource(R.string.history_title)) },
        text = {
            LazyColumn(modifier = Modifier.testTag("incident-list"), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                item {
                    if (monitoring.stale) ManagementFeedback(stringResource(R.string.monitoring_stale), true)
                    monitoring.checkedAt?.let { Text(stringResource(R.string.history_sample, localEventTime(it))) }
                    TextButton(onClick = { unresolvedOnly = !unresolvedOnly }) {
                        Text(stringResource(if (unresolvedOnly) R.string.history_all else R.string.history_filter))
                    }
                }
                if (incidents.isEmpty()) item { Text(stringResource(R.string.history_empty)) }
                items(incidents) { incident ->
                    Card(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Text(serviceLabel(incident.service), style = MaterialTheme.typography.titleMedium)
                            Text(stringResource(R.string.history_start, localEventTime(incident.openedAt)))
                            val recovered = incident.recoveredAt
                            if (recovered == null) {
                                Text(stringResource(R.string.history_pending), color = MaterialTheme.colorScheme.error)
                            } else {
                                Text(stringResource(R.string.history_recovered, localEventTime(recovered)),
                                    color = MaterialTheme.colorScheme.primary)
                            }
                        }
                    }
                }
            }
        },
        confirmButton = {
            TextButton(onClick = { show = false }) { Text(stringResource(R.string.server_ui_close)) }
        },
    )
}

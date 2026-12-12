package com.nexvary.cx.ui.server

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.Card
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextDirection
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.SmsInboxApiService
import com.nexvary.cx.data.SmsThread
import com.nexvary.cx.data.SmsThreadDetail
import dagger.hilt.android.lifecycle.HiltViewModel
import javax.inject.Inject
import kotlinx.coroutines.CancellationException

@HiltViewModel
class SmsInboxViewModel @Inject constructor(internal val api: SmsInboxApiService) : ViewModel()

@Composable
fun SmsInboxScreen(onBack: () -> Unit, viewModel: SmsInboxViewModel = hiltViewModel()) {
    var threads by remember { mutableStateOf<List<SmsThread>>(emptyList()) }
    var senders by remember { mutableStateOf<List<String>>(emptyList()) }
    var thread by remember { mutableStateOf<SmsThread?>(null) }
    var detail by remember { mutableStateOf<SmsThreadDetail?>(null) }
    var page by remember { mutableIntStateOf(1) }
    var reload by remember { mutableIntStateOf(0) }
    var numberQuery by remember { mutableStateOf("") }
    var messageQuery by remember { mutableStateOf("") }
    var more by remember { mutableStateOf(false) }
    var loading by remember { mutableStateOf(true) }
    var failed by remember { mutableStateOf(false) }

    fun goBack() {
        if (thread != null) {
            messageQuery = ""
            thread = null
            detail = null
        } else {
            onBack()
        }
    }

    BackHandler(enabled = thread != null) { goBack() }
    LaunchedEffect(thread?.id, page, reload) {
        loading = true
        failed = false
        try {
            val selected = thread
            if (selected == null) {
                val result = viewModel.api.threads(page)
                senders = result.senders
                threads = if (page == 1) result.data else (threads + result.data).distinctBy { it.id }
                more = result.currentPage < result.lastPage
            } else {
                val response = viewModel.api.messages(selected.id)
                check(response.conversation.id == selected.id)
                detail = response
            }
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            detail = null
            failed = true
        } finally {
            loading = false
        }
    }

    Column(
        modifier = Modifier.fillMaxSize().padding(20.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        OutlinedButton(onClick = { goBack() }) { Text(stringResource(R.string.sms_inbox_back)) }
        ManagementHeading(R.string.sms_inbox_title)
        if (loading) ManagementLoading()
        if (failed) {
            ManagementFeedback(stringResource(R.string.sms_inbox_failed), isError = true)
            OutlinedButton(onClick = { reload++ }) { Text(stringResource(R.string.sms_inbox_retry)) }
        }

        val numberStyle = MaterialTheme.typography.bodyLarge.copy(textDirection = TextDirection.Ltr)
        val selected = thread
        if (!failed && !loading) SmsCompose(viewModel.api, senders, selected) { page = 1; reload++ }
        if (selected == null) {
            OutlinedTextField(
                value = numberQuery, onValueChange = { numberQuery = it.take(32) },
                label = { Text(stringResource(R.string.sms_inbox_search_number)) },
                singleLine = true, modifier = Modifier.fillMaxWidth(),
            )
            val digits = numberQuery.trim().map { it.digitToIntOrNull()?.digitToChar() ?: it }.joinToString("")
            val visible = threads.filter { digits in it.contactNumber || digits in it.senderNumber }
            if (!loading && !failed && visible.isEmpty()) {
                Text(stringResource(if (digits.isEmpty()) R.string.sms_inbox_empty else R.string.sms_inbox_no_results))
            }
            LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(visible, key = { it.id }) { item ->
                    Card(
                        onClick = {
                            detail = null
                            thread = item
                        },
                        modifier = Modifier.fillMaxWidth(),
                    ) {
                        Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                            Text(item.contactNumber, style = numberStyle)
                            Text(item.senderNumber, style = numberStyle)
                            if (item.status == "new") Text(stringResource(R.string.sms_inbox_unread))
                        }
                    }
                }
                if (more && !loading && !failed) {
                    item {
                        OutlinedButton(onClick = { page++ }) { Text(stringResource(R.string.sms_inbox_more)) }
                    }
                }
            }
        } else {
            Text(selected.contactNumber, style = numberStyle)
            OutlinedButton(onClick = { reload++ }, enabled = !loading) {
                Text(stringResource(R.string.sms_inbox_refresh))
            }
            OutlinedTextField(
                value = messageQuery, onValueChange = { messageQuery = it.take(160) },
                label = { Text(stringResource(R.string.sms_inbox_search_text)) },
                singleLine = true, modifier = Modifier.fillMaxWidth(),
            )
            val messages = detail?.messages.orEmpty().filter { it.body.contains(messageQuery.trim(), ignoreCase = true) }
            if (!loading && !failed && messages.isEmpty()) {
                Text(stringResource(if (messageQuery.isBlank()) R.string.sms_inbox_empty_thread else R.string.sms_inbox_no_results))
            }
            LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(messages, key = { it.id }) { message ->
                    Card(modifier = Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                            val direction = if (message.direction == "inbound") R.string.sms_inbox_received else R.string.sms_inbox_outgoing
                            Text(stringResource(direction), style = MaterialTheme.typography.labelMedium)
                            Text(message.body)
                            val delivery = when (message.status) {
                                "queued", "sending" -> R.string.sms_inbox_pending
                                "sent" -> R.string.sms_inbox_sent
                                "delivered" -> R.string.sms_inbox_delivered
                                "failed" -> R.string.sms_inbox_delivery_failed
                                "unconfirmed" -> R.string.sms_inbox_unconfirmed
                                else -> null
                            }
                            if (message.direction == "outbound" && delivery != null) Text(stringResource(delivery))
                        }
                    }
                }
            }
        }
    }
}

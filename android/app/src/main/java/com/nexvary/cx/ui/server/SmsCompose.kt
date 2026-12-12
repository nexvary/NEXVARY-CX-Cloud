package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.nexvary.cx.R
import com.nexvary.cx.data.SmsDraft
import com.nexvary.cx.data.SmsInboxApiService
import com.nexvary.cx.data.SmsQuote
import com.nexvary.cx.data.SmsThread
import java.math.BigDecimal
import java.util.UUID
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch

@Composable
internal fun SmsCompose(api: SmsInboxApiService, senders: List<String>, thread: SmsThread?, refresh: () -> Unit) {
    if (senders.isEmpty() || (thread != null && thread.senderNumber !in senders)) return
    var open by remember { mutableStateOf(false) }
    OutlinedButton(onClick = { open = true }) { Text(stringResource(R.string.sms_compose)) }
    if (!open) return
    val scope = rememberCoroutineScope()
    var sender by remember { mutableStateOf(thread?.senderNumber ?: senders.first()) }
    var destination by remember { mutableStateOf(thread?.contactNumber.orEmpty()) }
    var body by remember { mutableStateOf("") }
    var draft by remember { mutableStateOf<SmsDraft?>(null) }
    var quote by remember { mutableStateOf<SmsQuote?>(null) }
    var feedback by remember { mutableIntStateOf(0) }
    var busy by remember { mutableStateOf(false) }
    val locked = draft != null
    val finished = feedback == R.string.sms_unknown || feedback == R.string.sms_recorded
    val close = { if (!busy) { open = false; if (finished) refresh() } }
    AlertDialog(
        onDismissRequest = close,
        title = { Text(stringResource(R.string.sms_compose)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.sms_sender))
                if (thread == null && !locked && senders.size > 1) {
                    senders.forEach { option ->
                        TextButton(onClick = { sender = option }, enabled = !busy) {
                            Text(if (option == sender) "✓ $option" else option)
                        }
                    }
                } else Text(sender)
                if (locked) {
                    Text(destination)
                    Text(body)
                } else {
                    OutlinedTextField(destination, { value ->
                        destination = value.take(16).map { it.digitToIntOrNull()?.digitToChar() ?: it }.joinToString("")
                    }, enabled = thread == null && !busy, label = { Text(stringResource(R.string.sms_recipient)) },
                        singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(body, { body = it.take(1600) }, enabled = !busy,
                        label = { Text(stringResource(R.string.sms_body)) }, maxLines = 5, modifier = Modifier.fillMaxWidth())
                }
                quote?.let { result ->
                    Text(stringResource(R.string.sms_parts, result.parts, result.encoding))
                    val price = result.micros
                    Text(if (price == null) stringResource(R.string.sms_not_priced)
                        else stringResource(R.string.sms_amount, BigDecimal.valueOf(price, 6).toPlainString()))
                    if (!result.permitted || result.confirmation.isNullOrBlank()) Text(stringResource(R.string.sms_blocked))
                }
                if (feedback != 0) Text(stringResource(feedback))
            }
        },
        dismissButton = {
            TextButton(onClick = close, enabled = !busy) { Text(stringResource(R.string.sms_close)) }
        },
        confirmButton = {
            if (!finished) TextButton(
                enabled = !busy && if (locked) quote?.permitted == true && quote?.micros != null &&
                    !quote?.confirmation.isNullOrBlank() else body.isNotBlank() && Regex("^\\+[1-9][0-9]{7,14}$").matches(destination),
                onClick = {
                    if (!busy) {
                        busy = true
                        feedback = 0
                        scope.launch {
                            val approved = draft
                            try {
                                if (approved == null) {
                                    val request = SmsDraft(sender, destination, body.trim(), UUID.randomUUID().toString())
                                    val result = api.preview(request)
                                    quote = result
                                    draft = request.copy(confirmation = result.confirmation)
                                } else {
                                    val result = api.send(approved)
                                    feedback = if (result.status in listOf("queued", "sending", "sent", "delivered"))
                                        R.string.sms_recorded else R.string.sms_unknown
                                }
                            } catch (cancelled: CancellationException) {
                                throw cancelled
                            } catch (_: Exception) {
                                feedback = if (approved == null) R.string.sms_preview_failed else R.string.sms_unknown
                            } finally {
                                busy = false
                            }
                        }
                    }
                },
            ) { Text(stringResource(if (locked) R.string.sms_confirm else R.string.sms_review)) }
        },
    )
}

package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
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
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.ConsultationDestination
import com.nexvary.cx.data.OperatorApiService
import com.nexvary.cx.data.OperatorCall
import com.nexvary.cx.data.OperatorConsultation
import com.nexvary.cx.data.OperatorInventory
import com.nexvary.cx.data.ProvisionExtension
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.delay
import retrofit2.HttpException
import javax.inject.Inject

@HiltViewModel
class OperatorViewModel @Inject constructor(internal val api: OperatorApiService) : ViewModel()

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun OperatorScreen(onBack: () -> Unit, viewModel: OperatorViewModel = hiltViewModel()) {
    val coroutine = rememberCoroutineScope()
    val request = remember { ManagementRequests() }
    val api = viewModel.api
    var listing by remember { mutableStateOf<OperatorInventory?>(null) }
    var selected by remember { mutableStateOf<OperatorCall?>(null) }
    var consultation by remember { mutableStateOf<OperatorConsultation?>(null) }
    var loading by remember { mutableStateOf(true) }
    var refresh by remember { mutableIntStateOf(0) }
    var error by remember { mutableStateOf<Int?>(null) }
    val liveConsultation = consultation?.takeIf { it.state in OPEN_CONSULTATION_STATES }?.id

    LaunchedEffect(refresh) {
        loading = true
        error = null
        try {
            listing = api.calls()
        } catch (failure: Exception) {
            error = managementError(failure)
            if ((failure as? HttpException)?.code() in setOf(401, 403)) {
                listing = null
                selected = null
                consultation = null
            }
        } finally {
            loading = false
        }
    }

    LaunchedEffect(liveConsultation, request.pending, refresh) {
        if (liveConsultation == null || request.pending) return@LaunchedEffect
        while (true) {
            delay(2_000)
            try {
                val observed = api.observe(liveConsultation)
                consultation = observed
                error = null
                if (observed.state !in OPEN_CONSULTATION_STATES) break
            } catch (failure: Exception) {
                val httpCode = (failure as? HttpException)?.code()
                error = managementError(failure)
                if (httpCode == 401 || httpCode == 403 || httpCode == 404) {
                    consultation = null
                    break
                }
            }
        }
    }

    Column(Modifier.fillMaxSize().systemBarsPadding().padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        FlowRow(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(4.dp)) {
            TextButton(onClick = onBack) { Text(stringResource(R.string.ring_groups_back)) }
            TextButton(enabled = !loading && !request.pending, onClick = { request.clearError(); refresh++ }) {
                Text(stringResource(R.string.ring_groups_refresh))
            }
        }
        ManagementHeading(R.string.operator_title)
        if (loading) ManagementLoading()
        ManagementError(error ?: request.error.takeUnless { selected != null })
        consultation?.let { current ->
            Column {
                Text(stringResource(consultationLabel(current.state), current.destination))
                FlowRow {
                    if (current.state == "consulting") {
                        TextButton(enabled = !request.pending, onClick = {
                            request.run(coroutine) { consultation = api.complete(current.id); refresh++ }
                        }) { Text(stringResource(R.string.operator_complete)) }
                    }
                    if (current.state == "consulting" || current.state == "ringing") {
                        TextButton(enabled = !request.pending, onClick = {
                            request.run(coroutine) { consultation = api.cancel(current.id); refresh++ }
                        }) { Text(stringResource(R.string.operator_cancel)) }
                    }
                    if (liveConsultation == null) {
                        TextButton(onClick = { consultation = null; refresh++ }) { Text(stringResource(R.string.operator_close)) }
                    }
                }
            }
        }
        if (listing?.calls?.isEmpty() == true) Text(stringResource(R.string.operator_empty))
        LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            items(listing?.calls.orEmpty(), key = { it.id }) { call ->
                Column {
                    Text(stringResource(R.string.operator_call, call.caller.ifBlank { "—" }, call.destination.ifBlank { "—" }))
                    TextButton(
                        enabled = consultation == null && !loading && !request.pending && listing?.extensions?.isNotEmpty() == true,
                        onClick = { request.clearError(); selected = call },
                    ) { Text(stringResource(R.string.operator_start)) }
                }
            }
        }
    }
    selected?.let { call ->
        ConsultationDialog(call, listing?.extensions.orEmpty(), request.pending, request.error, { selected = null }) { operator, extension ->
            request.run(coroutine) {
                consultation = api.start(operator, ConsultationDestination(extension))
                selected = null
            }
        }
    }
}

@Composable
private fun ConsultationDialog(
    call: OperatorCall, extensions: List<ProvisionExtension>, pending: Boolean, error: Int?,
    onClose: () -> Unit, onStart: (String, String) -> Unit,
) {
    var operator by remember { mutableStateOf(call.peerId) }
    var extension by remember { mutableStateOf<String?>(null) }
    val parties = mapOf(
        call.id to stringResource(R.string.operator_calling_party, call.caller),
        call.peerId to stringResource(R.string.operator_called_party, call.destination),
    )
    val choices = extensions.associate { it.id to it.number }
    AlertDialog(
        onDismissRequest = { if (!pending) onClose() },
        title = { Text(stringResource(R.string.operator_start)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.operator_party))
                ManagementChoices(parties.getValue(operator), parties) { operator = it }
                Text(stringResource(R.string.operator_extension))
                ManagementChoices(choices[extension] ?: stringResource(R.string.ring_groups_select_destination), choices) { extension = it }
                ManagementError(error)
            }
        },
        confirmButton = {
            TextButton(enabled = extension != null && !pending, onClick = { extension?.let { onStart(operator, it) } }) {
                Text(stringResource(R.string.ring_groups_confirm))
            }
        },
        dismissButton = { TextButton(enabled = !pending, onClick = onClose) { Text(stringResource(R.string.operator_close)) } },
    )
}

private val OPEN_CONSULTATION_STATES = setOf("starting", "ringing", "consulting")

private fun consultationLabel(state: String): Int = when (state) {
    "ringing" -> R.string.operator_ringing
    "consulting" -> R.string.operator_consulting
    "completed" -> R.string.operator_completed
    "restored" -> R.string.operator_restored
    "ended" -> R.string.operator_ended
    else -> R.string.operator_starting
}

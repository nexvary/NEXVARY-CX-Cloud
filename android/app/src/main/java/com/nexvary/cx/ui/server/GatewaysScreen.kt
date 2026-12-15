package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Checkbox
import androidx.compose.material3.FilterChip
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.Gateway
import com.nexvary.cx.data.GatewayApiService
import com.nexvary.cx.data.GatewayPage
import com.nexvary.cx.data.GatewaySettings
import dagger.hilt.android.lifecycle.HiltViewModel
import java.io.IOException
import javax.inject.Inject
import kotlinx.coroutines.launch
import retrofit2.HttpException

@HiltViewModel
class GatewaysViewModel @Inject constructor(val api: GatewayApiService) : ViewModel()

private enum class GatewayAction { Activate, Deactivate, Delete }

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun GatewaysScreen(onBack: () -> Unit, viewModel: GatewaysViewModel = hiltViewModel()) {
    val scope = rememberCoroutineScope()
    val api = viewModel.api
    var page by remember { mutableStateOf<GatewayPage?>(null) }
    var pageNumber by remember { mutableStateOf(1) }
    var revision by remember { mutableStateOf(0) }
    var busy by remember { mutableStateOf(true) }
    var permitted by remember { mutableStateOf(false) }
    var feedback by remember { mutableStateOf<Pair<Int, String>?>(null) }
    var editor by remember { mutableStateOf<Gateway?>(null) }
    var register by remember { mutableStateOf<com.nexvary.cx.data.IdentityRegister?>(null) }
    var suspension by remember { mutableStateOf<com.nexvary.cx.data.IdentitySummary?>(null) }
    val ar = androidx.compose.ui.platform.LocalConfiguration.current.locales[0].language == "ar"
    var creating by remember { mutableStateOf(false) }
    var pending by remember { mutableStateOf<Pair<Gateway, GatewayAction>?>(null) }

    suspend fun request(action: suspend () -> Unit) {
        busy = true
        feedback = null
        try {
            action()
        } catch (failure: HttpException) {
            feedback = when (failure.code()) {
                401, 403 -> R.string.gateways_pair_again
                422 -> R.string.gateways_validation_failed
                else -> R.string.gateways_failed
            } to ""
            if (failure.code() == 401 || failure.code() == 403) {
                permitted = false
                register = null
                suspension = null
                page = null
                editor = null
                creating = false
                pending = null
            }
        } catch (_: IOException) {
            feedback = R.string.gateways_failed to ""
        } finally {
            busy = false
        }
    }

    LaunchedEffect(pageNumber, revision) {
        val previousFeedback = feedback
        request {
            val result = api.gateways(pageNumber)
            if (result.lastPage < pageNumber) pageNumber = result.lastPage
            page = result
            permitted = true
            feedback = previousFeedback
        }
    }

    register?.takeIf { permitted }?.let { entries ->
        val selected = suspension
        if (selected != null) {
            var password by remember(selected) { mutableStateOf("") }
            var code by remember(selected) { mutableStateOf("") }
            AlertDialog(onDismissRequest={ suspension=null }, title={ Text((if(ar)"إيقاف " else "Suspend ") + selected.label) },
                text={ Column {
                    Text(selected.number)
                    OutlinedTextField(password,{password=it},label={Text(if(ar)"كلمة المرور" else "Password")},visualTransformation=PasswordVisualTransformation())
                    OutlinedTextField(code,{code=it},label={Text(if(ar)"رمز التحقق" else "MFA code")},visualTransformation=PasswordVisualTransformation())
                } }, confirmButton={ TextButton(enabled=!busy && password.isNotEmpty() && code.length==6,onClick={
                    val body=com.nexvary.cx.data.IdentitySuspension(entries.organization,entries.revision,selected.id,
                        java.util.UUID.randomUUID().toString(),code,password,"suspended",true)
                    suspension=null;register=null
                    scope.launch { request {
                        val result=api.suspendIdentity(body)
                        if(!result.isSuccessful) throw HttpException(result)
                        register=api.identityRegister()
                    } }
                }){Text(if(ar)"تأكيد الإيقاف" else "Confirm suspension")} },
                dismissButton={ TextButton(onClick={suspension=null}){Text(if(ar)"إلغاء" else "Cancel")} })
        } else {
            AlertDialog(onDismissRequest={register=null},title={Text(if(ar)"مركز إدارة هوية المتصل" else "Caller Identity Center")},
                text={ LazyColumn {
                    if(entries.items.isEmpty()) item { Text(if(ar)"لا توجد أرقام" else "No numbers") }
                    items(entries.items,key={it.id}) { entry ->
                        Text(entry.label+" · "+entry.number+" · "+entry.state)
                        if(entry.state=="active") TextButton(onClick={suspension=entry}){Text(if(ar)"إيقاف" else "Suspend")}
                    }
                } },confirmButton={TextButton(onClick={register=null}){Text(if(ar)"إغلاق" else "Close")}})
        }
    }

    Column(Modifier.fillMaxSize().systemBarsPadding().padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        FlowRow {
            TextButton(onClick = onBack) { Text(stringResource(R.string.extensions_back)) }
            TextButton(enabled = !busy, onClick = { feedback = null; revision++ }) {
                Text(stringResource(R.string.extensions_refresh))
            }
            if (permitted) {
                TextButton(enabled=!busy,onClick={scope.launch { request { register=api.identityRegister() } }}) {
                    Text(if(ar)"هوية المتصل" else "Caller ID")
                }
                TextButton(enabled = !busy, onClick = { feedback = null; creating = true }) { Text(stringResource(R.string.gateways_add)) }
            }
        }
        ManagementHeading(R.string.gateways_title)
        if (busy) ManagementLoading()
        feedback?.takeIf { pending == null && !creating && editor == null }?.let { (message, detail) ->
            ManagementFeedback(
                if (detail.isEmpty()) stringResource(message) else stringResource(message, detail),
                isError = message == R.string.gateways_failed || message == R.string.gateways_pair_again ||
                    message == R.string.gateways_validation_failed,
            )
        }
        if (permitted) {
            LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                items(page?.data.orEmpty(), key = { it.id }) { gateway ->
                    Column {
                        Text(gateway.name)
                        Text("${gateway.host}:${gateway.port} · ${gateway.transport.uppercase()}")
                        Text(stringResource(if (gateway.enabled) R.string.gateways_enabled else R.string.extensions_disabled))
                        FlowRow {
                            TextButton(enabled = !busy, onClick = { feedback = null; editor = gateway }) { Text(stringResource(R.string.gateways_edit)) }
                            TextButton(enabled = !busy, onClick = { scope.launch {
                                request { feedback = R.string.gateways_state to api.health(gateway.id).status }
                            } }) { Text(stringResource(R.string.gateways_health)) }
                        }
                        FlowRow {
                            val action = if (gateway.enabled) GatewayAction.Deactivate else GatewayAction.Activate
                            TextButton(enabled = !busy, onClick = { feedback = null; pending = gateway to action }) {
                                Text(stringResource(if (gateway.enabled) R.string.extensions_disable else R.string.extensions_enable))
                            }
                            TextButton(enabled = !busy, onClick = { feedback = null; pending = gateway to GatewayAction.Delete }) {
                                Text(stringResource(R.string.gateways_delete))
                            }
                        }
                    }
                }
            }
            if (!busy && page?.data?.isEmpty() == true) Text(stringResource(R.string.gateways_empty))
            if ((page?.lastPage ?: 1) > 1) {
                FlowRow {
                    TextButton(enabled = !busy && pageNumber > 1, onClick = { pageNumber-- }) { Text(stringResource(R.string.gateways_previous)) }
                    TextButton(enabled = !busy && pageNumber < (page?.lastPage ?: 1), onClick = { pageNumber++ }) { Text(stringResource(R.string.gateways_next)) }
                }
            }
        }
    }

    if (creating || editor != null) {
        GatewayEditor(editor, busy, feedback?.first, onDismiss = { editor = null; creating = false }) { settings ->
            val edited = editor
            scope.launch {
                request {
                    val reply = if (edited == null) api.create(settings) else api.update(edited.id, settings)
                    if (!reply.isSuccessful) throw HttpException(reply)
                    editor = null
                    creating = false
                    revision++
                }
            }
        }
    }

    pending?.let { (gateway, action) ->
        AlertDialog(onDismissRequest = { if (!busy) pending = null }, title = { Text(gateway.name) },
            text = {
                Column {
                    Text(stringResource(when (action) {
                        GatewayAction.Activate -> R.string.gateways_activate_confirm
                        GatewayAction.Deactivate -> R.string.gateways_deactivate_confirm
                        GatewayAction.Delete -> R.string.gateways_delete_confirm
                    }))
                    if (busy) ManagementLoading()
                    ManagementError(feedback?.first)
                }
            },
            confirmButton = {
                Button(enabled = !busy, onClick = {
                    scope.launch {
                        request {
                            when (action) {
                                GatewayAction.Activate -> feedback = R.string.gateways_state to api.activate(gateway.id).status
                                GatewayAction.Deactivate -> {
                                    val result = api.deactivate(gateway.id)
                                    feedback = if (result.removed == false) R.string.gateways_offline_disabled to ""
                                        else R.string.gateways_state to result.status
                                }
                                GatewayAction.Delete -> {
                                    val result = api.delete(gateway.id)
                                    if (!result.isSuccessful) throw HttpException(result)
                                }
                            }
                            pending = null
                            revision++
                        }
                    }
                }) { Text(stringResource(R.string.gateways_confirm)) }
            },
            dismissButton = {
                TextButton(enabled = !busy, onClick = { pending = null }) { Text(stringResource(R.string.extensions_cancel)) }
            },
        )
    }
}

@Composable
private fun GatewayEditor(gateway: Gateway?, busy: Boolean, feedback: Int?, onDismiss: () -> Unit, save: (GatewaySettings) -> Unit) {
    var name by remember { mutableStateOf(gateway?.name.orEmpty()) }
    var host by remember { mutableStateOf(gateway?.host.orEmpty()) }
    var port by remember { mutableStateOf((gateway?.port ?: 5060).toString()) }
    var credentialAuth by remember { mutableStateOf(gateway?.authMode != "ip_acl") }
    var transport by remember { mutableStateOf(gateway?.transport ?: "udp") }
    var username by remember { mutableStateOf(gateway?.username.orEmpty()) }
    var password by remember { mutableStateOf("") }
    var proxy by remember { mutableStateOf(gateway?.proxy.orEmpty()) }
    var realm by remember { mutableStateOf(gateway?.realm.orEmpty()) }
    var callerName by remember { mutableStateOf(gateway?.callerIdName.orEmpty()) }
    var callerNumber by remember { mutableStateOf(gateway?.callerIdNumber.orEmpty()) }
    var callerInFrom by remember { mutableStateOf(gateway?.callerIdInFrom ?: false) }
    var register by remember { mutableStateOf(gateway?.register ?: true) }
    val parsedPort = port.toIntOrNull()?.takeIf { it in 1..65535 }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(if (gateway == null) R.string.gateways_add else R.string.gateways_edit)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                feedback?.let { Text(stringResource(it)) }
                GatewayField(name, { name = it }, R.string.gateways_name)
                GatewayField(host, { host = it }, R.string.gateways_host)
                GatewayField(port, { port = it.filter(Char::isDigit).take(5) }, R.string.gateways_port)
                Text(stringResource(R.string.gateways_transport))
                Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                    listOf("udp", "tcp", "tls").forEach { mode ->
                        FilterChip(selected = transport == mode, onClick = { transport = mode }, label = { Text(mode.uppercase()) })
                    }
                }
                Row { Checkbox(checked = credentialAuth, onCheckedChange = { credentialAuth = it })
                    Text(stringResource(R.string.gateways_credentials)) }
                if (credentialAuth) {
                    GatewayField(username, { username = it }, R.string.gateways_username)
                    OutlinedTextField(password, { password = it }, label = { Text(stringResource(R.string.gateways_password)) },
                        visualTransformation = PasswordVisualTransformation(), singleLine = true)
                    Row { Checkbox(checked = register, onCheckedChange = { register = it })
                        Text(stringResource(R.string.gateways_register)) }
                }
                GatewayField(proxy, { proxy = it }, R.string.gateways_proxy)
                GatewayField(realm, { realm = it }, R.string.gateways_realm)
                GatewayField(callerName, { callerName = it }, R.string.gateways_caller_name)
                GatewayField(callerNumber, { callerNumber = it }, R.string.gateways_caller_number)
                Row { Checkbox(checked = callerInFrom, onCheckedChange = { callerInFrom = it })
                    Text(stringResource(R.string.gateways_caller_from)) }
            }
        },
        confirmButton = {
            Button(enabled = !busy && name.isNotBlank() && host.isNotBlank() && parsedPort != null && (!credentialAuth || username.isNotBlank()),
                onClick = {
                    save(GatewaySettings(name.trim(), host.trim(), requireNotNull(parsedPort), if (credentialAuth) "credential" else "ip_acl",
                        transport, username.ifBlank { null }, proxy.ifBlank { null }, realm.ifBlank { null }, callerName.ifBlank { null },
                        callerNumber.ifBlank { null }, callerInFrom, credentialAuth && register, password.ifBlank { null }))
                }) { Text(stringResource(R.string.gateways_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.extensions_cancel)) } },
    )
}

@Composable
private fun GatewayField(value: String, change: (String) -> Unit, label: Int) {
    OutlinedTextField(value, change, Modifier.fillMaxWidth(), singleLine = true, label = { Text(stringResource(label)) })
}

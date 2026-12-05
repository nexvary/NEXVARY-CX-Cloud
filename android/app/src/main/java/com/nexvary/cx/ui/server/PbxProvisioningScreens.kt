package com.nexvary.cx.ui.server

import android.content.ClipData
import android.content.ClipDescription
import android.content.ClipboardManager
import android.os.Build
import android.os.PersistableBundle
import androidx.compose.foundation.layout.Arrangement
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
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.PhoneProvision
import com.nexvary.cx.data.PhoneProvisionApiService
import com.nexvary.cx.data.PhoneProvisionEnabled
import com.nexvary.cx.data.PhoneProvisionPage
import com.nexvary.cx.data.PhoneProvisionSettings
import com.nexvary.cx.data.SipListener
import com.nexvary.cx.data.SipListenerPage
import com.nexvary.cx.data.SipListenerSettings
import com.nexvary.cx.data.SipListenerStatus
import com.nexvary.cx.data.SipProfileApiService
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch
import retrofit2.HttpException
import javax.inject.Inject

@HiltViewModel
class SipProfilesViewModel @Inject constructor(internal val api: SipProfileApiService) : ViewModel()

@HiltViewModel
class PhoneProvisionViewModel @Inject constructor(internal val api: PhoneProvisionApiService) : ViewModel()

internal class ManagementRequests {
    var pending by mutableStateOf(false)
        private set
    var error by mutableStateOf<Int?>(null)
        private set

    fun clearError() { error = null }

    fun run(scope: CoroutineScope, action: suspend () -> Unit) {
        if (pending) return
        pending = true
        clearError()
        scope.launch {
            try {
                action()
            } catch (failure: Exception) {
                error = managementError(failure)
            } finally {
                pending = false
            }
        }
    }
}

@Composable
fun SipProfilesScreen(onBack: () -> Unit, viewModel: SipProfilesViewModel = hiltViewModel()) {
    val scope = rememberCoroutineScope()
    val requests = remember { ManagementRequests() }
    var result by remember { mutableStateOf<SipListenerPage?>(null) }
    var page by remember { mutableIntStateOf(1) }
    var revision by remember { mutableIntStateOf(0) }
    var loading by remember { mutableStateOf(true) }
    var readError by remember { mutableStateOf<Int?>(null) }
    var editing by remember { mutableStateOf(false) }
    var selected by remember { mutableStateOf<SipListener?>(null) }
    var deleting by remember { mutableStateOf<SipListener?>(null) }
    var status by remember { mutableStateOf<Map<String, SipListenerStatus>>(emptyMap()) }
    val api = viewModel.api

    LaunchedEffect(page, revision) {
        loading = true
        readError = null
        try {
            val fetched = api.profiles(page)
            if (page > fetched.lastPage) page = fetched.lastPage else result = fetched
        } catch (failure: Exception) {
            readError = managementError(failure)
        } finally {
            loading = false
        }
    }

    ManagementList(
        title = R.string.sip_profiles_title, create = R.string.sip_profiles_create, empty = R.string.sip_profiles_empty,
        records = result?.data, key = { it.id }, page = page, lastPage = result?.lastPage ?: 1,
        busy = loading || requests.pending, loading = loading,
        error = readError ?: requests.error.takeUnless { editing || deleting != null }, onBack = onBack,
        onRefresh = { requests.clearError(); status = emptyMap(); revision++ }, onPage = { page = it },
        onCreate = { requests.clearError(); selected = null; editing = true },
    ) { profile ->
        val listener = status[profile.id]
        Text(profile.name, style = MaterialTheme.typography.titleMedium)
        val saved = if (profile.enabled) R.string.sip_profiles_saved_enabled else R.string.sip_profiles_saved_disabled
        Text(stringResource(saved))
        listener?.let { Text(stringResource(listenerLabel(it))) }
        Row {
            TextButton(enabled = !loading && !requests.pending, onClick = {
                requests.run(scope) { status = status + (profile.id to api.status(profile.id)) }
            }) { Text(stringResource(R.string.sip_profiles_check)) }
            if (!profile.enabled || listener?.running == false || listener?.listenerMatches == false) {
                TextButton(enabled = !loading && !requests.pending, onClick = {
                    requests.run(scope) {
                        api.activate(profile.id)
                        revision++
                        status = status + (profile.id to api.status(profile.id))
                    }
                }) { Text(stringResource(R.string.sip_profiles_activate)) }
            }
            if (profile.enabled || listener?.running == true) {
                TextButton(enabled = !loading && !requests.pending, onClick = {
                    requests.run(scope) {
                        api.deactivate(profile.id)
                        revision++
                        status = status + (profile.id to api.status(profile.id))
                    }
                }) { Text(stringResource(R.string.sip_profiles_deactivate)) }
            }
        }
        Row {
            TextButton(enabled = !loading && !requests.pending, onClick = {
                requests.clearError(); selected = profile; editing = true
            }) { Text(stringResource(R.string.ring_groups_edit)) }
            TextButton(enabled = !loading && !requests.pending, onClick = {
                requests.clearError(); deleting = profile
            }) { Text(stringResource(R.string.ring_groups_delete)) }
        }
    }
    if (editing) {
        SipListenerEditor(selected, result?.defaultCodecs.orEmpty(), requests.pending, requests.error, { editing = false }) { fields ->
            requests.run(scope) {
                val id = selected?.id
                if (id == null) api.create(fields) else api.update(id, fields)
                if (id == null) page = 1 else status = status - id
                editing = false
                revision++
            }
        }
    }
    deleting?.let { profile ->
        RemoveManagementRecord(profile.name, requests.pending, requests.error, { deleting = null }) {
            requests.run(scope) { api.delete(profile.id); status = status - profile.id; deleting = null; revision++ }
        }
    }
}

@Composable
fun PhoneProvisioningScreen(onBack: () -> Unit, viewModel: PhoneProvisionViewModel = hiltViewModel()) {
    val scope = rememberCoroutineScope()
    val requests = remember { ManagementRequests() }
    var result by remember { mutableStateOf<PhoneProvisionPage?>(null) }
    var page by remember { mutableIntStateOf(1) }
    var revision by remember { mutableIntStateOf(0) }
    var loading by remember { mutableStateOf(true) }
    var readError by remember { mutableStateOf<Int?>(null) }
    var editing by remember { mutableStateOf(false) }
    var selected by remember { mutableStateOf<PhoneProvision?>(null) }
    var deleting by remember { mutableStateOf<PhoneProvision?>(null) }
    var rotating by remember { mutableStateOf<PhoneProvision?>(null) }
    var link by remember { mutableStateOf<String?>(null) }
    val api = viewModel.api
    val genericProvider = stringResource(R.string.phone_provisions_generic)

    LaunchedEffect(page, revision) {
        loading = true
        readError = null
        try {
            val fetched = api.provisions(page)
            if (page > fetched.lastPage) page = fetched.lastPage else result = fetched
        } catch (failure: Exception) {
            readError = managementError(failure)
        } finally {
            loading = false
        }
    }

    ManagementList(
        title = R.string.phone_provisions_title, create = R.string.phone_provisions_create, empty = R.string.phone_provisions_empty,
        records = result?.data, key = { it.id }, page = page, lastPage = result?.lastPage ?: 1,
        busy = loading || requests.pending, loading = loading,
        error = readError ?: requests.error.takeUnless { editing || deleting != null || rotating != null },
        onBack = onBack, onRefresh = { requests.clearError(); revision++ }, onPage = { page = it },
        onCreate = { requests.clearError(); selected = null; editing = true },
    ) { provision ->
        Text(provision.extension?.number ?: stringResource(R.string.phone_provisions_unassigned), style = MaterialTheme.typography.titleMedium)
        Text(provision.macAddress ?: providerName(provision.deviceType, genericProvider))
        Text(stringResource(if (provision.enabled) R.string.phone_provisions_download_enabled else R.string.phone_provisions_download_disabled))
        provision.lastProvisionedAt?.let { Text(stringResource(R.string.phone_provisions_last_download, it)) }
        Row {
            TextButton(enabled = !loading && !requests.pending, onClick = {
                requests.clearError(); selected = provision; editing = true
            }) { Text(stringResource(R.string.ring_groups_edit)) }
            TextButton(enabled = !loading && !requests.pending && provision.extensionId != null, onClick = {
                requests.run(scope) { api.setEnabled(provision.id, PhoneProvisionEnabled(!provision.enabled)); revision++ }
            }) { Text(stringResource(if (provision.enabled) R.string.ring_groups_disable else R.string.phone_provisions_enable)) }
            TextButton(enabled = !loading && !requests.pending, onClick = {
                requests.clearError(); deleting = provision
            }) { Text(stringResource(R.string.ring_groups_delete)) }
        }
        TextButton(enabled = !loading && !requests.pending, onClick = {
            requests.clearError(); rotating = provision
        }) { Text(stringResource(R.string.phone_provisions_rotate)) }
    }
    if (editing && result != null) {
        PhoneProvisionEditor(selected, checkNotNull(result), requests.pending, requests.error, { editing = false }) { fields ->
            requests.run(scope) {
                val id = selected?.id
                if (id == null) {
                    link = api.create(fields).url
                    page = 1
                } else {
                    api.update(id, fields)
                }
                editing = false
                revision++
            }
        }
    }
    deleting?.let { provision ->
        RemoveManagementRecord(provision.extension?.number ?: providerName(provision.deviceType, genericProvider), requests.pending, requests.error, { deleting = null }) {
            requests.run(scope) { api.delete(provision.id); deleting = null; revision++ }
        }
    }
    rotating?.let { provision ->
        AlertDialog(
            onDismissRequest = { if (!requests.pending) rotating = null },
            title = { Text(stringResource(R.string.phone_provisions_rotate)) },
            text = {
                Column {
                    Text(stringResource(R.string.phone_provisions_rotate_confirm))
                    ManagementError(requests.error)
                }
            },
            confirmButton = {
                TextButton(enabled = !requests.pending, onClick = {
                    requests.run(scope) { link = api.rotateLink(provision.id).url; rotating = null }
                }) { Text(stringResource(R.string.ring_groups_confirm)) }
            },
            dismissButton = {
                TextButton(enabled = !requests.pending, onClick = { rotating = null }) { Text(stringResource(R.string.ring_groups_cancel)) }
            },
        )
    }
    link?.let { ProvisionLinkDialog(it, onClose = { link = null }) }
}

@Composable
private fun <T> ManagementList(
    title: Int, create: Int, empty: Int, records: List<T>?, key: (T) -> String, page: Int, lastPage: Int,
    busy: Boolean, loading: Boolean, error: Int?, onBack: () -> Unit, onRefresh: () -> Unit,
    onPage: (Int) -> Unit, onCreate: () -> Unit, item: @Composable (T) -> Unit,
) {
    Column(
        Modifier.fillMaxSize().systemBarsPadding().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            TextButton(onClick = onBack) { Text(stringResource(R.string.ring_groups_back)) }
            TextButton(enabled = !busy, onClick = onRefresh) { Text(stringResource(R.string.ring_groups_refresh)) }
        }
        Text(stringResource(title), style = MaterialTheme.typography.headlineSmall)
        Button(enabled = !busy && records != null, onClick = onCreate) { Text(stringResource(create)) }
        if (loading) CircularProgressIndicator()
        ManagementError(error)
        if (records?.isEmpty() == true) Text(stringResource(empty))
        LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            items(records.orEmpty(), key = key) { record -> Column { item(record) } }
        }
        if (lastPage > 1) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                TextButton(enabled = !busy && page > 1, onClick = { onPage(page - 1) }) {
                    Text(stringResource(R.string.ring_groups_previous))
                }
                TextButton(enabled = !busy && page < lastPage, onClick = { onPage(page + 1) }) {
                    Text(stringResource(R.string.ring_groups_next))
                }
            }
        }
    }
}

@Composable
private fun SipListenerEditor(
    profile: SipListener?, defaultCodecs: List<String>, pending: Boolean, error: Int?, onClose: () -> Unit,
    onSave: (SipListenerSettings) -> Unit,
) {
    var name by remember { mutableStateOf(profile?.name.orEmpty()) }
    var type by remember { mutableStateOf(profile?.type ?: "internal") }
    var sipPort by remember { mutableStateOf(profile?.sipPort?.toString().orEmpty()) }
    var tlsPort by remember { mutableStateOf(profile?.tlsPort?.toString().orEmpty()) }
    var sipIp by remember { mutableStateOf(profile?.sipIp.orEmpty()) }
    var rtpIp by remember { mutableStateOf(profile?.rtpIp.orEmpty()) }
    var externalSipIp by remember { mutableStateOf(profile?.externalSipIp.orEmpty()) }
    var externalRtpIp by remember { mutableStateOf(profile?.externalRtpIp.orEmpty()) }
    var timeout by remember { mutableStateOf((profile?.rtpTimeout ?: 300).toString()) }
    var hold by remember { mutableStateOf((profile?.holdTimeout ?: 1800).toString()) }
    var codecs by remember { mutableStateOf((profile?.codecs ?: defaultCodecs).joinToString(", ")) }
    var tls by remember { mutableStateOf(profile?.tls ?: false) }
    var nat by remember { mutableStateOf(profile?.nat ?: false) }
    var aggressiveNat by remember { mutableStateOf(profile?.aggressiveNat ?: false) }
    var media by remember { mutableStateOf(profile?.srtpMode ?: "disabled") }
    val types = mapOf("internal" to stringResource(R.string.sip_profiles_internal), "external" to stringResource(R.string.sip_profiles_external))
    val mediaOptions = mapOf(
        "disabled" to stringResource(R.string.sip_profiles_srtp_disabled),
        "optional" to stringResource(R.string.sip_profiles_srtp_optional),
        "mandatory" to stringResource(R.string.sip_profiles_srtp_mandatory),
    )
    val sipPortNumber = sipPort.toIntOrNull()
    val tlsPortNumber = tlsPort.toIntOrNull()
    val timeoutSeconds = timeout.toIntOrNull()
    val holdSeconds = hold.toIntOrNull()
    val valid = name.isNotBlank() && (sipPort.isBlank() || sipPortNumber != null && sipPortNumber in 1024..65535) &&
        (tlsPort.isBlank() || tlsPortNumber != null && tlsPortNumber in 1024..65535) &&
        timeoutSeconds != null && timeoutSeconds in 30..7200 && holdSeconds != null && holdSeconds in 60..86400 &&
        (media != "mandatory" || tls)
    AlertDialog(
        onDismissRequest = { if (!pending) onClose() },
        title = { Text(stringResource(if (profile == null) R.string.sip_profiles_create else R.string.ring_groups_edit)) },
        text = {
            Column(Modifier.heightIn(max = 500.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                SettingField(R.string.ring_groups_name, name) { name = it }
                Text(stringResource(R.string.sip_profiles_type))
                ManagementChoices(types[type] ?: type, types) { type = it }
                SettingField(R.string.sip_profiles_port, sipPort) { sipPort = it }
                SettingField(R.string.sip_profiles_ip, sipIp) { sipIp = it }
                SettingField(R.string.sip_profiles_rtp_ip, rtpIp) { rtpIp = it }
                SettingField(R.string.sip_profiles_external_ip, externalSipIp) { externalSipIp = it }
                SettingField(R.string.sip_profiles_external_rtp_ip, externalRtpIp) { externalRtpIp = it }
                SettingField(R.string.sip_profiles_timeout, timeout) { timeout = it }
                SettingField(R.string.sip_profiles_hold_timeout, hold) { hold = it }
                SettingField(R.string.sip_profiles_codecs, codecs) { codecs = it }
                SettingCheck(R.string.sip_profiles_tls, tls) { tls = it }
                if (tls) SettingField(R.string.sip_profiles_tls_port, tlsPort) { tlsPort = it }
                Text(stringResource(R.string.sip_profiles_srtp))
                ManagementChoices(mediaOptions[media] ?: media, mediaOptions) { media = it }
                if (!tls && media == "mandatory") Text(stringResource(R.string.sip_profiles_tls_required))
                SettingCheck(R.string.sip_profiles_nat, nat) { nat = it }
                SettingCheck(R.string.sip_profiles_aggressive_nat, aggressiveNat) { aggressiveNat = it }
                ManagementError(error)
            }
        },
        confirmButton = {
            TextButton(enabled = !pending && valid, onClick = {
                onSave(SipListenerSettings(
                    name.trim(), type, sipPortNumber, sipIp.optional(), rtpIp.optional(), externalSipIp.optional(),
                    externalRtpIp.optional(), nat, checkNotNull(timeoutSeconds), checkNotNull(holdSeconds),
                    codecs.split(',').map(String::trim).filter(String::isNotBlank), tls, tlsPortNumber, media, aggressiveNat,
                ))
            }) { Text(stringResource(R.string.ring_groups_save)) }
        },
        dismissButton = { TextButton(enabled = !pending, onClick = onClose) { Text(stringResource(R.string.ring_groups_cancel)) } },
    )
}

@Composable
private fun PhoneProvisionEditor(
    provision: PhoneProvision?, page: PhoneProvisionPage, pending: Boolean, error: Int?, onClose: () -> Unit,
    onSave: (PhoneProvisionSettings) -> Unit,
) {
    var type by remember { mutableStateOf(provision?.deviceType ?: "generic") }
    var mac by remember { mutableStateOf(provision?.macAddress.orEmpty()) }
    var extension by remember { mutableStateOf(provision?.extensionId.orEmpty()) }
    var enabled by remember { mutableStateOf(provision?.enabled ?: false) }
    val genericProvider = stringResource(R.string.phone_provisions_generic)
    val providers = page.deviceTypes.associateWith { providerName(it, genericProvider) }
    val choices = mapOf("" to stringResource(R.string.phone_provisions_unassigned)) + page.extensions.associate { it.id to it.number }
    AlertDialog(
        onDismissRequest = { if (!pending) onClose() },
        title = { Text(stringResource(if (provision == null) R.string.phone_provisions_create else R.string.ring_groups_edit)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.phone_provisions_provider))
                ManagementChoices(providers[type] ?: providerName(type, genericProvider), providers) { type = it }
                SettingField(R.string.phone_provisions_mac, mac) { mac = it }
                Text(stringResource(R.string.ring_groups_extension))
                ManagementChoices(choices[extension] ?: stringResource(R.string.phone_provisions_unassigned), choices) { extension = it }
                SettingCheck(R.string.phone_provisions_enable, enabled) { enabled = it }
                ManagementError(error)
            }
        },
        confirmButton = {
            TextButton(enabled = !pending && (!enabled || extension.isNotEmpty()), onClick = {
                onSave(PhoneProvisionSettings(type, mac.optional(), extension.optional(), enabled))
            }) { Text(stringResource(R.string.ring_groups_save)) }
        },
        dismissButton = { TextButton(enabled = !pending, onClick = onClose) { Text(stringResource(R.string.ring_groups_cancel)) } },
    )
}

@Composable
private fun SettingField(label: Int, value: String, change: (String) -> Unit) {
    OutlinedTextField(value, change, label = { Text(stringResource(label)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
}

@Composable
private fun SettingCheck(label: Int, checked: Boolean, change: (Boolean) -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Checkbox(checked = checked, onCheckedChange = change)
        Text(stringResource(label))
    }
}

@Composable
private fun RemoveManagementRecord(name: String, pending: Boolean, error: Int?, onClose: () -> Unit, onDelete: () -> Unit) {
    AlertDialog(
        onDismissRequest = { if (!pending) onClose() },
        title = { Text(stringResource(R.string.ring_groups_delete)) },
        text = { Column { Text(stringResource(R.string.ring_groups_confirm_delete, name)); ManagementError(error) } },
        confirmButton = { TextButton(enabled = !pending, onClick = onDelete) { Text(stringResource(R.string.ring_groups_confirm)) } },
        dismissButton = { TextButton(enabled = !pending, onClick = onClose) { Text(stringResource(R.string.ring_groups_cancel)) } },
    )
}

@Composable
private fun ProvisionLinkDialog(link: String, onClose: () -> Unit) {
    val context = LocalContext.current
    val title = stringResource(R.string.phone_provisions_link)
    val secure = link.startsWith("https://")
    AlertDialog(
        onDismissRequest = onClose,
        title = { Text(title) },
        text = {
            Column {
                Text(stringResource(if (secure) R.string.phone_provisions_link_private else R.string.phone_provisions_https_required))
                if (secure) Text(link)
            }
        },
        confirmButton = {
            TextButton(enabled = secure, onClick = {
                val clip = ClipData.newPlainText(title, link)
                if (Build.VERSION.SDK_INT >= 33) {
                    clip.description.extras = PersistableBundle().apply { putBoolean(ClipDescription.EXTRA_IS_SENSITIVE, true) }
                }
                context.getSystemService(ClipboardManager::class.java).setPrimaryClip(clip)
                onClose()
            }) { Text(stringResource(R.string.phone_provisions_copy)) }
        },
        dismissButton = { TextButton(onClick = onClose) { Text(stringResource(R.string.ring_groups_cancel)) } },
    )
}

@Composable
internal fun ManagementError(error: Int?) {
    error?.let { Text(stringResource(it), color = MaterialTheme.colorScheme.error) }
}

private fun String.optional() = trim().ifEmpty { null }

private fun providerName(key: String, generic: String): String = when (key) {
    "yealink" -> "Yealink"
    "polycom" -> "Polycom"
    "grandstream" -> "Grandstream"
    "cisco" -> "Cisco"
    "snom" -> "Snom"
    "generic" -> generic
    else -> key
}

private fun listenerLabel(status: SipListenerStatus): Int = when {
    status.running && status.listenerMatches == false -> R.string.sip_profiles_listener_mismatch
    status.running -> R.string.sip_profiles_running
    status.status == "not_loaded" -> R.string.sip_profiles_down
    else -> R.string.sip_profiles_unknown
}

internal fun managementError(failure: Exception): Int {
    if (failure is CancellationException) throw failure
    return when ((failure as? HttpException)?.code()) {
        401, 403 -> R.string.pbx_management_access_denied
        404 -> R.string.pbx_management_missing
        409 -> R.string.pbx_management_busy
        422 -> R.string.pbx_management_invalid
        503 -> R.string.pbx_management_switch_unavailable
        else -> R.string.pbx_management_request_failed
    }
}

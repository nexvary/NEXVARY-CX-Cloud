package com.nexvary.cx.ui.server

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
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
import com.nexvary.cx.data.OrganizationApiService
import com.nexvary.cx.data.model.Organization
import com.nexvary.cx.data.model.OrganizationCreate
import com.nexvary.cx.data.model.OrganizationLifecycle
import com.nexvary.cx.data.model.OrganizationRename
import com.nexvary.cx.data.model.Organizations
import dagger.hilt.android.lifecycle.HiltViewModel
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch
import retrofit2.HttpException

@HiltViewModel
class OrganizationsViewModel @Inject constructor(val api: OrganizationApiService) : ViewModel()

private enum class TenantAction(val wireValue: String, val label: Int) {
    Suspend("suspend", R.string.organizations_suspend),
    Reactivate("reactivate", R.string.organizations_reactivate),
    Decommission("decommission", R.string.organizations_decommission),
}

@Composable
fun OrganizationsScreen(onBack: () -> Unit, viewModel: OrganizationsViewModel = hiltViewModel()) {
    val api = viewModel.api
    val scope = rememberCoroutineScope()
    var page by remember { mutableStateOf<Organizations?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Int?>(null) }
    var creating by remember { mutableStateOf(false) }
    var editing by remember { mutableStateOf<Organization?>(null) }
    var pending by remember { mutableStateOf<Pair<Organization, TenantAction>?>(null) }

    fun request(change: suspend () -> Unit = {}) {
        if (busy) return
        busy = true
        error = null
        scope.launch {
            try {
                change()
                page = api.organizations()
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (failure: HttpException) {
                error = when (failure.code()) {
                    401, 403 -> R.string.organizations_denied
                    422 -> R.string.organizations_invalid
                    503 -> R.string.organizations_pending
                    else -> R.string.organizations_failed
                }
            } catch (_: Exception) {
                error = R.string.organizations_failed
            } finally {
                busy = false
            }
        }
    }

    LaunchedEffect(Unit) { request() }

    Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text(stringResource(R.string.organizations_title), style = MaterialTheme.typography.titleLarge)
        Row {
            TextButton(onClick = onBack) { Text(stringResource(R.string.extensions_back)) }
            TextButton(enabled = !busy, onClick = { request() }) { Text(stringResource(R.string.extensions_refresh)) }
            TextButton(enabled = !busy && page != null, onClick = { creating = true }) {
                Text(stringResource(R.string.organizations_create))
            }
        }
        if (busy) LinearProgressIndicator(Modifier.fillMaxWidth())
        error?.let { Text(stringResource(it), color = MaterialTheme.colorScheme.error) }
        val loaded = page
        if (loaded != null && loaded.data.isEmpty()) Text(stringResource(R.string.organizations_empty))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            items(loaded?.data.orEmpty(), key = Organization::id) { organization ->
                Column {
                    Text(organization.name, style = MaterialTheme.typography.titleMedium)
                    Text(organization.sipDomain)
                    Text(organizationStatus(organization.status))
                    Row {
                        TextButton(enabled = !busy, onClick = { editing = organization }) {
                            Text(stringResource(R.string.organizations_rename))
                        }
                        if (loaded?.lifecycle == true) {
                            val actions = when (organization.status) {
                                "active" -> listOf(TenantAction.Suspend)
                                "suspended" -> listOf(TenantAction.Reactivate, TenantAction.Decommission)
                                else -> emptyList()
                            }
                            actions.forEach { action ->
                                TextButton(enabled = !busy, onClick = { pending = organization to action }) {
                                    Text(stringResource(action.label))
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    if (creating || editing != null) {
        val selected = editing
        OrganizationEditor(selected, onDismiss = { creating = false; editing = null }) { name, slug, domain ->
            creating = false
            editing = null
            request {
                if (selected == null) api.createOrganization(OrganizationCreate(name, slug, domain.ifBlank { null }))
                else api.renameOrganization(selected.id, OrganizationRename(name))
            }
        }
    }
    pending?.let { (organization, action) ->
        OrganizationConfirmation(organization, action, onDismiss = { pending = null }) { confirmation, password ->
            pending = null
            request { api.changeOrganizationLifecycle(organization.id, OrganizationLifecycle(action.wireValue, confirmation, password)) }
        }
    }
}

@Composable
private fun organizationStatus(status: String): String = when (status) {
    "active" -> stringResource(R.string.organizations_active)
    "suspended" -> stringResource(R.string.organizations_suspended)
    "suspending", "reactivating" -> stringResource(R.string.organizations_changing)
    "decommissioned" -> stringResource(R.string.organizations_decommissioned)
    else -> status
}

@Composable
private fun OrganizationEditor(organization: Organization?, onDismiss: () -> Unit, onSave: (String, String, String) -> Unit) {
    var name by remember { mutableStateOf(organization?.name.orEmpty()) }
    var slug by remember { mutableStateOf("") }
    var domain by remember { mutableStateOf("") }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(if (organization == null) R.string.organizations_create else R.string.organizations_rename)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.organizations_name)) }, singleLine = true)
                if (organization == null) {
                    OutlinedTextField(slug, { slug = it }, label = { Text(stringResource(R.string.organizations_identifier)) }, singleLine = true)
                    OutlinedTextField(domain, { domain = it }, label = { Text(stringResource(R.string.organizations_domain)) }, singleLine = true)
                }
            }
        },
        confirmButton = {
            TextButton(enabled = name.isNotBlank() && (organization != null || slug.isNotBlank()), onClick = { onSave(name.trim(), slug.trim(), domain.trim()) }) {
                Text(stringResource(R.string.gateways_save))
            }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.extensions_cancel)) } },
    )
}

@Composable
private fun OrganizationConfirmation(organization: Organization, action: TenantAction, onDismiss: () -> Unit, onConfirm: (String?, String?) -> Unit) {
    var identifier by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    val decommission = action == TenantAction.Decommission

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(action.label)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(organization.name)
                if (action == TenantAction.Suspend) Text(stringResource(R.string.organizations_keep_calls))
                if (decommission) {
                    Text(stringResource(R.string.organizations_confirm_identifier, organization.slug))
                    OutlinedTextField(identifier, { identifier = it }, singleLine = true)
                    OutlinedTextField(password, { password = it }, label = { Text(stringResource(R.string.organizations_password)) },
                        singleLine = true, visualTransformation = PasswordVisualTransformation())
                }
            }
        },
        confirmButton = {
            TextButton(enabled = !decommission || (identifier == organization.slug && password.isNotBlank()),
                onClick = { onConfirm(identifier.takeIf { decommission }, password.takeIf { decommission }) }) {
                Text(stringResource(R.string.gateways_confirm))
            }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.extensions_cancel)) } },
    )
}

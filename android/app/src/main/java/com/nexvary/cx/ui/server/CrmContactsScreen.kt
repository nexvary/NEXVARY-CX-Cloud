package com.nexvary.cx.ui.server

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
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
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextDirection
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.CrmContact
import com.nexvary.cx.data.CrmContactChange
import com.nexvary.cx.data.CrmContactsApiService
import dagger.hilt.android.lifecycle.HiltViewModel
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch

@HiltViewModel
class CrmContactsViewModel @Inject constructor(internal val api: CrmContactsApiService) : ViewModel()

@Composable
fun CrmContactsScreen(onBack: () -> Unit, viewModel: CrmContactsViewModel = hiltViewModel()) {
    val jobs = rememberCoroutineScope()
    var contacts by remember { mutableStateOf<List<CrmContact>>(emptyList()) }
    var selectedId by remember { mutableStateOf<String?>(null) }
    var contact by remember { mutableStateOf<CrmContact?>(null) }
    var draft by remember { mutableStateOf<CrmContactChange?>(null) }
    var search by remember { mutableStateOf("") }
    var submitted by remember { mutableStateOf("") }
    var page by remember { mutableIntStateOf(1) }
    var reload by remember { mutableIntStateOf(0) }
    var hasMore by remember { mutableStateOf(false) }
    var loading by remember { mutableStateOf(true) }
    var saving by remember { mutableStateOf(false) }
    var loadFailed by remember { mutableStateOf(false) }
    var saveFailed by remember { mutableStateOf(false) }

    fun back() {
        if (saving) return
        when {
            draft != null -> {
                draft = null
                saveFailed = false
            }
            selectedId != null -> {
                contact = null
                selectedId = null
                page = 1
            }
            else -> onBack()
        }
    }

    BackHandler(enabled = draft != null || selectedId != null || saving) { back() }
    LaunchedEffect(selectedId, submitted, page, reload) {
        loading = true
        loadFailed = false
        try {
            val id = selectedId
            if (id == null) {
                val result = viewModel.api.contacts(submitted, page)
                contacts = if (page == 1) result.data else (contacts + result.data).distinctBy { it.id }
                hasMore = result.currentPage < result.lastPage
            } else {
                val result = viewModel.api.contact(id)
                check(result.id == id)
                contact = result
            }
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            contact = null
            loadFailed = true
        } finally {
            loading = false
        }
    }

    fun save(change: CrmContactChange) {
        if (saving || change.name.isBlank()) return
        val id = selectedId
        saving = true
        saveFailed = false
        jobs.launch {
            try {
                val result = if (id == null) viewModel.api.create(change) else viewModel.api.update(id, change)
                check(id == null || result.id == id)
                contact = result
                selectedId = result.id
                draft = null
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (_: Exception) {
                saveFailed = true
            } finally {
                saving = false
            }
        }
    }

    Column(Modifier.fillMaxSize().padding(20.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        OutlinedButton(onClick = { back() }, enabled = !saving) { Text(stringResource(R.string.crm_contacts_back)) }
        Text(stringResource(R.string.crm_contacts_title), style = MaterialTheme.typography.headlineSmall)

        val editing = draft
        val current = contact
        if (editing != null) {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(editing.name, { draft = editing.copy(name = it) }, Modifier.fillMaxWidth(),
                    label = { Text(stringResource(R.string.crm_contacts_name)) }, singleLine = true)
                OutlinedTextField(editing.email, { draft = editing.copy(email = it) }, Modifier.fillMaxWidth(),
                    label = { Text(stringResource(R.string.crm_contacts_email)) }, singleLine = true)
                OutlinedTextField(editing.phone, { draft = editing.copy(phone = it) }, Modifier.fillMaxWidth(),
                    label = { Text(stringResource(R.string.crm_contacts_phone)) }, singleLine = true)
                OutlinedTextField(editing.company, { draft = editing.copy(company = it) }, Modifier.fillMaxWidth(),
                    label = { Text(stringResource(R.string.crm_contacts_company)) }, singleLine = true)
                OutlinedTextField(editing.notes, { draft = editing.copy(notes = it) }, Modifier.fillMaxWidth(),
                    label = { Text(stringResource(R.string.crm_contacts_notes)) })
                Row {
                    Checkbox(editing.enabled, { draft = editing.copy(enabled = it) })
                    Text(stringResource(R.string.crm_contacts_enabled), Modifier.padding(top = 14.dp))
                }
                if (saveFailed) Text(stringResource(R.string.crm_contacts_save_failed), color = MaterialTheme.colorScheme.error)
                Button(onClick = { save(editing) }, enabled = !saving && editing.name.isNotBlank()) {
                    Text(stringResource(R.string.crm_contacts_save))
                }
            }
        } else {
            if (loading) CircularProgressIndicator()
            if (loadFailed) {
                Text(stringResource(R.string.crm_contacts_load_failed), color = MaterialTheme.colorScheme.error)
                OutlinedButton(onClick = { reload++ }) { Text(stringResource(R.string.crm_contacts_retry)) }
            }
            if (selectedId == null) {
                OutlinedTextField(search, { search = it }, Modifier.fillMaxWidth(),
                    label = { Text(stringResource(R.string.crm_contacts_search)) }, singleLine = true)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(onClick = {
                        submitted = search.trim()
                        contacts = emptyList()
                        page = 1
                        reload++
                    }) { Text(stringResource(R.string.crm_contacts_search)) }
                    Button(onClick = { draft = CrmContactChange("", "", "", "", "", true) }) {
                        Text(stringResource(R.string.crm_contacts_new))
                    }
                }
                if (!loading && !loadFailed && contacts.isEmpty()) Text(stringResource(R.string.crm_contacts_empty))
                LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(contacts, key = { it.id }) { item ->
                        Card(onClick = { selectedId = item.id }, modifier = Modifier.fillMaxWidth()) {
                            Column(Modifier.padding(12.dp)) {
                                Text(item.name, style = MaterialTheme.typography.bodyLarge)
                                item.company?.let { Text(it) }
                            }
                        }
                    }
                    if (hasMore && !loading && !loadFailed) item {
                        OutlinedButton(onClick = { page++ }) { Text(stringResource(R.string.crm_contacts_more)) }
                    }
                }
            } else if (current != null) {
                Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(current.name, style = MaterialTheme.typography.titleLarge)
                    current.company?.let { Text(it) }
                    val numberStyle = MaterialTheme.typography.bodyMedium.copy(textDirection = TextDirection.Ltr)
                    current.email?.let { Text(it, style = numberStyle) }
                    current.phone?.let { Text(it, style = numberStyle) }
                    current.notes?.let { Text(it) }
                    Text(stringResource(if (current.enabled) R.string.crm_contacts_enabled else R.string.crm_contacts_inactive))
                    Button(onClick = {
                        draft = CrmContactChange(current.name, current.email.orEmpty(), current.phone.orEmpty(),
                            current.company.orEmpty(), current.notes.orEmpty(), current.enabled)
                    }) { Text(stringResource(R.string.crm_contacts_edit)) }
                }
            }
        }
    }
}

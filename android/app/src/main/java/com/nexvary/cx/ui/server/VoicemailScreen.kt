package com.nexvary.cx.ui.server

import android.media.MediaPlayer
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LocalLifecycleOwner
import com.nexvary.cx.R
import com.nexvary.cx.data.MobileMailboxDetail
import com.nexvary.cx.data.MobileMailboxMessage
import com.nexvary.cx.data.MobileMailboxes
import com.nexvary.cx.data.VoicemailApiService
import com.nexvary.cx.data.VoicemailRead
import dagger.hilt.android.lifecycle.HiltViewModel
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.awaitCancellation
import kotlinx.coroutines.launch

@HiltViewModel
class VoicemailViewModel @Inject constructor(internal val api: VoicemailApiService) : ViewModel()

@Composable
fun VoicemailScreen(onBack: () -> Unit, viewModel: VoicemailViewModel = hiltViewModel()) = VoicemailContent(viewModel.api, onBack)

internal fun voicemailDialIntent(number: String): android.content.Intent? {
    if (!Regex("[+]?([0-9]{7,15})").matches(number)) return null
    return android.content.Intent(android.content.Intent.ACTION_DIAL, android.net.Uri.fromParts("tel", number, null))
}

@Composable
internal fun VoicemailContent(api: VoicemailApiService, onBack: () -> Unit,
                              openDialer: ((android.content.Intent) -> Unit)? = null) {
    val context = LocalContext.current
    val cache = LocalContext.current.cacheDir
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val jobs = rememberCoroutineScope()
    var box by remember { mutableStateOf<String?>(null) }
    var callback by remember(box) { mutableStateOf<String?>(null) }
    var dialFailed by remember(box) { mutableStateOf(false) }
    var selectedFolder by remember(box) { mutableStateOf<String?>(null) }
    var folderMenu by remember(box) { mutableStateOf(false) }
    var unreadOnly by remember(box) { mutableStateOf(false) }
    var filterText by remember(box) { mutableStateOf("") }
    var boxes by remember { mutableStateOf<MobileMailboxes?>(null) }
    var mailbox by remember { mutableStateOf<MobileMailboxDetail?>(null) }
    var page by remember { mutableIntStateOf(1) }
    var revision by remember { mutableIntStateOf(0) }
    var loading by remember { mutableStateOf(true) }
    var loadFailed by remember { mutableStateOf(false) }
    var actionFailed by remember { mutableStateOf(false) }
    var changing by remember { mutableStateOf(false) }
    var confirm by remember { mutableStateOf<MobileMailboxMessage?>(null) }
    var audio by remember { mutableStateOf<String?>(null) }
    var playing by remember { mutableStateOf(false) }
    var playbackFailed by remember { mutableStateOf(false) }

    fun back() {
        if (changing) return
        if (confirm != null) confirm = null
        else if (box == null) onBack()
        else {
            audio = null
            mailbox = null
            box = null
            actionFailed = false
            playbackFailed = false
        }
    }

    fun change(work: suspend (String) -> Boolean) {
        val id = box ?: return
        if (changing) return
        changing = true
        actionFailed = false
        jobs.launch {
            try {
                check(work(id))
                confirm = null
                revision++
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (error: retrofit2.HttpException) {
                if (error.code() == 409) {
                    confirm = null
                    revision++
                }
                actionFailed = true
            } catch (_: Exception) {
                actionFailed = true
            } finally {
                changing = false
            }
        }
    }

    BackHandler(enabled = box != null || changing || confirm != null) { back() }
    DisposableEffect(lifecycle) {
        val observer = LifecycleEventObserver { _, event -> if (event == Lifecycle.Event.ON_STOP) audio = null }
        lifecycle.addObserver(observer)
        onDispose { lifecycle.removeObserver(observer) }
    }
    com.nexvary.cx.RefreshOnReturn {
        if (!changing && audio == null && confirm == null) revision++
    }
    LaunchedEffect(box, page, revision) {
        loading = true
        loadFailed = false
        try {
            val id = box
            if (id == null) boxes = api.mailboxes(page)
            else mailbox = api.mailbox(id).also { check(it.mailbox.id == id) }
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            loadFailed = true
        } finally {
            loading = false
        }
    }
    var arrived by remember(box, revision, page) { mutableStateOf(false) }
    LaunchedEffect(box, revision, page, loading, changing, audio, confirm) {
        if (!loading && !changing && audio == null && confirm == null) {
            lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
                while (true) {
                    kotlinx.coroutines.delay(30000)
                    try {
                        val id = box
                        if (id == null) {
                            val previous = boxes?.mailboxes?.data ?: break
                            val fresh = api.mailboxes(page)
                            if (fresh.mailboxes.data.any { item ->
                                (item.unreadCount ?: 0) > (previous.find { it.id == item.id }?.unreadCount ?: 0)
                            }) arrived = true
                            boxes = fresh
                        } else {
                            val previous = mailbox?.messages ?: break
                            val fresh = api.mailbox(id)
                            check(fresh.mailbox.id == id)
                            if (fresh.messages.any { item -> !item.read && previous.none { it.id == item.id } }) arrived = true
                            mailbox = fresh
                        }
                    } catch (e: kotlinx.coroutines.CancellationException) { throw e }
                    catch (_: Exception) { break }
                }
            }
        }
    }
    LaunchedEffect(box, audio) {
        val id = box ?: return@LaunchedEffect
        val message = audio ?: return@LaunchedEffect
        val player = MediaPlayer()
        try {
            preparePrivateWav(player, cache) { api.audio(id, message) }
            player.setOnPreparedListener {
                if (audio == message && box == id) {
                    it.start()
                    playing = true
                }
            }
            player.setOnCompletionListener { if (audio == message) audio = null }
            player.setOnErrorListener { _, _, _ ->
                if (audio == message) {
                    playbackFailed = true
                    audio = null
                }
                true
            }
            player.prepareAsync()
            awaitCancellation()
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            playbackFailed = true
            audio = null
        } finally {
            player.release()
            playing = false
        }
    }

    LazyColumn(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        item {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                TextButton(onClick = ::back, enabled = !changing) { Text(stringResource(R.string.ring_groups_back)) }
                TextButton(onClick = { revision++ }, enabled = !changing && !loading) { Text(stringResource(R.string.ring_groups_refresh)) }
            }
            ManagementHeading(R.string.voicemail_title)
        }
        if (box == null && boxes != null) item { com.nexvary.cx.MailboxAlerts() }
        if (loading || changing) item { ManagementLoading() }
        if (loadFailed) item { VoicemailError(R.string.voicemail_load_error) }
        if (actionFailed && confirm == null) item { VoicemailError(R.string.voicemail_change_error) }
        if (arrived) item { TextButton(onClick = { arrived = false }) { Text(stringResource(R.string.vm_arrived)) } }
        if (playbackFailed) item { VoicemailError(R.string.voicemail_audio_unavailable) }
        if (audio != null) item { Text(stringResource(if (playing) R.string.voicemail_playing else R.string.recordings_preparing)) }
        if (!loading && !loadFailed) {
            if (box == null) {
                boxes?.takeIf { it.mailboxes.currentPage == page }?.let { result ->
                    if (result.unavailable) item { VoicemailError(R.string.voicemail_counts_unknown) }
                    if (result.mailboxes.data.isEmpty()) item { Text(stringResource(R.string.voicemail_no_boxes)) }
                    items(result.mailboxes.data, key = { it.id }) { entry ->
                        OutlinedButton(onClick = { box = entry.id }, modifier = Modifier.fillMaxWidth()) {
                            Column(Modifier.fillMaxWidth()) {
                                Text(stringResource(R.string.voicemail_box, entry.extension))
                                entry.description?.takeIf { it.isNotBlank() }?.let { Text(it) }
                                if (entry.messageCount != null && entry.unreadCount != null) {
                                    Text(stringResource(R.string.voicemail_counts, entry.messageCount, entry.unreadCount))
                                    entry.readCount?.let { Text(stringResource(R.string.voicemail_read) + " " + it) }
                                    entry.savedCount?.let { Text(stringResource(R.string.vm_saved) + " " + it) }
                                }
                            }
                        }
                    }
                    if (result.mailboxes.lastPage > 1) item {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            TextButton(onClick = { page-- }, enabled = page > 1) { Text(stringResource(R.string.ring_groups_previous)) }
                            TextButton(onClick = { page++ }, enabled = page < result.mailboxes.lastPage) { Text(stringResource(R.string.ring_groups_next)) }
                        }
                    }
                }
            } else {
                mailbox?.takeIf { it.mailbox.id == box }?.let { entry ->
                    item { Text(stringResource(R.string.voicemail_box, entry.mailbox.extension), style = MaterialTheme.typography.titleLarge) }
                    item {
                        OutlinedTextField(value = filterText, onValueChange = {
                            filterText = it.take(64)
                            audio = null
                        }, singleLine = true, label = { Text(stringResource(R.string.voicemail_filter_caller)) })
                    }
                    item {
                        TextButton(onClick = { unreadOnly = !unreadOnly; audio = null }) {
                            Text(stringResource(if (unreadOnly) R.string.vm_all else R.string.vm_unread_only))
                        }
                    }
                    if (selectedFolder != null || entry.messages.any { it.folder != null }) item {
                        val folders = mapOf("inbox" to R.string.vm_inbox, "saved" to R.string.vm_saved,
                            "archive" to R.string.vm_archived, "trash" to R.string.vm_trashed)
                        androidx.compose.foundation.layout.Box {
                            TextButton(onClick = { folderMenu = true }) {
                                Text(stringResource(R.string.vm_folder_filter, stringResource(selectedFolder?.let { folders[it] } ?: R.string.vm_every_folder)))
                            }
                            androidx.compose.material3.DropdownMenu(expanded = folderMenu, onDismissRequest = { folderMenu = false }) {
                                (listOf<String?>(null) + folders.keys).forEach { folder ->
                                    androidx.compose.material3.DropdownMenuItem(
                                        text = { Text(stringResource(folder?.let { folders[it] } ?: R.string.vm_every_folder)) },
                                        onClick = { audio = null; selectedFolder = folder; folderMenu = false; unreadOnly = false }
                                    )
                                }
                            }
                        }
                    }
                    val term = filterText.trim()
                    val digits = com.nexvary.cx.phone.normalizeNumber(term)
                    val matches = entry.messages.filter {
                        (selectedFolder == null || selectedFolder == it.folder) &&
                            (!unreadOnly || !it.read) && (it.callerName.contains(term, ignoreCase = true) || digits in it.callerNumber)
                    }
                    if (matches.isEmpty()) item { Text(stringResource(R.string.voicemail_no_messages)) }
                    items(matches, key = { it.id }) { message ->
                        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                            Text(message.callerName.ifBlank { message.callerNumber.ifBlank { stringResource(R.string.voicemail_unknown_caller) } },
                                style = MaterialTheme.typography.titleMedium)
                            if (message.callerName.isNotBlank() && message.callerNumber.isNotBlank()) {
                                Text(message.callerNumber)
                            }
                            Text(stringResource(R.string.voicemail_message_details, message.createdAt, message.durationSeconds))
                            Text(stringResource(if (message.read) R.string.voicemail_read else R.string.voicemail_unread))
                            Button(onClick = {
                                playbackFailed = false
                                audio = if (audio == message.id) null else message.id
                            }, enabled = !changing) { Text(stringResource(if (audio == message.id) R.string.recordings_stop else R.string.voicemail_play)) }
                            SaveAudio(message.id) { api.audio(entry.mailbox.id, message.id, download = true) }
                            if (message.folder == null || message.folder == "inbox") OutlinedButton(onClick = { change { api.setRead(it, message.id, VoicemailRead(!message.read, message.revision)).saved } }, enabled = !changing) {
                                Text(stringResource(if (message.read) R.string.voicemail_mark_unread else R.string.voicemail_mark_read))
                            }
                            if (voicemailDialIntent(message.callerNumber) != null) {
                                OutlinedButton(onClick = { callback = message.callerNumber; dialFailed = false }, enabled = !changing) {
                                    Text(stringResource(R.string.vm_callback))
                                }
                            }
                            if (message.folder != null && message.revision != null) {
                                Text(stringResource(when (message.folder) {
                                    "archive" -> R.string.vm_archived
                                    "saved" -> R.string.vm_saved
                                    "trash" -> R.string.vm_trashed
                                    else -> R.string.vm_inbox
                                }))
                                Text(stringResource(R.string.vm_retention_notice), style = MaterialTheme.typography.bodySmall)
                                val actions = listOf("inbox" to R.string.vm_restore, "saved" to R.string.vm_save,
                                    "archive" to R.string.vm_archive, "trash" to R.string.vm_trash)
                                actions.filter { (target, _) ->
                                    target != message.folder && (message.folder != "trash" || target == "inbox")
                                }.forEach { (target, label) ->
                                    OutlinedButton(onClick = {
                                        audio = null
                                        change { api.move(it, message.id, com.nexvary.cx.data.VoicemailMove(target, message.revision)).saved }
                                    }, enabled = !changing) { Text(stringResource(label)) }
                                }
                            }
                            if (message.folder == null || message.folder == "trash") OutlinedButton(onClick = { confirm = message; actionFailed = false }, enabled = !changing) {
                                Text(stringResource(R.string.voicemail_delete))
                            }
                        }
                    }
                }
            }
        }
    }
    callback?.let { number ->
        AlertDialog(onDismissRequest = { callback = null }, title = { Text(stringResource(R.string.vm_callback)) },
            text = { Text(stringResource(if (dialFailed) R.string.vm_no_dialer else R.string.vm_dial_warning, number)) },
            confirmButton = {
                TextButton(enabled = !dialFailed, onClick = {
                    val intent = voicemailDialIntent(number) ?: return@TextButton
                    try {
                        audio = null
                        if (openDialer == null) context.startActivity(intent) else openDialer(intent)
                        callback = null
                    } catch (_: android.content.ActivityNotFoundException) { dialFailed = true }
                    catch (_: SecurityException) { dialFailed = true }
                }) { Text(stringResource(R.string.vm_open_dialer)) }
            }, dismissButton = {
                TextButton(onClick = { callback = null }) { Text(stringResource(R.string.ring_groups_cancel)) }
            })
    }
    confirm?.let { message ->
        AlertDialog(onDismissRequest = ::back, title = { Text(stringResource(R.string.voicemail_delete)) }, text = {
            Column {
                Text(stringResource(R.string.voicemail_delete_confirm))
                if (actionFailed) VoicemailError(R.string.voicemail_change_error)
            }
        }, confirmButton = {
            Button(onClick = { change {
                val accepted = api.delete(it, message.id, message.revision).saved
                if (accepted && audio == message.id) audio = null
                accepted
            } }, enabled = !changing) { Text(stringResource(R.string.voicemail_confirm_delete)) }
        }, dismissButton = { TextButton(onClick = ::back, enabled = !changing) { Text(stringResource(R.string.ring_groups_cancel)) } })
    }
}

@Composable
private fun VoicemailError(message: Int) {
    ManagementFeedback(stringResource(message), isError = true)
}

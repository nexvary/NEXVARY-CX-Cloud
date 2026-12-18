package com.nexvary.cx.ui.server

import android.media.MediaPlayer
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.Button
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.PrivateRecording
import com.nexvary.cx.data.RecordingsApiService
import dagger.hilt.android.lifecycle.HiltViewModel
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.awaitCancellation

@HiltViewModel
class RecordingsViewModel @Inject constructor(internal val api: RecordingsApiService) : ViewModel()

@Composable
fun RecordingsScreen(onBack: () -> Unit, viewModel: RecordingsViewModel = hiltViewModel()) {
    val cache = LocalContext.current.cacheDir
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    var search by remember { mutableStateOf("") }
    var records by remember { mutableStateOf<List<PrivateRecording>>(emptyList()) }
    var page by remember { mutableIntStateOf(1) }
    var reload by remember { mutableIntStateOf(0) }
    var hasMore by remember { mutableStateOf(false) }
    var loading by remember { mutableStateOf(true) }
    var listFailed by remember { mutableStateOf(false) }
    var selected by remember { mutableStateOf<String?>(null) }
    var playing by remember { mutableStateOf(false) }
    var playbackFailed by remember { mutableStateOf(false) }

    DisposableEffect(lifecycle) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_STOP) selected = null
        }
        lifecycle.addObserver(observer)
        onDispose { lifecycle.removeObserver(observer) }
    }
    LaunchedEffect(search, page, reload) {
        loading = true
        listFailed = false
        try {
            val term = com.nexvary.cx.phone.normalizeNumber(search.trim())
            val result = if (term.isEmpty()) viewModel.api.list(page) else {
                kotlinx.coroutines.delay(450)
                viewModel.api.search(com.nexvary.cx.data.RecordingSearch(term, page))
            }
            records = if (page == 1) result.data else (records + result.data).distinctBy { it.id }
            hasMore = result.hasMore
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            selected = null
            records = emptyList()
            hasMore = false
            listFailed = true
        } finally {
            loading = false
        }
    }
    LaunchedEffect(selected) {
        val id = selected ?: return@LaunchedEffect
        val player = MediaPlayer()
        try {
            preparePrivateWav(player, cache) { viewModel.api.audio(id) }
            player.setOnPreparedListener {
                if (selected == id) {
                    it.start()
                    playing = true
                }
            }
            player.setOnCompletionListener { if (selected == id) selected = null }
            player.setOnErrorListener { _, _, _ ->
                if (selected == id) {
                    playbackFailed = true
                    selected = null
                }
                true
            }
            player.prepareAsync()
            awaitCancellation()
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            playbackFailed = true
            selected = null
        } finally {
            player.release()
            playing = false
        }
    }

    Column(
        modifier = Modifier.fillMaxSize().padding(20.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        OutlinedButton(onClick = onBack) { Text(stringResource(R.string.recordings_back)) }
        ManagementHeading(R.string.recordings_title)
        if (loading) ManagementLoading()
        if (listFailed) {
            ManagementFeedback(stringResource(R.string.recordings_list_failed), isError = true)
            OutlinedButton(onClick = { reload++ }) { Text(stringResource(R.string.recordings_retry)) }
        }
        if (playbackFailed) {
            ManagementFeedback(stringResource(R.string.recordings_media_unavailable), isError = true)
        }
        if (selected != null) Text(stringResource(if (playing) R.string.recordings_playing else R.string.recordings_preparing))
        OutlinedTextField(value = search, onValueChange = {
            if (search == it || it.length > 33) return@OutlinedTextField
            search = it
            page = 1
            records = emptyList()
            hasMore = false
            loading = true
            selected = null
        }, singleLine = true, label = { Text(stringResource(R.string.recording_filter_loaded)) })
        val matches = records
        if (!loading && !listFailed && matches.isEmpty()) Text(stringResource(R.string.recordings_empty))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            items(matches, key = { it.id }) { record ->
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text(stringResource(R.string.recordings_call, record.caller, record.destination))
                    Text(stringResource(R.string.recordings_details, record.startedAt, record.durationSeconds))
                    SaveAudio(record.id) { viewModel.api.audio(record.id, download = true) }
                    Button(onClick = {
                        playbackFailed = false
                        selected = if (selected == record.id) null else record.id
                    }) {
                        Text(stringResource(if (selected == record.id) R.string.recordings_stop else R.string.recordings_play))
                    }
                }
            }
            if (hasMore && !loading && !listFailed) {
                item {
                    OutlinedButton(onClick = { page++ }) { Text(stringResource(R.string.recordings_more)) }
                }
            }
        }
    }
}

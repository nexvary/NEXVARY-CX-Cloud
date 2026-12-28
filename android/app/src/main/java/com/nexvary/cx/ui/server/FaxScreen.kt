package com.nexvary.cx.ui.server

import android.Manifest
import android.graphics.Bitmap
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts.*
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.core.content.FileProvider
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import com.nexvary.cx.R
import com.nexvary.cx.data.*
import dagger.hilt.android.lifecycle.HiltViewModel
import java.io.File
import javax.inject.Inject
import kotlinx.coroutines.*
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody

@HiltViewModel
class FaxViewModel @Inject constructor(internal val api: FaxApiService) : ViewModel()

private val filters = linkedMapOf(null to R.string.fax_out, "sending" to R.string.fax_sending,
    "scheduled" to R.string.fax_scheduled, "failed" to R.string.fax_failed,
    "uncertain" to R.string.fax_uncertain, "delivered" to R.string.fax_delivered,
    "archive" to R.string.fax_archive)

@Composable
fun FaxScreen(onBack: () -> Unit, viewModel: FaxViewModel = hiltViewModel()) {
    val api = viewModel.api
    val context = LocalContext.current
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val scope = rememberCoroutineScope()
    var box by remember { mutableStateOf<FaxBox?>(null) }
    var outgoing by rememberSaveable { mutableStateOf(false) }
    var filter by remember { mutableStateOf<String?>(null) }
    var page by remember { mutableIntStateOf(1) }
    var revision by remember { mutableIntStateOf(0) }
    var boxes by remember { mutableStateOf<FaxPage<FaxBox>?>(null) }
    var inbox by remember { mutableStateOf<FaxPage<FaxReceipt>?>(null) }
    var outbox by remember { mutableStateOf<FaxOutbox?>(null) }
    var busy by remember { mutableStateOf(false) }
    var notice by remember { mutableIntStateOf(0) }
    var document by remember { mutableStateOf<ByteArray?>(null) }
    var index by remember(document) { mutableIntStateOf(0) }
    var viewed by remember(document) { mutableStateOf(emptySet<Int>()) }
    var image by remember(document, index) { mutableStateOf<Pair<Bitmap, Int>?>(null) }
    var line by remember { mutableStateOf<FaxLine?>(null) }
    var minutes by remember { mutableStateOf("0") }
    var retry by remember { mutableStateOf<FaxJob?>(null) }
    var capture by rememberSaveable { mutableStateOf<String?>(null) }
    fun action(block: suspend () -> Unit) {
        if (busy) return
        busy = true
        notice = 0
        scope.launch {
            try { block() }
            catch (e: CancellationException) { throw e }
            catch (_: Exception) { notice = R.string.fax_error }
            finally { busy = false }
        }
    }
    fun back() {
        if (busy) return
        notice = 0
        when {
            document != null -> { document = null; line = null }
            box != null || outgoing -> { box = null; outgoing = false; page = 1; filter = null }
            else -> onBack()
        }
    }
    BackHandler { back() }
    val open = rememberLauncherForActivityResult(OpenDocument()) { uri ->
        if (uri != null && outgoing) action {
            document = withContext(Dispatchers.IO) {
                requireNotNull(context.contentResolver.openInputStream(uri)).use { boundedPdf(it, 4194304) }
            }
        }
    }
    val photos = rememberLauncherForActivityResult(OpenMultipleDocuments()) { uris ->
        if (uris.isNotEmpty() && outgoing) action {
            document = withContext(Dispatchers.IO) {
                require(uris.size <= 5)
                val files = mutableListOf<File>()
                try {
                    var remaining = 24000000L
                    for (uri in uris) {
                        ensureActive()
                        require(uri.scheme == "content")
                        val file = File.createTempFile("fax-page-", ".jpg", context.cacheDir)
                        files.add(file)
                        requireNotNull(context.contentResolver.openInputStream(uri)).use { input ->
                            file.outputStream().use { output ->
                                val buffer = ByteArray(16384)
                                while (true) {
                                    val count = input.read(buffer)
                                    if (count < 0) break
                                    require(count > 0 && count <= remaining)
                                    remaining -= count
                                    output.write(buffer, 0, count)
                                }
                            }
                        }
                    }
                    faxPhotos(files)
                } finally { files.forEach { it.delete() } }
            }
        }
    }
    val save = rememberLauncherForActivityResult(CreateDocument("application/pdf")) { uri ->
        val data = document
        if (uri != null && data != null && !outgoing) action {
            withContext(Dispatchers.IO) { saveFax(context.contentResolver, uri, data) }
            notice = R.string.fax_saved
        }
    }
    val camera = rememberLauncherForActivityResult(TakePicture()) { ok ->
        val file = capture?.let { File(it) }
        capture = null
        if (file != null && ok && outgoing) action {
            try { document = withContext(Dispatchers.IO) { cameraPdf(file) } }
            finally { file.delete() }
        } else file?.delete()
    }
    val permission = rememberLauncherForActivityResult(RequestPermission()) { ok ->
        if (!ok) notice = R.string.fax_error else try {
            val dir = File(context.cacheDir, "fax-camera").also { it.mkdirs() }
            dir.listFiles()?.filter { it.lastModified() < System.currentTimeMillis() - 3600000 }?.forEach { it.delete() }
            val file = File.createTempFile("image-", ".jpg", dir)
            capture = file.path
            camera.launch(FileProvider.getUriForFile(context, context.packageName + ".faxcamera", file))
        } catch (_: Exception) { capture?.let { File(it).delete() }; capture = null; notice = R.string.fax_error }
    }
    LaunchedEffect(document, index) {
        val bytes = document ?: return@LaunchedEffect
        val number = index
        try {
            image = withContext(Dispatchers.IO) { renderFax(context.cacheDir, bytes, number) }
        }
        catch (e: CancellationException) { throw e }
        catch (_: Exception) { notice = R.string.fax_error }
    }
    com.nexvary.cx.RefreshOnReturn {
        if (!busy && document == null && capture == null && retry == null) revision++
    }
    LaunchedEffect(box, outgoing, page, filter, revision) {
        boxes = null; inbox = null; outbox = null
        var loaded = false
        lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
            if (loaded) return@repeatOnLifecycle
            pollFaxStatus(15000L, onFailure = { notice = R.string.fax_error }, firstReadOnly = true) {
                val selected = box
                when {
                    outgoing -> outbox = api.outbox(page, filter)
                    selected != null -> inbox = api.receipts(selected.id, page)
                    else -> boxes = api.boxes(page)
                }
                loaded = true
                if (notice == R.string.fax_error) notice = 0
            }
            // Permanent failures require a manual refresh or a new authenticated screen.
            loaded = true
        }
    }

    LaunchedEffect(lifecycle, box, outgoing, page, revision, document, busy) {
        val selected = box ?: return@LaunchedEffect
        if (!outgoing && page == 1 && document == null && !busy) {
            lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
                pollFaxStatus(30000L, onFailure = { notice = R.string.fax_error }) {
                    val previous = inbox?.data ?: return@pollFaxStatus
                    val fresh = api.receipts(selected.id, page)
                    if (notice == R.string.fax_error) notice = 0
                    if (fresh.data.any { item -> previous.none { it.id == item.id } }) notice = R.string.fax_arrived
                    inbox = fresh
                }
            }
        }
    }
    val pending = outbox?.jobs?.data?.any { faxInProgress(it.state) } == true
    LaunchedEffect(lifecycle, pending, outgoing, page, filter, revision, document, busy, retry) {
        if (outgoing && pending && document == null && !busy && retry == null) {
            lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
                pollFaxStatus(15000L, onFailure = { notice = R.string.fax_error }) {
                    val previous = outbox?.jobs?.data.orEmpty()
                    val fresh = api.outbox(page, filter)
                    if (notice == R.string.fax_error) notice = 0
                    if (previous.any { old ->
                        faxInProgress(old.state) && fresh.jobs.data.any {
                            it.id == old.id && (it.state != old.state || it.delayed != old.delayed)
                        }
                    }) notice = R.string.fax_changed
                    outbox = fresh
                }
            }
        }
    }
    val data = document
    Column(Modifier.fillMaxSize().safeDrawingPadding().padding(12.dp)) {
        Row {
            TextButton(onClick = { back() }, enabled = !busy) { Text(stringResource(R.string.queues_back)) }
            if (data == null) TextButton(onClick = { notice = 0; revision++ }, enabled = !busy) {
                Text(stringResource(R.string.queues_refresh))
            }
        }
        Text(box?.name ?: stringResource(if (outgoing) R.string.fax_out else R.string.fax_title),
            style = MaterialTheme.typography.headlineSmall)
        if (notice != 0) Text(stringResource(notice))
        if (busy || (boxes == null && inbox == null && outbox == null && notice == 0))
            LinearProgressIndicator(Modifier.fillMaxWidth())
        val last = boxes?.last ?: inbox?.last ?: outbox?.jobs?.last ?: 1
        key(box, outgoing, page, filter, data) {
            LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (data != null) {
                    item {
                        image?.let { (bitmap, total) ->
                            FaxPreview(bitmap, index, total, outgoing, busy, viewed,
                                move = { index = it }, review = { viewed = viewed + index })
                            if (!outgoing) Button(onClick = { save.launch("fax.pdf") }, enabled = !busy) {
                                Text(stringResource(R.string.fax_download))
                            } else {
                                Text(stringResource(R.string.fax_choose))
                                OutlinedTextField(value = minutes, onValueChange = { v ->
                                    if (v.length <= 5 && v.all { it.isDigit() }) minutes = v
                                }, label = { Text(stringResource(R.string.fax_delay)) })
                            }
                        }
                    }
                    if (outgoing && faxReviewed(image?.second ?: 0, viewed)) items(outbox?.lines.orEmpty(), key = { it.id }) { target ->
                        OutlinedButton(onClick = { line = target }, enabled = !busy && (minutes.toIntOrNull() ?: -1) in 0..43200) {
                            Text(target.number)
                        }
                    }
                } else {
                    if (box == null && !outgoing) item {
                        Button(enabled = !busy, onClick = { outgoing = true; page = 1; notice = 0 }) { Text(stringResource(R.string.fax_out)) }
                    }
                    if (outgoing) item {
                        var menu by remember { mutableStateOf(false) }
                        Box {
                            OutlinedButton(modifier = Modifier.testTag("faxFilter"), onClick = { menu = true }, enabled = !busy) { Text(stringResource(filters.getValue(filter))) }
                            DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
                                filters.forEach { (value, label) ->
                                    DropdownMenuItem(modifier = Modifier.testTag("faxFilter-$value"), text = { Text(stringResource(label)) },
                                        onClick = { menu = false; filter = value; page = 1; notice = 0 })
                                }
                            }
                        }
                        if (outbox?.lines?.isNotEmpty() == true) {
                            Button(enabled = !busy, onClick = { open.launch(arrayOf("application/pdf")) }) { Text(stringResource(R.string.fax_pick)) }
                            OutlinedButton(enabled = !busy, onClick = { photos.launch(arrayOf("image/jpeg")) }) {
                                Text(stringResource(R.string.fax_photos))
                            }
                            OutlinedButton(enabled = !busy, onClick = { permission.launch(Manifest.permission.CAMERA) }) { Text(stringResource(R.string.fax_camera)) }
                        } else if (outbox != null) Text(stringResource(R.string.fax_unavailable))
                    }
                    item { FaxPager(page, last, !busy) { page = it; notice = 0 } }
                    if (boxes?.data?.isEmpty() == true || inbox?.data?.isEmpty() == true || outbox?.jobs?.data?.isEmpty() == true)
                        item { Text(stringResource(R.string.queues_empty)) }
                    items(boxes?.data.orEmpty(), key = { it.id }) { current ->
                        OutlinedButton(onClick = { box = current; page = 1; notice = 0 }, enabled = !busy) { Text(current.name) }
                    }
                    items(inbox?.data.orEmpty(), key = { it.id }) { receipt ->
                        Text(receipt.finished.orEmpty() + " · " + stringResource(R.string.fax_pages, receipt.pages ?: 0))
                        if (!receipt.received) Text(stringResource(R.string.fax_failed))
                        else Button(enabled = !busy, onClick = { action {
                            val id = requireNotNull(box).id
                            document = withContext(Dispatchers.IO) { receivedPdf(api.pdf(id, receipt.id)) }
                        } }) { Text(stringResource(R.string.fax_preview)) }
                    }
                    items(outbox?.jobs?.data.orEmpty(), key = { it.id }) { job ->
                        Text(stringResource(when (job.state) {
                            "queued" -> if (job.delayed) R.string.fax_scheduled else R.string.fax_queued
                            "submitted", "dispatching" -> R.string.fax_sending
                            "failed" -> R.string.fax_failed
                            "delivered" -> R.string.fax_delivered
                            else -> R.string.fax_uncertain
                        }) + " · " + stringResource(R.string.fax_pages, job.pages))
                        Text(job.destination ?: job.id)
                        Text(job.scheduled ?: job.created)
                        if (job.state == "delivered" && job.confirmedAt != null) {
                            Text(stringResource(R.string.fax_confirmed_at, job.confirmedAt, job.pages))
                            if (job.destination != null) Text(job.id)
                        }
                        job.attempts.forEach { attempt ->
                            Text(attempt.started + (attempt.pages?.let { " · " + stringResource(R.string.fax_pages, it) } ?: "") +
                                (attempt.code?.let { " · T.30 $it" } ?: "") +
                                (attempt.reason?.get(if (androidx.compose.ui.platform.LocalLayoutDirection.current ==
                                    androidx.compose.ui.unit.LayoutDirection.Rtl) "ar" else "en")?.let { " · $it" } ?: ""), style = MaterialTheme.typography.bodySmall)
                        }
                        if (faxMayRetry(job.state, job.retryable, job.destination))
                            OutlinedButton(enabled = !busy, onClick = { retry = job }) { Text(stringResource(R.string.fax_retry)) }
                        HorizontalDivider()
                    }
                }
            }
        }
    }
    val target = line
    val repeatJob = retry
    if (target != null || repeatJob != null) {
        val prompt = if (repeatJob != null) stringResource(R.string.fax_retry) else stringResource(R.string.fax_send)
        AlertDialog(onDismissRequest = { line = null; retry = null }, title = { Text(prompt) },
            text = { Text(repeatJob?.id ?: stringResource(R.string.fax_confirm, target?.number.orEmpty(), minutes)) },
            dismissButton = { TextButton(onClick = { line = null; retry = null }) { Text(stringResource(R.string.queues_back)) } },
            confirmButton = { Button(modifier = Modifier.testTag("faxConfirm"), onClick = {
                line = null; retry = null
                action {
                    if (repeatJob != null) api.retry(repeatJob.id)
                    else {
                        val text = "text/plain".toMediaType()
                        val part = MultipartBody.Part.createFormData("document", "fax.pdf",
                            requireNotNull(data).toRequestBody("application/pdf".toMediaType()))
                        api.send(requireNotNull(target).id.toRequestBody(text), minutes.toInt().toString().toRequestBody(text), part)
                    }
                    document = null; filter = null; page = 1; revision++; notice = R.string.fax_accepted
                }
            }) { Text(prompt) } })
    }
}

@Composable
internal fun FaxPreview(bitmap: Bitmap, index: Int, total: Int, outgoing: Boolean, busy: Boolean,
                        viewed: Set<Int>, move: (Int) -> Unit, review: () -> Unit) {
    Column {
        Image(bitmap.asImageBitmap(), stringResource(R.string.fax_preview), Modifier.fillMaxWidth().height(390.dp))
        FaxPager(index + 1, total, !busy) { move(it - 1) }
        if (outgoing) {
            Text(stringResource(R.string.fax_reviewed, viewed.size, total))
            OutlinedButton(onClick = review, enabled = !busy && index !in viewed) {
                Text(stringResource(R.string.fax_confirm_page))
            }
        }
    }
}

@Composable
private fun FaxPager(page: Int, last: Int, enabled: Boolean, move: (Int) -> Unit) {
    if (last > 1 || page > 1) Row {
        TextButton(enabled = enabled && page > 1, onClick = { move(page - 1) }) { Text(stringResource(R.string.queues_prev)) }
        Text("$page / $last")
        TextButton(enabled = enabled && page < last, onClick = { move(page + 1) }) { Text(stringResource(R.string.queues_next)) }
    }
}

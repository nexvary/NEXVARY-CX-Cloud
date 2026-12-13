package com.nexvary.cx.phone

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.Uri
import android.util.Base64
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import kotlinx.coroutines.*
import java.io.ByteArrayOutputStream
import java.util.UUID

private fun encodePhoto(ctx: Context, uri: Uri): String {
    require(uri.scheme == "content")
    val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    ctx.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
    require(bounds.outWidth in 1..16000 && bounds.outHeight in 1..16000)
    var factor = 1
    while (maxOf(bounds.outWidth, bounds.outHeight) / factor > 1280) factor *= 2
    val bitmap = requireNotNull(ctx.contentResolver.openInputStream(uri)?.use {
        BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = factor })
    })
    try {
        val buffer = ByteArrayOutputStream()
        for (quality in listOf(85, 65, 45)) {
            buffer.reset()
            check(bitmap.compress(Bitmap.CompressFormat.JPEG, quality, buffer))
            if (buffer.size() <= 510000) return Base64.encodeToString(buffer.toByteArray(), Base64.NO_WRAP)
        }
        error("Image too large")
    } finally { bitmap.recycle() }
}

@Composable
fun Conversation(model: PhoneModel, me: Account, peer: Line, close: () -> Unit) {
    val context = LocalContext.current
    val owner = LocalLifecycleOwner.current
    val scope = rememberCoroutineScope()
    val call = callControl(model, me)
    var messages by remember { mutableStateOf<List<Message>>(emptyList()) }
    var text by remember { mutableStateOf("") }
    var image by remember { mutableStateOf<String?>(null) }
    var nonce by remember { mutableStateOf(UUID.randomUUID().toString()) }
    var working by remember { mutableStateOf(false) }
    var failure by remember { mutableStateOf(false) }
    var offline by remember { mutableStateOf(false) }
    var reload by remember { mutableIntStateOf(0) }
    var before by remember { mutableStateOf<Long?>(null) }
    val list = rememberLazyListState()
    LaunchedEffect(reload, owner, before) {
        owner.lifecycle.repeatOnLifecycle(Lifecycle.State.STARTED) {
            while (true) {
                try {
                    val page = model.api.history(me.bearer(), peer.id, before).messages
                    if (page.lastOrNull()?.id != messages.lastOrNull()?.id) {
                        val follow = messages.isEmpty() || list.firstVisibleItemIndex == 0
                        messages = page
                        if (follow && page.isNotEmpty()) list.scrollToItem(0)
                    }
                    offline = false
                } catch (e: CancellationException) { throw e }
                catch (_: Exception) { offline = true }
                delay(5000)
            }
        }
    }
    val picker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) scope.launch {
            working = true
            try {
                image = withContext(Dispatchers.IO) { encodePhoto(context, uri) }
                nonce = UUID.randomUUID().toString()
                failure = false
            } catch (e: CancellationException) { throw e }
            catch (_: Exception) { failure = true }
            finally { working = false }
        }
    }
    Row(verticalAlignment = Alignment.CenterVertically) {
        IconButton(close) { Icon(Icons.Default.Close, tr("إغلاق","Close")) }
        Text(peer.name.ifBlank { peer.number }, Modifier.weight(1f), maxLines = 1)
        CallButtons(peer, call)
    }
    if (offline) Text(tr("تعذر تحديث المحادثة","Could not refresh conversation"))
    if (before != null) TextButton({ before = null }) { Text(tr("أحدث الرسائل","Latest messages")) }
    Column(Modifier.fillMaxSize().padding(horizontal = 12.dp)) {
        LazyColumn(Modifier.weight(1f).fillMaxWidth(), state = list, reverseLayout = true, verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(messages.asReversed(), key = { it.id }) { msg ->
                Row(Modifier.fillMaxWidth(), horizontalArrangement = if (msg.mine) Arrangement.End else Arrangement.Start) {
                    Surface(shape = RoundedCornerShape(16.dp), modifier = Modifier.widthIn(max = 285.dp),
                        color = if (msg.mine) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surface) {
                        Column(Modifier.padding(12.dp)) {
                            if (msg.photo) ChatPicture { model.api.photo(me.bearer(), msg.id).photo }
                            if (msg.text.isNotEmpty()) Text(msg.text)
                            Text(msg.time.take(16), style = MaterialTheme.typography.labelSmall)
                        }
                    }
                }
            }
            if (messages.size == 50) item {
                TextButton({ before = messages.first().id }) { Text(tr("أقدم","Earlier")) }
            }
        }
        if (failure) Text(tr("تعذر تحميل الصورة أو إرسال الرسالة","Could not attach or send"), color = MaterialTheme.colorScheme.error)
        image?.let { encoded ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                key(encoded) { ChatPicture { encoded } }
                IconButton({ image = null; nonce = UUID.randomUUID().toString() }, enabled = !working) {
                    Icon(Icons.Default.Close, tr("حذف المرفق","Remove photo"))
                }
            }
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconButton({ picker.launch("image/*") }, enabled = !working) { Icon(Icons.Default.AddPhotoAlternate, tr("صورة","Photo")) }
            OutlinedTextField(text, { text = it.take(4000); nonce = UUID.randomUUID().toString() },
                Modifier.weight(1f), maxLines = 4, enabled = !working, placeholder = { Text(tr("رسالة","Message")) })
            IconButton({
                working = true
                val draft = Draft(nonce, text, image)
                scope.launch {
                    try {
                        model.api.send(me.bearer(), peer.id, draft)
                        text = ""; image = null; failure = false; before = null
                        nonce = UUID.randomUUID().toString(); reload++
                    } catch (e: CancellationException) { throw e }
                    catch (_: Exception) { failure = true }
                    finally { working = false }
                }
            }, enabled = !working && (text.isNotBlank() || image != null)) {
                Icon(Icons.Default.Send, tr("إرسال","Send"))
            }
        }
        Spacer(Modifier.height(10.dp))
    }
}

@Composable
private fun ChatPicture(load: suspend () -> String) {
    var picture by remember { mutableStateOf<Bitmap?>(null) }
    var failed by remember { mutableStateOf(false) }
    LaunchedEffect(Unit) {
        try {
            picture = withContext(Dispatchers.IO) {
                val raw = Base64.decode(load(), Base64.DEFAULT)
                checkNotNull(BitmapFactory.decodeByteArray(raw, 0, raw.size))
            }
        } catch (e: CancellationException) { throw e }
        catch (_: Exception) { failed = true }
    }
    picture?.let { Image(it.asImageBitmap(), tr("صورة","Photo"), Modifier.sizeIn(maxWidth = 210.dp, maxHeight = 160.dp)) }
        ?: if (failed) Text(tr("تعذر عرض الصورة","Image unavailable")) else LinearProgressIndicator(Modifier.width(112.dp))
}

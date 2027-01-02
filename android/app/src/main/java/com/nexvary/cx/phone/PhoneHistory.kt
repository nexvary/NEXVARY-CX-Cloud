package com.nexvary.cx.phone

import android.content.Intent
import android.provider.ContactsContract
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.serialization.Serializable
import java.text.DateFormat
import java.time.ZonedDateTime
import java.util.Date
import java.util.Locale

@Serializable class CallPage(val calls: List<PhoneCall>, val more: Boolean)
@Serializable data class PhoneCall(
    val id: String, val number: String? = null, val name: String? = null,
    val outgoing: Boolean, val internal: Boolean, val status: String,
    val cause: String? = null, val time: Long, val duration: Int, val talk: Int,
    val settlement: String? = null, val cost: String? = null, val gateway: String? = null,
    val sipFailure: Int? = null
) {
    fun target() = number?.takeIf { validNumber(it, !internal) }
    fun redial(privateId: Boolean, start: StartCall) {
        if (privateId && internal) return
        target()?.let { start(it, !internal, false, privateId) }
    }
    fun matches(filter: Int) = when (filter) {
        1 -> !outgoing
        2 -> outgoing
        3 -> status == "missed"
        4 -> status == "failed"
        5 -> internal
        6 -> !internal
        else -> true
    }
}

@Composable
fun PhoneHistory(model: PhoneModel, me: Account, start: StartCall) {
    var days by remember(me) { mutableIntStateOf(0) }
    var calls by remember(me, days) { mutableStateOf(emptyList<PhoneCall>()) }
    var page by remember(me, days) { mutableIntStateOf(1) }
    var more by remember(me, days) { mutableStateOf(false) }
    var loading by remember(me, days) { mutableStateOf(true) }
    var error by remember(me, days) { mutableStateOf(false) }
    var reload by remember(me, days) { mutableIntStateOf(0) }
    com.nexvary.cx.RefreshOnReturn { page = 1; reload++ }
    val window = remember(me, days, reload) { historyWindow(days) }
    // The active call replaces the navigation tree. Remount fetches the CDR
    // immediately, then checks for delayed settlement without caching on disk.
    LaunchedEffect(me, days, page, reload) {
        loading = true
        error = false
        try {
            for (wait in if (page == 1) listOf(0L, 3500L, 8000L, 15000L, 30000L) else listOf(0L)) {
                if (wait > 8000 && calls.none { it.settlement == "pending" }) break
                delay(wait)
                val result = model.api.calls(me.bearer(), page, window?.from, window?.until)
                if (model.active !== me) return@LaunchedEffect
                // Published Update 14 servers can ignore the new query parameters.
                val rows = result.calls.filter { window == null || it.time in window }
                calls = mergeHistory(if (page == 1) emptyList() else calls, rows)
                more = result.more
                loading = false
            }
        } catch (e: CancellationException) { throw e }
        catch (_: Exception) { error = true; calls = emptyList(); more = false }
        finally { loading = false }
    }
    key(me) {
        HistoryList(calls, model.lines, loading, error, more, { page = 1; reload++ }, { page++ },
            days, { days = it }, start)
    }
}

internal fun mergeHistory(previous: List<PhoneCall>, next: List<PhoneCall>) =
    (previous + next).associateBy { it.id }.values.toList()

internal data class HistoryWindow(val from: Long, val until: Long) {
    operator fun contains(epoch: Long) = epoch >= from && epoch < until
}

internal fun historyWindow(days: Int, now: ZonedDateTime = ZonedDateTime.now()): HistoryWindow? {
    if (days == 0) return null
    val today = now.toLocalDate()
    return HistoryWindow(
        today.minusDays(days.toLong() - 1).atStartOfDay(now.zone).toEpochSecond(),
        today.plusDays(1).atStartOfDay(now.zone).toEpochSecond()
    )
}

@Composable
internal fun HistoryList(calls: List<PhoneCall>, lines: List<Line>, loading: Boolean, error: Boolean,
                         more: Boolean, refresh: () -> Unit, next: () -> Unit, days: Int,
                         onDaysChange: (Int) -> Unit, start: StartCall) {
    var query by remember { mutableStateOf("") }
    var filter by remember { mutableIntStateOf(0) }
    var selected by remember { mutableStateOf<String?>(null) }
    val context = LocalContext.current
    val clipboard = LocalClipboardManager.current
    var noContacts by remember { mutableStateOf(false) }
    val arabic = Arabic.current
    fun label(ar: String, en: String) = if (arabic) ar else en
    val format = remember(arabic) { DateFormat.getDateTimeInstance(DateFormat.MEDIUM, DateFormat.SHORT,
        if (arabic) Locale.forLanguageTag("ar-EG") else Locale.ENGLISH) }
    fun date(c: PhoneCall) = format.format(Date(c.time * 1000))
    fun title(c: PhoneCall): String {
        val number = c.target() ?: return label("خاص أو غير معروف", "Private or unknown")
        return (if (c.internal) lines.find { it.number == number }?.name else c.name)
            ?.takeIf { it.isNotBlank() } ?: number
    }
    fun status(c: PhoneCall) = when (c.status) {
        "answered" -> label("تم الرد","Answered")
        "missed" -> label("فائتة","Missed")
        else -> label("فشلت","Failed")
    }
    fun direction(c: PhoneCall) = (if (c.outgoing) label("صادرة","Outgoing") else label("واردة","Incoming")) +
        " · " + (if (c.internal) label("داخلية","Internal") else label("خارجية","External"))
    val search = normalizeNumber(query.trim())
    val visible = calls.filter { it.matches(filter) && (title(it).contains(search,true) || it.target()?.contains(search)==true) }
    Row(verticalAlignment = Alignment.CenterVertically) {
        OutlinedTextField(query, {query=it}, Modifier.weight(1f), singleLine=true,
            label={ Text(label("الاسم أو الرقم","Name or number")) }, leadingIcon={ Icon(Icons.Default.Search,null) })
        IconButton(refresh, enabled=!loading) { Icon(Icons.Default.Refresh,label("تحديث","Refresh")) }
    }
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement=Arrangement.spacedBy(6.dp)) {
        listOf(label("الكل","All"),label("واردة","Incoming"),label("صادرة","Outgoing"),label("فائتة","Missed"),
            label("فاشلة","Failed"),label("داخلية","Internal"),label("خارجية","External")).forEachIndexed { i, name ->
            FilterChip(filter==i,{filter=i},{Text(name)})
        }
    }
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
        listOf(0 to label("كل التواريخ", "All dates"), 1 to label("اليوم", "Today"),
            7 to label("آخر 7 أيام", "Last 7 days"), 30 to label("آخر 30 يومًا", "Last 30 days"))
            .forEach { (period, name) ->
                FilterChip(days == period, { onDaysChange(period) }, { Text(name) })
            }
    }
    if (loading) LinearProgressIndicator(Modifier.fillMaxWidth())
    if (error) Text(label("تعذر تحميل السجل. تحقق من الجلسة وأعد المحاولة.","History unavailable. Check the session and retry."))
    if (!loading && !error && visible.isEmpty()) Text(label("لا توجد مكالمات مطابقة","No matching calls"))
    LazyColumn(verticalArrangement=Arrangement.spacedBy(8.dp)) {
        items(visible, key={it.id}) { c ->
            val number=c.target()
            Card(Modifier.fillMaxWidth()) {
                Row(Modifier.padding(10.dp),verticalAlignment=Alignment.CenterVertically) {
                    Column(Modifier.weight(1f).clickable(enabled=number!=null){c.redial(false,start)}.padding(4.dp)) {
                        Text(title(c),fontWeight=FontWeight.Bold)
                        if(number!=null && number!=title(c)) Text(number)
                        Text(direction(c)+" · "+status(c),style=MaterialTheme.typography.bodySmall,
                            color=if(c.status=="answered") MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.error)
                        if (c.outgoing && !c.internal && c.settlement == "posted") c.cost?.let { Text(it, style=MaterialTheme.typography.bodySmall) }
                        Text(date(c)+" · "+c.talk+label(" ث"," s"),style=MaterialTheme.typography.bodySmall)
                    }
                    if (number!=null) IconButton({c.redial(false,start)}) { Icon(Icons.Default.Call,label("اتصال عادي","Call")) }
                    IconButton({selected=c.id;noContacts=false}){ Icon(Icons.Default.Info,label("التفاصيل","Details")) }
                }
            }
        }
        if(more) item { TextButton(next,enabled=!loading){Text(label("تحميل المزيد","Load more"))} }
    }
    calls.find { it.id==selected }?.let { c ->
        AlertDialog(onDismissRequest={selected=null},title={Text(title(c))},text={
            Column(Modifier.verticalScroll(rememberScrollState()),verticalArrangement=Arrangement.spacedBy(6.dp)) {
                Text(direction(c)+" · "+status(c))
                Text(date(c))
                Text(label("المدة / التحدث بالثواني","Duration / talk in seconds")+"  "+c.duration+" / "+c.talk)
                if (c.outgoing && !c.internal) {
                    c.gateway?.let { Text(label("البوابة المستخدمة", "Gateway used") + " · " + it) }
                    Text(when (c.settlement) {
                        "posted" -> c.cost?.let { label("التكلفة النهائية", "Final cost") + " · \u2066$it\u2069" }
                            ?: label("التكلفة غير متاحة", "Cost unavailable")
                        "pending" -> label("التسوية قيد الانتظار", "Settlement pending")
                        "nonbillable" -> label("مكالمة غير خاضعة للفوترة", "Non-billable call")
                        else -> label("التكلفة غير متاحة", "Cost unavailable")
                    })
                }
                val failure = c.sipFailure?.takeIf { it in 400..699 && c.status == "failed" && c.outgoing && !c.internal }
                val reason = failure?.let { sipFailure(it, null, arabic) }
                    ?: c.cause?.let { localizedHangupCause(it, arabic) }
                reason?.let { Text(label("سبب الإنهاء","End reason")+" · "+it) }
                c.target()?.let { n ->
                    Text(n)
                    Button({selected=null;c.redial(false,start)}){Text(label("اتصال عادي","Call"))}
                    if(!c.internal) OutlinedButton({selected=null;c.redial(true,start)}){Text(label("طلب إخفاء الرقم","Request privacy"))}
                    TextButton({clipboard.setText(AnnotatedString(n))}){Text(label("نسخ الرقم","Copy number"))}
                    TextButton({
                        val intent=Intent(Intent.ACTION_INSERT,ContactsContract.Contacts.CONTENT_URI)
                            .putExtra(ContactsContract.Intents.Insert.PHONE,n)
                        noContacts=runCatching { context.startActivity(intent) }.isFailure
                    }){Text(label("حفظ في جهات الاتصال","Save contact"))}
                    if(noContacts) Text(label("تطبيق جهات الاتصال غير متاح","Contacts app unavailable"))
                }
            }
        },confirmButton={TextButton({selected=null}){Text(label("إغلاق","Close"))}})
    }
}

package com.nexvary.cx.ui.dialer

import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.*
import com.nexvary.cx.phone.*

@OptIn(ExperimentalFoundationApi::class)
@Composable
fun DialerScreen(model: PhoneModel, me: Account, add: () -> Unit, chat: (Line) -> Unit) {
    var tab by androidx.compose.runtime.saveable.rememberSaveable(me.grant.id) { mutableIntStateOf(0) }
    var menu by remember { mutableStateOf(false) }
    var choice by remember(me) { mutableStateOf<String?>(null) }
    var choices by remember(me) { mutableStateOf<IdentityOptions?>(null) }
    var retry by remember(me) { mutableIntStateOf(0) }
    var loading by remember(me) { mutableStateOf(false) }
    var failed by remember(me) { mutableStateOf(false) }
    var opened by remember(me) { mutableStateOf(false) }
    LaunchedEffect(me, retry) {
        loading = true
        failed = false
        try {
            choices = model.api.identities(me.bearer())
        } catch (e: kotlinx.coroutines.CancellationException) { throw e }
        catch (_: Exception) { choices = null; failed = true }
        finally { loading = false }
    }
    val call = callControl(model, me, choice)
    Column(Modifier.fillMaxSize().padding(horizontal = 16.dp)) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.weight(1f)) {
                TextButton(onClick = { menu = true }) {
                    Text(tr("من","From") + "  " + me.number + " · " + me.grant.name, maxLines = 1)
                    Icon(Icons.Default.ArrowDropDown, null)
                }
                DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
                    model.accounts.forEach { line ->
                        DropdownMenuItem(text = { Text(line.number + " · " + line.grant.name) },
                            onClick = { menu = false; model.choose(line) })
                    }
                    DropdownMenuItem(text = { Text(tr("إضافة خط","Add line")) }, onClick = { menu = false; add() })
                }
            }
            IconButton(onClick = { add() }) { Icon(Icons.Default.Add, tr("إضافة خط","Add line")) }
        }
        TabRow(selectedTabIndex = tab) {
            listOf(tr("الأرقام","Keypad"), tr("السجل","History"), tr("جهات الاتصال","Contacts")).forEachIndexed { i, label ->
                Tab(selected = i == tab, onClick = { tab = i }, text = { Text(label) })
            }
        }
        if (tab != 2 && (failed || choices?.items?.isNotEmpty() == true || choices?.required == true || loading)) {
            val options = listOf(null to tr("إعداد البوابة","Gateway setting"),
                "default" to tr("الافتراضي المعتمد","Authorized default"), "company" to tr("الشركة","Company"),
                "extension" to tr("الامتداد","Extension"), "route" to tr("حسب المسار","By route")) +
                choices?.items.orEmpty().map { it.id to (it.label + " · " + it.number) }
            Box {
                TextButton(onClick={ if(failed) retry++ else opened=true },enabled=!loading) {
                    Text(when {
                        loading -> tr("جارٍ تحميل الهويات","Loading identities")
                        failed -> tr("تعذر تحميل الهويات · إعادة المحاولة","Identities unavailable · Retry")
                        else -> tr("هوية المتصل","Caller ID")+" · "+(options.find { it.first==choice }?.second ?: tr("أعد الاختيار","Reselect"))
                    })
                }
                DropdownMenu(expanded=opened,onDismissRequest={opened=false}) {
                    options.filter { it.first != null || choices?.required != true }.forEach { (key,label) ->
                        DropdownMenuItem(text={Text(label)},onClick={choice=key; opened=false})
                    }
                    DropdownMenuItem(text={Text(tr("تحديث الصلاحيات","Refresh permissions"))},onClick={opened=false;retry++})
                }
            }
        }
        when (tab) {
            0 -> key(me.grant.id) { ExternalDialPad(if (choice != null) choices?.privacy else null, call) }
            1 -> PhoneHistory(model, me, call)
            else -> LineList(model, me, chat, call)
        }
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
internal fun ExternalDialPad(privacy: String? = null, call: StartCall) {
    var value by remember { mutableStateOf("") }
    var rejected by remember { mutableStateOf(false) }
    var privateId by remember { mutableStateOf(privacy == "required") }
    LaunchedEffect(privacy) { if (privacy == "required") privateId = true }
    val requestPrivate = privateId || privacy == "required"
    val conflict = requestPrivate && privacy == "disabled"
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()),
            horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(tr("اكتب الرقم مع مفتاح الدولة لمراجعة البوابة قبل الاتصال","Enter a country code and number to review the gateway"))
            CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                OutlinedTextField(value, { raw ->
                    val next = externalEntry(raw)
                    // A rejected paste must never leave an earlier, dialable destination selected.
                    rejected = next == null
                    value = next.orEmpty()
                }, Modifier.fillMaxWidth(), singleLine = true, isError = rejected, placeholder = { Text("+ …") },
                    trailingIcon = { IconButton({ rejected = false; value = value.dropLast(1) }) {
                        Icon(Icons.Default.Backspace, tr("حذف","Delete"))
                    } }, textStyle = MaterialTheme.typography.headlineSmall)
                if (rejected) Text(tr("تعذّر قراءة الرقم. أدخل وجهة دولية واحدة مع مفتاح الدولة.",
                    "Invalid input. Enter one destination including its country code."), color = MaterialTheme.colorScheme.error)
                val digits = listOf("1","2","3","4","5","6","7","8","9","+","0","⌫")
                val hints = listOf("","ABC","DEF","GHI","JKL","MNO","PQRS","TUV","WXYZ","","+","")
                digits.chunked(3).forEachIndexed { row, keys ->
                    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        keys.forEachIndexed { col, symbol ->
                            Box(Modifier.weight(1f).height(62.dp).background(MaterialTheme.colorScheme.surface, RoundedCornerShape(20.dp))
                                .combinedClickable(onLongClick = {
                                    rejected = false
                                    if (symbol == "⌫") value = ""
                                    if (symbol == "0" && !value.startsWith('+')) value = "+$value"
                                }, onClick = {
                                    rejected = false
                                    when (symbol) {
                                        "⌫" -> value = value.dropLast(1)
                                        "+" -> if (!value.startsWith('+')) value = "+$value"
                                        else -> {
                                            val next = externalEntry(value + symbol)
                                            rejected = next == null
                                            value = next.orEmpty()
                                        }
                                    }
                                }), contentAlignment = Alignment.Center) {
                                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                                    Text(symbol, fontSize = 24.sp, fontWeight = FontWeight.Medium)
                                    val hint = hints[3*row+col]
                                    if (hint.isNotEmpty()) Text(hint, fontSize = 10.sp, letterSpacing = 2.sp, lineHeight = 12.sp)
                                }
                            }
                        }
                    }
                }
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(if (requestPrivate) tr("مفعّل · طلب إخفاء الرقم", "ON · Request caller ID privacy") else tr("متوقف · هوية الاتصال العادية", "OFF · Normal caller ID"), Modifier.weight(1f))
                Switch(requestPrivate, { privateId = it }, modifier = Modifier.testTag("privacy-choice"),
                    enabled = privacy != "required" && (privacy != "disabled" || privateId))
            }
            if (requestPrivate || privacy == "disabled") Text(when {
                conflict -> tr("تغيّر التفويض. أوقف الطلب بنفسك أو اختر هوية أخرى.","Authorization changed. Clear the request or select another identity.")
                privacy == "disabled" -> tr("الخصوصية معطلة لهذه السياسة","Privacy disabled by policy")
                privacy == "required" -> tr("الخصوصية إلزامية. العرض غير مؤكد.","Privacy required. Display unconfirmed.")
                else -> tr("تخضع الخصوصية للوجهة والبوابة. العرض غير مؤكد.","Subject to route and gateway. Display unconfirmed.")
            }, Modifier.testTag("privacy-status"))
            Button(onClick = { call(value, true, false, requestPrivate) }, enabled = validNumber(value, true) && !conflict,
                modifier = Modifier.testTag("review-call").fillMaxWidth().heightIn(min = 52.dp), colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF2167CA), contentColor = Color.White)) {
                Icon(Icons.Default.Call, null)
                Text(tr(" مراجعة الاتصال"," Review call"))
            }
        }
}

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
        when (tab) {
            0 -> key(me) { ExternalDialPad { current -> callControl(model, me, current, onExternal = { tab = 1 }) } }
            1 -> key(me) { PhoneHistory(model, me, callControl(model, me)) }
            else -> key(me) { LineList(model, me, chat, callControl(model, me)) }
        }
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
internal fun ExternalDialPad(control: @Composable (() -> Boolean) -> StartCall) {
    var value by remember { mutableStateOf("") }
    var rejected by remember { mutableStateOf(false) }
    var privateId by remember { mutableStateOf(false) }
    var normalized by remember { mutableStateOf(false) }
    val clipboard = androidx.compose.ui.platform.LocalClipboardManager.current
    var generation by remember { mutableLongStateOf(0L) }
    fun replace(raw: String?) {
        generation++
        val next = raw?.let(::externalEntry)
        normalized = next != null && raw != next
        rejected = next == null
        value = next.orEmpty()
    }
    // Invalidate synchronously, even if two edits restore the same number before recomposition.
    val version = generation
    val start = key(version) { control { version == generation } }
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()),
            horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(tr("اكتب الرقم مع مفتاح الدولة لمراجعة البوابة قبل الاتصال","Enter a country code and number to review the gateway"))
            CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                OutlinedTextField(value, { replace(it) }, Modifier.fillMaxWidth(), singleLine = true,
                    isError = rejected, placeholder = { Text("+ …") },
                    trailingIcon = {
                        Row {
                            IconButton({
                                val text = try { clipboard.getText()?.text } catch (_: SecurityException) { null }
                                replace(text?.takeIf { it.isNotBlank() })
                            }, Modifier.testTag("paste-destination")) {
                                Icon(Icons.Default.ContentPaste, tr("لصق رقم", "Paste number"))
                            }
                            IconButton({ replace(value.dropLast(1)) }) {
                                Icon(Icons.Default.Backspace, tr("حذف","Delete"))
                            }
                        }
                    }, textStyle = MaterialTheme.typography.headlineSmall)
                if (normalized && value.isNotEmpty()) Text(tr("تم تنسيق الرقم. راجع الوجهة أعلاه.", "Number reformatted. Check the destination above."), Modifier.testTag("normalized-number"))
                if (rejected) Text(tr("تعذّر قراءة الرقم. أدخل وجهة دولية واحدة مع مفتاح الدولة.",
                    "Invalid input. Enter one destination including its country code."), color = MaterialTheme.colorScheme.error)
                val digits = listOf("1","2","3","4","5","6","7","8","9","+","0","⌫")
                val hints = listOf("","ABC","DEF","GHI","JKL","MNO","PQRS","TUV","WXYZ","","+","")
                digits.chunked(3).forEachIndexed { row, keys ->
                    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        keys.forEachIndexed { col, symbol ->
                            Box(Modifier.weight(1f).height(62.dp).background(MaterialTheme.colorScheme.surface, RoundedCornerShape(20.dp))
                                .combinedClickable(onLongClick = {
                                    generation++
                                    normalized = false
                                    rejected = false
                                    if (symbol == "⌫") value = ""
                                    if (symbol == "0" && !value.startsWith('+')) value = "+$value"
                                }, onClick = {
                                    generation++
                                    normalized = false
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
                Text(if (privateId) tr("مفعّل · طلب إخفاء الرقم", "ON · Request caller ID privacy") else tr("متوقف · هوية الاتصال العادية", "OFF · Normal caller ID"), Modifier.weight(1f))
                Switch(privateId, { generation++; privateId = it })
            }
            Button(onClick = { start(value, true, false, privateId) }, enabled = validNumber(value, true),
                modifier = Modifier.testTag("review-call").fillMaxWidth().heightIn(min = 52.dp), colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF2167CA), contentColor = Color.White)) {
                Icon(Icons.Default.Call, null)
                Text(tr(" مراجعة الاتصال"," Review call"))
            }
        }
}

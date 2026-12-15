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
    var external by remember { mutableStateOf(false) }
    var menu by remember { mutableStateOf(false) }
    val call = callControl(model, me)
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
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            listOf(tr("اتصال داخلي","Internal"),tr("اتصال خارجي","External")).forEachIndexed { i, title ->
                val tone = if (i == 0) Color(0xFF078375) else Color(0xFF2167CA)
                val selected = external == (i == 1)
                Button({
                    if (!selected) { external = !external }
                }, Modifier.weight(1f), colors = ButtonDefaults.buttonColors(
                    containerColor = if (selected) tone else MaterialTheme.colorScheme.surfaceVariant,
                    contentColor = if (selected) Color.White else MaterialTheme.colorScheme.onSurfaceVariant)) { Text(title) }
            }
        }
        if (!external) {
            LineList(model, me, chat, call)
        } else ExternalDialPad(call)
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
internal fun ExternalDialPad(call: StartCall) {
    var value by remember { mutableStateOf("") }
    var rejected by remember { mutableStateOf(false) }
    var privateId by remember { mutableStateOf(false) }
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
                Text(if (privateId) tr("مفعّل · طلب إخفاء الرقم", "ON · Request caller ID privacy") else tr("متوقف · هوية الاتصال العادية", "OFF · Normal caller ID"), Modifier.weight(1f))
                Switch(privateId, { privateId = it })
            }
            Button(onClick = { call(value, true, false, privateId) }, enabled = validNumber(value, true),
                modifier = Modifier.testTag("review-call").fillMaxWidth().heightIn(min = 52.dp), colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF2167CA), contentColor = Color.White)) {
                Icon(Icons.Default.Call, null)
                Text(tr(" مراجعة الاتصال"," Review call"))
            }
        }
}

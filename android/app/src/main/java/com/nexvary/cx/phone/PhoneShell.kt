package com.nexvary.cx.phone

import android.content.Context
import com.nexvary.cx.R
import androidx.compose.ui.res.painterResource
import androidx.compose.runtime.saveable.rememberSaveableStateHolder
import android.content.Intent
import android.content.res.Configuration
import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.*
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.*
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import com.nexvary.cx.ui.Route
import com.nexvary.cx.ui.theme.PhoneTheme
import com.nexvary.cx.ui.dialer.DialerScreen
import com.nexvary.cx.ui.call.ActiveCallScreen
import kotlinx.coroutines.delay
import java.util.Locale

val Arabic = staticCompositionLocalOf { true }
@Composable fun tr(ar: String, en: String) = if (Arabic.current) ar else en

@Composable
fun CxRoot(content: @Composable (PhoneModel, Int, (Int) -> Unit, String, (String) -> Unit) -> Unit) {
    val model: PhoneModel = hiltViewModel()
    val ctx = LocalContext.current
    val prefs = remember { ctx.getSharedPreferences("appearance", Context.MODE_PRIVATE) }
    var theme by remember { mutableIntStateOf(prefs.getInt("mode", 0)) }
    var lang by remember { mutableStateOf(prefs.getString("language", "ar") ?: "ar") }
    val base = LocalConfiguration.current
    val config = remember(base, lang) { Configuration(base).apply { setLocale(Locale.forLanguageTag(lang)) } }
    val localized = remember(config) { object : android.content.ContextWrapper(ctx) {
        private val translated = ctx.createConfigurationContext(config)
        override fun getResources() = translated.resources
    } }
    val account = model.active
    val owner = LocalLifecycleOwner.current
    LaunchedEffect(account, owner) {
        if (account != null) owner.lifecycle.repeatOnLifecycle(Lifecycle.State.STARTED) {
            while (true) { model.refresh(account); delay(20000) }
        }
    }
    val sip by model.sip.collectAsState()
    CompositionLocalProvider(
        LocalContext provides localized, LocalConfiguration provides config, Arabic provides (lang == "ar"),
        LocalLayoutDirection provides if (lang == "ar") LayoutDirection.Rtl else LayoutDirection.Ltr
    ) {
        PhoneTheme(theme) {
            Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
                val screens = rememberSaveableStateHolder()
                sip.setupFailure?.takeUnless { sip.inCall }?.let { failure ->
                    AlertDialog(
                        onDismissRequest = model.engine::dismissSetupFailure,
                        text = { Text(sipFailure(failure.code, failure.previewId, Arabic.current, failure.privateCall)) },
                        confirmButton = { TextButton(onClick = model.engine::dismissSetupFailure) { Text(tr("إغلاق", "Close")) } }
                    )
                }
                // Use the activity window so the call receives the actual system bar insets.
                if (sip.inCall) {
                    ActiveCallScreen(model)
                } else screens.SaveableStateProvider("phone-navigation") {
                    content(model, theme, { theme = it; prefs.edit().putInt("mode", it).apply() },
                        lang, { lang = it; prefs.edit().putString("language", it).apply() })
                }
            }
        }
    }
}

@Composable
fun Tile(icon: ImageVector, tone: Color, title: String, hint: String = "", action: () -> Unit) {
    Surface(onClick = action, modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp)) {
        Row(Modifier.padding(15.dp), verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(13.dp)) {
            Surface(shape = RoundedCornerShape(14.dp), color = tone.copy(alpha = .14f)) {
                Icon(icon, null, Modifier.padding(10.dp).size(24.dp), tint = tone)
            }
            Column(Modifier.weight(1f)) {
                Text(title, fontWeight = FontWeight.SemiBold)
                if (hint.isNotBlank()) Text(hint, style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Icon(if (Arabic.current) Icons.Default.ChevronLeft else Icons.Default.ChevronRight, null)
        }
    }
}

@Composable
fun Page(title: String, block: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(18.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Text(title, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.headlineSmall)
        block()
    }
}

private val tones = listOf(0xFF168782,0xFF277BDC,0xFF9260DA,0xFFDC742C,0xFF138DAD,0xFFCC517A).map { Color(it) }

@Composable
fun PhoneShell(model: PhoneModel, mode: Int, theme: (Int) -> Unit, lang: String, language: (String) -> Unit,
    open: (Route) -> Unit) {
    val me = model.active
    val sip by model.sip.collectAsState()
    val admin by model.admin.credentials.collectAsState()
    val ctx = LocalContext.current
    var page by rememberSaveable { mutableIntStateOf(0) }
    var login by remember { mutableStateOf(false) }
    var peer by remember(me) { mutableStateOf<Line?>(null) }
    var about by rememberSaveable { mutableStateOf(false) }
    var linkError by remember { mutableStateOf(false) }
    fun link(url: String) {
        linkError = runCatching {
            if (url.startsWith("mailto:")) ctx.startActivity(Intent(Intent.ACTION_SENDTO, Uri.parse(url)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            else CustomTabsIntent.Builder().build().also { it.intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK) }.launchUrl(ctx, Uri.parse(url))
        }.isFailure
    }
    val labels = listOf(tr("الرئيسية","Home"),tr("الاتصال","Calls"),tr("الدردشة","Chat"),"SMS",tr("الفاكس","Fax"),tr("الضبط","Settings"))
    val artwork = listOf(R.drawable.cx_dashboard, R.drawable.cx_telephony, R.drawable.cx_messages,
        R.drawable.cx_email, 0, R.drawable.cx_settings)
    BackHandler(page != 0 || about || login) {
        when { login -> login = false; peer != null -> peer = null; about -> about = false; else -> page = 0 }
    }
    Scaffold(modifier = Modifier.imePadding(), bottomBar = {
        NavigationBar(containerColor = MaterialTheme.colorScheme.surface) {
            labels.forEachIndexed { i, label ->
                NavigationBarItem(selected = page == i, onClick = {
                    page = i; peer = null; about = false; login = false; linkError = false
                }, icon = {
                    if (artwork[i] == 0) Icon(Icons.Default.Print, label, tint = tones[i])
                    else Image(painterResource(artwork[i]), label, Modifier.size(27.dp))
                },
                    label = { Text(label, fontSize = 10.sp, maxLines = 1) },
                    colors = NavigationBarItemDefaults.colors(indicatorColor = tones[i].copy(alpha = .17f)))
            }
        }
    }) { inset ->
        Column(Modifier.fillMaxSize().padding(inset)) {
            if (linkError) Text(tr("تعذر فتح الرابط","Could not open link"), color = MaterialTheme.colorScheme.error)
            when {
                login || (me == null && page in 0..2) -> Page(tr("مرحبًا بك","Welcome")) {
                    AccountHeader(null, false, null)
                    LoginForm(model) { login = false; page = 0 }
                    TextButton(onClick = { page = 5; login = false }) { Text(tr("الضبط والاقتران","Settings and pairing")) }
                }
                page == 0 -> Page(labels[0]) {
                    AccountHeader(me, sip.registered, model.reachable)
                    if (android.os.Build.VERSION.SDK_INT >= 33) {
                        var allowed by remember { mutableStateOf(ctx.checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS) ==
                            android.content.pm.PackageManager.PERMISSION_GRANTED) }
                        val ask = androidx.activity.compose.rememberLauncherForActivityResult(
                            androidx.activity.result.contract.ActivityResultContracts.RequestPermission()) { allowed = it }
                        if (!allowed) TextButton(onClick = { ask.launch(android.Manifest.permission.POST_NOTIFICATIONS) }) {
                            Text(androidx.compose.ui.res.stringResource(R.string.sip_notifications))
                        }
                    }
                    Tile(Icons.Default.Dns, tones[0], tr("حالة الخادم","Server status"),
                        when (model.reachable) {
                            true -> tr("متاح","Available")
                            false -> tr("تعذر الاتصال","Unreachable")
                            null -> tr("جارٍ التحقق","Checking")
                        }) { open(Route.Server) }
                    Tile(Icons.Default.People, tones[1], tr("دليل الامتدادات","Directory"),
                        tr("متصل الآن","Online") + " · " + if (model.lines.any { it.online != null }) model.lines.count { it.online == true }.toString() else "—") { page = 1 }
                    Tile(Icons.Default.Forum, tones[2], tr("محادثة جديدة","New conversation")) { page = 2 }
                    Tile(Icons.Default.Business, tones[3], tr("عن المطور","About the developer")) { page = 5; about = true }
                }
                page == 1 && me != null -> key(me) { DialerScreen(model, me, { login = true }) { peer = it; page = 2 } }
                page == 2 && me != null -> key(me, peer?.id) {
                    val contact = peer
                    if (contact == null) DirectoryPage(model, me) { peer = it }
                    else Conversation(model, me, contact) { peer = null }
                }
                page == 3 -> Page(tr("الرسائل القصيرة","Text messages")) {
                    if (admin != null) Tile(Icons.Default.Sms, tones[3], tr("صندوق الرسائل والإرسال","Inbox and compose"),
                        tr("يتطلب صلاحية الرسائل","Messaging permission required")) { open(Route.SmsInbox) }
                    Tile(Icons.Default.Link, tones[0], tr("اقتران الرسائل","Pair messaging access")) { open(Route.Server) }
                }
                page == 4 -> Page(labels[4]) {
                    Text(tr("تفتح خدمة الفاكس في جلسة ويب آمنة بصلاحيات حسابك.", "Fax opens in a separate, authenticated web session."))
                    Tile(Icons.Default.Inbox, tones[4], tr("الوارد","Inbox"), tr("قراءة وتنزيل المستندات","Read and download documents")) { link("$HOME/pbx/fax") }
                    Tile(Icons.Default.UploadFile, tones[1], tr("إرسال فاكس","Send fax"), tr("تصوير المستند أو اختيار PDF ومتابعة التسليم","Scan or upload a PDF and track delivery")) { link("$HOME/pbx/fax/outbox") }
                }
                about -> Page(tr("عن المطور","About the developer")) {
                    Text("NEXVARY Inc.", style = MaterialTheme.typography.headlineMedium)
                    Tile(Icons.Default.Language, tones[0], "nexvary.com") { link("https://nexvary.com") }
                    Tile(Icons.Default.Email, tones[1], "cx@nexvary.com") { link("mailto:cx@nexvary.com") }
                    Tile(Icons.Default.Code, tones[2], "GitHub") { link("https://github.com/nexvary/NEXVARY-CX-Cloud") }
                    Tile(Icons.Default.Public, tones[1], "Facebook") { link("https://www.facebook.com/share/14p9krEn5ij/") }
                    Tile(Icons.Default.PlayCircle, Color(0xFFE14345), "YouTube") { link("https://www.youtube.com/@NexvaryInc") }
                    Tile(Icons.Default.AlternateEmail, tones[4], "X · @Nexvary") { link("https://x.com/Nexvary") }
                    TextButton(onClick = { about = false }) { Text(tr("رجوع","Back")) }
                }
                else -> Page(labels[5]) {
                    Tile(Icons.Default.QrCode, tones[0], tr("اقتران الإدارة والخدمات","Administration and pairing")) { open(Route.Server) }
                    Choice(tr("اللغة","Language"), listOf("العربية","English"), if (lang=="ar") 0 else 1) { language(if (it==0) "ar" else "en") }
                    Choice(tr("المظهر","Appearance"), listOf(tr("تلقائي","System"),tr("فاتح","Light"),tr("داكن","Dark")), mode, theme)
                    Tile(Icons.Default.PersonAdd, tones[1], tr("إضافة امتداد","Add extension")) { login = true }
                    model.accounts.forEach { line ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(line.number + " · " + line.grant.name, Modifier.weight(1f))
                            TextButton(onClick = { model.remove(line) }) { Text(tr("تسجيل الخروج","Sign out")) }
                        }
                    }
                    Tile(Icons.Default.Business, tones[2], tr("عن المطور","About the developer")) { about = true }
                }
            }
        }
    }
}

@Composable
private fun Choice(label: String, values: List<String>, current: Int, change: (Int) -> Unit) {
    Text(label, fontWeight = FontWeight.Bold)
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        values.forEachIndexed { i, name -> FilterChip(current == i, { change(i) }, { Text(name) }) }
    }
}

@Composable
private fun AccountHeader(me: Account?, registered: Boolean, online: Boolean?) {
    Row(Modifier.fillMaxWidth().background(Brush.linearGradient(listOf(Color(0xFF152B52), Color(0xFF006966))),
        RoundedCornerShape(25.dp)).padding(22.dp), verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(14.dp)) {
        Surface(color = Color.White.copy(.15f), shape = CircleShape) {
            Box(Modifier.size(54.dp), contentAlignment = Alignment.Center) {
                Text(me?.grant?.name?.firstOrNull()?.toString() ?: "N", color = Color.White, fontSize = 24.sp, fontWeight = FontWeight.Bold)
            }
        }
        Column {
            Text(me?.grant?.name?.ifBlank { "NEXVARY CX" } ?: "NEXVARY CX", color = Color.White, fontSize = 19.sp, fontWeight = FontWeight.Bold)
            if (me != null) Text(me.number + "  ·  SIP  " + when {
                registered -> tr("متصل","Online")
                online == null -> tr("جارٍ الاتصال","Connecting")
                else -> tr("غير متصل","Offline")
            }, color = if (registered) Color(0xFF89FFD3) else if (online == null) Color(0xFFFFDC91) else Color(0xFFFFAEAE))
        }
    }
}

@Composable
private fun LoginForm(model: PhoneModel, done: () -> Unit) {
    var number by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    OutlinedTextField(number, { number = normalizeNumber(it).filter { c -> c in '0'..'9' }.take(20) },
        Modifier.fillMaxWidth(), label = { Text(tr("اسم المستخدم (رقم الامتداد)","Username (extension)")) },
        singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
    OutlinedTextField(password, { password = it }, Modifier.fillMaxWidth(), label = { Text(tr("كلمة مرور الامتداد SIP","Extension SIP password")) },
        singleLine = true, visualTransformation = PasswordVisualTransformation(), keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password))
    model.loginFailure?.let { failure ->
        val message = when (failure) {
            LineFailure.AUTH -> tr("تحقق من رقم الامتداد وكلمة مرور SIP وتفعيل الخط. لا تستخدم كلمة مرور لوحة الإدارة.", "Check the active extension and its SIP password, not your admin password.")
            LineFailure.CONFIG -> tr("راجع تفعيل خدمة الهاتف واختيار المؤسسة في صفحة ربط الهاتف على الخادم.", "Check phone service and organization settings on the server pairing page.")
            LineFailure.DISABLED -> tr("الخادم لا يسمح بتسجيل خطوط الهاتف المحلية. راجع وضع المقسم.", "Local phone sign-in is unavailable. Check PBX mode.")
            LineFailure.LIMIT -> tr("محاولات كثيرة. انتظر خمس دقائق قبل المحاولة.", "Too many attempts. Wait five minutes.")
            LineFailure.NETWORK -> tr("تعذر الاتصال بخادم الهاتف. تحقق من الشبكة.", "Cannot reach the phone service. Check your connection.")
            LineFailure.TLS -> tr("تعذر التحقق من الاتصال الآمن بالخادم.", "Could not establish a secure connection.")
            LineFailure.SERVICE -> tr("خدمة الهاتف غير متاحة مؤقتًا.", "Phone service is temporarily unavailable.")
            LineFailure.CLIENT -> tr("تعذر قراءة بيانات الخط أو حفظها بأمان على الجهاز.", "Could not read or securely save the line.")
        }
        Text(message, color = MaterialTheme.colorScheme.error)
    }
    Text(tr("يُحفظ هذا الخط على الجهاز لمدة 30 يومًا. يمكنك إزالته من الضبط.", "This line is remembered for 30 days. Remove it in Settings."))
    Button({ model.login(number, password, done) }, Modifier.fillMaxWidth().height(52.dp),
        enabled = !model.loading && number.isNotBlank() && password.isNotEmpty()) {
        Text(if (model.loading) tr("جارٍ التحقق…","Checking…") else tr("تسجيل الدخول","Sign in"))
    }
}

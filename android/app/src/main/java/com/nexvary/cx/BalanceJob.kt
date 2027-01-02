package com.nexvary.cx

import android.Manifest
import android.app.*
import android.app.job.*
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.PersistableBundle
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.core.app.NotificationCompat
import com.nexvary.cx.data.*
import dagger.hilt.android.AndroidEntryPoint
import kotlinx.coroutines.*
import javax.inject.Inject

private const val CHANNEL = "prepaid_balance"
private const val EPISODE = "delivered_generation"
private const val JOB = 18183
private val decimal = Regex("[0-9]{1,9}([.][0-9]{1,6})?")

internal fun lowBalance(info: MobileBillingDetail, id: String, currency: String, threshold: String): Boolean {
    val account = info.account
    if (account.id != id || !account.enabled || account.type != "prepaid" || account.currency != currency ||
        info.reconciliation.status == "mismatch" || !decimal.matches(threshold)) return false
    val held = info.budget.reserved?.takeIf(decimal::matches)?.toBigDecimal() ?: return false
    val balance = account.balance.toBigDecimalOrNull() ?: return false
    return balance - held <= threshold.toBigDecimal()
}

internal suspend fun verifyLowBalance(id: String, currency: String, threshold: String,
    authorized: () -> Boolean, fetch: suspend () -> MobileBillingDetail): Boolean {
    repeat(2) {
        if (!authorized() || !lowBalance(fetch(), id, currency, threshold)) return false
    }
    currentCoroutineContext().ensureActive()
    return authorized()
}

internal fun Context.clearBalanceAlert() {
    getSystemService(JobScheduler::class.java).cancel(JOB)
    getSystemService(NotificationManager::class.java).cancel(JOB)
}

private fun Context.canNotify() = (Build.VERSION.SDK_INT < 33 ||
    checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED) &&
    getSystemService(NotificationManager::class.java).areNotificationsEnabled()

@Composable
internal fun BalanceAlert(account: MobileBillingAccount) {
    val context = LocalContext.current
    val scheduler = context.getSystemService(JobScheduler::class.java)
    var saved by remember(account.id) { mutableStateOf(scheduler.getPendingJob(JOB)?.extras) }
    val active = saved?.getString("id") == account.id && saved?.getString("currency") == account.currency
    var threshold by remember(account.id) { mutableStateOf(if (active) saved?.getString("threshold").orEmpty() else "") }
    var failed by remember { mutableStateOf(false) }
    fun enable() {
        if (!context.canNotify() || !decimal.matches(threshold)) { failed = true; return }
        val extras = PersistableBundle().apply {
            putString("id", account.id)
            putString("currency", account.currency)
            putString("threshold", threshold)
            putString("generation", java.util.UUID.randomUUID().toString())
        }
        val job = JobInfo.Builder(JOB, ComponentName(context, BalanceJob::class.java))
            .setExtras(extras).setPersisted(true).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
            .setPeriodic(15 * 60 * 1000L).build()
        failed = scheduler.schedule(job) != JobScheduler.RESULT_SUCCESS
        if (!failed) {
            context.getSystemService(NotificationManager::class.java).cancel(JOB)
            saved = extras
        }
    }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {
        if (it) enable() else failed = true
    }
    OutlinedTextField(value = threshold, onValueChange = { if (it.length <= 16) threshold = it },
        enabled = !active, singleLine = true, label = { Text(stringResource(R.string.balance_threshold, account.currency)) })
    TextButton(enabled = active || decimal.matches(threshold), onClick = {
        if (active) {
            context.clearBalanceAlert()
            saved = null
            failed = false
        } else if (Build.VERSION.SDK_INT >= 33 && !context.canNotify()) {
            permission.launch(Manifest.permission.POST_NOTIFICATIONS)
        } else enable()
    }) {
        Text(stringResource(if (active) R.string.balance_disable else if (saved != null) R.string.balance_replace else R.string.balance_enable))
    }
    if (failed) Text(stringResource(R.string.balance_denied))
}

// A personal net-balance threshold may fire without a server cash-balance event.
// A rejected or lost request must never fall through to personal delivery.
internal suspend fun deliverVerifiedBalance(
    api: BalanceDeliveryApi, id: String, eligible: () -> Boolean,
    recheck: suspend () -> Boolean, post: (String?) -> Boolean,
) {
    if (!eligible()) return
    val lease = api.claim(id).lease
    if (!eligible()) return
    val offer = lease?.let {
        check(java.util.UUID.fromString(it).toString() == it)
        api.receive(id, it).also { receipt ->
            check(receipt.kind == "low_balance" && java.util.UUID.fromString(receipt.event).toString() == receipt.event)
        }
    }
    if (!eligible() || !recheck() || !eligible()) return
    val delivered = post(offer?.event)
    if (lease != null && eligible()) {
        val receipt = AlertResult(if (delivered) "acknowledged" else "failed")
        check(api.result(id, lease, receipt) == receipt)
    }
}

@AndroidEntryPoint
class BalanceJob : JobService() {
    @Inject lateinit var credentials: CredentialRepository
    @Inject lateinit var api: BillingApiService
    @Inject lateinit var delivery: BalanceDeliveryApi
    private var work: Job? = null

    override fun onStartJob(params: JobParameters): Boolean {
        val manager = getSystemService(NotificationManager::class.java)
        val scheduler = getSystemService(JobScheduler::class.java)
        val grant = credentials.credentials.value
        val config = params.extras
        val id = config.getString("id") ?: return false
        val generation = config.getString("generation") ?: return false
        fun current() = scheduler.getPendingJob(JOB)?.extras?.getString("generation") == generation
        fun eligible() = current() && grant != null && grant == credentials.credentials.value &&
            grant.deviceToken.isNotBlank() && grant.serverUrl.startsWith("https://") && canNotify()
        val alerts = getSharedPreferences(CHANNEL, Context.MODE_PRIVATE)
        work?.cancel()
        work = CoroutineScope(Dispatchers.Main).launch {
            var retry = false
            try {
                val low = verifyLowBalance(id, config.getString("currency").orEmpty(),
                    config.getString("threshold").orEmpty(), ::eligible) { api.account(id) }
                if (!current()) return@launch
                if (!low) {
                    if (eligible()) alerts.edit().remove(EPISODE).apply()
                    manager.cancel(JOB)
                    return@launch
                }
                // Keep the episode across process restarts and notification dismissal.
                // A new subscription always receives a fresh random generation.
                deliverVerifiedBalance(delivery, id, ::eligible, {
                    lowBalance(api.account(id), id, config.getString("currency").orEmpty(),
                        config.getString("threshold").orEmpty())
                }) { event ->
                    val already = alerts.getString(EPISODE, null) == generation ||
                        (event != null && alerts.getString("event", null) == event)
                    val sent = already || notifyLowBalanceOnce(generation, ::eligible)
                    if (sent && event != null) alerts.edit().putString("event", event)
                        .putString(EPISODE, generation).apply()
                    sent
                }
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (_: java.io.IOException) {
                retry = eligible()
                if (current()) manager.cancel(JOB)
            } catch (_: Exception) {
                if (current()) manager.cancel(JOB)
            } finally {
                if (isActive) jobFinished(params, retry)
            }
        }
        return true
    }

    override fun onStopJob(params: JobParameters): Boolean {
        work?.cancel()
        return true
    }
}

internal fun Context.notifyLowBalanceOnce(generation: String, eligible: () -> Boolean): Boolean {
    val alerts = getSharedPreferences(CHANNEL, Context.MODE_PRIVATE)
    if (alerts.getString(EPISODE, null) == generation || !deliverBalanceAlert(eligible)) return false
    alerts.edit().putString(EPISODE, generation).apply()
    return true
}

internal fun Context.deliverBalanceAlert(eligible: () -> Boolean): Boolean {
    val manager = getSystemService(NotificationManager::class.java)
    val title = getString(R.string.balance_low)
    manager.createNotificationChannel(NotificationChannel(CHANNEL, title, NotificationManager.IMPORTANCE_DEFAULT))
    val open = PendingIntent.getActivity(this, JOB, Intent(this, MainActivity::class.java),
        PendingIntent.FLAG_IMMUTABLE)
    if (!eligible() || manager.getNotificationChannel(CHANNEL)?.importance == NotificationManager.IMPORTANCE_NONE) return false
    manager.notify(JOB, NotificationCompat.Builder(this, CHANNEL)
        .setSmallIcon(android.R.drawable.ic_dialog_info).setContentTitle(title)
        .setVisibility(NotificationCompat.VISIBILITY_SECRET).setOnlyAlertOnce(true)
        .setTimeoutAfter(15 * 60 * 1000L).setContentIntent(open).setAutoCancel(true).build())
    return true
}

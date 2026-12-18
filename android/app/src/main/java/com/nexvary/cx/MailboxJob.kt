package com.nexvary.cx

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.job.*
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.*
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.core.app.NotificationCompat
import com.nexvary.cx.data.CredentialRepository
import com.nexvary.cx.data.VoicemailApiService
import dagger.hilt.android.AndroidEntryPoint
import kotlinx.coroutines.*
import okhttp3.OkHttpClient
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import retrofit2.Retrofit
import javax.inject.Inject

private const val ID = 16120
private const val CHANNEL = "mailbox_unread"

private fun Context.allowed() = Build.VERSION.SDK_INT < 33 ||
    checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED

@Composable
fun MailboxAlerts() {
    val context = LocalContext.current
    val scheduler = context.getSystemService(JobScheduler::class.java)
    var active by remember { mutableStateOf(scheduler.getPendingJob(ID) != null) }
    fun enable() {
        val job = JobInfo.Builder(ID, ComponentName(context, MailboxJob::class.java))
            .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setPersisted(true)
            .setPeriodic(15 * 60 * 1000L).build()
        active = scheduler.schedule(job) == JobScheduler.RESULT_SUCCESS
    }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {
        if (it) enable()
    }
    TextButton(onClick = {
        if (active) {
            scheduler.cancel(ID)
            context.getSystemService(NotificationManager::class.java).cancel(ID)
            active = false
        } else if (context.allowed()) enable()
        else permission.launch(Manifest.permission.POST_NOTIFICATIONS)
    }) {
        Text(stringResource(if (active) R.string.vm_disable_alerts else R.string.vm_enable_alerts))
    }
}

@AndroidEntryPoint
class MailboxJob : JobService() {
    @Inject lateinit var credentials: CredentialRepository
    @Inject lateinit var retrofit: Retrofit
    @Inject lateinit var client: OkHttpClient
    private var work: Job? = null

    override fun onStartJob(params: JobParameters): Boolean {
        val manager = getSystemService(NotificationManager::class.java)
        val account = credentials.credentials.value
        val server = account?.serverUrl?.toHttpUrlOrNull()
        if (account?.deviceToken.isNullOrBlank() || server == null || !server.isHttps || !allowed()) {
            manager.cancel(ID)
            return false
        }
        work = CoroutineScope(Dispatchers.Main).launch {
            try {
                val restricted = client.newBuilder().followRedirects(false).followSslRedirects(false)
                    .addInterceptor { chain ->
                        val url = chain.request().url
                        if (credentials.credentials.value != account || !url.isHttps ||
                            url.host != server.host || url.port != server.port) throw java.io.IOException()
                        chain.proceed(chain.request())
                    }.build()
                val api = retrofit.newBuilder().client(restricted).build().create(VoicemailApiService::class.java)
                var unread = false
                var page = 1
                while (page <= 20) {
                    val result = api.mailboxes(page)
                    if (result.unavailable) return@launch
                    unread = result.mailboxes.data.any { it.enabled && (it.unreadCount ?: 0) > 0 }
                    if (unread || page >= result.mailboxes.lastPage) break
                    page++
                }
                if (credentials.credentials.value != account || !unread || !allowed()) {
                    manager.cancel(ID)
                } else {
                    val title = getString(R.string.vm_unread_alert)
                    manager.createNotificationChannel(NotificationChannel(CHANNEL, title, NotificationManager.IMPORTANCE_DEFAULT))
                    val open = PendingIntent.getActivity(this@MailboxJob, ID,
                        Intent(this@MailboxJob, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
                    manager.notify(ID, NotificationCompat.Builder(this@MailboxJob, CHANNEL)
                        .setSmallIcon(android.R.drawable.sym_action_email).setContentTitle(title)
                        .setVisibility(NotificationCompat.VISIBILITY_PRIVATE).setOnlyAlertOnce(true)
                        .setAutoCancel(true).setContentIntent(open).build())
                }
            } catch (e: CancellationException) {
                throw e
            } catch (e: retrofit2.HttpException) {
                if (e.code() == 401 || e.code() == 403) manager.cancel(ID)
            } catch (_: java.io.IOException) {
                // The next scheduled poll handles temporary network loss.
            } catch (_: kotlinx.serialization.SerializationException) {
                manager.cancel(ID)
            } finally {
                if (isActive) jobFinished(params, false)
            }
        }
        return true
    }

    override fun onStopJob(params: JobParameters): Boolean {
        work?.cancel()
        return false
    }
}

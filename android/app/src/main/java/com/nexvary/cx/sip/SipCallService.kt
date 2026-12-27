package com.nexvary.cx.sip

import android.content.Context
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import com.nexvary.cx.MainActivity
import com.nexvary.cx.R

@dagger.hilt.android.AndroidEntryPoint
class SipCallService : Service() {
    @javax.inject.Inject lateinit var engine: SipEngine

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        when (intent?.action) {
            ACTION_STOP -> { stopForeground(STOP_FOREGROUND_REMOVE); stopSelf(); return START_NOT_STICKY }
            ACTION_HANGUP -> {
                val state = engine.state.value
                if (state.callToken == null || intent.data?.lastPathSegment != state.callToken) {
                    if (!state.inCall) stopSelf(startId)
                    return START_NOT_STICKY
                }
                engine.hangUp()
                stopForeground(STOP_FOREGROUND_REMOVE)
                stopSelf()
                return START_NOT_STICKY
            }
        }
        if (!engine.state.value.inCall) {
            stopSelf(startId)
            return START_NOT_STICKY
        }
        createNotificationChannel()
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                startForeground(NOTIFICATION_ID, buildNotification(), ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE)
            } else startForeground(NOTIFICATION_ID, buildNotification())
        } catch (_: SecurityException) {
            stopSelf(startId)
        }
        return START_NOT_STICKY
    }

    private fun buildNotification() = NotificationCompat.Builder(this, CHANNEL_ID)
        .setSmallIcon(android.R.drawable.ic_menu_call)
        .setContentTitle(getString(R.string.notification_title))
        .setContentText(getString(R.string.channel_description))
        .setOnlyAlertOnce(true)
        .setOngoing(true)
        .setPriority(NotificationCompat.PRIORITY_MAX)
        .setCategory(NotificationCompat.CATEGORY_CALL)
        .setContentIntent(openAppIntent())
        .addAction(android.R.drawable.ic_delete, getString(R.string.action_hangup), hangupIntent())
        .build()

    private fun openAppIntent(): PendingIntent {
        val intent = Intent(this, MainActivity::class.java)
        return PendingIntent.getActivity(this, 0, intent, PendingIntent.FLAG_IMMUTABLE)
    }

    private fun hangupIntent(): PendingIntent {
        val intent = Intent(this, SipCallService::class.java).setAction(ACTION_HANGUP)
            .setData(android.net.Uri.parse("nexvary:/" + engine.state.value.callToken))
        return PendingIntent.getService(this, 1, intent, PendingIntent.FLAG_IMMUTABLE)
    }

    private fun createNotificationChannel() {
        val channel = NotificationChannel(
            CHANNEL_ID,
            getString(R.string.channel_name),
            NotificationManager.IMPORTANCE_HIGH,
        ).apply { description = getString(R.string.channel_description) }
        getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
    }

    companion object {
        private const val RINGING = 1002
        fun dismissIncoming(context: Context) = context.getSystemService(NotificationManager::class.java).cancel(RINGING)

        fun ring(context: Context) {
            if (Build.VERSION.SDK_INT >= 33 && context.checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS)
                != android.content.pm.PackageManager.PERMISSION_GRANTED) return
            val manager = context.getSystemService(NotificationManager::class.java)
            val title = context.getString(R.string.sip_incoming)
            manager.createNotificationChannel(NotificationChannel("sip_ring", title, NotificationManager.IMPORTANCE_HIGH))
            val open = PendingIntent.getActivity(context, RINGING, Intent(context, MainActivity::class.java)
                .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP), PendingIntent.FLAG_IMMUTABLE)
            try {
                manager.notify(RINGING, NotificationCompat.Builder(context, "sip_ring")
                    .setSmallIcon(android.R.drawable.ic_menu_call).setContentTitle(title)
                    .setPriority(NotificationCompat.PRIORITY_HIGH).setCategory(NotificationCompat.CATEGORY_CALL)
                    .setContentIntent(open).setVisibility(NotificationCompat.VISIBILITY_PRIVATE)
                    .setTimeoutAfter(90000L).setOnlyAlertOnce(true).build())
            } catch (_: SecurityException) {
                // Notification permission may change between check and delivery.
            }
        }

        const val CHANNEL_ID = "nexvary_calls"
        const val NOTIFICATION_ID = 1001
        const val ACTION_START = "com.nexvary.cx.action.START_CALL"
        const val ACTION_STOP = "com.nexvary.cx.action.STOP_CALL"
        const val ACTION_HANGUP = "com.nexvary.cx.action.HANGUP"
    }
}

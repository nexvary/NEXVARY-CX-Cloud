package com.nexvary.cx

import android.app.Notification
import android.app.NotificationManager
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.sip.SipCallService
import org.junit.Test

class NotificationDeviceTest {
    @Test fun revokedDeliveryIsSuppressedAndRingingCanBeDismissed() {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        if (android.os.Build.VERSION.SDK_INT >= 33) {
            InstrumentationRegistry.getInstrumentation().uiAutomation.grantRuntimePermission(
                context.packageName, android.Manifest.permission.POST_NOTIFICATIONS,
            )
        }
        val manager = context.getSystemService(NotificationManager::class.java)
        fun await(channel: String, present: Boolean): Notification? {
            repeat(100) {
                val notification = manager.activeNotifications.firstOrNull { it.notification.channelId == channel }?.notification
                if ((notification != null) == present) return notification
                Thread.sleep(50)
            }
            error("Unexpected notification state for $channel")
        }
        try {
            val generation = java.util.UUID.randomUUID().toString()
            check(!context.notifyLowBalanceOnce(generation) { false })
            await("prepaid_balance", false)
            check(context.notifyLowBalanceOnce(generation) { true })
            check(await("prepaid_balance", true)?.visibility == Notification.VISIBILITY_SECRET)
            context.clearBalanceAlert()
            await("prepaid_balance", false)
            check(!context.notifyLowBalanceOnce(generation) { true })
            check(context.notifyLowBalanceOnce(java.util.UUID.randomUUID().toString()) { true })
            context.clearBalanceAlert()
            SipCallService.ring(context)
            check(await("sip_ring", true)?.category == Notification.CATEGORY_CALL)
            SipCallService.dismissIncoming(context)
            await("sip_ring", false)
        } finally {
            context.clearBalanceAlert()
            SipCallService.dismissIncoming(context)
        }
    }
}

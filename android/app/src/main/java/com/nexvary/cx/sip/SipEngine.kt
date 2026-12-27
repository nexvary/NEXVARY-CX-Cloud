package com.nexvary.cx.sip

import kotlinx.coroutines.flow.StateFlow
import com.nexvary.cx.data.SipCredentials

data class SipConfig(
    val serverUrl: String,
    val extension: String,
    val password: String,
    val port: Int = 5061,
    val realm: String? = null,
)

fun SipCredentials.toSipConfig(): SipConfig? {
    if (extension.isBlank() || sipPassword.isEmpty()) return null
    val host = sipHost.ifBlank { runCatching { java.net.URI(serverUrl).host }.getOrNull().orEmpty() }
    if (host.isBlank()) return null
    return SipConfig(host, extension, sipPassword, sipPort)
}

data class SipState(
    val registered: Boolean = false,
    val incoming: Boolean = false,
    val video: Boolean = false,
    val offeredVideo: Boolean = false,
    val extension: String = "",
    val inCall: Boolean = false,
    val callNumber: String = "",
    val durationSeconds: Long = 0L,
    val muted: Boolean = false,
    val speakerOn: Boolean = false,
    val hideMyNumber: Boolean = false,
    val callToken: String? = null,
    val setupFailure: SetupFailure? = null,
)

interface SipEngine {
    val state: StateFlow<SipState>
    fun configure(config: SipConfig)
    /** Clear all accounts and authentication state without touching call state. */
    fun reset()
    fun makeCall(number: String, hideNumber: Boolean = false)
    fun dismissSetupFailure() {}
    fun callPeer(number: String, video: Boolean, privateId: Boolean, line: ReviewedLine? = null) {
        check(!video)
        makeCall(number, privateId)
    }
    fun videoSurface(surface: Any?) {}
    fun accept(video: Boolean) { check(!video); answer() }
    fun digit(value: Char) {}
    fun answer()
    fun hangUp()
    fun mute(muted: Boolean)
    fun setSpeaker(enabled: Boolean)
}

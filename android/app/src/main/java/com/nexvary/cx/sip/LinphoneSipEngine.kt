package com.nexvary.cx.sip

import android.content.Context
import android.content.Intent
import android.net.ConnectivityManager
import android.net.Network
import android.os.Handler
import android.os.Looper
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import org.linphone.core.Account
import org.linphone.core.Call
import org.linphone.core.Core
import org.linphone.core.CoreListenerStub
import org.linphone.core.Factory
import org.linphone.core.GlobalState
import org.linphone.core.LogCollectionState
import org.linphone.core.MediaEncryption
import org.linphone.core.Privacy
import org.linphone.core.RegistrationState
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class LinphoneSipEngine @Inject constructor(
    @ApplicationContext private val context: Context,
) : SipEngine {

    private val _state = MutableStateFlow(SipState())
    override val state: StateFlow<SipState> = _state.asStateFlow()

    private var core: Core? = null
    private var previousOutputId: String? = null
    private var currentCall: Call? = null
    private var pendingReview: ReviewedLine? = null

    private val connectivity = context.getSystemService(ConnectivityManager::class.java)
    private val main = Handler(Looper.getMainLooper())
    private var observer: ConnectivityManager.NetworkCallback? = null

    private var retry: Runnable? = null
    private var failures = 0

    private fun cancelRetry() {
        retry?.let(main::removeCallbacks)
        retry = null
    }

    private fun stopMonitoring() {
        cancelRetry()
        failures = 0
        val previous = observer ?: return
        observer = null
        runCatching { connectivity?.unregisterNetworkCallback(previous) }
    }

    private fun monitorRegistration(c: Core, account: Account) {
        val manager = connectivity ?: return
        val callback = object : ConnectivityManager.NetworkCallback() {
            private var active: Network? = manager.activeNetwork
            private var handover = 0L

            override fun onLost(network: Network) {
                if (observer !== this || active != network || c.defaultAccount != account) return
                active = null
                handover++
                cancelRetry()
                _state.value = _state.value.copy(registered = false)
            }

            override fun onAvailable(network: Network) {
                if (observer !== this || active == network || c.defaultAccount != account) return
                active = network
                // A -> B -> A can otherwise execute two delayed refreshes for A.
                val generation = ++handover
                cancelRetry()
                failures = 0
                _state.value = _state.value.copy(registered = false)
                // Let Linphone migrate its sockets. Refresh registration only, never redial.
                main.postDelayed({
                    if (observer === this && generation == handover && active == network && c.defaultAccount == account &&
                        manager.activeNetwork == network && c.globalState == GlobalState.On) {
                        c.refreshRegisters()
                    }
                }, 750L)
            }
        }
        try {
            manager.registerDefaultNetworkCallback(callback, main)
            observer = callback
        } catch (_: RuntimeException) {
            // Linphone still monitors the transport if Android refuses an additional callback.
        }
    }

    private val coreListener = object : CoreListenerStub() {
        override fun onAudioDeviceChanged(core: Core, audioDevice: org.linphone.core.AudioDevice) {
            val call = currentCall ?: return
            _state.value = _state.value.copy(
                speakerOn = call.outputAudioDevice?.type == org.linphone.core.AudioDevice.Type.Speaker,
            )
        }

        override fun onAccountRegistrationStateChanged(
            core: Core,
            account: Account,
            state: RegistrationState?,
            message: String,
        ) {
            if (core.defaultAccount != account) return
            cancelRetry()
            if (state == RegistrationState.Ok) failures = 0
            if (state == RegistrationState.Failed) {
                registrationDelay(account.errorInfo?.protocolCode ?: 0, failures)?.let { delay ->
                    failures++
                    retry = Runnable {
                        if (core.defaultAccount == account && account.state == RegistrationState.Failed &&
                            connectivity?.activeNetwork != null && core.globalState == GlobalState.On) {
                            account.refreshRegister()
                        }
                    }.also { main.postDelayed(it, delay) }
                }
            }
            _state.value = _state.value.copy(
                registered = state == RegistrationState.Ok,
            )
        }

        override fun onCallStateChanged(core: Core, call: Call, state: Call.State?, message: String) {
            if (currentCall != null && call != currentCall) {
                if (state == Call.State.IncomingReceived) call.decline(org.linphone.core.Reason.Busy)
                return
            }
            when (state) {
                Call.State.Connected, Call.State.StreamsRunning -> {
                    pendingReview = null
                    currentCall = call
                    SipCallService.dismissIncoming(context)
                    _state.value = _state.value.copy(
                        callToken = _state.value.callToken ?: java.util.UUID.randomUUID().toString(),
                        inCall = true, incoming = false, video = call.currentParams.isVideoEnabled,
                        callNumber = call.remoteAddress?.username ?: "",
                    )
                    runCatching { startService() }
                }
                Call.State.End, Call.State.Released, Call.State.Error -> {
                    if (call != currentCall) return
                    val failure = pendingReview?.failure(call.errorInfo?.protocolCode ?: 0, state == Call.State.Error)
                    pendingReview = null
                    previousOutputId = null
                    currentCall = null
                    core.isMicEnabled = true
                    core.setVideoCaptureEnabled(false)
                    core.setNativeVideoWindowId(null)
                    _state.value = _state.value.copy(
                        inCall = false, incoming = false, video = false, offeredVideo = false, hideMyNumber = false,
                        callNumber = "",
                        callToken = null, durationSeconds = 0L, setupFailure = failure,
                        muted = false,
                        speakerOn = false,
                    )
                    SipCallService.dismissIncoming(context)
                    runCatching { stopService() }
                }
                Call.State.IncomingReceived -> {
                    pendingReview = null
                    currentCall = call
                    _state.value = _state.value.copy(
                        callToken = java.util.UUID.randomUUID().toString(),
                        setupFailure = null, inCall = true, incoming = true, offeredVideo = call.remoteParams?.isVideoEnabled == true,
                        callNumber = call.remoteAddress?.username ?: "",
                    )
                    SipCallService.ring(context)
                }
                else -> Unit
            }
        }
    }

    private fun ensureCore(): Core {
        return core ?: run {
            val factory = Factory.instance()
            factory.enableLogCollection(LogCollectionState.Disabled)
            val c = factory.createCore(null, null, context)
            c.addListener(coreListener)
            core = c
            c
        }
    }

    override fun reset() {
        stopMonitoring()
        // Clear accounts and credentials immediately so the UI reflects
        // unregistered state between a cross-server pairing and SIP re-setup.
        core?.let { c ->
            c.clearAccounts()
            c.clearAllAuthInfo()
        }
        _state.value = SipState()
    }

    override fun configure(config: SipConfig) {
        val c = ensureCore()
        check(!_state.value.inCall)
        stopMonitoring()
        _state.value = SipState(extension = config.extension)
        c.clearAccounts()
        c.clearAllAuthInfo()

        val factory = Factory.instance()
        val host = extractHost(config.serverUrl)

        val realm = config.realm ?: host
        val identity = factory.createAddress("sip:${config.extension}@$realm")
        val serverAddr = factory.createAddress("sip:$host:${config.port};transport=tls")

        val authInfo = factory.createAuthInfo(
            config.extension, null, config.password, null, null, realm,
        )
        c.addAuthInfo(authInfo)

        val params = c.createAccountParams()
        params.setIdentityAddress(identity)
        params.setServerAddress(serverAddr)
        if (config.realm != null) check(params.setRoutesAddresses(arrayOf(checkNotNull(serverAddr))) == 0)
        params.setRegisterEnabled(true)
        params.setPublishEnabled(false)

        val account = c.createAccount(params)
        check(c.addAccount(account) == 0)
        c.setDefaultAccount(account)

        // Enforce SRTP at the core level — calls that cannot negotiate SRTP are rejected
        c.setMediaEncryption(MediaEncryption.SRTP)
        c.setMediaEncryptionMandatory(true)

        if (c.globalState != GlobalState.On) c.start()
        monitorRegistration(c, account)
    }

    override fun makeCall(number: String, hideNumber: Boolean) = callPeer(number, false, hideNumber)

    override fun dismissSetupFailure() {
        _state.value = _state.value.copy(setupFailure = null)
    }

    override fun callPeer(number: String, video: Boolean, privateId: Boolean, line: ReviewedLine?) {
        val c = checkNotNull(core)
        check(state.value.registered && !state.value.inCall)
        val identity = checkNotNull(c.defaultAccount?.params?.identityAddress)
        val realm = checkNotNull(identity.domain)
        check(line == null || line.matches(identity.username, realm))
        require(number.matches(Regex("[0-9]{1,20}|[+][1-9][0-9]{6,14}")))
        val address = checkNotNull(Factory.instance().createAddress("sip:$number@$realm"))
        val params = checkNotNull(c.createCallParams(null))
        params.mediaEncryption = MediaEncryption.SRTP
        if (privateId) {
            val route = requireNotNull(line?.privateRoute)
            require(route.matches(Regex("[a-f0-9-]{36}")))
            params.privacy = Privacy.Id.toInt()
            params.addCustomHeader("X-Nexvary-Privacy", "id")
            params.addCustomHeader("X-Nexvary-Route", route)
            line?.previewId?.let { params.addCustomHeader("X-Nexvary-Review", it) }
        }
        c.setVideoDisplayEnabled(video)
        c.setVideoCaptureEnabled(video)
        params.setVideoEnabled(video)
        val call = c.inviteAddressWithParams(address, params)
        if (call == null) {
            c.setVideoCaptureEnabled(false)
            error("Call rejected")
        }
        currentCall = call
        pendingReview = line
        _state.value = _state.value.copy(setupFailure = null, inCall = true, video = video, callNumber = number,
            hideMyNumber = privateId, callToken = _state.value.callToken ?: java.util.UUID.randomUUID().toString())
        runCatching { startService() }
    }

    override fun videoSurface(surface: Any?) { core?.setNativeVideoWindowId(surface) }
    override fun digit(value: Char) { currentCall?.sendDtmf(value) }
    override fun answer() = accept(false)
    override fun accept(video: Boolean) {
        val call = currentCall ?: return
        val c = core ?: return
        val params = c.createCallParams(call) ?: return
        val allowed = video && state.value.offeredVideo
        c.setVideoDisplayEnabled(allowed)
        c.setVideoCaptureEnabled(allowed)
        params.setVideoEnabled(allowed)
        params.mediaEncryption = MediaEncryption.SRTP
        if (call.acceptWithParams(params) != 0) c.setVideoCaptureEnabled(false)
        else runCatching { startService() }
    }

    override fun hangUp() {
        pendingReview = null
        val active = currentCall ?: return
        if (active.terminate() != 0 && currentCall == active) core?.terminateAllCalls()
    }

    override fun mute(muted: Boolean) {
        core?.isMicEnabled = !muted
        _state.value = _state.value.copy(muted = muted)
    }

    override fun setSpeaker(enabled: Boolean) {
        val call = currentCall ?: return
        val devices = core?.audioDevices ?: return
        val speaker = org.linphone.core.AudioDevice.Type.Speaker
        val device = if (enabled) {
            call.outputAudioDevice?.takeUnless { it.type == speaker }?.let { previousOutputId = it.id }
            devices.firstOrNull { it.type == speaker }
        } else {
            // Reuse a connected headset only if this call was already using it.
            devices.firstOrNull { it.id == previousOutputId && it.type != speaker }
                ?: devices.firstOrNull { it.type == org.linphone.core.AudioDevice.Type.Earpiece }
        } ?: return
        call.outputAudioDevice = device
        _state.value = _state.value.copy(speakerOn = call.outputAudioDevice?.type == org.linphone.core.AudioDevice.Type.Speaker)
    }

    private fun extractHost(serverUrl: String): String =
        serverUrl.removePrefix("https://").removePrefix("http://").trimEnd('/')

    private fun startService() {
        val intent = Intent(context, SipCallService::class.java)
            .setAction(SipCallService.ACTION_START)
        context.startForegroundService(intent)
    }

    private fun stopService() {
        context.stopService(Intent(context, SipCallService::class.java))
    }
}

package com.nexvary.cx

import android.net.ConnectivityManager
import android.net.Network
import android.os.Handler
import android.os.Looper
import androidx.compose.runtime.*
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner

/** Recheck the server after backgrounding or changing networks, without an extra initial fetch. */
@Composable
internal fun RefreshOnReturn(refresh: () -> Unit) {
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val networks = LocalContext.current.getSystemService(ConnectivityManager::class.java)
    val latest by rememberUpdatedState(refresh)
    DisposableEffect(lifecycle, networks) {
        var disposed = false
        var paused = false
        var last = networks?.activeNetwork
        val handler = Handler(Looper.getMainLooper())
        val request = Runnable {
            if (!disposed && lifecycle.currentState.isAtLeast(Lifecycle.State.RESUMED)) latest()
        }
        fun schedule() {
            handler.removeCallbacks(request)
            handler.postDelayed(request, 400)
        }
        val events = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_PAUSE) paused = true
            if (event == Lifecycle.Event.ON_RESUME && paused) {
                paused = false
                schedule()
            }
        }
        val callback = object : ConnectivityManager.NetworkCallback() {
            override fun onLost(network: Network) { if (last == network) last = null }
            override fun onAvailable(network: Network) {
                if (last != network) schedule()
                last = network
            }
        }
        lifecycle.addObserver(events)
        val watching = runCatching { networks?.registerDefaultNetworkCallback(callback, handler) }.isSuccess
        onDispose {
            disposed = true
            lifecycle.removeObserver(events)
            handler.removeCallbacks(request)
            if (watching) networks?.unregisterNetworkCallback(callback)
        }
    }
}

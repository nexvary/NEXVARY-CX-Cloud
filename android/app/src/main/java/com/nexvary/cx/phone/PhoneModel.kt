package com.nexvary.cx.phone

import android.content.Context
import androidx.compose.runtime.*
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import com.nexvary.cx.data.CredentialRepository
import com.nexvary.cx.sip.SipConfig
import com.nexvary.cx.sip.SipEngine
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.*
import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.Json
import retrofit2.HttpException
import javax.inject.Inject

@HiltViewModel
class PhoneModel @Inject constructor(
    @ApplicationContext context: Context,
    val engine: SipEngine,
    val admin: CredentialRepository,
    val api: PhoneApi,
) : ViewModel() {
    private val store = runCatching {
        EncryptedSharedPreferences.create(context, "cx_phone_lines",
            MasterKey.Builder(context).setKeyScheme(MasterKey.KeyScheme.AES256_GCM).build(),
            EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
            EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM)
    }.getOrNull()
    var accounts by mutableStateOf(runCatching {
        Json.decodeFromString<List<Account>>(store?.getString("lines", null) ?: "[]")
            .filter { it.grant.expires > System.currentTimeMillis() / 1000 }
    }.getOrDefault(emptyList()))
        private set
    val active get() = accounts.firstOrNull()
    var lines by mutableStateOf<List<Line>>(emptyList())
        private set
    var loading by mutableStateOf(false)
        private set
    var loginFailure by mutableStateOf<LineFailure?>(null)
        private set
    var failed by mutableStateOf(false)
    var reachable by mutableStateOf<Boolean?>(null)
    val sip get() = engine.state

    private fun configure(account: Account) {
        runCatching {
            engine.configure(SipConfig(HOME, account.number, account.password, account.grant.tlsPort, account.grant.realm))
        }.onFailure { failed = true; engine.reset() }
    }

    private fun replace(list: List<Account>) {
        check(!sip.value.inCall)
        check(store?.edit()?.putString("lines", Json.encodeToString(list))?.commit() == true)
        val switched = active !== list.firstOrNull()
        accounts = list
        if (switched) {
            lines = emptyList()
            reachable = null
            engine.reset()
        }
    }

    fun login(number: String, password: String, done: () -> Unit) {
        if (loading || sip.value.inCall || !validNumber(number, false) || password.isBlank()) return
        loading = true
        failed = false
        loginFailure = null
        viewModelScope.launch {
            try {
                val grant = api.login(Login(number, password))
                check(grant.realm.matches(Regex("[a-zA-Z0-9.-]{1,253}")) && grant.token.length == 64 && grant.tlsPort in 1024..65535)
                val old = accounts.filter { it.number == number || it.grant.id == grant.id || it.grant.realm != grant.realm }
                replace(listOf(Account(number, password, grant)) + accounts.minus(old.toSet()))
                configure(checkNotNull(active))
                done()
                old.forEach { revoke(it) }
            } catch (e: CancellationException) { throw e }
            catch (e: Exception) {
                loginFailure = when (e) {
                    is HttpException -> lineFailure(e.code())
                    is javax.net.ssl.SSLException -> LineFailure.TLS
                    is java.io.IOException -> LineFailure.NETWORK
                    else -> LineFailure.CLIENT
                }
                failed = true
            }
            finally { loading = false }
        }
    }

    fun choose(account: Account) {
        if (account !in accounts || loading || sip.value.inCall) return
        runCatching {
            if (account.grant.expires <= System.currentTimeMillis() / 1000) remove(account)
            else replace(listOf(account) + (accounts - account))
        }.onFailure { failed = true }
    }

    private fun revoke(account: Account) {
        viewModelScope.launch { runCatching { api.logout(account.bearer()) } }
    }

    fun remove(account: Account) {
        if (sip.value.inCall || account !in accounts) return
        runCatching {
            replace((accounts - account).filter { it.grant.expires > System.currentTimeMillis() / 1000 })
            revoke(account)
        }.onFailure { failed = true }
    }

    suspend fun refresh(account: Account) {
        if (active !== account) return
        if (account.grant.expires <= System.currentTimeMillis() / 1000) {
            remove(account)
            return
        }
        try {
            val directory = api.directory(account.bearer())
            if (active === account) {
                lines = directory.lines
                reachable = true
                if (!sip.value.inCall && sip.value.extension != account.number) configure(account)
            }
        } catch (e: CancellationException) { throw e }
        catch (e: Exception) {
            if (active === account) {
                reachable = false
                lines = emptyList()
                if (e is HttpException && revokeAfterDirectoryFailure(e.code())) remove(account)
            }
        }
    }
}

fun Account.bearer() = "Bearer ${grant.token}"

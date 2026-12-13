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
) : ViewModel() {
    val api = phoneApi()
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
    var failed by mutableStateOf(false)
    var reachable by mutableStateOf<Boolean?>(null)
    val sip get() = engine.state

    init {
        active?.let { configure(it) }
    }

    private fun configure(account: Account) {
        runCatching {
            engine.configure(SipConfig(HOME, account.number, account.password, 5061, account.grant.realm))
        }.onFailure { failed = true; engine.reset() }
    }

    private fun replace(list: List<Account>) {
        check(!sip.value.inCall)
        check(store?.edit()?.putString("lines", Json.encodeToString(list))?.commit() == true)
        lines = emptyList()
        reachable = null
        accounts = list
        if (list.isEmpty()) engine.reset() else configure(list.first())
    }

    fun login(number: String, password: String, done: () -> Unit) {
        if (loading || sip.value.inCall || !validNumber(number, false) || password.isBlank()) return
        loading = true
        failed = false
        viewModelScope.launch {
            try {
                val grant = api.login(Login(number, password))
                check(grant.realm.matches(Regex("[a-zA-Z0-9.-]{1,253}")) && grant.token.length == 64)
                val old = accounts.filter { it.number == number || it.grant.id == grant.id || it.grant.realm != grant.realm }
                replace(listOf(Account(number, password, grant)) + accounts.minus(old.toSet()))
                done()
                old.forEach { revoke(it) }
            } catch (e: CancellationException) { throw e }
            catch (_: Exception) { failed = true }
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
                if ((e as? HttpException)?.code() == 401) remove(account)
            }
        }
    }
}

fun Account.bearer() = "Bearer ${grant.token}"

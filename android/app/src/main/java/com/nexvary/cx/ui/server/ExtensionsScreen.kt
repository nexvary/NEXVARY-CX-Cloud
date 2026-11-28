package com.nexvary.cx.ui.server

import androidx.annotation.StringRes
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.data.model.ExtensionChange
import com.nexvary.cx.data.model.ExtensionsResponse
import com.nexvary.cx.data.model.MobileExtension
import dagger.hilt.android.lifecycle.HiltViewModel
import java.io.IOException
import javax.inject.Inject
import kotlinx.coroutines.launch
import retrofit2.HttpException

@HiltViewModel
class ExtensionsViewModel @Inject constructor(private val api: MobileApiService) : ViewModel() {
    suspend fun load(): ExtensionsResponse = api.extensions()

    suspend fun change(extension: MobileExtension, enabled: Boolean, password: String?) {
        val response = api.updateExtension(extension.id, ExtensionChange(enabled, password))
        if (!response.isSuccessful) throw HttpException(response)
    }
}

private data class PendingExtensionChange(
    val extension: MobileExtension,
    val enable: Boolean,
    @StringRes val label: Int,
)

private fun errorLabel(status: Int): Int = when (status) {
    401, 403 -> R.string.extensions_pair_again
    409 -> R.string.extensions_conflict
    422 -> R.string.extensions_password_rejected
    else -> R.string.extensions_failed
}

@Composable
fun ExtensionsScreen(onBack: () -> Unit, viewModel: ExtensionsViewModel = hiltViewModel()) {
    var result by remember { mutableStateOf<ExtensionsResponse?>(null) }
    var pending by remember { mutableStateOf<PendingExtensionChange?>(null) }
    var error by remember { mutableStateOf<Int?>(null) }
    var busy by remember { mutableStateOf(true) }
    var refresh by remember { mutableStateOf(0) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(refresh) {
        busy = true
        error = null
        try {
            result = viewModel.load()
        } catch (failure: HttpException) {
            result = null
            error = errorLabel(failure.code())
        } catch (_: IOException) {
            error = R.string.extensions_failed
        } finally {
            busy = false
        }
    }

    Column(
        Modifier.fillMaxSize().systemBarsPadding().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Row {
            TextButton(onClick = onBack) { Text(stringResource(R.string.extensions_back)) }
            TextButton(onClick = { refresh++ }, enabled = !busy) {
                Text(stringResource(R.string.extensions_refresh))
            }
        }
        Text(stringResource(R.string.extensions_title), style = MaterialTheme.typography.headlineSmall)
        if (busy) CircularProgressIndicator()
        error?.let { Text(stringResource(it), color = MaterialTheme.colorScheme.error) }
        result?.let { response ->
            if (!response.canManage) Text(stringResource(R.string.extensions_read_only))
            if (response.data.isEmpty()) Text(stringResource(R.string.extensions_empty))
            LazyColumn(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                items(response.data, key = { it.id }) { extension ->
                    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(extension.number, style = MaterialTheme.typography.titleMedium)
                        extension.description?.takeIf { it.isNotBlank() }?.let { Text(it) }
                        Text(stringResource(when {
                            !extension.enabled -> R.string.extensions_disabled
                            extension.registered -> R.string.extensions_registered
                            else -> R.string.extensions_unregistered
                        }))
                        if (response.canManage) {
                            Row {
                                val toggleLabel = if (extension.enabled) R.string.extensions_disable else R.string.extensions_enable
                                TextButton(
                                    enabled = !busy,
                                    onClick = { pending = PendingExtensionChange(extension, !extension.enabled, toggleLabel) },
                                ) { Text(stringResource(toggleLabel)) }
                                if (extension.enabled) {
                                    TextButton(
                                        enabled = !busy,
                                        onClick = { pending = PendingExtensionChange(extension, true, R.string.extensions_rotate) },
                                    ) { Text(stringResource(R.string.extensions_rotate)) }
                                }
                            }
                        }
                        HorizontalDivider()
                    }
                }
            }
        }
    }

    pending?.let { action ->
        var password by remember(action) { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { pending = null },
            title = { Text(stringResource(action.label) + " " + action.extension.number) },
            text = {
                if (action.enable) {
                    OutlinedTextField(
                        value = password,
                        onValueChange = { password = it },
                        label = { Text(stringResource(R.string.extensions_password)) },
                        visualTransformation = PasswordVisualTransformation(),
                        singleLine = true,
                    )
                } else {
                    Text(stringResource(R.string.extensions_disable_confirm))
                }
            },
            confirmButton = {
                Button(
                    modifier = Modifier.testTag("extension-confirm"),
                    enabled = !action.enable || password.length in 8..128,
                    onClick = {
                        val replacement = password.takeIf { action.enable }
                        pending = null
                        busy = true
                        error = null
                        scope.launch {
                            try {
                                viewModel.change(action.extension, action.enable, replacement)
                                refresh++
                            } catch (failure: HttpException) {
                                error = errorLabel(failure.code())
                            } catch (_: IOException) {
                                error = R.string.extensions_failed
                            } finally {
                                busy = false
                            }
                        }
                    },
                ) { Text(stringResource(action.label)) }
            },
            dismissButton = {
                TextButton(onClick = { pending = null }) { Text(stringResource(R.string.extensions_cancel)) }
            },
        )
    }
}

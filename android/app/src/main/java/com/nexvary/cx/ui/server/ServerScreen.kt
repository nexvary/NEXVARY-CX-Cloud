package com.nexvary.cx.ui.server

import android.content.ActivityNotFoundException
import android.net.Uri
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.ui.platform.LocalContext
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.nexvary.cx.R
import com.nexvary.cx.ui.theme.*
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

private enum class ScanMode { None, Camera, ManualPaste }

@Composable
fun ServerScreen(
    onBack: () -> Unit,
    onExtensions: () -> Unit,
    onGateways: () -> Unit,
    onOrganizations: () -> Unit = {},
    onRingGroups: () -> Unit = {},
    onIvr: () -> Unit = {},
    onSipProfiles: () -> Unit = {},
    onPhoneProvisioning: () -> Unit = {},
    onOperator: () -> Unit = {},
    onRecordings: () -> Unit = {},
    onSmsInbox: () -> Unit = {},
    onQueues: () -> Unit = {},
    onFax: () -> Unit = {},
    onVoicemail: () -> Unit = {},
    onCallFlows: () -> Unit = {},
    onBilling: () -> Unit = {},
    onCrmContacts: () -> Unit = {},
    viewModel: ServerViewModel = hiltViewModel(),
) {
    val serverState by viewModel.serverState.collectAsState()
    val sipState by viewModel.sipState.collectAsState()
    val credentials by viewModel.credentials.collectAsState()
    var scanMode by remember { mutableStateOf(ScanMode.None) }
    var showDevices by remember { mutableStateOf(false) }
    val capabilities = (serverState as? ServerUiState.Success)?.status?.capabilities
    if (showDevices && capabilities?.deviceManagement == true) {
        DeviceInventoryDialog(
            onClose = { showDevices = false },
            onAccessChanged = {
                showDevices = false
                viewModel.refresh()
            },
        )
    }

    val pairedCredentials = credentials
    var showOwner by remember(pairedCredentials) { mutableStateOf(false) }
    val localContext = LocalContext.current
    var pendingOwner by remember(pairedCredentials) { mutableStateOf(false) }
    val ownerSignal = remember(pairedCredentials) { android.os.CancellationSignal() }
    DisposableEffect(ownerSignal) { onDispose { ownerSignal.cancel() } }
    val unlockOwner = androidx.activity.compose.rememberLauncherForActivityResult(
        androidx.activity.result.contract.ActivityResultContracts.StartActivityForResult()
    ) { result ->
        showOwner = pendingOwner && result.resultCode == android.app.Activity.RESULT_OK
        pendingOwner = false
    }
    if (showOwner && pairedCredentials != null && capabilities?.ownerTools == true) {
        OwnerToolsDialog(
            onClose = { showOwner = false },
            onAccessChanged = {
                showOwner = false
                viewModel.refresh()
            },
        )
    }
    val context = LocalContext.current
    var showLicenses by remember { mutableStateOf(false) }
    if (showLicenses) LicenseNoticesDialog(onClose = { showLicenses = false })
    var showAdmin by remember { mutableStateOf(false) }
    var portalError by remember { mutableStateOf<Int?>(null) }
    if (showAdmin && pairedCredentials != null) {
        AlertDialog(
            onDismissRequest = { showAdmin = false },
            title = { Text(stringResource(R.string.server_ui_administration)) },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(stringResource(R.string.server_ui_admin_explanation))
                    adminPages(capabilities).forEach { page ->
                        OutlinedButton(
                            onClick = {
                                val url = adminPortalUrl(pairedCredentials.serverUrl, page)
                                if (url == null) {
                                    portalError = R.string.server_ui_portal_address
                                } else {
                                    try {
                                        CustomTabsIntent.Builder().build().launchUrl(context, Uri.parse(url))
                                        showAdmin = false
                                    } catch (_: ActivityNotFoundException) {
                                        portalError = R.string.server_ui_portal_browser
                                    }
                                }
                            },
                            modifier = Modifier.fillMaxWidth(),
                        ) { Text(stringResource(page.label)) }
                    }
                    portalError?.let { Text(stringResource(it), color = NxError) }
                }
            },
            confirmButton = { TextButton(onClick = { showAdmin = false }) { Text(stringResource(R.string.server_ui_close)) } },
        )
    }

    Box(modifier = Modifier.fillMaxSize()) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(NxBg)
            .systemBarsPadding()
            .verticalScroll(rememberScrollState())
            .padding(horizontal = 20.dp),
    ) {
        Spacer(Modifier.height(24.dp))

        // Header
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconButton(onClick = onBack) {
                Icon(Icons.Default.ArrowBack, contentDescription = stringResource(R.string.server_ui_back), tint = NxSilver)
            }
            Spacer(Modifier.width(8.dp))
            Text(stringResource(R.string.server_ui_connection), color = NxSilver, fontSize = 20.sp)
            Spacer(Modifier.weight(1f))
            // Golden seal
            Box(
                modifier = Modifier
                    .size(36.dp)
                    .clip(CircleShape)
                    .background(NxGold.copy(alpha = 0.15f)),
                contentAlignment = Alignment.Center,
            ) {
                Text("N", color = NxGold, fontSize = 16.sp)
            }
        }

        Spacer(Modifier.height(24.dp))

        if (pairedCredentials != null) {
            if (capabilities?.ownerTools == true) {
                Button(onClick = {
                    val keyguard = localContext.getSystemService(android.app.KeyguardManager::class.java)
                    @Suppress("DEPRECATION")
                    val intent = keyguard?.createConfirmDeviceCredentialIntent(
                        localContext.getString(R.string.owner_title), null
                    )
                    if (android.os.Build.VERSION.SDK_INT >= 30 && keyguard?.isDeviceSecure == true) {
                        val biometric = android.hardware.biometrics.BiometricManager.Authenticators.BIOMETRIC_STRONG
                        val credential = android.hardware.biometrics.BiometricManager.Authenticators.DEVICE_CREDENTIAL
                        android.hardware.biometrics.BiometricPrompt.Builder(localContext)
                            .setTitle(localContext.getString(R.string.owner_title))
                            .setAllowedAuthenticators(biometric or credential)
                            .build().authenticate(ownerSignal, localContext.mainExecutor,
                                object : android.hardware.biometrics.BiometricPrompt.AuthenticationCallback() {
                                    override fun onAuthenticationSucceeded(result: android.hardware.biometrics.BiometricPrompt.AuthenticationResult) {
                                        if (!ownerSignal.isCanceled) showOwner = true
                                    }
                                })
                    } else if (intent != null && keyguard?.isDeviceSecure == true) {
                        pendingOwner = true
                        try {
                            unlockOwner.launch(intent)
                        } catch (_: ActivityNotFoundException) {
                            pendingOwner = false
                            android.widget.Toast.makeText(localContext, R.string.owner_lock_required, android.widget.Toast.LENGTH_LONG).show()
                        }
                    } else {
                        android.widget.Toast.makeText(localContext, R.string.owner_lock_required, android.widget.Toast.LENGTH_LONG).show()
                    }
                }, modifier = Modifier.fillMaxWidth()) {
                    Text(stringResource(R.string.owner_title))
                }
                Spacer(Modifier.height(12.dp))
            }
            OutlinedButton(
                onClick = { portalError = null
                    showAdmin = true },
                modifier = Modifier.fillMaxWidth(),
            ) { Text(stringResource(R.string.server_ui_administration)) }
            Spacer(Modifier.height(12.dp))
        }

        if (credentials?.deviceToken != null) {
            if (capabilities?.ownerTools == true && (capabilities.managementOrganizations.isNotEmpty() ||
                    credentials?.organizationContext != null)) {
                var expanded by remember { mutableStateOf(false) }
                val selected = capabilities.managementOrganizations.firstOrNull { it.context == credentials?.organizationContext }
                Box {
                    OutlinedButton(onClick = { expanded = true }) {
                        Text(selected?.name ?: stringResource(R.string.select_management_organization))
                        Icon(Icons.Default.ArrowDropDown, null)
                    }
                    DropdownMenu(expanded = expanded, onDismissRequest = { expanded = false }) {
                        DropdownMenuItem(text = { Text(stringResource(R.string.platform_only)) }, onClick = {
                            expanded = false
                            viewModel.selectOrganization(null)
                        })
                        capabilities.managementOrganizations.forEach { organization ->
                            DropdownMenuItem(text = { Text(organization.name) }, onClick = {
                                expanded = false
                                viewModel.selectOrganization(organization.context)
                            })
                        }
                    }
                }
            }
            if (capabilities != null && capabilities.extensionAccess != false) OutlinedButton(onClick = onExtensions) {
                Text(stringResource(R.string.extensions_title))
            }
            if (capabilities != null && capabilities.gatewayAccess != false) OutlinedButton(onClick = onGateways) {
                Text(stringResource(R.string.gateways_title))
            }
            if (capabilities?.organizationManagement == true) {
                OutlinedButton(onClick = onOrganizations) {
                    Text(stringResource(R.string.organizations_title))
                }
            }
            if (capabilities?.deviceManagement == true) {
                OutlinedButton(onClick = { showDevices = true }) {
                    Text(stringResource(R.string.devices_title))
                }
            }
            if (capabilities?.ringGroupManagement == true) {
                OutlinedButton(onClick = onRingGroups) {
                    Text(stringResource(R.string.ring_groups_title))
                }
            }
            if (capabilities?.ivrManagement == true) {
                OutlinedButton(onClick = onIvr) {
                    Text(stringResource(R.string.ivr_title))
                }
            }
            if (capabilities?.sipProfileManagement == true) {
                OutlinedButton(onClick = onSipProfiles) { Text(stringResource(R.string.sip_profiles_title)) }
            }
            if (capabilities?.provisioningManagement == true) {
                OutlinedButton(onClick = onPhoneProvisioning) { Text(stringResource(R.string.phone_provisions_title)) }
            }
            if (capabilities?.callManagement == true) {
                OutlinedButton(onClick = onOperator) { Text(stringResource(R.string.operator_title)) }
            }
            if (capabilities?.queuesManagement == true) {
                OutlinedButton(onClick = onQueues) { Text(stringResource(R.string.queues_title)) }
            }
            if (capabilities?.faxManagement == true) {
                OutlinedButton(onClick = onFax) { Text(stringResource(R.string.fax_title)) }
            }
            if (capabilities?.voicemailManagement == true) {
                OutlinedButton(onClick = onVoicemail) { Text(stringResource(R.string.voicemail_title)) }
            }
            if (capabilities?.callFlowManagement == true) {
                OutlinedButton(onClick = onCallFlows) { Text(stringResource(R.string.call_flows_title)) }
            }
            if (capabilities?.billingManagement == true) {
                OutlinedButton(onClick = onBilling) { Text(stringResource(R.string.billing_title)) }
            }
            if (capabilities?.recordingPlayback == true) {
                OutlinedButton(onClick = onRecordings) { Text(stringResource(R.string.recordings_title)) }
            }
            if (capabilities?.smsInbox == true) {
                OutlinedButton(onClick = onSmsInbox) { Text(stringResource(R.string.sms_inbox_title)) }
            }
            if (capabilities?.crmContacts == true) {
                OutlinedButton(onClick = onCrmContacts) { Text(stringResource(R.string.crm_contacts_title)) }
            }
            Spacer(Modifier.height(12.dp))
        }

        // Server card
        InfoCard(
            icon = Icons.Default.Dns,
            iconTint = NxBlue,
            title = stringResource(R.string.server_ui_server),
            value = credentials?.serverUrl ?: stringResource(R.string.server_ui_not_configured),
        )

        Spacer(Modifier.height(12.dp))

        // Connection card
        InfoCard(
            icon = Icons.Default.Cable,
            iconTint = if (sipState.registered) NxGreen else NxSilver,
            title = stringResource(R.string.server_ui_registration),
            value = when {
                sipState.registered -> stringResource(R.string.server_ui_registered)
                sipState.extension.isBlank() -> stringResource(R.string.server_ui_missing_extension)
                else -> stringResource(R.string.server_ui_not_registered)
            },
            badgeColor = NxGreen,
        )

        Spacer(Modifier.height(12.dp))

        // SIP extension card
        InfoCard(
            icon = Icons.Default.Phone,
            iconTint = if (sipState.registered) NxGreen else NxSilver,
            title = stringResource(R.string.server_ui_extension),
            value = sipState.extension.takeIf { it.isNotBlank() } ?: stringResource(R.string.server_ui_not_configured),
            badgeText = if (sipState.registered) stringResource(R.string.server_ui_registered) else null,
            badgeColor = NxGreen,
        )

        Spacer(Modifier.height(24.dp))

        // QR Pairing button
        Button(
            onClick = { scanMode = ScanMode.Camera },
            modifier = Modifier.fillMaxWidth().height(52.dp),
            colors = ButtonDefaults.buttonColors(containerColor = NxBlue),
            shape = RoundedCornerShape(14.dp),
        ) {
            Icon(Icons.Default.QrCodeScanner, contentDescription = null, tint = Color.White)
            Spacer(Modifier.width(8.dp))
            Text(stringResource(R.string.server_ui_scan_qr), color = Color.White, fontSize = 15.sp)
        }

        Spacer(Modifier.height(12.dp))

        // Service status row — hidden when no server is configured so we never
        // attempt a request to the placeholder https://localhost:443 base URL.
        if (credentials != null) {
            OutlinedButton(
                onClick = { viewModel.refresh() },
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(14.dp),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = NxSilver),
            ) {
                Text(stringResource(R.string.server_ui_service_status), modifier = Modifier.weight(1f))
                Icon(Icons.Default.ChevronRight, contentDescription = null)
            }
        }

        // Service statuses / storage recovery
        when (val s = serverState) {
            is ServerUiState.Success -> {
                Spacer(Modifier.height(16.dp))
                ServiceStatusRow("FreeSWITCH", s.status.services.freeswitch)
                ServiceStatusRow("PostgreSQL", s.status.services.postgresql)
                if (s.status.capabilities.platformDiagnostics) {
                    val server = s.status.server
                    val pbx = s.status.pbx
                    Text(stringResource(R.string.server_ui_resources, server.ramPercent, server.diskPercent), color = NxSilver)
                    server.loadAvg?.let { values ->
                        Text(stringResource(R.string.server_ui_load, values.joinToString(" / ")), color = NxSilver)
                    }
                    server.uptime?.let { seconds ->
                        Text(stringResource(R.string.server_ui_uptime, seconds / 3600, seconds % 3600 / 60), color = NxSilver)
                    }
                    Text(stringResource(R.string.server_ui_pbx_counts, pbx.activeCalls, pbx.registrations), color = NxSilver)
                }
                s.status.monitoring?.let { monitoring ->
                    if (monitoring.stale) Text(stringResource(R.string.monitoring_stale))
                    monitoring.services.forEach { (service, status) ->
                        if (service != "postgresql" && service != "freeswitch") {
                            ServiceStatusRow(serviceLabel(service), if (monitoring.stale) "unknown" else if (status.up) "up" else "down")
                        }
                        status.alert?.let { alert ->
                            val at = alert.recoveredAt ?: alert.openedAt
                            val message = if (alert.recoveredAt == null) R.string.monitoring_outage else R.string.monitoring_recovery
                            Text(stringResource(message, serviceLabel(service), localEventTime(at)), color = NxSilver)
                        }
                    }
                    if (s.status.capabilities.platformDiagnostics) {
                        IncidentHistory(monitoring)
                    }
                }
            }
            ServerUiState.Loading -> Text(stringResource(R.string.server_ui_loading), color = NxSilver)
            is ServerUiState.Error -> {
                Spacer(Modifier.height(8.dp))
                Text(s.message, color = NxError, fontSize = 13.sp)
            }
            ServerUiState.RePairRequired -> {
                Spacer(Modifier.height(8.dp))
                Text(stringResource(R.string.devices_repair_required), color = NxError, fontSize = 13.sp)
            }
            is ServerUiState.StorageUnavailable -> {
                StorageUnavailableCard(onClearForRecovery = { viewModel.clearForRecovery() })
            }
            else -> Unit
        }

        // Manual-paste dialog (shown when user chooses paste from camera screen,
        // or when camera permission is unavailable)
        if (scanMode == ScanMode.ManualPaste) {
            QrInputDialog(
                onDismiss = { scanMode = ScanMode.None },
                onConfirm = { payload ->
                    viewModel.pair(payload)
                    scanMode = ScanMode.None
                },
            )
        }

        TextButton(onClick = { showLicenses = true }) {
            Text(stringResource(R.string.server_ui_third_party))
        }
        Spacer(Modifier.height(32.dp))
    } // end Column

    // Camera scanner — full-screen overlay rendered on top of the Column
    if (scanMode == ScanMode.Camera) {
        CameraQrScanner(
            onScanned = { payload ->
                viewModel.pair(payload)
                scanMode = ScanMode.None
            },
            onDismiss = { scanMode = ScanMode.None },
            onManualEntry = { scanMode = ScanMode.ManualPaste },
        )
    }
    } // end Box
}

@Composable
private fun InfoCard(
    icon: ImageVector,
    iconTint: Color,
    title: String,
    value: String,
    badgeText: String? = null,
    badgeColor: Color = NxGreen,
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(NxBgCard, RoundedCornerShape(14.dp))
            .padding(16.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            modifier = Modifier
                .size(44.dp)
                .background(iconTint.copy(alpha = 0.12f), RoundedCornerShape(12.dp)),
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, contentDescription = null, tint = iconTint, modifier = Modifier.size(22.dp))
        }
        Spacer(Modifier.width(14.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(title, color = Color(0xFF8890A0), fontSize = 12.sp)
            Text(value, color = Color.White, fontSize = 15.sp)
        }
        if (badgeText != null) {
            Text(
                text = badgeText,
                color = badgeColor,
                fontSize = 12.sp,
                modifier = Modifier
                    .background(badgeColor.copy(alpha = 0.12f), RoundedCornerShape(8.dp))
                    .padding(horizontal = 10.dp, vertical = 4.dp),
            )
        }
    }
}

@Composable
private fun ServiceStatusRow(name: String, status: String) {
    val (label, color) = when (status) {
        "up" -> stringResource(R.string.server_ui_service_up) to NxGreen
        "down" -> stringResource(R.string.server_ui_service_down) to NxError
        "managed" -> stringResource(R.string.server_ui_service_managed) to NxSilver
        else -> stringResource(R.string.server_ui_service_unknown) to NxSilver
    }

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            modifier = Modifier
                .size(8.dp)
                .background(color, CircleShape),
        )
        Spacer(Modifier.width(10.dp))
        Text(name, color = NxSilver, fontSize = 14.sp)
        Spacer(Modifier.weight(1f))
        Text(label, color = color, fontSize = 13.sp)
    }
}

@Composable
private fun StorageUnavailableCard(onClearForRecovery: () -> Unit) {
    var recoveryAttempted by remember { mutableStateOf(false) }
    Spacer(Modifier.height(16.dp))
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .background(NxError.copy(alpha = 0.08f), RoundedCornerShape(14.dp))
            .padding(16.dp),
    ) {
        Text(
            stringResource(R.string.server_ui_storage_error),
            color = NxError,
            fontSize = 14.sp,
        )
        Spacer(Modifier.height(4.dp))
        Text(
            "Encrypted storage unavailable — credentials cannot be saved",
            color = NxError.copy(alpha = 0.8f),
            fontSize = 12.sp,
        )
        Spacer(Modifier.height(12.dp))
        if (recoveryAttempted) {
            Text(
                stringResource(R.string.server_ui_storage_restart),
                color = NxSilver,
                fontSize = 13.sp,
            )
        } else {
            Button(
                onClick = {
                    onClearForRecovery()
                    recoveryAttempted = true
                },
                colors = ButtonDefaults.buttonColors(containerColor = NxError),
                shape = RoundedCornerShape(10.dp),
                modifier = Modifier.fillMaxWidth(),
            ) {
                Text(stringResource(R.string.server_ui_delete_credentials), color = Color.White, fontSize = 13.sp)
            }
        }
    }
}

@Composable
private fun QrInputDialog(onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    var text by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(R.string.server_ui_manual_pair)) },
        text = {
            Column {
                Text(stringResource(R.string.server_ui_pair_instruction), color = NxSilver, fontSize = 13.sp)
                Spacer(Modifier.height(8.dp))
                OutlinedTextField(
                    value = text,
                    onValueChange = { text = it },
                    placeholder = { Text("{\"pairing_token\":\"...\",\"server_url\":\"...\"}") },
                    modifier = Modifier.fillMaxWidth(),
                )
            }
        },
        confirmButton = {
            TextButton(onClick = { if (text.isNotBlank()) onConfirm(text) }) {
                Text(stringResource(R.string.server_ui_pair), color = NxBlue)
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text(stringResource(R.string.server_ui_cancel)) }
        },
        containerColor = NxBgCard,
    )
}

@Composable
private fun LicenseNoticesDialog(onClose: () -> Unit) {
    val assets = LocalContext.current.assets
    val notices by produceState<Result<String>?>(initialValue = null, key1 = assets) {
        value = withContext(Dispatchers.IO) {
            runCatching {
                listOf("Linphone-SDK.txt", "GPL-3.0.txt").joinToString("\n\n") { file ->
                    assets.open("licenses/$file").bufferedReader().use { it.readText() }
                }
            }
        }
    }
    AlertDialog(
        onDismissRequest = onClose,
        title = { Text(stringResource(R.string.server_ui_third_party)) },
        text = {
            val content = notices
            SelectionContainer {
                Text(
                    when {
                        content == null -> stringResource(R.string.server_ui_loading)
                        content.isFailure -> stringResource(R.string.server_ui_license_unavailable)
                        else -> content.getOrThrow()
                    },
                    modifier = Modifier.heightIn(max = 360.dp).verticalScroll(rememberScrollState()),
                )
            }
        },
        confirmButton = { TextButton(onClick = onClose) { Text(stringResource(R.string.server_ui_close)) } },
    )
}

package com.nexvary.cx.ui.server

import androidx.activity.compose.BackHandler
import androidx.annotation.StringRes
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.key
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.style.TextDirection
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import com.nexvary.cx.R
import com.nexvary.cx.data.reviewedFor
import com.nexvary.cx.data.BillingApiService
import com.nexvary.cx.data.BillingPage
import com.nexvary.cx.data.MobileBillingAccount
import com.nexvary.cx.data.MobileBillingAdjustment
import com.nexvary.cx.data.MobileBillingAssignment
import com.nexvary.cx.data.MobileBillingDetail
import com.nexvary.cx.data.MobileBillingLimits
import com.nexvary.cx.data.MobileInvoice
import com.nexvary.cx.data.MobileInvoiceDraft
import dagger.hilt.android.lifecycle.HiltViewModel
import java.util.UUID
import javax.inject.Inject
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch

@HiltViewModel
class BillingViewModel @Inject constructor(internal val api: BillingApiService, internal val credentials: com.nexvary.cx.data.CredentialRepository) : ViewModel()

private sealed interface BillingPageView {
    data object Accounts : BillingPageView
    data object Invoices : BillingPageView
    data class Account(val id: String) : BillingPageView
    data class Invoice(val id: String, val returnTo: BillingPageView) : BillingPageView
}

private enum class BillingDialog(@StringRes val title: Int) {
    Limits(R.string.billing_limits),
    Adjustment(R.string.billing_adjustment),
    Draft(R.string.billing_create_draft),
    Assignment(R.string.billing_assign_extension),
}

@Composable
fun BillingScreen(onBack: () -> Unit, viewModel: BillingViewModel = hiltViewModel()) {
    val grant by viewModel.credentials.credentials.collectAsState()
    key(grant) {
        if (grant != null) BillingContent(viewModel.api, onBack) else onMissingGrant(onBack)
    }
}

@Composable
private fun onMissingGrant(onBack: () -> Unit) {
    LaunchedEffect(Unit) { onBack() }
}

@Composable
internal fun BillingContent(api: BillingApiService, onBack: () -> Unit) {
    val jobs = rememberCoroutineScope()
    var view by remember { mutableStateOf<BillingPageView>(BillingPageView.Accounts) }
    var accounts by remember { mutableStateOf<BillingPage<MobileBillingAccount>?>(null) }
    var invoices by remember { mutableStateOf<BillingPage<MobileInvoice>?>(null) }
    var detail by remember { mutableStateOf<MobileBillingDetail?>(null) }
    var invoice by remember { mutableStateOf<MobileInvoice?>(null) }
    var page by remember { mutableIntStateOf(1) }
    var reload by remember { mutableIntStateOf(0) }
    var dialog by remember { mutableStateOf<BillingDialog?>(null) }
    var loading by remember { mutableStateOf(true) }
    var loadFailed by remember { mutableStateOf(false) }
    var saving by remember { mutableStateOf(false) }
    var saveFailed by remember { mutableStateOf(false) }

    fun navigate(next: BillingPageView) {
        if (view == next) return
        page = 1
        view = next
        loadFailed = false
        saveFailed = false
    }

    fun back() {
        if (saving) return
        if (dialog != null) {
            dialog = null
            saveFailed = false
            return
        }
        when (val current = view) {
            is BillingPageView.Invoice -> navigate(current.returnTo)
            BillingPageView.Accounts -> onBack()
            else -> navigate(BillingPageView.Accounts)
        }
    }

    fun open(editor: BillingDialog) {
        saveFailed = false
        dialog = editor
    }

    fun mutate(action: suspend () -> Unit) {
        if (saving) return
        saving = true
        saveFailed = false
        jobs.launch {
            try {
                action()
                dialog = null
                reload++
            } catch (cancelled: CancellationException) {
                throw cancelled
            } catch (_: Exception) {
                saveFailed = true
            } finally {
                saving = false
            }
        }
    }

    var exporting by remember(view) { mutableStateOf(false) }
    com.nexvary.cx.RefreshOnReturn { if (!exporting && !saving && dialog == null) reload++ }
    BackHandler(enabled = saving || view != BillingPageView.Accounts || dialog != null) { back() }
    LaunchedEffect(view, page, reload) {
        loading = true
        loadFailed = false
        try {
            when (val current = view) {
                BillingPageView.Accounts -> accounts = api.accounts(page)
                BillingPageView.Invoices -> invoices = api.invoices(page).invoices
                is BillingPageView.Account -> detail = api.account(current.id).reviewedFor(current.id)
                is BillingPageView.Invoice -> invoice = api.invoice(current.id).also { check(it.id == current.id) }
            }
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (_: Exception) {
            detail = null
            invoice = null
            loadFailed = true
        } finally {
            loading = false
        }
    }

    LazyColumn(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                TextButton(onClick = ::back, enabled = !saving) { Text(stringResource(R.string.ring_groups_back)) }
                TextButton(onClick = { reload++ }, enabled = !loading && !saving) { Text(stringResource(R.string.ring_groups_refresh)) }
            }
            ManagementHeading(R.string.billing_title)
        }
        if (view == BillingPageView.Accounts || view == BillingPageView.Invoices) {
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(onClick = { navigate(BillingPageView.Accounts) }, enabled = view != BillingPageView.Accounts) {
                        Text(stringResource(R.string.billing_accounts))
                    }
                    OutlinedButton(onClick = { navigate(BillingPageView.Invoices) }, enabled = view != BillingPageView.Invoices) {
                        Text(stringResource(R.string.billing_invoices))
                    }
                }
            }
        }
        if (loading) item { ManagementLoading() }
        if (loadFailed) item { BillingError(R.string.billing_load_failed) }
        if (saveFailed && dialog == null) item { BillingError(R.string.billing_save_failed) }
        if (!loading && !loadFailed) {
            when (val current = view) {
                BillingPageView.Accounts -> accounts?.takeIf { it.currentPage == page }?.let { result ->
                    billingResults(result, R.string.billing_no_accounts, { it.id }, { page = it }) { account ->
                        BillingLink(account.name, account.balance, account.currency) { navigate(BillingPageView.Account(account.id)) }
                    }
                }
                BillingPageView.Invoices -> invoices?.takeIf { it.currentPage == page }?.let { result ->
                    billingResults(result, R.string.billing_no_invoices, { it.id }, { page = it }) { entry ->
                        BillingLink(entry.number, entry.total, entry.currency) { navigate(BillingPageView.Invoice(entry.id, current)) }
                    }
                }
                is BillingPageView.Account -> detail?.takeIf { it.account.id == current.id }?.let { info ->
                    item {
                        Text(info.account.name, style = MaterialTheme.typography.titleLarge)
                        Text(stringResource(R.string.billing_balance, info.account.balance, info.account.currency))
                        Text(stringResource(R.string.billing_daily_spend, info.budget.dailySpend, info.account.currency))
                        info.budget.weeklySpend?.let { Text(stringResource(R.string.billing_weekly_spend, it, info.account.currency)) }
                        info.budget.monthlySpend?.let { Text(stringResource(R.string.billing_monthly_spend, it, info.account.currency)) }
                        info.budget.reserved?.let { held ->
                            Text(stringResource(R.string.billing_reserved, held, info.account.currency))
                            if (info.account.type == "prepaid") {
                                remainingDaily(info.account.balance, "0", held)?.let {
                                    Text(stringResource(R.string.billing_net_balance, it, info.account.currency))
                                }
                            }
                        }
                        remainingDaily(info.account.dailyLimit, info.budget.dailySpend, info.budget.reserved)?.let {
                            Text(stringResource(R.string.billing_daily_remaining, it, info.account.currency))
                        }
                        remainingDaily(info.account.monthlyLimit, info.budget.monthlySpend ?: "", info.budget.reserved)?.let {
                            Text(stringResource(R.string.billing_monthly_remaining, it, info.account.currency))
                        }
                        Text(stringResource(R.string.billing_timezone, info.budget.timezone))
                        Text(stringResource(billingBudgetLabel(info.budget.status)))
                        Text(stringResource(R.string.billing_credit_limit) + " " + (info.account.creditLimit ?: "—"))
                        Text(stringResource(R.string.billing_daily_limit) + " " + (info.account.dailyLimit ?: "—"))
                        if (info.budget.monthlySpend != null) {
                            Text(stringResource(R.string.billing_monthly_limit) + " " + (info.account.monthlyLimit ?: "—"))
                        }
                        if (info.reconciliation.status == "mismatch") BillingError(R.string.billing_mismatch)
                    }
                    if (info.account.type == "prepaid" && info.account.enabled && info.budget.reserved != null &&
                        info.reconciliation.status != "mismatch") {
                        item { com.nexvary.cx.BalanceAlert(info.account) }
                    }
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                            OutlinedButton(onClick = { open(BillingDialog.Limits) }, enabled = !saving) { Text(stringResource(R.string.billing_limits)) }
                            if (info.reconciliation.status != "mismatch") {
                                OutlinedButton(onClick = { open(BillingDialog.Adjustment) }, enabled = !saving) { Text(stringResource(R.string.billing_adjustment)) }
                            }
                            if (info.account.enabled) {
                                OutlinedButton(onClick = { open(BillingDialog.Draft) }, enabled = !saving) { Text(stringResource(R.string.billing_create_draft)) }
                                OutlinedButton(onClick = { open(BillingDialog.Assignment) }, enabled = !saving) { Text(stringResource(R.string.billing_assign_extension)) }
                            }
                        }
                    }
                    item { Text(stringResource(R.string.billing_assigned_extensions), style = MaterialTheme.typography.titleMedium) }
                    items(info.assignedExtensions, key = { "extension-" + it.id }) { extension ->
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text(extension.number)
                            TextButton(enabled = !saving, onClick = {
                                mutate { check(api.assign(info.account.id, MobileBillingAssignment(extension.id, false)).saved) }
                            }) { Text(stringResource(R.string.billing_remove_extension)) }
                        }
                    }
                    if (info.charges.isNotEmpty()) {
                        item { Text(stringResource(R.string.billing_recent_calls), style = MaterialTheme.typography.titleMedium) }
                        items(info.charges, key = { "charge-" + it.id }) { charge ->
                            Column {
                                Text(stringResource(R.string.billing_rated_call, charge.ratedAt.orEmpty(), charge.seconds, charge.amount, charge.currency))
                                charge.gatewayName?.let { Text(stringResource(R.string.billing_used_gateway, it)) }
                                charge.invoiceNumber?.let { Text(stringResource(R.string.billing_posted_invoice, it)) }
                            }
                        }
                    }
                    item { Text(stringResource(R.string.billing_ledger), style = MaterialTheme.typography.titleMedium) }
                    items(info.ledger, key = { "ledger-" + it.id }) { entry ->
                        val kind = when (entry.kind) {
                            "opening" -> R.string.billing_opening
                            "call_debit" -> R.string.billing_call_debit
                            "adjustment" -> R.string.billing_adjustment
                            "reversal" -> R.string.billing_reversal
                            else -> R.string.billing_ledger_entry
                        }
                        Text(stringResource(kind) + " " + entry.amount + " " + entry.currency)
                        entry.reason?.let { Text(it) }
                    }
                }
                is BillingPageView.Invoice -> invoice?.takeIf { it.id == current.id }?.let { entry ->
                    item {
                        Text(entry.number, style = MaterialTheme.typography.titleLarge)
                        Text(stringResource(invoiceStatusLabel(entry.status)))
                        Text(stringResource(R.string.billing_invoice_period, entry.from ?: "—", entry.to ?: "—"))
                        entry.dueDate?.let { Text(stringResource(R.string.billing_due, it)) }
                        entry.subtotal?.let { Text(stringResource(R.string.billing_subtotal, it, entry.currency)) }
                        entry.tax?.let { Text(stringResource(R.string.billing_tax, it, entry.currency)) }
                        Text(stringResource(R.string.billing_invoice_total, entry.total, entry.currency))
                        InvoiceDownload(api, entry, stringResource(invoiceStatusLabel(entry.status))) { exporting = it }
                    }
                }
            }
        }
    }

    val editor = dialog
    val info = detail
    val target = view as? BillingPageView.Account
    if (editor != null && target != null && info != null && info.account.id == target.id) {
        BillingEditor(editor, info, saving, saveFailed, ::back) { first, second, operation, monthly ->
            mutate {
                when (editor) {
                    BillingDialog.Limits -> check(api.updateLimits(target.id, MobileBillingLimits(first, second, monthly)).saved)
                    BillingDialog.Adjustment -> check(api.adjust(target.id, MobileBillingAdjustment(operation, first, second)).saved)
                    BillingDialog.Assignment -> check(api.assign(target.id, MobileBillingAssignment(first, true)).saved)
                    BillingDialog.Draft -> {
                        val created = api.draft(MobileInvoiceDraft(target.id, first, second))
                        navigate(BillingPageView.Invoice(created.id, target))
                    }
                }
            }
        }
    }
}

private fun <T> LazyListScope.billingResults(
    result: BillingPage<T>,
    @StringRes empty: Int,
    key: (T) -> String,
    onPage: (Int) -> Unit,
    row: @Composable (T) -> Unit,
) {
    if (result.data.isEmpty()) item { Text(stringResource(empty)) }
    items(result.data, key = key) { row(it) }
    if (result.lastPage > 1) item {
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            TextButton(onClick = { onPage(result.currentPage - 1) }, enabled = result.currentPage > 1) {
                Text(stringResource(R.string.ring_groups_previous))
            }
            TextButton(onClick = { onPage(result.currentPage + 1) }, enabled = result.currentPage < result.lastPage) {
                Text(stringResource(R.string.ring_groups_next))
            }
        }
    }
}

@Composable
private fun BillingLink(label: String, amount: String, currency: String, onClick: () -> Unit) {
    OutlinedButton(onClick = onClick, modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.fillMaxWidth()) {
            Text(label)
            Text("$amount $currency", style = TextStyle(textDirection = TextDirection.Ltr))
        }
    }
}

@Composable
private fun BillingError(@StringRes message: Int) {
    ManagementFeedback(stringResource(message), isError = true)
}

@Composable
private fun BillingEditor(
    editor: BillingDialog,
    detail: MobileBillingDetail,
    saving: Boolean,
    saveFailed: Boolean,
    onClose: () -> Unit,
    onSubmit: (String, String, String, String?) -> Unit,
) {
    var first by remember(editor) { mutableStateOf(if (editor == BillingDialog.Limits) detail.account.creditLimit.orEmpty() else "") }
    var second by remember(editor) { mutableStateOf(if (editor == BillingDialog.Limits) detail.account.dailyLimit.orEmpty() else "") }
    var monthly by remember(editor) { mutableStateOf(detail.account.monthlyLimit.orEmpty()) }
    val operation = remember(editor) { UUID.randomUUID().toString() }
    val options = detail.extensions.filter { available -> detail.assignedExtensions.none { it.id == available.id } }
    val fields = when (editor) {
        BillingDialog.Limits -> R.string.billing_credit_limit to R.string.billing_daily_limit
        BillingDialog.Adjustment -> R.string.billing_adjustment_amount to R.string.billing_adjustment_reason
        BillingDialog.Draft -> R.string.billing_draft_from to R.string.billing_draft_to
        BillingDialog.Assignment -> null
    }
    val ready = when (editor) {
        BillingDialog.Limits -> true
        BillingDialog.Assignment -> options.any { it.id == first }
        else -> first.isNotBlank() && second.isNotBlank()
    }
    AlertDialog(
        onDismissRequest = { if (!saving) onClose() },
        title = { Text(stringResource(editor.title)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (fields == null) {
                    if (options.isEmpty()) Text(stringResource(R.string.billing_no_extensions))
                    ManagementChoices(
                        options.firstOrNull { it.id == first }?.number ?: stringResource(R.string.ring_groups_select_destination),
                        options.associate { it.id to it.number },
                    ) { if (!saving) first = it }
                } else {
                    OutlinedTextField(first, { first = it }, enabled = !saving, singleLine = true, label = { Text(stringResource(fields.first)) })
                    if (editor == BillingDialog.Limits && detail.budget.monthlySpend != null) {
                        OutlinedTextField(monthly, { monthly = it }, enabled = !saving, singleLine = true,
                            label = { Text(stringResource(R.string.billing_monthly_limit)) })
                    }
                    OutlinedTextField(second, { second = it }, enabled = !saving, singleLine = true, label = { Text(stringResource(fields.second)) })
                }
                if (saveFailed) BillingError(R.string.billing_save_failed)
            }
        },
        confirmButton = {
            Button(onClick = { onSubmit(first.trim(), second.trim(), operation, monthly.trim().takeIf { detail.budget.monthlySpend != null }) }, enabled = ready && !saving) {
                Text(stringResource(R.string.ring_groups_save))
            }
        },
        dismissButton = { TextButton(onClick = onClose, enabled = !saving) { Text(stringResource(R.string.ring_groups_cancel)) } },
    )
}

private fun billingBudgetLabel(status: String) = when (status) {
    "within" -> R.string.billing_budget_within
    "prepaid" -> R.string.billing_budget_prepaid
    "credit" -> R.string.billing_budget_credit
    "monthly" -> R.string.billing_budget_monthly
    "daily" -> R.string.billing_budget_daily
    "disabled" -> R.string.billing_budget_disabled
    else -> R.string.billing_status_unknown
}

private fun invoiceStatusLabel(status: String) = when (status) {
    "draft" -> R.string.billing_invoice_draft
    "issued" -> R.string.billing_invoice_issued
    "paid" -> R.string.billing_invoice_paid
    "overdue" -> R.string.billing_invoice_overdue
    "cancelled" -> R.string.billing_invoice_cancelled
    else -> R.string.billing_status_unknown
}

internal fun remainingDaily(limit: String?, spend: String, reserved: String? = "0"): String? {
    val daily = limit?.toBigDecimalOrNull() ?: return null
    val used = spend.toBigDecimalOrNull() ?: return null
    val held = reserved?.toBigDecimalOrNull() ?: return null
    if (daily.signum() < 0 || used.signum() < 0 || held.signum() < 0) return null
    return (daily - used - held).max(java.math.BigDecimal.ZERO).toPlainString()
}

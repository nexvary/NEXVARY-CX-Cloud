package com.nexvary.cx.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query

@Serializable
data class BillingPage<T>(
    val data: List<T>,
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
)

@Serializable
data class MobileBillingAccount(
    val id: String,
    val name: String,
    val currency: String,
    val balance: String,
    val enabled: Boolean,
    @SerialName("credit_limit") val creditLimit: String? = null,
    @SerialName("daily_limit") val dailyLimit: String? = null,
    @SerialName("monthly_limit") val monthlyLimit: String? = null,
    val type: String? = null,
)

@Serializable
data class MobileBillingBudget(
    val status: String,
    @SerialName("daily_spend") val dailySpend: String,
    val timezone: String,
    val reserved: String? = null,
    @SerialName("weekly_spend") val weeklySpend: String? = null,
    @SerialName("monthly_spend") val monthlySpend: String? = null,
)

@Serializable
data class MobileBillingLedgerEntry(
    val id: String,
    val kind: String,
    val amount: String,
    val currency: String,
    val reason: String? = null,
)

@Serializable
data class MobileBillingReconciliation(val status: String)

@Serializable
data class MobileBillingExtension(val id: String, val number: String)

@Serializable
data class MobileCharge(
    val id: String,
    @SerialName("rated_at") val ratedAt: String? = null,
    @SerialName("billable_seconds") val seconds: Int,
    val amount: String,
    val currency: String,
    @SerialName("gateway_name") val gatewayName: String? = null,
    @SerialName("invoice_number") val invoiceNumber: String? = null,
)

@Serializable
data class MobileBillingDetail(
    val account: MobileBillingAccount,
    val budget: MobileBillingBudget,
    val ledger: List<MobileBillingLedgerEntry>,
    val reconciliation: MobileBillingReconciliation,
    val extensions: List<MobileBillingExtension>,
    @SerialName("assigned_extensions") val assignedExtensions: List<MobileBillingExtension>,
    val charges: List<MobileCharge> = emptyList(),
)

@Serializable
data class MobileInvoice(
    val id: String,
    @SerialName("invoice_number") val number: String,
    @SerialName("period_from") val from: String? = null,
    @SerialName("period_to") val to: String? = null,
    val status: String,
    val total: String,
    val currency: String,
    val subtotal: String? = null,
    val tax: String? = null,
    @SerialName("due_date") val dueDate: String? = null,
)

@Serializable
data class MobileInvoicePage(val invoices: BillingPage<MobileInvoice>)

@Serializable
data class MobileBillingLimits(
    @SerialName("credit_limit") val credit: String,
    @SerialName("daily_limit") val daily: String,
    @SerialName("monthly_limit") val monthly: String? = null,
)

@Serializable
data class MobileBillingAssignment(@SerialName("extension_id") val extensionId: String, val assigned: Boolean)

@Serializable
data class MobileBillingAdjustment(
    @SerialName("operation_id") val operationId: String,
    val amount: String,
    val reason: String,
)

@Serializable
data class MobileInvoiceDraft(
    @SerialName("account_id") val accountId: String,
    @SerialName("period_from") val from: String,
    @SerialName("period_to") val to: String,
)

@Serializable
data class BillingSaved(val saved: Boolean)

interface BillingApiService {
    @GET("api/mobile/v1/billing/accounts")
    suspend fun accounts(@Query("page") page: Int): BillingPage<MobileBillingAccount>

    @GET("api/mobile/v1/billing/accounts/{id}")
    suspend fun account(@Path("id") id: String): MobileBillingDetail

    @PATCH("api/mobile/v1/billing/accounts/{id}/limits")
    suspend fun updateLimits(@Path("id") id: String, @Body limits: MobileBillingLimits): BillingSaved

    @PATCH("api/mobile/v1/billing/accounts/{id}/extensions")
    suspend fun assign(@Path("id") id: String, @Body assignment: MobileBillingAssignment): BillingSaved

    @POST("api/mobile/v1/billing/accounts/{id}/adjustments")
    suspend fun adjust(@Path("id") id: String, @Body adjustment: MobileBillingAdjustment): BillingSaved

    @GET("api/mobile/v1/billing/invoices")
    suspend fun invoices(@Query("page") page: Int): MobileInvoicePage

    @GET("api/mobile/v1/billing/invoices/{id}")
    suspend fun invoice(@Path("id") id: String): MobileInvoice

    @POST("api/mobile/v1/billing/invoices")
    suspend fun draft(@Body period: MobileInvoiceDraft): MobileInvoice
}

// Repeated settlement snapshots must not create duplicate Compose keys or conceal a conflicting debit.
internal fun MobileBillingDetail.reviewedFor(accountId: String): MobileBillingDetail {
    check(account.id == accountId)
    val unique = linkedMapOf<String, MobileCharge>()
    for (charge in charges) {
        check(charge.id.isNotBlank() && charge.currency == account.currency)
        val previous = unique.put(charge.id, charge)
        check(previous == null || previous == charge)
    }
    return if (unique.size == charges.size) this else copy(charges = unique.values.toList())
}

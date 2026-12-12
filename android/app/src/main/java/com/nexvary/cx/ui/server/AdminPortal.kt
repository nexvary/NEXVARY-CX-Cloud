package com.nexvary.cx.ui.server

import androidx.annotation.StringRes
import com.nexvary.cx.R
import com.nexvary.cx.data.model.ServerCapabilities
import java.net.URI

internal enum class AdminPage(val path: String, @StringRes val label: Int) {
    Dashboard("/dashboard", R.string.server_ui_dashboard),
    Operations("/settings/operations", R.string.server_ui_operations),
    Server("/settings/server", R.string.server_ui_settings_server),
    Backup("/settings/backup", R.string.server_ui_backup),
    Mail("/email", R.string.server_ui_mail),
    Administrators("/settings/super-administrators", R.string.server_ui_super_admins),
    Organization("/settings/organization", R.string.server_ui_organization),
    Users("/settings/users", R.string.server_ui_users),
    Security("/settings/security", R.string.server_ui_security),
    Mfa("/settings/mfa/enroll", R.string.server_ui_mfa),
    Pairing("/settings/devices/pair", R.string.server_ui_pairing),
    Guide("/admin", R.string.server_ui_admin_guide),
    Telephony("/settings/integrations", R.string.server_ui_telephony),
    Extensions("/pbx/extensions", R.string.server_ui_extensions),
    Gateways("/pbx/trunks", R.string.server_ui_gateways),
    Inbound("/pbx/inbound-routes", R.string.server_ui_inbound),
    Outbound("/pbx/outbound-routes", R.string.server_ui_outbound),
    Fax("/pbx/fax", R.string.server_ui_fax),
    Records("/call-center/records", R.string.server_ui_records),
    Messages("/sms", R.string.server_ui_messages),
    Tickets("/crm/tickets", R.string.server_ui_tickets),
    Billing("/billing/accounts", R.string.server_ui_accounts),
    Voice("/voice-ai", R.string.server_ui_voice),
    Contact("/info/contact-developer", R.string.server_ui_contact),
}

// Navigation hints only. The web session must authenticate and authorize every operation.
internal fun adminPages(caps: ServerCapabilities?): List<AdminPage> = buildList {
    add(AdminPage.Dashboard)
    if (caps?.serverOperations == true) add(AdminPage.Operations)
    if (caps != null && (caps.platformDiagnostics || caps.tenantAdministration)) {
        add(AdminPage.Server)
        add(AdminPage.Backup)
        add(AdminPage.Mail)
        if (caps.platformAdministrators) add(AdminPage.Administrators)
        add(AdminPage.Organization)
        add(AdminPage.Users)
        add(AdminPage.Security)
        add(AdminPage.Pairing)
        add(AdminPage.Guide)
        add(AdminPage.Telephony)
        if (caps.nativePbx) {
            add(AdminPage.Extensions)
            add(AdminPage.Gateways)
            add(AdminPage.Inbound)
            add(AdminPage.Outbound)
            add(AdminPage.Fax)
        }
        add(AdminPage.Records)
        add(AdminPage.Messages)
        add(AdminPage.Tickets)
        add(AdminPage.Billing)
        add(AdminPage.Voice)
    }
    add(AdminPage.Mfa)
    add(AdminPage.Contact)
}

internal fun adminPortalUrl(pairedServer: String, page: AdminPage): String? {
    val server = runCatching { URI(pairedServer) }.getOrNull() ?: return null
    if (!server.scheme.equals("https", ignoreCase = true) || server.host.isNullOrBlank()
        || server.rawPath !in listOf("", "/") || server.rawUserInfo != null || server.rawQuery != null || server.rawFragment != null
        || (server.port != -1 && server.port !in 1..65535)
    ) return null

    return URI("https", null, server.host, server.port, page.path, null, null).toASCIIString()
}

package com.nexvary.cx.ui

import androidx.compose.runtime.Composable
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import com.nexvary.cx.phone.CxRoot
import com.nexvary.cx.phone.PhoneShell
import com.nexvary.cx.ui.server.BillingScreen
import com.nexvary.cx.ui.server.CallFlowsScreen
import com.nexvary.cx.ui.server.CrmContactsScreen
import com.nexvary.cx.ui.server.ExtensionsScreen
import com.nexvary.cx.ui.server.GatewaysScreen
import com.nexvary.cx.ui.server.IvrScreen
import com.nexvary.cx.ui.server.OperatorScreen
import com.nexvary.cx.ui.server.RecordingsScreen
import com.nexvary.cx.ui.server.OrganizationsScreen
import com.nexvary.cx.ui.server.PhoneProvisioningScreen
import com.nexvary.cx.ui.server.RingGroupsScreen
import com.nexvary.cx.ui.server.ServerScreen
import com.nexvary.cx.ui.server.SipProfilesScreen
import com.nexvary.cx.ui.server.SmsInboxScreen
import com.nexvary.cx.ui.server.QueuesScreen
import com.nexvary.cx.ui.server.FaxScreen
import com.nexvary.cx.ui.server.VoicemailScreen

sealed class Route(val path: String) {
    object Home : Route("home")
    object Server : Route("server")
    object Extensions : Route("extensions")
    object Gateways : Route("gateways")
    object Organizations : Route("organizations")
    object RingGroups : Route("ring_groups")
    object Ivr : Route("ivr")
    object SipProfiles : Route("sip_profiles")
    object PhoneProvisioning : Route("phone_provisioning")
    object Operator : Route("operator")
    object Recordings : Route("recordings")
    object SmsInbox : Route("sms_inbox")
    object Queues : Route("queues")
    object Fax : Route("fax")
    object Voicemail : Route("voicemail")
    object CallFlows : Route("call_flows")
    object Billing : Route("billing")
    object CrmContacts : Route("crm_contacts")
}

@Composable
fun NavGraph() {
    CxRoot { model, theme, setTheme, lang, setLang ->
        val navController = rememberNavController()
        NavHost(navController = navController, startDestination = Route.Home.path) {
            composable(Route.Home.path) {
                PhoneShell(model, theme, setTheme, lang, setLang) { navController.navigate(it.path) }
            }
            composable(Route.Server.path) {
                ServerScreen(
                    onBack = { navController.popBackStack() },
                    onExtensions = { navController.navigate(Route.Extensions.path) },
                    onGateways = { navController.navigate(Route.Gateways.path) },
                    onOrganizations = { navController.navigate(Route.Organizations.path) },
                    onRingGroups = { navController.navigate(Route.RingGroups.path) },
                    onIvr = { navController.navigate(Route.Ivr.path) },
                    onSipProfiles = { navController.navigate(Route.SipProfiles.path) },
                    onPhoneProvisioning = { navController.navigate(Route.PhoneProvisioning.path) },
                    onOperator = { navController.navigate(Route.Operator.path) },
                    onRecordings = { navController.navigate(Route.Recordings.path) },
                    onSmsInbox = { navController.navigate(Route.SmsInbox.path) },
                    onQueues = { navController.navigate(Route.Queues.path) },
                    onFax = { navController.navigate(Route.Fax.path) },
                    onVoicemail = { navController.navigate(Route.Voicemail.path) },
                    onCallFlows = { navController.navigate(Route.CallFlows.path) },
                    onBilling = { navController.navigate(Route.Billing.path) },
                    onCrmContacts = { navController.navigate(Route.CrmContacts.path) },
                )
            }
            composable(Route.Gateways.path) {
                GatewaysScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Organizations.path) {
                OrganizationsScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.RingGroups.path) {
                RingGroupsScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Ivr.path) {
                IvrScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.SipProfiles.path) {
                SipProfilesScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.PhoneProvisioning.path) {
                PhoneProvisioningScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Operator.path) {
                OperatorScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Recordings.path) {
                RecordingsScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.SmsInbox.path) {
                SmsInboxScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Queues.path) {
                QueuesScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Fax.path) {
                FaxScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Voicemail.path) {
                VoicemailScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.CallFlows.path) {
                CallFlowsScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Billing.path) {
                BillingScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.CrmContacts.path) {
                CrmContactsScreen(onBack = { navController.popBackStack() })
            }
            composable(Route.Extensions.path) {
                ExtensionsScreen(onBack = { navController.popBackStack() })
            }
        }
    }
}

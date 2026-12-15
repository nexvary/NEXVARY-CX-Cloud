# Provider boundary · review on 2026-12-15

[Carrier](../../app/Services/Identity/Carrier.php) resolves the configured profile. Missing capabilities are unknown and have no effect on permission. [Review](../../app/Services/Identity/Review.php) requires an enabled adapter, current attested policy, route, line and number authorization. [TelnyxService](../../app/Services/Telnyx/TelnyxService.php) reads one exact active inventory ID with the existing credentials. This does not verify ownership of external numbers. No provider CDR retrieval, account mutation, untrusted headers or automatic CLI substitution.

Read with the [nine-column capability register](CALLER-IDENTITY-PROVIDER-MATRIX.md). All account and field checks remain pending. Provider CDR availability is unknown for each account. The only enabled profile is Telnyx. The others have denial tests only. For each provider the linked evidence limits the claim.

| Profile | Reviewed source | Account and trunk boundary |
| --- | --- | --- |
| Telnyx | [Reference](https://support.telnyx.com/en/articles/3546251-caller-id-number-policy) | Valid origination required. D35 with 403 maps to invalid origin only on explicit evidence. Inventory HTTP fakes and synthetic bridge. |
| Twilio | [Reference](https://help.twilio.com/articles/223132147-Does-Elastic-SIP-Trunking-alter-the-caller-ID-on-calls) | Project number or verified E.164 caller number. |
| VoIP.ms | [Reference](https://wiki.voip.ms/article/Caller_ID) | DID or verified caller number. Specific trunk privacy remains unqualified. |
| DIDWW | [Reference](https://doc.didww.com/voice/outbound-trunks/caller-id-cnam-out.html) | Trunk CLI settings must allow the DID or verified number. |
| Vonage | [Reference](https://developer.vonage.com/en/voice/voice-api/concepts/numbers?source=voice) | SIP-specific PAI before From. External registration subject to territory. |
| Bandwidth | [Reference](https://www.bandwidth.com/support/en/articles/12822928-pbx-integration-guide) | Outbound E.164 plan. No inferred API privacy support. |
| Flowroute | [Reference](https://flowroute.com/solutions/pbx-and-phone-systems/freeswitch/) | FreeSWITCH integration reference only. CNAM does not prove presentation. |
| Wavix | [Reference](https://wavix.com/sign-in) | Public material insufficient for asserted identity or privacy. |
| QuestBlue | [Reference](https://customer.questblue.com/assets/files/FusionPBX.pdf#page=3) | Specific configuration example uses caller ID in From. No generalization. |
| Sinch | [Reference](https://developers.sinch.com/docs/functions/cli/commands/sip-trunking) | Trunk switch documented. No proof of number authorization. |
| Generic SIP | No specific contract | Unknown. No dynamic selection or assumed privacy. |

## International policy

Composer locked [libphonenumber-for-php-lite](https://github.com/giggsey/libphonenumber-for-php-lite) 9.0.45, Apache-2.0, PHP ^8.1 compatible with project PHP 8.3. The normalized E.164 value must round-trip. National input requires explicit region. The existing dialer still requires international entry. Shared calling codes resolve by metadata, and fixed-or-mobile stays ambiguous. Do not infer a current network. GCC and EEA group predicates coexist with exact region, prefix, tenant and route controls. CallerPrivacy still restricts private use to approved EG mobile ranges. No number plan implies carrier eligibility.

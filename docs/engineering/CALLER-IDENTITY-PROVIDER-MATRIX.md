# Provider compatibility · 2026-12-15

The linked source in each row applies to every assessed cell in that row. U means Unknown in the reviewed material, S Supported by documentation, R Restricted by account, destination or policy, F Field Verification Required. No cell is marked Unsupported without an explicit prohibition. Production behavior needs a separate account-specific check for every provider. A DID inventory lookup does not prove external number authorization.

| Provider / evidence | Verified CLI | Owned DID | External CLI | Per call | CLIR | Display name | Destination | Verification API | Rejection |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| [Telnyx policy](https://support.telnyx.com/en/articles/3546251-caller-id-number-policy) · [inventory SDK](https://github.com/team-telnyx/telnyx-node/blob/master/src/resources/phone-numbers/phone-numbers.ts) | R | S | U | R | R | U | R | U | 403 D35 invalid CLI |
| [Twilio Elastic SIP](https://help.twilio.com/articles/223132147-Does-Elastic-SIP-Trunking-alter-the-caller-ID-on-calls) | S | S | R | F | U | U | U | U | U |
| [VoIP.ms](https://wiki.voip.ms/article/Caller_ID) | S | S | R | F | U | U | U | U | U |
| [Vonage](https://developer.vonage.com/en/voice/voice-api/concepts/numbers?source=voice) | R | R | R | F | U | U | R | U | U |
| Bandwidth | U | U | U | U | U | U | U | U | U |
| [DIDWW](https://doc.didww.com/phone-numbers/verified-numbers/how-to-guides/use-verified-numbers-as-cli.html) | R | U | R | F | U | U | U | U | U |
| [Flowroute](https://developer.flowroute.com/docs/set-up-caller-id-name-for-phone-number/) | U | S | U | U | U | R | U | U | U |
| [Wavix FAQ](https://wavix.com/faq/sip-trunk) | U | U | U | U | U | U | U | U | U |
| [QuestBlue terms](https://questblue.com/terms-of-service/) | U | U | U | U | U | U | U | U | U |
| [Sinch trunk flag](https://developers.sinch.com/docs/functions/cli/commands/sip-trunking) | U | U | U | U | U | U | U | U | U |
| Generic SIP | U | U | U | U | U | U | U | U | U |

## Implementation boundary

Only the Telnyx profile can resolve new grants. Its number policy prioritizes PPI over PAI, then RPID and From. Never forward endpoint assertions. Privacy requires a valid originating number even when presentation is withheld. International EEA requirements differ. The current Egyptian mobile destination allowlist is an application restriction. No live carrier was contacted for qualification.

Twilio requires a project number or verified E.164 identity. VoIP.ms documents verified third-party numbers. Vonage documents PAI before From and geographical constraints. DIDWW requires trunk permission for verified numbers. Flowroute CNAM storage (up to 15 characters) gives no recipient display guarantee. A Sinch switch for CLI does not establish verification behavior. No sufficient SIP-specific evidence was obtained for Bandwidth, Wavix or QuestBlue. Do not infer trunk features from programmable voice APIs.

Before enabling a new adapter, record the current carrier policy, account authorization, header precedence, restrictions, denial mapping and synthetic bridge tests. With separate owner authorization compare provider records and actual recipient display on each supported route.


## CX13-CID-B qualification follow-up

See the [new adapter review](CARRIER-ADAPTER-ARCHITECTURE.md) for updated trunk references, account restrictions, deny-by-default profiles, license and country resolution.

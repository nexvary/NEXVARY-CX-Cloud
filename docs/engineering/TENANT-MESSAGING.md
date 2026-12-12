# Tenant messaging policy (development)

A server administrator can provision a tenant policy on a test deployment
with `php artisan nexvary:sms:configure <tenant-uuid> < /protected/policy.json`
under the application account. Use a private input stream or a local file
restricted to that account and remove the plaintext securely after use.
Never pass credentials on the command line. No provider request is made
during provisioning. Keep the application key in encrypted recovery storage.

The JSON object has these fields.

| Field | Meaning |
| --- | --- |
| api_key | Secret API credential for the organization's own account |
| profile | Messaging profile UUID for that account |
| webhook | Base64 Ed25519 public key for signed events |
| senders | List of approved E.164 numbers already active for SMS on this tenant |
| monthly_usd_micros | Nonnegative integer monthly reservation limit in millionths of a US dollar. Zero blocks new submissions. |
| rates | Object mapping E.164 prefixes including the leading plus sign to positive integer micro-USD per part. The longest match wins. |

Use reviewed rates which include applicable fees. No tariff is inferred.
A missing rate blocks a policy-controlled send. The server validates the
confirmed quote, reserves budget once in the transaction creating a message
and locks the tenant row. Reservations are conservative and persist through
failures, opt-outs and ambiguous outcomes. The ledger resets by UTC month.
Changes to credentials, profile, rate table, policy or month hold earlier
bound submissions. Provider invoices may differ from local estimates.
Set provider-side limits independently. No reconciliation or automatic refunds.

The server stores the policy encrypted under the application key. A corrupt
policy disables sends for its organization. Unconfigured organizations
continue using their existing global settings with no local price estimate.
Only provisioned accounts use this budget. Incoming events for a scoped
account require its signature and matching messaging profile. Validate
actual provider events separately before connecting live traffic. Android sending is a separate one-hour MFA-paired grant for numeric SMS.

## Optional one-way name in web compose

Omit `brand_routes` unless the account owner has verified the destination
country, network and messaging profile authorization for NEXVARY. Check
the [provider requirements](https://support-v2.telnyx.com/en/articles/4371498-sending-alphanumeric-sms-sender-id)
and required registrations before enabling a route. Store approvals in
the encrypted policy using destination prefixes with the leading plus.
Each value has an `approval` reference, a UTC `until` date in YYYY-MM-DD
format and a positive per-part `usd_micros` rate. Use narrow prefixes
where a country code spans networks with different requirements.
This control conservatively excludes all +1 destinations. It cannot
independently confirm carrier approval or resolve number portability.

New web messages use the approved numeric sender by default. The optional
checkbox changes just that message to NEXVARY and identifies the route as
one-way before confirmation. The longest matching approval controls the
price and expiry. Missing or expired approval blocks branded submission.
The worker checks approval and recipient opt-outs before dispatch. No
fallback to another sender occurs after refusal. Ordinary replies keep
the numeric conversation and numeric rate. A nullable sender_id column
records the actual selection. The mobile sending flow stays numeric.
External approval and delivery are pending. No test verifies display of
the name on a real handset.

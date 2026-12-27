# Update 18 · Billing and outbound checks

Billing source `f37930a`, web and privacy source `cb8adc0`. Local checks only. The Update 17 evidence and all 253 original criteria are retained.

## Pricing and settlement

Run `python3 scripts/qa-call-pricing.py` from a checkout with Composer dependencies and PHP BCMath. Seed 18 generates 1,000 tariffs with 100 durations each. Python Decimal independently checks the retail quote and both supplier policies. All 100,000 cases matched. This generated sample is independent of the reported 905 cases, whose original rows were unavailable.

Use this header for new supplier contracts.

```csv
gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds,rounding_policy
unassigned,44,USD,0.60,0,30,60,elapsed
```

* `elapsed` follows retail. Below the minimum, bill the minimum. From the minimum onward round elapsed time up to an increment measured from call start.
* `after_minimum` charges the initial block then rounds additional time up in whole increments. Existing seven-column supplier files retain this convention and their fingerprint. Choose the policy according to the signed contract. Changing policy changes the comparison fingerprint.
* With the example terms at 31 seconds, retail and elapsed cost USD 0.600000. The initial-block contract costs USD 0.900000. Zero seconds incur no setup charge. The per-minute calculation rounds once to micro-units.

The ledger and charge ceiling remains 999999999.999999 in either direction. Wider reservation storage remains readable. Admission checks both individual charges and projected balance including outstanding holds. CSV imports reject terms whose first second already exceeds capacity. Existing postings are unchanged. No automatic historical repricing or account adjustment runs.

The minute scheduler runs `nexvary:billing:release-expired-holds` on up to 500 reservations after a five-minute grace period beyond the switch deadline. It locks the tenant and account, rechecks the missing CDR and releases capacity without inventing an end time. This assumes the switch enforces its configured deadline. If a late call arrives after funds have been spent, settlement can reduce the account below its spending limit. Monitor late deliveries and negative balances. The original tariff snapshot still applies. The first conflicting duration or end time is retained in `cdr_settlement_conflicts`. Review independently before any correction. Disputed debits are excluded from matched profit. No automatic financial reversal or operator resolution workflow was added.

New invoices store currency precision separately and round tax once on the rounded subtotal. The default is two places for unlisted codes. Earlier invoices stay at two places. PostgreSQL widens invoice columns to numeric(17,4), preserving the integer range. Plan for a table lock during migration. Downgrade refuses to discard precision or unresolved CDR evidence. Postpaid credit availability is reported only for a period including the current instant. Partial reports suppress overall and gateway percentage margins.

## Isolated telephony

FreeSWITCH 1.10.11 in Docker with network mode none, image digest `sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8`. Two SIPp 3.6.1 processes and a loopback Sofia gateway used synthetic identities. No trunk registration, provider network, paid call or handset was involved.

An initial bridge and a second bridge with the repository's outbound-admission.lua both completed. The second used a local HTTP stub for the admission response. Laravel admission and CDR handling were checked separately in PostgreSQL tests. The reviewed path preserved the plus sign, emitted one Privacy id header and one asserted identity to the simulated gateway, with no internal privacy marker, preferred identity or remote party ID. Both dialogs completed INVITE, 200, ACK, BYE and 200. Synthetic 20 ms PCMU probes delivered 98 of 100 marked packets in each direction. This does not measure speech quality or establish the cause of the two missing packets. A contradictory privacy marker produced 403 and zero gateway calls. No visible retry occurred.

Telnyx private mode remains restricted to approved lines, routes, bound caller identity and the existing Egyptian mobile scope. SignalWire and generic SIP cannot inherit a Telnyx private policy. The browser dialer validates plus-prefixed E.164 strings and shows numeric SIP rejections. It does not add private dialing.

## Remaining external verification

| ID | Evidence still needed |
| --- | --- |
| X7 | Correlate an actual sanitized device failure with server and proxy diagnostics. |
| X10 | Correlate a reviewed handset target with an authorized carrier INVITE. |
| X11 | Confirm intelligible speech on physical endpoints in both directions. |
| X12 | End calls from each physical endpoint and check channels and holds. |
| X13 | Check real hit targets on small and large devices under both navigation modes. |
| X14 | Measure registration recovery and media separately on locked Wi-Fi and cellular handovers. |
| X15 | Verify recipient display with separate carrier and receiver authorization. |

No field item is closed by a simulated gateway. B71 also requires an independently sourced authorized supplier statement.

## Regression evidence

* PHP 8.4.29 and PostgreSQL 17.12 over a private socket. The pricing, admission, CDR, phone, invoice, statement, profit, reconciliation, CRM and shared tariff suites passed 105 tests with 2,567 assertions. ConcurrentInvoiceTest passed separately with 14 assertions. LedgerIntegrity, NumberTranslation, ScheduledRate, SipProfileLifecycle, TrunkLifecycle, MobileExtensionPairing and SipProviderPresets passed 138 tests with 2,208 assertions. Total 244 tests with 4,789 assertions.
* The recovery fixture withheld the CDR, kept the reservation during grace, ran expiry twice, denied reuse of the original UUID, accepted late delivery after repricing, replayed the same CDR, then sent conflicting end times. It retained one debit and one conflict. No real ledger was connected.
* The migration test moved a two-place historical KWD invoice at the previous maximum through upgrade and downgrade. A subsequent three-place invoice blocked lossy rollback. JPY, KWD and CLF fixtures verified tax rounding and issue.
* The web build, TypeScript, targeted ESLint and four RTC bridge tests passed. Chromium rendered the Arabic and English draft invoices to PDF and both account-statement locales with complete and incomplete history. The browser statement run repeats seven tests already counted above.
* Update 17 register checks and the outbound admission shell fixture passed. No Debian system restore was executed. The restore inventory was expanded to include the hold records, invoice links, provider comparisons and conflict table.
* Android source `147be4c` passed `:app:testDebugUnitTest` with 98 local JVM tests on JDK 21 and Android SDK 35. The network observer refreshes registration without redialing, and the call frame includes tappable system insets. No physical device, instrumented UI or carrier qualification was run.

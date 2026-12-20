# Update 17 engineering handoff

## Billing deployment evidence

[Batch 04](batch-04-closure.md) and [recovery checks](batch-04-recovery.md) verified B44 on `d15f237d88eaf6332b5186c8f378bac46f2dd8bb`. The [register](acceptance.jsonl) has 173/253 verified and 80 open across core 119/152, billing 46/86 and outbound 8/15. B71 still requires an independent authorized supplier statement.

## Package qualification on 0717ac55

[Results, decisions and unsigned artifacts](closure.md) supersede the counts below. Q/R/V/F total 119/152 with 10 of the original 43 closed, 33 remaining and no identified historical regression. B 39/86 and X 8/15 are separate. The selected Android 15 suite passed 35/35. All nine additional connected methods passed separately. Recipient display, physical devices and signed upgrade remain unverified.

## Historical evidence

## Continuation from 5e70b80

The implementation under review is [898f883](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/898f8835e3681357cecf08d8ee4d37775b03c6c4). The evidence below comes from several revisions. Only checks explicitly tied to that full revision can qualify its binaries. Older builds and historical results below remain separate.

- [Phase A · all 86 billing and 15 outbound criteria](billing-outbound.md)
- [Phases B and C · all 43 outstanding queue, recording, voicemail and fax conditions](open-conditions.md)
- [Phase D · checks, limitations and release gates](continuation.md)
- [100 cycles after the OPTIONS fix](probe-cycles.csv) and [the earlier run](cycles.csv)

The fixed cohort still contains 27 blocked, 12 partial and four field requirements. No full closure or newly demonstrated regression in the 109 historical results. Run both register checks before changing statuses. Run the cycle parser against the private log from one complete run only.

```sh
python3 -B docs/engineering/update17/test_acceptance.py
python3 -B docs/engineering/update17/test_cycles.py
python3 -B docs/engineering/update17/lab/summarize.py PRIVATE_RUN_LOG > cycles.csv
```

## Previous handoff

2026-12-18 UTC · [Draft PR 14](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/14) · feature/cx-update-17 into feature/cx-update-16. Internal isolated testing only. Development publication withheld. Physical and carrier qualification pending. Production blocked.

The signed [16.5 source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/dcb5968a79625ed8f7bdc2311749291ad8997fb6) precedes [the branch point](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/47eb5c3caab93acaec350f44dd52e7d1b5953539) by documentation and post-publication checks. The unsigned build source is **b59c36c82fb4a416c8cc6c1cfde6dc6f84e2076c**. Later probes and these notes are outside both binaries. Keep the source SHA separate from the latest PR head.

## Acceptance

[253 records in JSON Lines](acceptance.jsonl) preserve the [original criteria](../PHASE-12-ACCEPTANCE.md), legacy implementation notes and individual evidence. For Q/R/V/F the scoped 16 through 16.5 [acceptance increments](../CURRENT-ACCEPTANCE.md) supersede older rows. Retain the historical B and X states where this exercise covers only one clause. Status refers to the original requirement. A narrower result does not promote an ID. No demonstrated loss of a prior scoped closure. Historical evidence was not all independently repeated.

| Group | Before | After | Still open |
|---|---|---|---|
| Q | 40/42 | 40/42 | 4, 23 |
| R | 24/36 | 24/36 | 2, 3, 5–7, 11, 13, 14, 22, 24, 25, 29 |
| V | 21/35 | 21/35 | 1, 2, 5, 7, 12, 13, 15, 19–21, 24, 25, 34, 35 |
| F | 24/39 | 24/39 | 2, 5, 9, 11, 12, 14, 16, 21, 23–26, 35, 36, 39 |
| B | 24/86 | 24/86 | 32 partial, 29 blocked, 1 implemented without verification |
| X | 6/15 | 6/15 | 1 partial, 2 implemented without verification, 6 field gates |

## Evidence

Each row links to its diff and tests. The final local suite used Debian 13 and isolated PostgreSQL 17.12. PHP 8.3.38 and 8.5.14 each passed 780 tests with 11,765 assertions. Six skips per run were separately exercised in disposable fixtures. Two-worker last-minute admission and both legal-hold/retention orders passed 18 assertions in aggregate. Managed gateway, inbound and outbound fixtures passed 432, 31 and 7 respectively. Those managed checks use the FusionPBX integration. The local identity policy remains restricted to its supported mode.

| Change | Observation and scope | Residual risk or next check |
|---|---|---|
| [a694e156](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/a694e156) | Scoped candidate workflows and successor counters. Initial branch scan reported an existing public publisher digest in the rehearsal script. Subsequent exact-source scans passed without suppressing it. | Keep central branch review. |
| [52482174](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/52482174) | Mandatory reservation with no price returned HTTP 200 before the fix. Review now denies with 403 and tariff_unavailable. Phone tests cover replay through invoice. Android shows domain, unconfirmed privacy and differentiated 419/503 guidance. | Collect a redacted device trace before attributing the historical incident. |
| [2698fe63](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/2698fe63) | Changed private intent previously reused a UUID with HTTP 200. Bound retries to funding, policy and switch intent. Tested 39 reference vectors for 1/1, 30/6 and 60/60. | Exercise real multi-leg provider settlement separately. |
| [b3460020](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/b3460020) | Reproduced and corrected callback claim time-zone mismatch, temporary sealing undercount, unsafe deletion with conflicting voicemail state and uncertain fax page counts. Suppress ambiguous key 9 and privacy. | Keep uncertain fax jobs held. Recheck hard concurrent quota, live MWI and failover. |
| [5359215b](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5359215b) | A SIPp 403 after caller answer incorrectly incurred two seconds. Managed voice now uses bridge evidence, omits pre-bridge time and releases the failed hold. Scoped API and Android show the posted retail debit. | Fax has distinct answer semantics. Installer initially rejected the new migration. |
| [d4d72be5](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/d4d72be5) | Pinned migration in both installers. Added fail-closed publication verifier. | Only syntax and rejection of invalid inputs checked until publication. |
| [b59c36c8](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/b59c36c8) | Read-only scheduled tariff preview at the first applicable UTC window. Exact migration history and tamper tests passed. Removed generated bytecode from the previous batch. | Portfolio preview and provider reconciliation remain open. |
| [07a4755f](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/07a4755f) | Docker probe now checks both a stripped retry and a true repeat of the reviewed route. Test-only change. The outbound step, both scans and [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50382433131) passed. | [Follow-up run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50382445037) has a different SHA. |

### Six attempts in one disposable account

Run [the lab](lab/run.sh) from this checkout with Docker, Composer dependencies matching the source lock and access to the pinned test image. Image preparation retrieves tools. The runtime shares one isolated loopback namespace with no external network. The login, repeated preview and history requests use the actual Laravel HTTP kernel in process. FreeSWITCH originates a synthetic caller with injected authenticated line variables. This bypasses handset registration and Nginx. The admission Lua uses mod_curl and mod_xml_cdr reports the caller leg. The SIPp destination never routes externally.

The two reviews agreed on normalized Egyptian-format digits, route, gateway, private intent and USD 0.600000 per first minute. The fixture starts at USD 4.00 with one-second increments and a 45-second limit. Each attempt has one matching destination INVITE and one authorized PAI. No PPI, RPID or private review marker reached the peer. The probe matches each UUID to the reservation, tenant, CDR and charge. RTP columns are packet count increases in/out at the two switch legs. Packet counts do not measure intelligibility.

| Attempt | Privacy id | Outcome | RTP A and B | Billed seconds | USD | Hold |
|---|---|---|---|---:|---:|---|
| 1 | absent | normal clearing | 67/67 and 69/70 | 4 | 0.04 | released |
| 2 | present | normal clearing | 67/67 and 66/66 | 4 | 0.04 | released |
| 3 | absent | normal clearing | 67/67 and 70/70 | 5 | 0.05 | released |
| 4 | present | 403 rejected | — | 0 | 0 | released |
| 5 | absent | 486 busy | — | 0 | 0 | released |
| 6 | present | 408 timer expiry response | — | 0 | 0 | released |

All attempts ended with zero active channels. No visible fallback. USD 3.87 remained. Two draft requests produced one invoice of USD 0.13, matching three posted entries in authenticated line history. The three failures were nonbillable. Durations vary with the host. A previous four-attempt run including 403 totaled 16 seconds and USD 0.16. These runs are independent. A scripted 408 does not establish behavior during physical network loss.

### Two-page fax

The [isolated SIP test](lab/fax.py) creates a synthetic PDF and invokes the actual CX FaxTransmitDocument renderer with Ghostscript. FreeSWITCH 1.10.11 on two loopback SIP profiles starts on PCMU. A 1.2 s silence preamble and a paced sender are part of the fixture. Without media priming an early attempt stalled. The test starts txfax and rxfax directly, bypassing the outbox and carrier.

| Lab job | SDP | Result |
|---|---|---|
| dc9a1313-ba3c-4ac9-a24b-bc5c12534169 | Two distinct image ports, UDPTL T.38 | Sent 2, received 2 |
| 36bc64e4-6f0b-4ed9-8c2c-b72b16ffc7b1 | Image offer refused with 488, PCMU fallback permitted | Sent 2, received 2 with reversed source page order |

Raw images differ. The station banner displaced the content by 32 rows at 204 × 196 dpi. Both 1728 × 2156 pages retained the exact source pixels below this banner in order. The test requires all displaced bottom rows to be white. It does not establish safety for edge-to-edge documents. Separate in-memory G.711 and T.38 tests passed both directions, and interrupted T.38 returned sender code 20. Open items include a mandatory no-fallback route, untrusted-input isolation, a complete application round trip, provider acceptance and Android receipt. No human-read inference.

### Other checks

- Queue and contact-center labs passed eight strategies, wrap-up, two, five and ten agents, full admission, abandonment, no-agent timeout, recovery and distinct simultaneous bridges. Continuity through a switch crash remains unverified.
- The isolated voicemail lab passed 106 assertions. The four-module regression suite also covers conflicting state and file boundaries. Do not infer SIP PIN resistance, instantaneous notifications, physical recording consent, protected capture, T.38 negotiation or multipage receipt from those checks. Preserve the original recovery keys including 16.1.
- Production web build, types, lint, navigation and Chromium navigation, recording player and invoice print probes passed on the same UI code. Five standalone Kotlin diagnostic tests passed locally. Android device results are tracked separately below. Polling cannot establish push latency.
- Both installer migration guards and 15 managed recovery tests passed locally. The hosted [native matrix](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380710000) passed 22 to 23 on Debian 12 and 13. Each exercised the isolated 109/110 bridge with two PCMU tones, HTTPS review, backup and restore across 78 tables with selected row checks, refused database connections, full tmpfs and incomplete archive rejection. These are isolated rehearsal signatures.

### Candidate and protected release

[Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380710157), [push scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380709988), [PR scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380979955), native matrix and [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380709940) succeeded on the build source. Android ran unit tests, built the internal release and completed 33 instrumentation tests on Android 15. [PR integration](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380979949) failed the outbound reservation step. Keep this red result separate from the follow-up fixture. Publication remains blocked.

GitHub reports the following SHA-256 values for temporary Actions artifact ZIPs. Independent download was denied by the artifact storage endpoint twice. These values cannot be used as signatures or as digests of the enclosed files.

| Unsigned artifact | GitHub ZIP SHA-256 |
|---|---|
| [Panel 23](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380710000/artifacts/17262733683) | c268f63fc345dcbd2b1b3a204f9e2125c612b6ce3193262685f96599728ce746 |
| [Internal Android 1.0.17 (25)](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50380709940/artifacts/17265435405) | 2c0b99ce8b821cd3cedcc39514c8188d6de6d169ebd0b1beb4484f7f724d268b |

The central release custodian must first qualify one exact source including the updated probe, rerun all required checks and verify both build receipts. Confirm current counters before rebuilding. The protected release-signing environment allowed 14, 15 and 16 only during inspection. Review the literal branch feature/cx-update-17 with the authorized owner, retaining reviewer protections and disabled bypass. Do not add a wildcard, create credentials or dispatch signing from an implementation account. Preserve the existing publisher, com.nexvary.cx.internal certificate and all previous assets. Only after authorized publication run [the verifier](../../../scripts/verify-update17-published.sh) with the independent central receipt. Public discovery from 16.5, original-certificate in-place upgrade from 24, paired device state and physical rollback remain unverified.

### Field protocol

[Telnyx policy](https://developers.telnyx.com/docs/voice/sip-trunking/configuration/caller-id-policy) reviewed 2026-12-18. PPI has precedence over PAI. Only the authorized E.164 identity should be asserted. Privacy id still requires a valid originator. Exclude emergency and toll-free destinations. Provider acceptance alone cannot establish downstream presentation.

1. Require independent written scope, window, maximum spend and duration, permitted Telnyx route, confirmed ownership of extension 110 and consent for an Egyptian mobile test destination such as Vodafone. Verify the approved caller number, tenant, paired device build, Wi-Fi and cellular registration. Do not change a live policy.
2. With permission for each presentation mode, compare two reviews, dial only the reviewed route and stop on a changed identity, price, network, balance or permission. Keep the HTTP request ID separate from the call UUID. No fallback after a private denial. Stop on exposure or an unexpected debit.
3. Record redacted UTC timing, mode requested and authorized, request forwarded or denied, SIP cause, received display reported independently by the recipient, audio each way, release by each party, hold release, statement amount and provider reconciliation. Check reconnection and registration after network switching separately. Never attach raw signaling, contact data, credentials or media.

## Documentary comparison

Reviewed 2026-12-18. FusionPBX latest manual has no fixed release in the cited URLs. Integration fixtures use revision 53c822ddd8bd1b470ba3107e89503e6d08a9f91f. [FreePBX 17](https://www.freepbx.org/) is the reference generation. Commercial module pages are unversioned. Links establish documented capabilities only. Blank comparisons are unverified. Neither competitor was independently benchmarked with identical handsets, trunks, codecs, load and networking.

| Task | CX | FusionPBX documented | FreePBX documented or unverified |
|---|---|---|---|
| Provision line and route | Partial. Managed integration tests and upgraded HTTPS preview. | [Extensions](https://docs.fusionpbx.com/en/latest/accounts/extensions.html), [gateways](https://docs.fusionpbx.com/en/latest/accounts/gateways.html) and [routes](https://docs.fusionpbx.com/en/latest/dialplan/outbound_routes.html) | Same device workflow unverified |
| Public and private call | Measured SIPp headers and packet growth in local mode only | Receiving network display unverified | Receiving network display unverified |
| Queues and transfer | Measured queue lab. Recovery across switch failure remains partial. | [Call Center](https://docs.fusionpbx.com/en/latest/applications/call_center.html) | [Q Xact commercial reporting](https://www.freepbx.org/add-on/queue-reports/). Transfer continuity unverified. |
| Recording and voicemail | Partial. Web player and SIP mailbox. Capture protection open. | [Recordings](https://docs.fusionpbx.com/en/latest/applications/call_recordings.html) and [voicemail](https://docs.fusionpbx.com/en/latest/applications/voicemail.html) with phone greeting controls | Equivalent consent path unverified |
| Fax | Partial. Page mismatch held for reconciliation. | [Fax Server](https://docs.fusionpbx.com/en/latest/applications/fax_server.html) requires Fax Queue | [Commercial Fax Pro](https://www.freepbx.org/add-on/fax-pro/) covers browser send and cover pages |
| Cost and reconciliation | Measured retail hold through one draft. Provider statement pending. | Matching retail ledger unverified | [Commercial Call Accounting](https://www.freepbx.org/add-on/call-accounting/) documents department and trunk reporting |

CX supplies its own review, hold and settlement logic. Managed configuration relies on the FusionPBX integration. Operator step counts, elapsed time, resource costs, recovery rates, quality of failure guidance and phone administration under matched conditions remain unmeasured. No parity or superiority claim.

## Resume

Use disposable infrastructure only. Use Python 3.12 with Pillow and libspandsp.so.2 for fax, PHP with /usr/bin/gs, and Docker. From the repository root with matching dependencies installed, reproduce the ledger and six-call exercise with these commands.

```sh
python3 -B docs/engineering/update17/test_acceptance.py
bash docs/engineering/update17/lab/run.sh b59c36c82fb4a416c8cc6c1cfde6dc6f84e2076c
python3 -B scripts/qa-phase12/fax12.py
python3 -B scripts/qa-phase12/t38test.py
python3 -B docs/engineering/update17/lab/fax.py
bash scripts/panel/test-migrations.sh
python3 -B installer/tests/test-managed-update-recovery.py
bash scripts/managed-web-lab/run.sh
bash scripts/queue-lab/run.sh
bash scripts/queue-lab/run.sh contact-center
bash scripts/voicemail-lab/run.sh
gh run view 50382445037
gh pr checks 14
```

Prioritize any remaining admission failure, capture confidentiality and consent across transfer, Q23 caller continuity, V25 SIP throttling and F5 negotiated pages. Keep paid operations, live installation, the 250-call campaign and side projects out of scope.

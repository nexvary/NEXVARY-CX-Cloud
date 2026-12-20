# Update 17 continuation · draft PR 14

## Current qualification on 0717ac55

[Results, decisions and unsigned artifacts](closure.md) supersede the counts below. Q/R/V/F total 119/152 with 10 of the original 43 closed, 33 remaining and no identified historical regression. B 39/86 and X 8/15 are separate. The selected Android 15 suite passed 35/35. All nine additional connected methods passed separately. Recipient display, physical devices and signed upgrade remain unverified.

## Historical evidence

## A · call and billing evidence

The [first run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50384054581/attempts/1) stopped after private media counters 70/70 and 69/69. The next normal caller had no answer marker after about 7.8 seconds. No caller error file was available. The [retry](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50384054581/attempts/2) passed. The short marker check and the process lifetime of 90 seconds describe different events. Neither proves which leg failed. [7fb53c5](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/7fb53c5) tests and reports process exits, denials and timeouts before teardown while excluding raw SIP. The original port 5680 failure has no proven root cause. A complete redacted Request ID → Call-ID → channel → reservation → CDR timeline remains outstanding.

The [serial lab](lab/run.sh) on both revisions used one network-disabled FreeSWITCH, two local SIPp endpoints and a synthetic account with USD 400 to avoid depletion. The Docker wrapper used a prebuilt lab PHP image. No external carrier, handset or emergency route. The local peer checked one INVITE, one PAI and presence of Privacy on the middle call only. RTP packet increases on both endpoints establish media flow. They cannot establish intelligibility, provider acceptance or the display on a recipient’s phone. The ACK interval includes origination and polling overhead. It is not a measured handset answer time.

The new diagnostics captured a second [5680 deadline](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50396920046) and [another instance](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50399049927). A peer 200 preceded unanswered INVITEs. A [private call](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50397482611) also timed out. A [different 5680 failure](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50396574498) saw caller exit with 480. The earlier trace filter omitted OPTIONS and CSeq. Do not attribute all failures to one cause.

On isolated SIPp 3.7.3 a control INVITE received 200. Sending OPTIONS first with automatic replies and a one-call limit reproduced a live process ignoring the next INVITE. Removing the limit alone allowed the INVITE but did not drain the automatic dialog cleanly. [898f883](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/898f8835e3681357cecf08d8ee4d37775b03c6c4) handles OPTIONS as its own completed transaction. The 5610 CI peer now drains after settlement and verifies exact INVITE, ACK and BYE counts. The [isolated regression](../../../scripts/qa-live-outbound-admission.options.sh) passed two calls followed by a fresh peer and a third call, each preceded by OPTIONS. The answer deadline stayed unchanged.

| Pinned run | Calls | ACK observed p50 / p95 / max, ms | Normal / private seconds | Debit and balance, synthetic USD |
|---|---:|---:|---:|---:|
| [9996989 before OPTIONS injection](cycles.csv) | 300 | 588 / 1273 / 2290 | 677 / 334 | 10.11 → 389.89 |
| [898f883 with a matched OPTIONS 200 before every call](probe-cycles.csv) | 300 | 406 / 791 / 1923 | 537 / 270 | 8.07 → 391.93 |

Each row represents a separate unbroken run of 100 normal → private → normal cycles. In each run there were zero failed bridges, privacy header mismatches, duplicate charges, unreleased holds or residual channels. Each CSV contains 300 unique call UUIDs, originating privacy intent, observed ACK delay, per-leg RTP deltas, billable seconds and charge. The [parser](lab/summarize.py) requires the matching peer flags, counters and final completion marker. No latency improvement is inferred from these different runs. The serial lab exercises the local switch route, while the CI test also exercises competing callers and authenticated challenge handling.

Reproduce on the exact source with the locked dependencies and disposable image using `bash docs/engineering/update17/lab/run.sh 898f8835e3681357cecf08d8ee4d37775b03c6c4 100`. Omit the final argument for the six-attempt settlement journey.

| Separate financial fixture | Connected seconds and charges in USD | Rejected, busy, timeout | Result |
|---|---|---|---|
| [98531a2](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/98531a2) authenticated CDR replay, 2 tests and 113 assertions | 4 + 4 + 5 at 0.01/s | 0 + 0 + 0 | 4.00 − 0.13 = 3.87, six releases, three debits, one draft on retry |
| [38a0b61](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/38a0b61) actual local SIP, PAI on every attempt, privacy off/on/off/on/off/on | 5 + 7 + 3 at 0.01/s | 403, 486, 408 free | 4.00 − 0.15 = 3.85, six releases, line history matched the 0.15 draft |
| [898f883](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/898f8835e3681357cecf08d8ee4d37775b03c6c4) six-attempt rerun, same alternating privacy intent verified at the local SIP receiver | 3 + 2 + 2 at 0.01/s | 403, 486, 408 free | 4.00 − 0.07 = 3.93, six releases, three charges, one draft on two requests and matching line history |

All journeys used 0.60/minute with 1/1 units. SIP runs use switch measurements. Independent timing, the same journey through rendered Android and web views and a carrier statement remain open.

| IDs | Source and change | Check and residual risk |
|---|---|---|
| X3, X4, X7, X15 | d2dfb5c and 0665e80 reset a pending review on edits and bind the rate and account to the estimate | Verify a second review on line changes and denial without visible redial on a physical phone |
| B16, B19, B27, B76, B82 | 1e3319d restricts audited CSV import to disabled empty base tables. ed0803a and 97eb7fe check holds and monthly caps at review and locked admission | Four CSV tests passed. 35 focused tests passed for monthly limits. Scheduled imports and live credit exhaustion remain open |
| B24, B34, B45, B49 | 628a3f2 removes a legacy timeout charge without a bridge. 56113c4 reverses manual adjustments once. d2ff0d7 fixes draft month boundaries | The reproduced seven-second charge became zero. The Cairo fixture selects the December 6.00 total instead of November 3.00. Disputed invoiced calls need separate reconciliation |
| B65, B78–B86 | a462069 and 161a6a0 expose period totals and reversals. 67673da checks the selected invoice and refreshes permission after rendering before opening the URI | Check denial, provider write failure and offline recovery with a physical document picker. No new background low-credit delivery claimed |

## B and C · isolated reruns

| IDs | Revision | Observed outcome and next check |
|---|---|---|
| Q4, Q23 | 18474e2, 9996989, ea20a5d respectively | Three conflicting agent or time cases went from failing to passing in 11 report tests. Eight strategies and wrap-up passed. Teams of 2, 5 and 10 passed breaks, abandonment, full and empty queues, recovery and distinct bridges. Interrupt the distributor and switch separately to measure dropped calls |
| R11, R14, R22, R24 | 628a3f2, 522376c | Reject hard links in quota accounting. A range request during an unfinished call returned 206 before the fix and now returns 404. Nine retention tests passed with 224 assertions. Interrupted post-rename state recovered without rewriting ciphertext. A synthetic stereo G.711 WAV rejected an unrelated key and recovered byte-for-byte with the prior key in mode 0600. This does not exercise active capture encryption, switch death or a whole-machine restore |
| V20, V21 | 628a3f2, 38a0b61 | Duplicate caller fields rejected. Revision-aware reads and deletes reject stale actions with 409. Legacy requests without a revision remain compatible. 20 tests and 201 assertions passed. Native local SMTP and MWI lab passed 106 assertions. Test archive and recovery separately |
| F5, F14, F24, F25 | 628a3f2, 26844b2 | Reject ambiguous job identities. Foreign hard link returned 200 before and 404 after. Six tests passed with 170 assertions. Two distinct pages matched after a 32-row station banner, both over T.38 and after a 488 with PCMU fallback. Verify forbidden fallback and authorized provider delivery independently |

## D · source under review

All candidate results in this table use [898f8835e3681357cecf08d8ee4d37775b03c6c4](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/898f8835e3681357cecf08d8ee4d37775b03c6c4). Subsequent evidence commits are outside these binaries.

| Gate | Evidence | Outcome |
|---|---|---|
| [PHP 8.3 and 8.5, security, localization, shell, web](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712373) | Local isolated PostgreSQL and hosted CI | Each PHP version passed 801 tests with 12,026 assertions including admission and hold races. Three opt-in tests skipped per version. Earlier disposable CLI images lacked Python for SMTP, had the wrong error stream and a 128 MiB memory ceiling. Rebuilt with Python, stderr and 512 MiB, retaining test assertions |
| Managed integration | Disposable FusionPBX revision 53c822ddd8bd1b470ba3107e89503e6d08a9f91f | The skipped gateway, inbound and outbound exercises passed separately with 432, 31 and 7 assertions respectively |
| Regression checks | Local checkout | Register and cycle tests, admission wait script, migration guards, native media check, 15 managed recovery and five interruption tests passed. Web typecheck, lint, translation and build passed. Vite warned about large chunks and runtime background URLs. The day and night assets are tracked in public/images/design |
| Secrets | [Push](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712434) and [PR](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404719306) | Both passed |
| [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712421) | Gradle and Android 15 emulator | Unit and release build tasks passed. 34 selected device tests passed, including the new monthly limit exercise. No physical handset or centrally signed upgrade |
| [Debian 12 and 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712382) | Two disposable guests | Both passed installation, sequence 22 → 23 rehearsal, bad signature and modified archive rejection, state and WAV retention, HTTPS phone API after upgrade and reboot. Full tmpfs caused backup failure. Both rejected incomplete backups and restored 78 tables with row comparisons across 25 including ledger, charges, holds and rates |
| [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404719240) | Hosted isolated stack | Passed. One concurrent winner and one hold on retry. Unsupported, unauthorized and conflicting CLIR returned 403. Both 5686 and 5680 answered at poll 1. Private RTP deltas 69/69 on both endpoints, then 68/69 and 70/70 after reset. Three INVITEs, PAI 1/1/1, Privacy 0/1/0, forbidden headers 0 |

The Android filter ran 18 classes. Nine additional device cases were outside that filter, four in LiveAuthenticationTest and one each in LiveGatewayTest, LiveIvrTest, LiveRingGroupsTest, LiveSipProfilesTest and LiveExtensionTest. The corresponding Docker emulator jobs were skipped by branch conditions. Do not infer Android-to-switch control or physical acceptance from HTTPS and separate UI tests.

The [earlier upgrade](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50400767849) exposed a retention digest mismatch on Debian 13 and baseline Composer failure on Debian 12. Locally reproduced the digest change after adding nullable monthly_limit. d98f26a checks for an unconfigured cap before removing only that field from the legacy row comparison. A zero cap and a balance change of 0.000001 each failed the check. The Debian 12 baseline fetch on d98f26a required a retry. A separate recovery exercise on the 67673da application schema with the updated probe rejected a 512-byte truncated dump, restored a complete custom dump and sealed audio to different locations, checked 14.123456, rejected an unrelated key, then matched all 16,044 bytes with the prior key. This is separate from booting a signed full restore.

### Independent unsigned receipts

Downloaded through the GitHub connector after direct artifact redirects returned 403. Compared each ZIP SHA-256 with the GitHub digest and verified SOURCE-SHA or REVISION against the commit above. Checked each SHA256SUMS.unsigned including runtime inventories, every nested file against the corresponding manifest, both .nexvary-version markers and 1,345 tracked source files per profile against a fresh git archive. No app/.env. Verified APK ZIP integrity and unique names, all three bundled license notices and the APK checksum. The inventory digest hashes UTF-8 lines of per-member lowercase SHA-256, two spaces, member name and LF, sorted by member name. It is an independent measurement, not a signed content manifest.

| Artifact | SHA-256 |
|---|---|
| [Server ZIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712382/artifacts/17274298718) | `78327dafae1044403289a76698a960a65614693f452ec0e5bd3cc0ca06438d5a` |
| Managed release.tar.gz · 9,133 files | `30ce7d48c50b08719c672350581ac4371fbc347180052bf75e4c561d0b4fa131` |
| Native release.tar.gz · 9,136 files | `d7ebbf016666b85aba0435bf16ffcc678e418d3d58b185c1d9b4c7e983f79f8b` |
| Panel runner · 11 files | `b8dc73a48e6cf0e3116fc8916eae508501e0897b824956ef3d4aa7f89b9022ea` |
| [Android ZIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50404712421/artifacts/17274089204) | `cd24a2dad9b5bc51f4488928ca62235153fdc7e184bce4a8000942fc3d51f6a5` |
| app-release-unsigned.apk | `525c5ee946e480f28f85ecde0bd659f267c501facdb7869e6b7b49c140a55c78` |
| APK inventory · 553 members | `e1a77e91ca10e7eca6dd1935727fc583f542741e0f60ac833bd7dffb5e7148d0` |

## Decisions and external dependencies

Laboratory acceptance remains partial. Field qualification is pending. Central signing, Development publication and production are withheld. PR 14 stays draft. The 16.5 references are server 22 and Android 24. The previous unsigned source b59c36c used 23 and 25. Do not allocate or reuse a counter until the release custodian checks reservations. The release-signing environment review found only Update 14–16 branch policies. The workflow hands off artifacts and supports protected testing before publication. No change to permissions, keys, policy, published files or release tags. Require an approved branch, verified candidate receipts and signed in-place upgrade and recovery from 16.5 before any publication. Only after an authorized publication run the published verification script.

The [field protocol](README.md#field-protocol) requires a named consenting recipient, approved route and identity, extension ownership, cost and duration ceilings, exact window and attempt limit. Propose three calls, normal, private, normal, each with fresh review. Stop on wrong route, disclosure, unexpected cost or uncertain clearing. Obtain a redacted provider statement separately. No real call is authorized here.

Competitive parity remains unmeasured. The [comparison](README.md#documentary-comparison) is documentary. Rechecked the [FusionPBX queue](https://docs.fusionpbx.com/en/latest/applications/call_center.html) and [fax](https://docs.fusionpbx.com/en/latest/applications/fax_server.html) manuals and [FreePBX add-ons](https://www.freepbx.org/add-ons/). The moving manuals do not pin an installed version. The managed integration fixture used FusionPBX 53c822ddd8bd1b470ba3107e89503e6d08a9f91f. No equivalent stock competitor deployment or commercial module entitlement was tested. Pin the actual editions, module versions and license grants on approved isolated peers before measuring tasks. Prioritize identity and charging, consent and continuity, then operational workload.

# Update 17 · qualification record for draft PR 14

The [application and package source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/0717ac55152df18f09052137c556361c4172a480) is `0717ac55152df18f09052137c556361c4172a480`. Subsequent evidence belongs to the handoff tree. [Six implementation batches](https://github.com/nexvary/NEXVARY-CX-Cloud/compare/a8cf852bb58c70700881aff5be85e91e084fb78f...0717ac55152df18f09052137c556361c4172a480) followed the reviewed baseline.

| Area | Before | Current | Remaining |
|---|---:|---:|---:|
| Q | 40 | 41/42 | 1 |
| R | 24 | 27/36 | 9 |
| V | 21 | 25/35 | 10 |
| F | 24 | 26/39 | 13 |
| Original core | 109 | 119/152 | 33 |
| Billing | 24 | 45/86 | 41 |
| Outbound | 6 | 8/15 | 7 |

[Billing batch 01](batch-01-closure.md) verified B18, B67 and B68 on `5e55d248362d163f949fa4aaee64b4c999d419a6`. That checkpoint had 169/253 verified and 84 open.

[Billing batch 02](batch-02-closure.md) verified B48 and B72 on `777810a88851fe20b45e06b5d4eb71ebb2293153`. B71 still requires an independent authorized provider statement. That checkpoint had 171/253 verified and 82 open.

[Billing batch 03](batch-03-closure.md) verified B61 on `48058a393ce10725cd2eede898120c88e9962002`. At that checkpoint the installation role could disable the guard.

[Billing batch 04](batch-04-closure.md) separated ledger ownership on `07acd2ffa071da4fcb2a281cf3d05097d1f82bee`. B44 remains partial pending complete platform coverage and recovery. Both VM jobs stopped at the missing baseline downloads. Overall 172/253 verified and 81 open.

Ten of the original 43 closed. No regression identified in the 109 historical results. This preserves the scope of historical checks. The [253 records](acceptance.jsonl), [43 decisions](open-conditions.md) and [101 separate billing and outbound decisions](billing-outbound.md) retain the original criteria. Rerun both test_acceptance.py and test_cycles.py after edits. Both passed. [Reproduction procedures](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/78ab868ef464e669a07742419cb84b7ba1cc9c51/docs/engineering/update17/lab/witnesses.md) include the supplemental fixtures. All calls use synthetic peers.

## A · phone and settlement

The [two previous series](continuation.md#a--call-and-billing-evidence) retain 300 attempts each, 1,011 seconds and USD 10.11 on 9996989, then 807 seconds and USD 8.07 on 898f883. OPTIONS separation remains covered by scripts/qa-live-outbound-admission.test.sh. Neither series establishes carrier privacy. No additional load campaign.

[Six SIPp attempts](https://github.com/nexvary/NEXVARY-CX-Cloud/tree/10fde4fb2955f749c31c72a4117d30e1d79ec967/docs/engineering/update17/lab) on 10fde4fb covered public, private and public with both RTP directions increasing. Three two-second bridges debited USD 0.06 total. 403, 486 and 408 produced zero. Six holds released and one draft matched line history. No later changes to the settlement or carrier routing engine. A separate controlled phone API fixture used 4, 4 and 5 seconds and ended at USD 3.87 from 4.00. The [account switch](lab/review.inc), [zero balance](lab/zero-balance.sh), [postpaid races](lab/credit.pest) and [multi-account close](lab/portfolio.pest) use the final source. No automatic visible retry. X7 still needs correlated device and server failures.

## B and C · media

- All eight queue strategies, 16 calls, wrap-up and shift sequence 1, 2, 2, 1 passed. Separate 2, 5 and 10 agent exercises covered pause, abandonment, full queue, no-agent timeout, recovery and two distinct simultaneous bridges.
- The bridged capture originally continued past the recording limit. A separate scheduled stop reduced the measured file from 546,604 to 430,124 bytes. Two live bridges under 1 MiB yielded one stereo recording. [Interruption](lab/capacity-interruption.sh) retained 65,580 partial bytes and denied competing storage. Lease expiry uses simulated time. The quota fixture began after the vote. Separate [two-tenant trials](lab/policies.sh) exercised both votes on the actual dialplan. Transfer, withdrawal, active capture encryption, interrupted audio recovery and remote storage remain open.
- [Native mailbox](lab/lifecycle.patch) passed 165 assertions including extension lifecycle, session changes and service restart. Web and mobile API requests backed by FreeSWITCH are distinct from physical notifications. Shared grants were checked at application level. PIN protections, quota races, voice menus and handset delivery still need their own tests.
- [Restricted PDF conversion](lab/render.pest) passed including a real 45-second timeout. The isolated lab enforces resource bounds. Internal automatic fax retry requires NEXVARY_FAX_INTERNAL_RETRY and is disabled by default. Preserve the safety stop on unknown or partial results. Provider fallback, departmental privileges, encrypted retention, email intake, mobile capture and notifications remain open.

## D · qualification gates

| Gate | Evidence and decision |
|---|---|
| Implementation | Incomplete. Remaining conditions are listed individually in the two matrices. |
| Server and web | [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231368), [push scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231363) and [PR scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444237019) passed. Local PHP 8.3 and 8.5 each passed 810 tests and 12,259 assertions. Each skipped eight isolated tests. Typecheck, localization and production build passed with the existing chunk size warning. |
| Isolated services | Five PostgreSQL 17 concurrency tests passed with 28 assertions. Three managed web tests passed with 470 assertions on FusionPBX 53c822ddd8bd1b470ba3107e89503e6d08a9f91f. These account for the eight isolated cases once. No equivalent FreePBX benchmark. See the [comparison limits](README.md#documentary-comparison). |
| Android selected | [Android 15 emulator](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231367) passed 35/35. The earlier 34/35 exposed an outdated English expectation after the message change. The test now asserts the new string. |
| Upgrade | [Debian 12 and 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231374) passed the isolated native 22 to 23 rehearsal, wrong signature, changed archive, incomplete copy and full filesystem negatives, recovery and reboot. The voicemail folder migration accounts for table 79. A separate [restore](lab/recovery.sh) checked populated post-upgrade fields and original-key playback. |
| Physical and field | No hardware run. Wi-Fi to mobile handoff, locked screen, Bluetooth, camera, notifications and actual carrier presentation remain unverified. [Telnyx procedure](README.md#field-protocol) only. |
| Signing | Pending central release-signing review. Preserve com.nexvary.cx.internal and the original certificate. Confirm reserved sequences against server 22 and Android 24 before using 23 or 25. No replacement key. |
| Development | Withheld. A centrally signed and authorized test build is needed to test in-place upgrade over 24 with pairing and settings preserved. |
| Production | Withheld. Draft remains unmerged. No change to any live server. |

## Unsigned handoff

The receipts below are for the central custodian. The outer SHA-256 matched GitHub for both artifacts. The inner SHA-256 lists, archive integrity and source markers matched locally. The artifacts are unsigned and may expire. No delivery outside this draft or protected signing job was initiated.

| Artifact | SHA-256 |
|---|---|
| [Server ZIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231374/artifacts/17292281257) | 1e633a16d5b6dd22decfe1b0df7bbb994a8f2e1186980c7ba4fd41bc0a24eb4a |
| Native release.tar.gz · 9,146 entries checked | 881a97d6efb64e2a6ac3bc1cf76040e5975e0a770347cd10fc47ab2e29e03953 |
| Managed release.tar.gz · 9,143 entries checked | 0f93dcce82d30c34c0cb03c692791a17521dbf0949b7bc1d75ad1a5fc1ac1bcf |
| [Android ZIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231367/artifacts/17291484808) | 62c94e8ac47b07ac8f810a9804b2b5784462ad834cf149244f28d8e6c9411160 |
| app-release-unsigned.apk | 2849f4db50e2e5291555f28908d8f634a5c48c34276f712fae917acd0f6697cd |

## Additional connected Android cases

[Integrated run on the pinned source](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995). This same-repository draft opted into an isolated Android runner with disposable identities. Count distinct methods separately from the selected suite. The optional marker was removed from the draft after launching the run.

| Class | Method | Result |
|---|---|---|
| LiveAuthenticationTest | enrollManagedDevice | Passed against HTTPS |
| LiveAuthenticationTest | recoverRevokedManagedDevice | Passed twice, counted once |
| LiveAuthenticationTest | enrollFromPairingScreen | Passed against HTTPS |
| LiveAuthenticationTest | revokeCurrentDeviceFromInventory | Passed against HTTPS |
| LiveSipProfilesTest | activatesEditsAndReopensTwoTenantProfiles | Passed with interrupted worker check |
| LiveGatewayTest | editsAndManagesATenantGatewayOnTheIsolatedPbx | [Passed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995/artifacts/17292977420) with cross-tenant denial |
| LiveExtensionTest | pairsAndManagesAnExtensionOnTheIsolatedPbx | [Passed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995/artifacts/17293225914) with SIP credential replacement and two-way forwarding media |
| LiveRingGroupsTest | publishesAndReopensRingGroupsForTwoIsolatedTenants | [Passed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995/artifacts/17292629978) with simultaneous, sequential and fallback handling |
| LiveIvrTest | publishesAndReopensTwoTenantIvrMenus | [Passed](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995/artifacts/17292784471) with eight calls covering routing, invalid input, timeout and exit |

[Authentication receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995/artifacts/17292591375) and [SIP profile receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444236995/artifacts/17291469942) were read directly. The [PBX fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/scripts/qa-android-live-pbx.sh) separately checks server authorization and switch behavior.

The Docker workflow passed, including the final switch and container restart check. All nine distinct opted-in methods passed without a skip. The selected 35 are a separate suite. Both tenants used the phone-published ring and IVR routes. Role denial is exercised by the server fixtures. The phone managed the extension and the SIPp peers supplied the audio path. No real device, paid carrier, production identity or release key was used.

## Decisions on changed rows

### Q4

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| Q4 | BLOCKED | VERIFIED | A permanent queue member can hand a shift to an on-demand member. | Four bridges selected members 1, 2, 2 and 1 across login, module reload and logout. The logged-out agent was ineligible and removal left one tier. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/scripts/queue-lab/probe.php#L245) | Closed in scope. |

### R22

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| R22 | PARTIAL | VERIFIED | A limited organization reserves stereo audio and sealing space before capture. | Two live calls produced one bounded stereo file and released its reservation. A competing capture, a foreign credential and a second start after switch loss were denied. Interrupted bytes remained counted. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/docs/engineering/update17/lab/recording.sh) | Closed in scope. |

### V2

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| V2 | BLOCKED | VERIFIED | Tenant administrators can share a mailbox for listening or organization of messages. | A listener received an audio range and a manager saved a message. A foreign grant, listener mutation and audio after revocation failed. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/VoicemailMailboxTest.php#L211) | Closed in scope. |

### V20

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| V20 | PARTIAL | VERIFIED | Web and Android support save, archive, trash and restore. | Both transports completed the folder cycle and the original WAV digest survived. Stale mutation and deletion returned 409 even after state reversal. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/scripts/voicemail-lab/NativeVoicemailTest.php#L159) | Closed in scope. |

### V21

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| V21 | PARTIAL | VERIFIED | Read inbox, unread and saved counters persist across reconnection. | The same mailbox survived FreeSWITCH restart. Native MWI went from 1/0 to 0/1, back to 1/0 and then 0/0. An obsolete revision could not undo the read state. A different tenant with the same number could not read the file. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/scripts/voicemail-lab/NativeVoicemailTest.php#L161) | Closed in scope. |

### F14

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| F14 | PARTIAL | VERIFIED | Operators can opt in to automatic internal retries after busy or no answer. | The minute worker observed two and ten minute delays, then stopped at three attempts. No early attempt, external redial, late partial resend or retry after lost response, stale worker recovery, rejection or role removal. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/FaxOutboxTest.php#L470) | Closed in scope. |

### B16

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B16 | PARTIAL | VERIFIED | Owners can exchange base prices and scheduled UTC versions separately. | UTF-8 base prices, 5,000 rows and adjacent windows round-tripped. Row 5,001, invalid dates, overlaps, currency changes, unknown prefixes, non-owner imports and live writes failed. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/SharedTariffAuthorizationTest.php#L78) | Closed in scope. |

### B19

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B19 | PARTIAL | VERIFIED | Prepaid admission holds funds until settlement. | The winning funded call released its hold and paid once. Exactly one concurrent final-credit request won. A replay could not double debit. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/ConcurrentAdmissionTest.php#L26) | Closed in scope. |

### B27

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B27 | PARTIAL | VERIFIED | Prepaid exhaustion denies paid admission while internal calls remain available. | The phone reviewed 110. The lab bridged 109 and 110 with two-way RTP growth 66/66 and 70/70. Paid preview returned 403 and the live Lua admission produced no gateway INVITE, hold or debit. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/resources/pbx/outbound-admission.lua) | Closed in scope. |

### B36

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B36 | PARTIAL | PARTIAL | Unanswered calls retain a zero retail debit. | The controlled six-attempt journey released six holds and billed USD 0.13. 403, 486 and 408 each posted zero. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/PhoneClientTest.php#L667) | Check explicit contractual exceptions against a separate failure-fee contract. |

### B43

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B43 | IMPLEMENTED NOT VERIFIED | VERIFIED | The committed price survives a tariff change. | A USD 0.60 scheduled version settled once and the next review quoted USD 0.40. A duplicate CDR and a replacement account could not alter the first debit. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/PhoneClientTest.php#L726) | Closed in scope. |

### B76

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B76 | PARTIAL | VERIFIED | Daily and monthly limits account for unsettled calls. | Cairo midnight kept a single USD 0.60 hold, then posted it once. A USD 0.75 hold fit the USD 1.35 cap. Zero stopped admission, an unset cap allowed review and only one competing hold won the last monthly allowance. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/tests/Feature/PhoneClientTest.php#L716) | Closed in scope. |

### X3

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| X3 | PARTIAL | VERIFIED | An invalid paste clears the earlier destination. | Re-entering the same digits permits a fresh review. Old callbacks remained invalid after restoring the digits and changing privacy. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231367) · [fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/android/app/src/androidTest/java/com/nexvary/cx/CallFrameTest.kt#L44) | Closed in scope. |

### X4

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| X4 | IMPLEMENTED NOT VERIFIED | VERIFIED | The confirmation must match the reviewed account, gateway, route and tariff. | Only the final matching review invited the expected destination. Changing route, gateway, account binding at the same price or price separately sent no invitation. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231367) · [fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/android/app/src/androidTest/java/com/nexvary/cx/ExtensionsScreenTest.kt#L139) | Closed in scope. |

### X7

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| X7 | IMPLEMENTED NOT VERIFIED | IMPLEMENTED NOT VERIFIED | Phone failures distinguish SIP timeout from HTTP errors in Arabic and English. | A preview 404 surfaced a sanitized request ID. Failure never placed an invitation. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50444231367) · [fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/android/app/src/test/java/com/nexvary/cx/PhoneFailureTest.kt) | Correlate a proxy 502 and individual SIP failures with sanitized device and server traces. |

### R5

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| R5 | PARTIAL | VERIFIED | Two tenants can select different recorded destinations on one PBX. | East 4101 and west 4102 each produced one tenant-scoped stereo file after both votes. West 4101 and east 4102 carried bidirectional media without a recording or prompt. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/PBX/RecordingConsentService.php#L65) | Closed in scope. |

### R6

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| R6 | PARTIAL | VERIFIED | Moving the active consent policy changes which extension records. | After reconfiguration east 4102 recorded once with both approvals. The prior 4101 stopped prompting. A second party refusal on 4102 left no recording. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/resources/pbx/recording-consent.xml#L2) | Closed in scope. |

### B50

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B50 | PARTIAL | VERIFIED | Summary and downloadable detail use the same linked set. | GBP 0.36 plus 0.05 tax matched 0.41 and the linked CSV entry. A late debit did not silently alter the draft and a foreign user received 404. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Http/Controllers/Billing/InvoiceController.php#L102) | Closed in scope. |

### B63

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B63 | PARTIAL | VERIFIED | The displayed account and ledger share a committed balance. | A worker committed 0.370001 during web display and the latest entry and reconciliation matched. An independent read still showed zero before commit. No uncommitted credit appeared. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Http/Controllers/Billing/BillingAccountController.php#L50) | Closed in scope. |

### Q23

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| Q23 | PARTIAL | PARTIAL | Queue interruption can drop a call. | One eligible agent took a single observed bridge when the unload request during offer left the module active. An actual unload after answer lost the caller. Switch termination lost the offering and answered calls in two independent trials. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/scripts/queue-lab/probe.php#L151) | Persist each interrupted attempt, isolate distribution failure during offer and verify recovery without duplicate bridges or silent loss. |

### B25

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B25 | PARTIAL | VERIFIED | Postpaid admission includes outstanding holds. | Two PostgreSQL clients competed for 0.25 at caps of 0.25 and 0.49. Each race left one reservation. At 0.49 another 0.239999 or 0.24 fit, but 0.240001 failed. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/BillingBudget.php) | Closed in scope. |

### B49

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B49 | PARTIAL | VERIFIED | Monthly drafts resume without double billing. | After the second draft was interrupted, resuming at the second New York 01:30 on Nov 1 2026 and repeating produced two October drafts with two entries. Neither the second run nor the change of UTC offset included the next local midnight debit. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Console/Commands/Billing/MonthlyDrafts.php) | Closed in scope. |

### V1

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| V1 | PARTIAL | VERIFIED | Provision one mailbox with each enabled extension. | The service created, edited, disabled and re-enabled one native mailbox across restart with the same message digest. Duplicate creation was rejected and the disabled line disappeared from the active directory. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/PBX/ExtensionService.php) | Closed in scope. |

### F9

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| F9 | BLOCKED | VERIFIED | PDF uploads convert to bounded fax TIFF. | Two pages and their digest survived real Ghostscript in a non-root networkless container. Malformed, oversized and 51-page fixtures failed. The stalled child timed out at 45 seconds with no orphan output. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/PBX/FaxTransmitDocument.php) | Closed in scope. |

### B1

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B1 | PARTIAL | VERIFIED | Admins maintain multiple plans. | USD and GBP active plans coexisted. Both rejected incompatible EUR assignment. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/RatingEngine.php) | Closed in scope. |

### B3

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B3 | PARTIAL | VERIFIED | A caller receives the longest enabled prefix rate. | 441 matched with or without plus. Disabling it selected 44 and an unmatched number used the base rate. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/RatingEngine.php) | Closed in scope. |

### B20

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B20 | PARTIAL | VERIFIED | Postpaid accounts can operate with or without a credit cap. | Two debits closed into separate monthly drafts. Another micro-unit failed at the cap and succeeded without a cap. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/BillingBudget.php) | Closed in scope. |

### B21

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B21 | PARTIAL | VERIFIED | Tenant balances are independent. | Identical 0.40 charges reduced each balance separately. A foreign administrator received 404 for the account and its ledger. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/BillingBudget.php) | Closed in scope. |

### B23

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B23 | PARTIAL | VERIFIED | An administrator can replenish prepaid funds once. | Two submissions produced one 1.000001 credit. An ordinary user received 403 and a conflicting administrator received 422. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/BillingLedger.php) | Closed in scope. |

### B42

| ID | Before | After | User impact | Positive and negative checks | Evidence | Remaining |
|---|---|---|---|---|---|---|
| B42 | PARTIAL | VERIFIED | Separate currencies stay separate in a monthly run. | Two runs left two invoices and two linked debits in USD and GBP. A GBP debit injected into the USD account was excluded. | [0717ac55](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/0717ac55152df18f09052137c556361c4172a480/app/Services/Billing/InvoiceDrafts.php) | Closed in scope. |

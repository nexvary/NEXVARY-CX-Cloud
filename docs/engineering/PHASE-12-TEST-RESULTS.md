# Stabilization evidence

[38850cf CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49399664033) passed, including 717 PHP 8.5 tests and 9906 assertions. [474366d CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49400745736) passed, including 719 PHP 8.3 tests and 9914 assertions. Both skip three managed web fixtures. These counts precede 02121ed and 2b521e0. Check the PR for final head results. Do not add counts across variants.

## Rating

[Engine](../../app/Services/Billing/RatingEngine.php) at [63818ce](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/63818cef15e65e0aa0d6d5c646c15858857ae7c0). PASS in 38850cf CI for tests/Feature/CallRatingTest.php (posts a single precise charge for a finalized answered tenant call, overlapping 1 and 1202 prefixes, B4) and tests/Unit/RatingEngineTest.php (prices synthetic minute boundaries without charging an unanswered call, B10-B13, and rounds a half micro-unit using decimal arithmetic, B41). The production rateCall method already ignored zero-duration records. The fix also protects direct quotes and price computations.

Independent Windows PHP price check against Python Decimal ROUND_HALF_UP at six places. For 0, 1, 30, 59, 60 and 61 seconds, use rate 0.012345 per minute plus 0.000001 once for positive time, round duration up to an increment and enforce the minimum. All 18 matched. Columns are minimum, increment, seconds, billed seconds, amount.

~~~jsonl
[1,1,0,0,"0.000000"]
[1,1,1,1,"0.000207"]
[1,1,30,30,"0.006174"]
[1,1,59,59,"0.012140"]
[1,1,60,60,"0.012346"]
[1,1,61,61,"0.012552"]
[30,6,0,0,"0.000000"]
[30,6,1,30,"0.006174"]
[30,6,30,30,"0.006174"]
[30,6,59,60,"0.012346"]
[30,6,60,60,"0.012346"]
[30,6,61,66,"0.013581"]
[60,60,0,0,"0.000000"]
[60,60,1,60,"0.012346"]
[60,60,30,60,"0.012346"]
[60,60,59,60,"0.012346"]
[60,60,60,60,"0.012346"]
[60,60,61,120,"0.024691"]
~~~

## Fax

Local Ubuntu, SpanDSP, isolated software terminals, no carrier. Both scripts at 2b521e0 compare every decoded page against the original dimensions and pixel hash. G.711 uses mu-law, T.38 uses in-memory IFP. This does not exercise a production trunk or the CX outbox.

~~~
PASS 0->1 phase E {2: 0, 1: 0}, 21.22s media, pages [((1728, 1145), '63d8c30569896c69e3a166b383f183cce36c7a4b383ac32b05101ad93622f01f'), ((1728, 1145), '755ee8452d9942f954a0dd8bedf7816d82ae9cc7bc11abcd8846c00ad9144a16')]
PASS 1->0 phase E {1: 0, 2: 0}, 21.20s media, pages [((1728, 1145), '755ee8452d9942f954a0dd8bedf7816d82ae9cc7bc11abcd8846c00ad9144a16'), ((1728, 1145), '63d8c30569896c69e3a166b383f183cce36c7a4b383ac32b05101ad93622f01f')]
PASS T.38 caller=0 disconnected=False IFP=[238, 37] phase E={2: 0, 1: 0}
PASS T.38 caller=1 disconnected=False IFP=[37, 238] phase E={1: 0, 2: 0}
PASS T.38 caller=0 disconnected=True IFP=[204, 19] phase E={1: 20}
~~~

## Phone and server

- Android code 38850cf, Gradle 8.9, JDK 18. Debug and internal Release each passed 76 tests across 14 suites with zero skips, including PreviewDialTest and PhonePreviewContractTest. No local AVD or WSL KVM. Test touch targets under gesture and three-button navigation, small and large screens, RTL/LTR and enlarged fonts. Verify Bluetooth, DTMF, transfer, hold, reboot, locked screen and network handoff.
- MobileExtensionPairingTest and AccountFactor cover scoped sessions and single-use recovery. Settings/EmailController and Server/OperationsController call AccountFactor. No evidence of every browser action. Old console policies stay exact. A role or password change invalidates stale grants.
- WaveAudioTest tests silence and late samples. RecordingService and VoicemailMailbox use the check. Unsupported codecs receive structural checks only. A nonzero sample does not establish audible speech.
- WSL passed 15 managed recovery tests, five native panel interruption tests, test-upgrade-recovery.sh and test-backup-schedule.sh including encrypted restore. Six scripts/tests/test_fusionpbx_compatibility.py tests passed with ACL tools and ownership privileges in the isolated fixture after an initial fchown failure.
- For the three skipped tests provision isolated FusionPBX, its managed gateway socket, a mapped synthetic domain for the fixture tenant and disposable databases. Set each flag to isolated only inside its own lab. Gateway uses CX_FUSION_GATEWAY_WEB_FIXTURE and cx_closure_gateway_web. Inbound uses CX_FUSION_INBOUND_WEB_FIXTURE and cx_05_inbound_web. Outbound uses CX_FUSION_OUTBOUND_WEB_FIXTURE and cx_last_telephony. Run each tests/Feature/ManagedFusionPbx*LiveTest.php separately. Never point RefreshDatabase at live data.

## Recovery checkpoint

[Server run 49410415128](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49410415128) at 4ada16e. PHP 8.3 and 8.5 each passed 734 tests with 10622 assertions. Each skipped the same three managed FusionPBX web fixtures. Frontend build, types, i18n and security audit passed. The earlier Dashboard failure was caused by committed worker rows. Fixture teardown restored isolation. The fax test now exchanges real synthetic MFA pairing grants. Voicemail uses the supported SMTP mailer on an ephemeral loopback port.

- B29/32 use two PHP processes observed waiting on PostgreSQL locks before release. One funded minute grants exactly one reservation. B31/40/43 replay a CDR after a forced rollback and a tariff change from 0.35 to 10.00 USD per first minute. The original 0.35 posts once. B43 remains open for unreserved calls.
- RatingEngineTest checks 270 cases against integer micro-units, including fee, minimum, increments, ties and zero duration. Zero differences in this matrix. CallRatingTest covers B35/46/47/66/70/73 including mismatched supplier seconds, duplicate, foreign and missing rows and negative gross. These use synthetic statements.
- RecordingRetentionTest covers R19/20/21 via scoped download, ZIP and repeated purge. R28 still needs the deletion race. G711WaveTest rejects inconsistent frame metadata. VoicemailEmailTest checks V17/18 using a loopback SMTP envelope and a decoded MIME hash. An XML fixture supplies the mailbox. This cannot establish speech quality.
- MobileExtensionPairingTest accesses nine endpoints with the same device token two hours after exchange, then checks all nine after revocation. FaxOutboxTest crosses the schedule boundary and exercises conflicting reports in both orders. Conversion and switch responses remain simulated.
- WSL at 90d07f2 passed 15 managed recovery cases, five interruption cases, both installer recovery and encrypted backup shell suites and six FusionPBX compatibility checks. The ACL case required local acl binaries and ownership permission. No managed web fixture was enabled.
- [Debian VM 49408913830](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49408913830) at 5449e15 verified signed-source revision b6f95da, signature and archive rejection, injected migration rollback, activation, row comparisons G58–61/G65, reboot, an internal PCMU bridge with distinct tones, external HTTPS preview and 74-table PostgreSQL restore. Test trust only. No Android audio claim.

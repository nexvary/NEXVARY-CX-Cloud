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

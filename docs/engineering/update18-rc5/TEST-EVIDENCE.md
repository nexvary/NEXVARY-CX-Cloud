# Scope of evidence

Initial RC5 84286f2c [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53178041970) ran 990 passing and three guarded skips per PHP version, 16357 assertions each. Managed FusionPBX exercised separately on PHP 8.3. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53178041974) 42 emulator tests. Unchanged Android sources from RC4. No new API range claim. [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53178049538) is a separate hosted lab. Only completed steps count. Redundant push 53178041965 cancelled. The final PR links distinguish subsequent hosted results.

## Billing

[Initial measurements](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53178049538/artifacts/18417299060). FreeSWITCH actual A 11 s and B 5 s. Buy 0.055 + 0.0375 GBP, sale 0.11 + 0.10. Gross 0.1175. Wallet 10 to 9.79. One debit and one invoice entry. Three-second unconnected consultation excluded. Normal, reverse and five simultaneous XML replays stable. 12 s cutoff GBP 0.14 to zero, no holds. Bundle one winner, 60 included + 6 seconds GBP 0.06. Synthetic supplier CSV only. Use nexvary:billing:reconcile in isolated storage first without --publish. No statement or personal data in this register.

## Q23

Follow-up 94076084. Network-none Docker image ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8, FreeSWITCH 1.10.11, SIPp 3.7.3. Stock switch returned only +OK for no members. Require matching catalog and count zero before opening an empty queue. The first attempt failed before this repair. scripts/qa-rc5-queue-restart.sh killed the disposable switch on Trying. One retained unconfirmed offer, one new answered and completed call, zero live channels and stale slots. No preservation of the original audio session. Existing hook owners take precedence. History from observations is not an exhaustive switch event stream. 14 Lua scenarios plus check-queue.py using real SQLite with scripted switch observations, four contenders, one slot. No HA certification.

## V7

[21 measured calls](lab/tones.csv). Application renderer MailboxSchedule using real database hours and private WAVs from AnnouncementMedia, 84286f2c. Each SIPp caller dialed an isolated extension using the rendered time conditions with a test recording tap instead of depositing a message. Spectral peaks on the outgoing switch audio were within 1 Hz of the fixture. This tests schedule selection and playback only. The full guarded fallback also has separate XML coverage. The first holiday fixture changed its mutable test date by three days. Copied the date and reran those three branches.

Run lab/greet5.php and lab/bounds5.php separately in a disposable testing Laravel container with cx_rc5_test, lab/times5.txt copied as /tmp/times5. Copy the generated private media tree to the same temporary path inside the isolated switch, install only its schedule.xml under the lab context. Use SIPp default UAC with ACK then receive BYE and respond 200, PCMU RTP echo. Test 9101–9109 at lab time. For 9201–9212 use lab/clock.sh inside the isolated harness with libfaketime 0.9.10-2.1 clock.so scoped to each FreeSWITCH process. Copy outgoing captures to /tmp/tones5 and run lab/measure.py. No host clock changes. Separate process starts verify the requested UTC minute, including repeated hours. No carrier or handset audio claim.

## Other local checks

PHP 8.3 and PostgreSQL 16 network isolated. Overlapping suites, do not sum. Initial media and retention 26/421, queue, fax, voicemail and alert group 88/1458 (tests/assertions). Follow-up fax 37/781, mobile 4/95, final outbound and mobile scope 31/619. Voicemail/recording/announcement group had 29 passes and a failing capacity lookup under global scope. Explicit tenant-scoped lookup corrected it, focused rerun 1/12. lab/capacity.php launched four separate processes per resource. One admitted per group, one fax operation on replay, zero remaining mailbox holds after release. Capacity remains opt-in. Configure tenant settings voicemail_capacity.tenant and boxes[extension UUID] with messages and bytes. Republish managed fallbacks, ensure the native writer's actual maximum matches voicemail_max_seconds and the profile directory is mounted. No automatic release on an unconfirmed crash.

InterruptedCaptureTest 1/12. A separate 10 s 660 Hz synthetic PCMU RTP stream reached record_session. Checkpoint hash taken before killing the switch. Offline lab/recover.php ran twice against the original, recovered 65536 samples (8.192 s at 8 kHz, FFT 660.03 Hz), 14464 samples short of planned input, one authenticated copy, unchanged source. No claim of a production checkpoint writer. MinIO outage and retention test 1/16. Active switch scratch WAV was plaintext. Private directories and transport protection still required.

Historical review refers to the exact lines at 47eb5c3. Component reruns supplement the historical journeys and do not re-certify devices. The review covers Q27 R16 R26 V27 V28 V31 V33 F17 F19 F20 with scoped component tests. See NOTIFY-INTEGRATION.md for the separate service run.

## Privacy

Final functional check texlua scripts/qa-privacy.lua passed. Synthetic bridge controls require approved identity, reject conflicting headers, denied or unsupported requests, and prohibit transparent fallback on rejection. Separate hosted admission job checks normal, private and normal-again INVITEs with PAI. X15 remains field-only.

## Final integration

Source 4bfbd28347d7f8c024b41cecc2788bf8942aa7fa on PR 22. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53180830268) PASSED. PHP 8.3 and 8.5 each 992 passed, 16373 assertions, 3 guarded skips. Separate managed FusionPBX fixture passed. [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53180832977) PASSED with 82 successful steps and 16 SKIPPED optional Android lab steps. Duplicate push 53180830284 CANCELLED by concurrency. [Native voicemail](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53180830332), [switch image verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53180833000), and secret scans 53180832983 and 53180830334 PASSED. No Android source change. Device signing and continuous soak NOT RUN.

[Final settlement](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/53180832977/artifacts/18419056252). A 10 s buy GBP 0.050000 sell 0.100000. B 5 s buy 0.037500 sell 0.100000. Gross GBP 0.112500. Opening 10.00 closing 9.80, one debit and one invoice entry. Three-second consultation excluded. Actual CDR replays in normal, reversed and five concurrent deliveries preserved balances and ledger. Cutoff 12 s billed 12 s with zero balance and holds. Bundle race one winner with 60 included and 6 excess seconds.

## F2

4bfbd283, synthetic organization/department DID lifecycle. PostgreSQL and Laravel InboundNumberPolicy rejected a second active allocation, FlowCompiler and FusionPbxConfigService emitted the switch routes. Scoped grants and department isolation were checked with FaxInboxTest plus local membership probes. Actual XML reload was applied in a separate network-none FreeSWITCH 1.10.11 lab. The publication probe staged files before switch reload. No carrier participated.

Direct Sofia fax attempts stalled and were cleared with zero pages. They are excluded. On the local mod_loopback path with mod_spandsp the same two-page TIFF went through txfax/rxfax on each route. Inbound DID 86001 first reached Sales, then Support after reassignment. Independent 86002 reached the other tenant. Disabling 86001 returned NO_ROUTE_DESTINATION on both legs. Counts in Sales, Support and the other organization progressed 1/0/0, 1/1/0, 1/1/1 and stayed 1/1/1. Sender and receiver XML CDRs reported success and two pages for all three transfers. All six 1728 by 2156 pages had zero differing pixels over source rows 90 to 1839 after the 32-row fax header. Each unmodified inbound XML was submitted twice to the authenticated Laravel HTTP kernel. Exactly three receipts matched the expected tenant, inbox, operation, page count and on-disk usage. This qualifies local allocation and reassignment only. F5 provider negotiation remains separate.

The PHP 8.3 CI job also verified Update 17, RC1, RC2, RC2.1 and five independent restores.

## V5

Tested 4bfbd283 in the isolated native voicemail lab with Laravel-generated directory entries, a SIP software endpoint, authenticated mailbox access, SIP INFO DTMF and PCMU RTP. Slot 1 was recorded, reviewed and saved. Slot 2 was re-recorded before acceptance. A caller received the replacement tone (900 Hz in 42 dominant 100 ms windows, zero for the rejected 700 Hz take). Abandoning a third recording before confirmation preserved slot 2. Selecting the prior greeting restored slot 1. Review, reselection and a fresh incoming call each produced 72 dominant 100 ms windows at 500 Hz. The separate mailbox had no preference or message changes. This qualifies native greeting recording, with no physical handset claim.

V15 partial probe only. A separate SIP deposit produced a new-message event (1 new, 0 saved). Mailbox playback returned 88 dominant 100 ms windows at the 1100 Hz source frequency. No handset indicator or complete deletion and navigation qualification.

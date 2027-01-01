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

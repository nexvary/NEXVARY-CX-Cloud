# Additional acceptance probes on 0717ac55

Run only in a clean disposable checkout pinned to the tested SHA with locked dependencies, a disposable test database and Docker. Keep the evidence directory from the later handoff outside that checkout. Use its absolute path for `EVIDENCE`. The supplements change test inputs only. They do not enter the packages.

- Concatenate `tests/Feature/PhoneClientTest.php` and `$EVIDENCE/lab/review.inc` into a new disposable `tests/Feature/ClosureWitnessTest.php`. Run `php vendor/bin/pest tests/Feature/ClosureWitnessTest.php --filter='binds identical prices'` with each PHP binary. Both returned 1 pass and 36 assertions.
- Apply `git apply "$EVIDENCE/lab/counters.patch"` to the native mailbox test and run `bash scripts/voicemail-lab/run.sh`. The standard fixture passed 140 assertions. The extended run passed 158 with read, unread and saved counts after service restart. Both used a new network-disabled PostgreSQL 17 and FreeSWITCH pair.
- Run `CX_LAB_CAPTURE=1 bash docs/engineering/update17/lab/run.sh HEAD`. The test begins after the consent decision. Four connected channels, one hold, one stereo WAV, 8,000 Hz, 107,520 frames, 430,124 bytes, signal in both channels and zero remaining holds.
- Run `bash "$EVIDENCE/lab/capacity-interruption.sh"` on the same unmodified application. The failure injection stops only the disposable switch created by the script. With a 1 MiB limit, 65,580 partial bytes and an outstanding hold prevented another recording. Advancing Laravel time six minutes freed the expired reservation. A new 13-second lease fit alongside the retained partial file. After manual release the original partial bytes remained counted. This does not attest to recoverable audio after a crash.
- The three PostgreSQL admission races and two retention races require the disposable CI database. Use the conditions in the test headers. Never enable truncation against a persistent database.
- For V1 and V21 apply [lifecycle.patch](lifecycle.patch) instead of counters.patch to a clean tree. The native runner passed 165 assertions with creation, duplicate rejection, edit, disable, reactivation and message identity after a service restart.
- Copy [portfolio.pest](portfolio.pest) to tests/Feature/ClosurePortfolioTest.php and run that file through Pest with each PHP binary against the disposable PostgreSQL database. Three cases passed with 54 assertions per runtime. They cover B1, B3, B20, B21, B23, B42 and B49. The clock moves through the Cairo month boundary and both occurrences of 01:30 in New York. The deliberately wrong-currency debit is a test injection.
- For F9 run `bash docs/engineering/update17/lab/render.sh` in the evidence checkout with the locked vendor tree and Python Pillow installed. The script archives the source revision, builds Ghostscript and runs [render.pest](render.pest) offline under UID 65534 with a read-only root, limited temporary filesystems, one CPU, 100 processes, 512 MiB, no capabilities and no new privileges. One pass, 15 assertions. Only the deadline test substitutes a hanging process. Require equivalent isolation for any deployed converter.
- From the evidence checkout run `bash docs/engineering/update17/lab/recovery.sh`. The archive uses only the pinned application and locked dependencies. The isolated PostgreSQL cluster can be discarded in full. [credit.pest](credit.pest) ran two pairs of PHP workers with 15 assertions. Limits use cents, while holds and headroom use six decimal places. A preliminary direct insert of 0.499999 rounded to 0.50 in PostgreSQL. The controller rejects fractional cents, so the final fixture uses valid 0.25 and 0.49 limits and probes the last micro-unit of available credit.
- The same script runs [recovery.php](recovery.php) to seed a post-upgrade monthly cap, opening, adjustment, linked reversal, synthetic call debit, active hold, draft, invoice link and sealed stereo WAV. It dumps and restores to another database, restores the archived recording, compares all columns across six tables and ciphertext, then plays back identical bytes with the original ephemeral key. The initial fixture overlooked the opening entry, and a later unrestricted model lookup failed under the tenant scope. The final version explicitly selects the adjustment and uses the restored tenant ID. Separate key rotation and foreign denial checks are in RecordingRetentionTest.
- B27 ran with `bash docs/engineering/update17/lab/zero-balance.sh` from the handoff tree. The phone API denied external review at zero and authorized internal extension 110. The Lua admission path received an actual SIPp A leg and emitted no gateway INVITE. An explicit local FreeSWITCH bridge between SIPp endpoints 109 and 110 grew both RTP directions with no hold or debit. This checks media availability separately from API review. No mobile radio or handset was involved.
- For B50 replace the last line of tests/Feature/InvoiceTaxTest.php in a disposable tree with [tax.inc](tax.inc). Pest passed 58 assertions on PHP 8.3 and 8.5. The 0.36 GBP line rounds 12.5 percent tax to 0.05. CSV and summary stay tied to the linked set after a late debit. The late entry remains unlinked. This test does not cover a supplemental invoice.
- For Q23 run [interrupt-queue.sh](interrupt-queue.sh) from the pinned tree using the external evidence path. Each case creates a private switch. The module command is an asynchronous unload request. The switch injection uses SIGKILL only on the newly created container after checking its isolated network. The caller and agent leg identifiers below are synthetic UUID prefixes.

| Injection | Stage | Caller | Agent 8001 | Outcome |
|---|---|---|---|---|
| Module | Offer | 6e267142 | pending, then 111ab8f3 | Module still present at both samples. One bridge followed the offer. No proof of worker interruption here. |
| Module | Answer | b742e427 | 75586604 | Module absent, caller lost, no surviving bond. |
| Switch | Offer | 37ca2a86 | pending | Lost on exit 137. |
| Switch | Answer | 50fe24c8 | 33e28e4f | Lost on exit 137. |

One agent was eligible. The sampler rejected multiple simultaneous recipients. No durable resolution of each interruption was established. Add independent attempt journaling and recovery, then repeat with independent media continuity checks.

The final recovery runner also appends [balance.inc](balance.inc) for B63. All three cases passed together with 35 assertions before the recovery exercise. The first read sees zero while the child holds an uncommitted adjustment. The authenticated account response includes the newly committed 0.370001 balance and matching ledger amount.

## Recording selection on the native switch

Run [policies.sh](policies.sh) and [missing-peer.sh](missing-peer.sh) from the evidence tree. Both start from the application archive and use the [policy setup](policies.php). Standalone tenant manifests, database extension IDs, configure, apply, reload and generated consent XML are real. The lab supplies a local SIPp target in place of registration, synthetic inbound DID metadata, a one-second PCM signal and DTMF via uuid_recv_dtmf. A malformed fixture include initially failed reload and was corrected. The first fixture without the local peer identity carried audio but did not record.

| Tenant | Extension | Selected | Votes | Stereo files | RTP growth on the two endpoints |
|---|---|---|---|---:|---|
| east | 4101 | 4101 | 1, 1 | 1 | 79/78 and 67/67 |
| west | 4101 | 4102 | none | 0 | 78/78 and 78/78 |
| west | 4102 | 4102 | 1, 1 | 1 | 78/77 and 77/77 |
| east | 4102 | 4101 | none | 0 | 74/74 and 75/75 |
| east after change | 4101 | 4102 | none | 0 | 66/66 and 66/66 |
| east after change | 4102 | 4102 | 1, 1 | 1 | 65/65 and 64/64 |
| east after change | 4102 | 4102 | 1, 2 | 0 | 85/85 and 79/79 |
| east without dialed identity | 4101 | 4101 | caller 1, peer unset | 0 | 65/65 and 65/64 |

Each positive case required exactly one UUID match across all tenant directories, the expected tenant path, over 4,000 frames and non-silent samples in each channel. Negative cases required zero files for that UUID. These are inbound policy tests. They do not qualify outbound, internal, conference, withdrawal or transfer recording.

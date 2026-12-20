# Current integration acceptance

## Update 17

[Qualification on 0717ac55](update17/closure.md) and [all original decisions](update17/open-conditions.md) cover Q 41/42, R 27/36, V 25/35 and F 26/39. Ten closures, 33 remaining and no identified regressions from 109 give 119/152. [Billing and outbound](update17/billing-outbound.md) stand separately at B 46/86 and X 8/15. [Billing batch 01](update17/batch-01-closure.md) reached 169/253. [Billing batch 02](update17/batch-02-closure.md) verified B48 and B72 for 171/253 with 82 remaining. [Billing batch 03](update17/batch-03-closure.md) verified B61 for 172/253 with 81 remaining. [Billing batch 04](update17/batch-04-closure.md) separated ledger roles. [Debian upgrade and recovery](update17/batch-04-recovery.md) verified B44 for 173/253 (68.38%) with 80 remaining. B71 awaits an authorized supplier statement.

These results apply to the scoped engineering checks. See the [feature matrix](../FEATURE-PARITY.md), [module queue](INTEGRATION-BACKLOG.md) and [release gates](../ACCEPTANCE-BLOCKERS.md). Earlier results are recorded in Git.

## Update 16.5

[Qualification and signed downloads](PUBLIC-QUALIFICATION-LEDGER.md#update-165). Nine additional scoped checks since 16.4. The percentages count tested engineering paths only.

| Module | Verified floor | Added IDs | Evidence |
| --- | --- | --- | --- |
| Queues | 40/42 (95.24%) | Q15 | An administrator enables key 9 with a welcome clip explaining the option. In an isolated five-agent queue with all agents logged out, key 9 produced a member EXIT_WITH_KEY with queue, prompt, join and cancel values. Separate authenticated CDR tests covered eligibility and deduplication. A visible inbound number can generate a pending manual request. No automatic dialing. |
| Recording | 24/36 (66.67%) | R9, R30, R36 | In manual mode after both votes, RTP *8 started recording. *6 silenced both channels and *7 restored audio in the same WAV. The isolated 8 kHz stereo file contained 25,600 consecutive silent frames (3.2 s) within 76,160 frames. A peer vote of 2 followed by *8 produced no file or index entry. Masking preserves elapsed time and requires operator action. |
| Voicemail | 21/35 (60%) | V3, V4, V6 | Owner PIN rotation requires current password and authenticator. Regression checks covered a foreign owner, invalid code and restoration after failed reload. The existing private WAV upload and tenant checks passed. On extension 8001 the selected clip played before voicemail with vm_skip_greeting=true. Caller-side correlation was 0.9978 over 7,507 samples at 8 kHz. |
| Fax | 24/39 (61.54%) | F19, F22 | Web and Android distinguish matched, completed transmission evidence from an uncertain result. The inbound archive supports receipt UUID, outcome and UTC date alongside existing outbound history. A transmission report does not prove a human read the fax. |

Reproduce media checks only on an isolated switch with synthetic audio. Use a two-agent fixture for consent and mailbox tests. Record the caller leg, compare PCM against the private clip and inspect the application transition. For masking, inspect both channels before, during and after the keys. Restore test profiles after hangup.

Keep Q4 and Q23 open. Prioritize active plaintext capture, renewed consent through transfers, quotas, phone-recorded greetings, shared mailboxes, SIP PIN guessing controls, background delivery, document retention and T.38 interoperability. Preserve 16.1 recovery keys. Physical pairing and carrier privacy tests remain field gates. Never retry a rejected private call with visible identity.

## Update 16.4

[Signing, upgrade and public verification receipts](PUBLIC-QUALIFICATION-LEDGER.md#update-164). These cumulative engineering checks add six scoped IDs to 16.3. They do not establish production readiness.

| Module | Verified floor | Added IDs | Evidence |
| --- | --- | --- | --- |
| Queues | 39/42 (92.86%) | Q6 | Web and Android distinguish Paused from On break, Busy and Offline. FreeSWITCH sees unavailable members as logged out. The supervisor counts wrap-up separately from active and available agents. |
| Recording | 21/36 (58.33%) | R16 | Existing indexed number, date and UUID lookup now combines direction and inclusive duration bounds before pagination. Tests cover exact 45 seconds, zero, contradictory bounds, invalid direction and a matching foreign record. |
| Voicemail | 18/35 (51.43%) | V32 | After explicit confirmation Android prepares ACTION_DIAL for a numeric caller with 7–15 digits and optional leading plus. The device dialer uses the phone service outside CX and may expose the number. Tests intercepted the intent and rejected anonymous, short, control and post-dial input. No call was placed. |
| Fax | 22/39 (56.41%) | F1, F18, F32 | Two inboxes in one tenant isolated receipts and rejected a mismatched download. Completed outbound history includes delivered and failed jobs, excludes uncertain and pending work, and supports web reference lookup. Web and Android explain 11 SpanDSP T.30 codes in Arabic and English, retaining the numeric result. Unknown results remain uninterpreted. |

**Local checks.** Targeted PostgreSQL tests used only 2, 5 and 10 agent fixtures. A separate two-agent loopback SIP call on FreeSWITCH 1.10.11 showed one busy agent during the bridge, one in wrap-up and zero available just after hangup, then one available after the four-second interval. The fixture restored the original contacts, states and timing. TypeScript passed. Android UI fixtures use synthetic services.

**Partial and open.** New auto-generated mailbox PINs use eight random digits. A lifecycle test verified hidden serialization and persistence in the private switch directory across an edit. Existing PINs are unchanged. V3 and V25 still need secure owner rotation and guessing controls. The fax archive is a job history. Document retention, inbound archive search and provider delivery remain open. An isolated SIP re-INVITE reached T.38 negotiation but timed out with result 2 and zero pages. F5 remains open. Keep prior G.711 evidence separate.

Continue Q4, Q15 and Q23, capture protection, recording consent through transfer, quotas, shared voicemail and greetings, background delivery and fax interoperability. Retain the 16.1 recovery requirements. Active capture remains plaintext. Physical pairing and Telnyx/Vodafone privacy checks require separate field authorization. No visible retry after a rejected private call.

## Update 16.3

[Signed Development receipts and upgrade checks](PUBLIC-QUALIFICATION-LEDGER.md#update-163). Cumulative engineering coverage adds only the scoped checks below to 16.2. Each ID counts once. These percentages do not measure field readiness.

| Module | Verified floor | Added IDs | Scope |
| --- | --- | --- | --- |
| Queues | 38/42 (90.48%) | Q10–11, Q16–17, Q22 | Configured maximum wait, actual music at the caller, timeout and capacity routing, agent failure before answer and recovery. |
| Recording | 20/36 (55.56%) | R26–27, R34 | Authenticated media, actor audit for streaming, download and deletion, revocation during purge, scoped Android attachment and WAV export. |
| Voicemail | 17/35 (48.57%) | V23, V33 | CI verified opt-in localized new-message email once across two dispatches, including rejection after owner/address changes. Android saves WAV via a selected document provider. Confirmed deletion and foreign mailbox denial remain covered. |
| Fax | 19/39 (48.72%) | F27–31, F34, F38 | Android inbox and receipt, outgoing jobs, processing, scheduled and failed views, PDF export and confirmed internal retry. Unknown results have no retry control. |

**Queue lab.** Isolated FreeSWITCH 1.10.11 on loopback. The 2/5/10 agent renderer checks covered 73 s wait, a named stream and fallback on traversal. With five agents logged out and no music override, a PCMU member heard the default stream. Two 4,000-sample windows of the caller recording at 3 and 5 s matched the 8 kHz Leyenda source at offsets 248080 and 264080 with normalized correlations 0.999885 and 0.999896. With one waiting slot, the second caller bridged locally on FULL and the first on NO_AGENT_TIMEOUT. With the no-agent timer off, the 12 s limit bridged on TIMEOUT in 12.66 s including setup. The dialplan rejected unrelated causes and second hops.

With two agents, drop the first ringing SIP leg with NORMAL_TEMPORARY_FAILURE and make the alternate available. The same member UUID bridged to the alternate. The recovered agent received the next call. Both trials matched the agent and stable peer, four loopback SIP channels during each bridge and zero after hangup. Lab contacts were restored from XML and checked. This covers pre-answer loss. Q23 remains open for mid-call loss and crash recovery. Q4, Q6 and Q15 remain open for mixed membership, complete pause states and caller-initiated callback.

**Access and export.** Nine local Pest cases had 228 assertions. A supplemental 16-assertion PostgreSQL probe using the RecordingRetentionTest fixture rejected anonymous links (401), staff (403) and foreign owners (404), recorded exactly one stream and one download for the owner, then verified the deletion actor, immediate denial while pending and denial after purge. Deletion completes asynchronously. CI exercised the repository suites. The Android tests used synthetic services and a local content provider. They checked byte equality, MIME rejection, malformed or truncated WAV headers and the retry confirmation gate. Server time separates future jobs from due work at the same filter boundary. No system picker, carrier fax or physical device is implied.

**Remaining work.** Retain the 16.1 recording recovery instructions. Active capture remains plaintext. Complete route and extension policies, consent, pause and transfer, hard quotas, shared mailbox PINs and greetings, background push after restart, fax archive retention, T.38 and provider receipts. Physical pairing and Telnyx/Vodafone privacy delivery require separate field authorization. Never retry a rejected private call with a visible number.

## Update 16.2

[Qualification and release receipts](PUBLIC-QUALIFICATION-LEDGER.md#update-162). These cumulative engineering floors count the prior checkpoint plus the scoped evidence below. They do not establish carrier, load or physical-device acceptance.

| Module | Verified floor | Added IDs | Evidence |
| --- | --- | --- | --- |
| Queues | 33/42 (78.57%) | Q29, Q36–37, Q40–42 | Answered-only mean answer time (20.5 s vs 26 s across all waits), 31 daily and 12 monthly UTC buckets, charts, CSV and browser print-to-PDF. Two-agent Android controls exercised membership, login, busy, break, logout, confirmed removal and revocation. API tests exercised an MFA grant, other-tenant denial and contradictory state rejection. |
| Recording | 17/36 (47.22%) | R31–32, R35 | Authorized mobile listing and search before pagination, date or partial number with Arabic digit normalization, caller, destination, timestamp and duration. Filter requests use a POST body. Tests covered expired and foreign media, invalid dates, wildcard refusal and missing scope. |
| Voicemail | 15/35 (42.86%) | V28–30 | Android checked unread counts, caller name and number, timestamp, duration, playback, read changes, unread-only view, return to all messages and confirmed deletion. |
| Fax | 12/39 (30.77%) | F37 | The production preview renders each page with explicit confirmation. The emulator opened a two-page PDF, checked the rendered second page and verified the send gate remained closed until both pages were confirmed. |

**Evidence boundary.** Android UI cases use synthetic services. Server tests independently cover authorization and state changes. The local Chromium test `node scripts/qa-queue-history.mjs` exercised Arabic and English exports, validated CSV and extracted PDF text, and checked exclusion of a synthetic callback destination. The history view is a point-in-time report. Re-select the period to refresh. The 24-hour summary uses foreground polling.

**Open work.** Keep the 16.1 recovery requirements. Active recording capture is still plaintext. Per-route and extension consent, transfer, pause/resume and hard quotas need qualification. Remaining queue work includes hold music and timeout coverage, caller callback requests, overflow and disconnect handling. Shared mailbox PIN security, greetings, instant notification delivery after restart, T.38, fax archive retention and end-to-end provider receipts remain open. Verify pairing and real camera captures on authorized hardware. No live Telnyx or Vodafone conclusion and no visible retry after private rejection.

## Update 16.1

[Qualification receipts](PUBLIC-QUALIFICATION-LEDGER.md#update-161) · cumulative floors against the original Phase 12 IDs. The Update 16 table below is the prior checkpoint.

| Module | Verified floor | New evidence and limits |
| --- | --- | --- |
| Queues | 27/42 (64.29%) | Add Q35 and Q39. Two agents, inclusive 20 s threshold, separate wait and talk means, 24 h cutoff and wrong-tenant exclusion. Android shows waiting, active and oldest wait from foreground polling with a daily summary. Instrumentation uses synthetic responses. The snapshot endpoint counts only unclaimed due callbacks without disclosing numbers. |
| Recording | 14/36 (38.89%) | R24 remains partial. The scheduler encrypts indexed, completed WAVs after a one-minute grace period. Capture, orphan files, failed jobs, old backups and external storage are outside this protection. No additional call direction is enabled. |
| Voicemail | 12/35 (34.29%) | Optional Android polling requires a granted notification permission and scoped HTTPS credentials. The persisted job requests 15-minute intervals, scans up to 20 pages and omits caller data. Delivery timing, reboot and physical-device behavior remain open. No instant push claim. |
| Fax | 11/39 (28.21%) | Add F33. Android instrumentation imports a bounded two-page PDF, reads page two and renders a PDF generated from a synthetic JPEG. Physical capture, provider delivery and full mobile send remain open. |

**Recording operations.** The existing scheduler runs `nexvary:pbx:seal-recordings`. Check nonzero exits and pending failures. Require PHP sodium, tenant directory write access and adequate temporary memory in /dev/shm for playback and ZIP downloads. Retain the original APP_KEY and required APP_PREVIOUS_KEYS in protected recovery custody separate from media. The vault derives a per-tenant and call key, authenticates XChaCha20-Poly1305 records through the final tag, syncs and verifies before atomic replacement. Keep the database, media and keys consistent at restore. Prior binaries cannot play sealed audio. Do not roll back the schema or discard old keys after sealing. Test recovery before rotation.

**Lab evidence.** Multi-block WAV, playback ranges, authorized ZIP, removed key, corrupted tail, foreign ciphertext, plaintext substitution and unauthorized access were exercised. A separate PHP process read restored ciphertext from a synthetic tar archive, reproduced the audio byte-for-byte and used mode 0600. No full-host recovery claim. Local FreeSWITCH 1.10.11 Sofia PCMU used loopback timing, with two pages and success on both fax legs. Rows 80–1849 matched on both 1728×2156 images after 32 header rows. The separate direct Sofia T.38 test stalled. It was manually cleared with status off, result 49 and zero pages. The isolated Lua test exercised normal → private → normal, conflicting headers and rejection without public retry.

**Remaining priorities.** P0 covers the capture window, hard quotas, per-route and per-extension policies for internal, inbound and outbound calls, fresh consent on transfer, pause and resume, and a paired handset upgrade. Obtain separate field authorization, endpoint and destination before testing Telnyx 110 or Vodafone. P1 covers pause and overflow semantics, daily/monthly charts and export, agent changes on devices, incoming-call wakeup, shared mailbox PIN controls and greeting management, storage limits, notification delivery after restart, T.38 negotiation, provider receipts, retries and fax archive retention. Preserve tenant boundaries and fail closed on private calls.

## Update 16

**Development release.** [central signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50199255758) and [public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50200703131) passed. The isolated controller extracted from published Update 15 selected Update 16 from the public index. Signed Android Build 19 installed over 18 without uninstalling on Android 15. UID, first install time and a granted notification permission persisted. This clean emulator held no paired credentials or customer data.

**Next checks and fixes.** Preserve published assets. Qualify any code changes separately as a forward patch.

| Priority | Open acceptance work |
| --- | --- |
| P0 | Encrypt stored call recordings, verify access and recovery, and enforce consent and policy for internal, inbound and outbound calls by route. |
| P0 | Upgrade a consenting paired physical handset in place and verify stored settings, pairing and authenticated access. With separate authorization, check Telnyx privacy and delivery on permitted networks including Vodafone. Refusal must never trigger visible redial. |
| P1 | Verify Android notifications in the background, including permission denial. Complete voicemail greetings, PIN, shared mailbox and quota checks. |
| P1 | Qualify T.38 negotiation, provider fax delivery, reports, archive policy and Android PDF and camera workflows. |

[Source and CI receipts](PUBLIC-QUALIFICATION-LEDGER.md#update-16) · [Screens](update16/README.md). Cumulative engineering verification counts only complete, demonstrated clauses from the original matrix. The historical Phase 12 baseline stays frozen. Every ID outside the verified sets below remains open in whole or in part. No carrier, production or broad-load acceptance is inferred.

| Module | Verified IDs | Floor | Remaining examples |
| --- | --- | --- | --- |
| Queues | Q1–3, 5, 7–9, 12–14, 18–21, 24–28, 30–34, 38 | 25/42 (59.52%) | Q6 pause semantics, Q15 caller self-service, Q22 endpoint flapping, Q35–37 agent trends and export, Q39–42 device actions |
| Recording | R1, 4, 8, 10, 12, 15, 17–21, 23, 28, 33 | 14/36 (38.89%) | Outbound, internal and route policies, pause, transfer, hard quota, encryption at rest, object storage and device export |
| Voicemail | V8–11, 14, 16–18, 22, 26–27, 31 | 12/35 (34.29%) | Phone greeting, PIN and shared mailboxes, hard quota, push and physical devices |
| Fax | F3–4, 6–8, 10, 13, 15, 17, 20 | 10/39 (25.64%) | T.38 negotiation, provider delivery, end-to-end reports, Android PDF and camera journeys, background push and archive policy |

**Queue evidence.** FreeSWITCH 1.10.11, network-isolated synthetic SIP. At 2, 5 and 10 agents a simultaneous pair took exactly one waiting slot. Separate concurrent bridges used distinct agents. A round-robin cycle reached 2/2, 5/5 and 10/10 unique endpoints. Re-entry used native agent status. This does not establish fairness under sustained traffic. The first caller heard position 1, estimated seconds prompt and digits 3 and 2 at 2.02 and 2.40 seconds. The repeated prompt matched at 32.30 seconds. The estimate multiplies configured seconds by position. NO_AGENT_TIMEOUT reached voicemail and deposited a five-second message. For Q19 two further SIP calls reached the expected secondary queue and IVR UUIDs with the single-hop guard set. The secondary queue counted one waiter. Scoped rendering tests rejected disabled voicemail and self-transfer. Callbacks require an exclusive ten-minute claim before number disclosure and completion. No automatic dialing. Member CDR tests covered wait, mean talk, abandonment, answered count and configurable SLA over 24 hours. SLA divides in-target answers by offers.

**Recording evidence.** Opt-in managed queue, incoming DID and configured extension only. Consent needs successful notice playback and both affirmative votes. Automatic and manual *8 via RTP produced indexed WAVs of 153004 and 214444 bytes. A negative agent vote left no recording or CDR path. Both channels of the automatic file contained signal. A separate six-second stereo capture measured 440 Hz and 770 Hz on opposite channels. WAV access rejects hard links. The quota remains a reconciliation threshold. Media on local disk still needs encrypted storage.

**Mailbox evidence.** Opt-in fallback verifies managed identity and excludes forwarding conflicts. USER_NOT_REGISTERED led to an eight-second message read through the tenant mailbox service. A synthetic SIP 486 reached voicemail in 0.1 seconds. With a six-second ring limit, the unanswered leg reached voicemail after approximately six seconds. Each deposited a six-second message. Changing read status reduced the switch count from three to two and reversing it restored three. Expiry removed only the old read fixture and kept two unread messages. A separate nine-second deposit retained its SHA-256 across a FreeSWITCH container restart and replayed 73280 samples over 458 RTP packets. Expiry limits for read messages are opt-in and tested against unread preservation. The greeting selector uses tenant audio. Android adds explicit WAV save and foreground inbox checks. OS push and saved-file provider behavior remain open.

**Fax evidence.** Ghostscript PDF → TIFF, mod_spandsp loopback and a local Sofia PCMU bridge between synthetic fax endpoints. Both CDRs reported two pages and success. Both received 1728×2156 pages matched the source content over rows 80–1849 with a 32-row fax header offset. Direct unclocked endpoints stalled. The successful test used loopback endpoint timing across SIP. T.38 did not qualify. Encrypted PDF drafts are private to their web author. Delivery attempts are bound to dispatch UUIDs, with replay and cross-tenant tests. Android shows attempt details and checks for new receipts in the foreground. No provider traffic.

**Recovery and privacy.** PostgreSQL migration reversal before new writes preserved seeded rows and token hash and reapplied cleanly. Reversing a schema after new writes can drop data. Use verified backups. Full host rollback after new writes remains open. The shipped privacy Lua passed conflicting-header, refusal and no-visible-retry tests. No authorized live SIP trace was available to attribute the Vodafone issue.

## Stage 2 — Update 15

[Candidate 4305eace](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4305eace44272e1d033269950646edaa72a7fd45) follows branch head `316d1b457f0dfd54acafa6ee55a464b18c8c3663`. The signed upgrade source remains `64ac074c291dcb09fb4428586deef76777258f90`. Server sequence 16 and Android 1.0.15 (18) are reserved for this candidate.

| Scope | Evidence | Remaining work |
| --- | --- | --- |
| Q1–8, Q21, Q25–28 | Existing managed lifecycle and eight strategies passed the two-agent loopback probe. The 2/5/10-agent probe verified paused agents, two simultaneous SIP calls on distinct bridges and recovery. Membership stores explicit busy and break separately. FreeSWITCH receives Logged Out for both so paused staff cannot suppress the no-agent timer. | Static versus dynamic policy and disconnect/fairness coverage remain partial. |
| Q9–13, Q16–18, Q20, Q23 | At each size, one waiting slot rejected the next call. Cancellation cleared the slot. The no-agent timeout ended the waiting call. After a switch restart each queue retained membership and handled a new call with welcome and position clips. Two-agent SIP calls bridged to the configured local overflow on FULL, NO_AGENT_TIMEOUT and TIMEOUT. Open hours entered the queue and a holiday selected the closed extension. | Admission and position use the entry snapshot. A simultaneous burst can race the count. Confirm periodic announcement audibility and customer recordings on the target configuration. Q14, Q19 and Q24 remain open. |
| Q15 | Admins can schedule and complete manual callbacks in local time. Duplicate schedules and cross-tenant access were rejected. | No automatic outbound dial or caller self-service. |
| Q29–35 | The supervisor view adds 24-hour completed member CDRs. Missed includes abandonment, full and timeout. Mean wait covers all measured offers. SLA is the percentage of offers bridged within 20 seconds. Empty windows show no rate. | Existing CDRs remain unchanged. Per-agent trends, talk time and custom thresholds remain open. |
| Android and operations | Existing MFA-scoped queue controls gained busy and break states. Both languages use existing theme and layout. The form handler returned distinct fixed messages for 419, 422, 409 and 503 in eight language/status cases with one POST each. | Confirm in-place physical upgrade and retained pairing. Telnyx privacy field work stays open. |

Use `bash scripts/queue-lab/run.sh contact-center` for the scoped SIP checks. For Arabic position digits, select the uploaded position prompt and add ten recordings with its name followed by a space and a digit from 0 to 9. The default number voice is English.

The [2/5/10 probe](../../scripts/queue-lab/probe.php) used isolated FreeSWITCH 1.10.11 and PostgreSQL. Per size the five-call admission case recorded two answers, one abandonment, one full rejection and one no-agent timeout. A separate post-restart SIP check used a local tone on each peer. Replaying each authenticated member XML twice yielded one report entry per call.

| Agents | Caller RTP in/out | Agent RTP in/out | Queue wait | SLA within 20s |
| --- | --- | --- | --- | --- |
| 2 | 1948/1938 | 159/156 | 34s | No |
| 5 | 289/288 | 158/149 | 0s | Yes |
| 10 | 296/287 | 158/151 | 1s | Yes |

These samples establish media flow and CDR attribution. They do not establish capacity or statistical fairness. The hold on the two-agent call was deliberate.

[Paired CI evidence and unsigned artifacts](PUBLIC-QUALIFICATION-LEDGER.md#update-15-candidate) cover the Debian 13.8 rehearsal, backup/restore, Android emulator and application checks. Debian 12 full upgrade and physical pairing retention remain open. Central signing passed in [run 50131796572](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50131796572); independent local native signature, altered-manifest rejection and Android v2/v3 certificate/identity checks passed. Both signed Development releases are now published and all seven public downloads verified. See release receipt. The [release checkpoint](PUBLIC-QUALIFICATION-LEDGER.md#update-15-release-checkpoint) records the independent inspection of the exact unsigned artifacts. The lab results leave the Q gaps above and Telnyx field qualification open.


| Update 15 release gate | Result and scope |
| --- | --- |
| Original publisher and Android signing identities | VERIFIED — [protected run 50131796572](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50131796572); independently verified native pinned signature, tamper refusal, APK v2/v3, package and forward versionCode. |
| Development publication | VERIFIED — [server sequence 16](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-4305eac), [Android 1.0.15 (18)](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-18-4305eac). Seven assets matched GitHub metadata and independent public re-downloads. |
| Update 14.1 discovers Update 15 | VERIFIED (ISOLATED) — [run 50134934192](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50134934192) used the actual published predecessor OperationsController with the public release index and native-path request/framework harness; correct new tag and archive URL. Does not verify a click or installation on the live host. |
| Signed Android in-place upgrade 17 → 18 | VERIFIED (EMULATOR) — [run 50134257642](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50134257642) verified exact original-certificate APKs, adb install followed by adb install -r, preserved UID and firstInstallTime. No physical pairing or carrier evidence. |
| Live server sequence 15 → 16 and physical paired device / Telnyx | NOT RUN — owner must separately authorize live change and field call. Do not uninstall, reset pairing or change routes. |

## Stage 1 — Update 14

Reviewed from branch baseline `e4c0593280436839430556d6e7d1b3fe23406328`. Published Development revisions are server `3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7` and Android `7325d41abfd5befddf61fa8771fd0732ac290267`. The numeric IDs below follow the Stage 1 request.

| IDs | Acceptance | Evidence and disposition |
| --- | --- | --- |
| 1 | Trace the HTTP 403 for private calls | The preview rejects inactive or unapproved privacy with a reason. A ready, enabled admission policy and approved route, gateway and line permit private preview. The historical production response remains unattributed without its incident trace. [Preview tests](../../tests/Feature/PhoneClientTest.php) |
| 2–4 | Activate admission, show readiness and save Caller ID & Privacy | SIP Center displays endpoint, credential, CDR and switch readiness. Guarded activation and scoped persistence passed the application tests. The branch binds approval to the reviewed gateway configuration and rejects stale approval when its identity changes. Browser screenshots cover Arabic and English in both themes. [Published SIP Center evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-3aa0c32/Update-14.md) · [Gateway approval follow-up](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/a2dde7fad85d47a5a49b6796d62d528518a73396) |
| 5–8 | Verify authorized identity, prevent header conflict and visible retry, and exercise normal/private/normal | The isolated SIPp/FreeSWITCH run recorded exactly three provider INVITEs, one PAI per INVITE, Privacy counts of 0/1/0, zero forbidden headers and two-way media. Rejections for unsupported, unauthorized and conflicting identity returned 403. The refusing peer yielded no visible retry or debit. The branch follow-up `bc5b226102299fddefd38abb318bf8f46e9990dd` rejects malformed or conflicting markers and strips competing headers before bridging. Telnyx authorization and the recipient display remain field criteria. [SIP lab step](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49611458014/job/152781638208#step:30:1) |
| 9, 22 | Preserve balance, rating and route authorization, including external redial | The lab reconciled preview digits and gateway, a single reserve and debit per answered UUID, no debit after refusal and isolation during concurrent reservations. The Android redial action uses the existing external review and admission. [Admission evidence](V1-ADMISSION-EVIDENCE.md) · [Billing and concurrency tests](../../tests/Feature/OutboundAdmissionTest.php) |
| 10–12, 14–20 | Provide extension call history and actions using CDRs | The published Android build shows incoming, outgoing, missed, failed, internal and external records, time, duration, direction, status and details. It supports dial, copy and contacts from visible numbers, explicit private external redial and refresh after a call. The phone API projects settled CDRs by organization and line scope. [Android evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-16-7325d41/Android-14.md) · [CDR regression](../../tests/Feature/PhoneClientTest.php) |
| 13 | Search and filter by type and date | Build 16 searches loaded records by name or number and filters them by type. The branch adds Today, Last 7 days and Last 30 days. Device-local midnight defines the inclusive start and exclusive end. The scoped CDR query applies both before pagination. [Android tests](../../android/app/src/test/java/com/nexvary/cx/PhoneHistoryTest.kt) · [CDR date-range test](../../tests/Feature/PhoneClientTest.php) |
| 21 | Withhold private caller identity | The extension endpoint omits a withheld caller's number and name. Android displays the private or unknown label and disables number actions. The date-range regression also checks line isolation with the date filters applied. [Privacy tests](../../tests/Feature/PhoneClientTest.php) |

The [Debian 13.8 rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49610604487) started at publisher-signed Update 13 and admitted the Update 14 candidate under isolated test trust. Retention checks covered tenant and extension configuration, CDRs, device token, balance, rates, routes and backup/restore. After reboot, the guest phone API and local SIP/RTP checks passed. The separately downloaded published server archives verified under the pinned publisher key and matched their manifests and internal checksums. Update 13's downloaded OperationsController, run at its native base path with the public GitHub release index, selected the Development Update 14 archive.

Both signed Android APKs carry the same certificate and verify under APK v2 and v3. Published emulator evidence covers installing 1.0.14 (16) over 1.0.13 (15) without uninstalling, preserving app UID, first-install time and language preference. An active paired account was absent from that emulator. Retained pairing on a physical handset and an authorized Telnyx normal/private/normal run require independent evidence.

Branch qualification at `07bc56fd2bf12326782461dfebb9a3a29f5ac798` includes 37 PostgreSQL tests and 967 assertions, 90 Android unit tests, and local compilation of the release and instrumentation APKs. The newer FreeSWITCH Lua script passed the isolated synthetic harness and a separate FreeSWITCH 1.10.11 loopback run with a mock admission callback and SIP peer. Normal and private calls returned 200. Conflicting privacy returned 403 before callback or INVITE. A private peer rejection returned 603 with one INVITE and no visible retry. The next normal call returned 200. The four peer INVITEs each carried one approved PAI, Privacy counts of 0/1/1/0 and no competing identity or review headers.

The corrective source `e23ea7b137e390b33b924a1295f64aff8914f2a0` carries the same Stage 1 scope. Its isolated predecessor check verified the published sequence 14 signature, manifest and archive, and staged that archive for the 14.1 rehearsal. The unsigned native archive passed the production dependency audit and internal checksum checks, and its manifest bound sequence 15 to the exact predecessor and target. Android 1.0.14.1 (17) passed 91 local unit tests and produced the unsigned release and instrumentation APKs. The local signing preflight verified the package ID and version and rejected a repeated sequence, a wrong predecessor and an APK source mismatch.

The common hosted qualification source is `64ac074c291dcb09fb4428586deef76777258f90`. Cloud CI and secret scanning passed. The panel and Android workflows identify the same source for the signing custodian. [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876601) · [Panel candidate](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876589) · [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876564)

The owner designated the current Telnyx gateway and candidate extension 110. The live dashboard returned a redirect to authentication during the reachability check. Field execution awaits the privately confirmed recipient, device and authorized release window.

The Update 14 Development releases are published as non-draft prereleases. The [qualification ledger](PUBLIC-QUALIFICATION-LEDGER.md#update-14-development-releases) records digests and release boundaries.

### Corrective build verification

The 64ac074 CI jobs passed 759 tests each on PHP 8.3 and 8.5 with 11,204 assertions and three skips per runtime. [Secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876611) passed. The paired build is separate from the earlier local artifacts. Use the workflow run IDs and the source together.

The second FreeSWITCH 1.10.11 loopback check used a mock admission callback and the updated Lua. Three answered calls returned 200 with Privacy counts 0/1/0. One private peer 403 produced one INVITE, then a contradictory privacy request produced zero outbound INVITEs. The test injected an untrusted preferred identity. Only one approved asserted identity reached the peer per INVITE. This covers signaling, with no claim about carrier display.

The application migration chain used PostgreSQL 17 with downloaded releases 13 and 14, then the extracted local da910ba correction. The retention digest matched after each transition and the separately restored backup retained the synthetic prepaid balance. Modified copies of the publisher manifest and APK failed verification. The published code 16 source passed 89 unit tests. The correction passed 91, including 23-hour and 25-hour days and local enforcement when a server ignores the date range.

On the API 35 software emulator, the downloaded code 16 installed over code 15 with adb install -r. Package UID, first-install time and the seeded language preference matched. Software emulation required a longer guest watchdog timeout during startup. There was no paired account.

[Debian 13.8 rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876589/job/154081253567) passed with isolated test trust. It rejected a bad signature and modified archive, accepted exactly sequence 14 to 15, retained the device token, settings, CDRs, rates and balance, exercised history under both upgraded line sessions, restored 75 PostgreSQL tables and checked the upgraded application after reboot. The [build job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876589/job/154080932556) reports native archive SHA-256 `9622cbb5b6ebf2ef04bd44f8432f922d3f0f72644d6dd1a7fa066fbe2488ae29` and unsigned manifest SHA-256 `e72bf9cfcad50163b3c1db4bb12aa7900f791a1839ec8fd2225e743efd38eacf`. Native artifact ID 17085361820.

[Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876564) passed at the same revision, including history and extension device tests. The unsigned Android artifact ID is 17085743455. GitHub reports SHA-256 `59c436706d33e46cb8ce51c1050c5983012e33a8713bd32ae8a2d27b11df03b7` for the Android ZIP and `885fc054f7953b7d853374ef0b9847e0c33111b64efda9e31122b1d330a876de` for the native ZIP. Both digests identify CI containers only. Verify the enclosed files independently before signing.

**SIGNING VERIFIED · DEVELOPMENT PUBLISHED · LIVE SERVER INSTALLED · FIELD BLOCKED.** See the [14.1 signed Development publication](PUBLIC-QUALIFICATION-LEDGER.md#update-141-signed-development-publication).

| Update 14.1 gate | Result for `64ac074c` |
| --- | --- |
| Signing channel | Original publisher and Android key identities matched both existing pins. Protected environment configured with owner reviewer, administrator bypass disabled, exact permitted branch and five bound secrets. [Authorized sign run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49993400363) succeeded. |
| Server sequence 14 → 15 | Isolated rehearsal passed. Exact signed manifest independently verified with the original publisher pin, and public release-index eligibility selection identifies sequence 15. Owner completed the actual signed Update 14 → 14.1 native upgrade; the UI reports the exact installed revision after reload and eight systemd units are active. [Live installation receipt](PUBLIC-QUALIFICATION-LEDGER.md#update-141-live-installation-receipt). Full live call/data acceptance remains open. |
| Android 16 → 17 | Exact signed APK verified with the original certificate, preserved package identifier and increased version code. Exact replacement installation and retained pairing remain open. The 15 → 16 emulator result covers only the predecessor. |
| IDs 5–9, 10–22 | Field tests not run. Confirm authorized route, destination, test window and paired device privately before carrier and handset checks. |
| Development publication | Both signed non-draft Development prereleases published at the exact source: [server](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-64ac074) and [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-17-64ac074). All seven GitHub asset digests matched the verified signed artifact files, and independent downloads from all seven public URLs matched the same SHA-256 digests. See ledger for exact SHA-256 values. |

## G0.1 Emergency freeze authorization

Web freeze and lift passed bilingual tenant-isolation checks. PHP passed 351 tests and 2,704 assertions.

### CX07-003 Operator role, ownership and token scope

The December 3 review matched F02 to the current freeze service and G0.1. Tenant administrators select and lift only their managed freezes and gateways. Platform-wide selection requires an unbound superadmin. F01 ticket ownership and F09 shared tariff writes already have G0.2 and G0.5 evidence. F10 pairing-only, revoked and role-downgraded tokens and tenant status disclosure have scoped PHP and CX07-005/CX07-018 evidence. Degraded PostgreSQL health remains open because Mobile API status derives it from the configured database name. The generic operator consultation API accepted Sanctum's wildcard as its management permission. It now requires explicit `calls.manage`, consistent with the other operator controls. Mobile consultations require their dedicated `mobile.calls.manage` ability. [Source audit](SOURCE-AUDIT-2026-12-01.md) · [Session and device evidence](#cx07-018-https-sessions-after-authenticator-replacement)

The isolated HTTP-kernel and FreeSWITCH fixture used two populated synthetic tenants, an administrator and an agent. It checked an authorized start and completion, denied starts from the agent and read-only or wildcard bearers with HTTP 403, and denied foreign status and completion with HTTP 404. The agent and restricted bearers also received HTTP 403 when completing the live consultation. The original and consultation bridges carried bidirectional RTP after those denials. Cancellation and SIP 486 restored the original bridge. The focused PostgreSQL suite passed 68 tests and 770 assertions. The populated fixture covers consultation and the existing suites cover scoped diagnostics, tariffs, freeze administration and mobile token lifecycle. CX07-003 remains Partial for broader per-action ACL and tenant evidence across service management, user and role changes, and audit operations. [Live fixture](../../scripts/qa-live-consultation.sh) · [Docker consultation step at f0145dc](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47194260791/job/144567840099#step:60:1) · [Cloud CI at f0145dc](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47194276023)


The service and administrative follow-up ran 33 PostgreSQL tests with 759 assertions. Tenant administrators retained shared availability and their own diagnostics, user listings and audit exports. Host measurements, detailed switch status, acknowledged switch restart, platform user and role mutations, and retention changes use the platform-owner boundary. The diagnostic bearer also requires `pbx.diagnostics.read`. The tests denied insufficient roles and scopes, cross-tenant requests and audit access to a suspended tenant. They checked persisted user, role and audit state and the count of switch mutations. Consultation checks continued to pass. The permitted restart test uses the existing ESL test double. CX07-003 remains Partial for a full per-action least-privilege matrix across all administrative areas. [Service authorization](../../tests/Feature/FusionPbxModeTest.php) · [Token scopes](../../tests/Feature/SharedTariffAuthorizationTest.php) · [User settings](../../tests/Feature/UserSettingsTest.php) · [Audit scopes](../../tests/Feature/AuditScopesTest.php)

## Security and branch reconciliation

Repository protections were reconciled and the dedicated checks passed. The incident owner closed G0.0 for the demo deployment and lifted the development freeze. See the [redacted decision](../SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04).

## Phase 0 CI repair

Baseline `59b65e6ed1203f907676ccec43750cb81a081429` had two failed Cloud CI jobs on the PR and one on push. ShellCheck 0.11 reported SC2329 on the dedicated Bash EXIT rollback handlers. The fix keeps the existing SC2317 directive for older ShellCheck releases and adds SC2329 at both handler definitions.

The uninstall fixture passed plan, ownership rejection, failed Nginx validation with rollback, detachment, repeat invocation and unit recreation. It checked preservation of the database, media, environment file and unrelated Nginx configuration on both paths. Every recorded stop or disable targeted a managed unit. The backup schedule fixture passed plan, private-key rejection, timer setup, an encrypted round trip and rollback. These jobs exercise disposable fixtures. Native host acceptance remains open.

TruffleHog 3.100.1 reproduced zero verified findings and two URI verification errors on the PR base-to-head range. The results are synthetic credential-bearing URL rejection tests using reserved example domains. The Android admin portal test rejects user information in an origin at `5d90d10:android/app/src/test/java/com/nexvary/cx/ui/server/AdminPortalTest.kt:17`. The Laravel integration test rejects an unsafe admin URL at `7292c7b:tests/Feature/FusionPbxModeTest.php:157`. The new gate matches only an unverified URI verification error at each original commit, path and line with the exact detector-value fingerprint. Verified results, any other finding in the configured result classes, malformed results and scanner failures fail the gate. The independent Gitleaks workflow still scans the tracked tree and incoming history. [PR Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46882672089) · [Push Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46882660075) · [Independent scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46882672105)

The local matcher regressions and full baseline PR-range scan passed with zero blocking results and two matched fixtures. Hosted qualification requires the repair revision's own checks. The acceptance counts remain 63/226 engineering Verified and 38/75 V1 Verified.

## Phase 0 qualification follow-up

The [exact-source record for `fba7038`](../V1_CANDIDATE_QUALIFICATION.md#candidate-fba7038--exact-source-qualification) records 11 successful hosted workflows, the matching PR merge tree and the installer bundle digest. Both hosted Docker runs exercised the 8021 TCP boundary before and after FreeSWITCH restart. The [public ledger](PUBLIC-QUALIFICATION-LEDGER.md) records the remaining independent acceptance work. Engineering remains 63/226 Verified and V1 remains 38/75 Verified.

The [qualification record](../V1_CANDIDATE_QUALIFICATION.md#tested-candidate--8ae8930) preserves the ten hosted receipts and lab checks for `8ae8930`. The Docker installer now applies a dedicated host ESL input table and starts FreeSWITCH only after the current boot's guard stamp is present. The integration workflow checks a successful application ESL connection and a dropped TCP connection from another bridge after switch restart. Native host boot qualification remains open.

Arabic web styling now bundles the SIL-licensed Amiri regular and bold subsets. The separate Contact Developer route is authenticated and uses an operator-configured email and the official website. The PHPUnit test covers the authentication boundary and invalid contact metadata. This web checkpoint leaves native Android contact and support transport outside the verified scope.

## G0.2 Ticket tenant isolation and schema

Tenant-scoped ticket workflows passed.

## G0.3 Browser RTC containment

RTC containment checks passed.

## G0.4 Schedule validation and XML

Schedule validation and routing output checks passed.

## G0.5 Shared tariffs and mobile authorization

Shared tariff calculation and scoped mobile checks passed.

## G0.6 Managed outbound freeze

Outbound freeze and lift passed scoped checks.

### Selective gateway freeze and authorized lift

G0.1 covers ownership and workflow authorization. The G0.6 lab receipt at `019ecd9` covers tenant and gateway freezes, an existing bridge, restart and lift. The remaining selective case was a second gateway serving a different destination in the same tenant. The December 3 isolated FreeSWITCH harness provisions that second route and verifies it under a gateway-scoped freeze. [Prior live receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/019ecd97aec825da7bb2a65b290c1db5b7a7b404)

Both tenants initially completed the same dialed number through their own gateways with bidirectional RTP. After the operator froze one gateway, PostgreSQL recorded the active freeze and the published and loaded XML showed the fixed denial. Its destination returned SIP 503. The same tenant's alternate gateway answered and carried RTP. The other tenant retained the same bridge and bidirectional media throughout. The controller lifted the freeze with a fresh TOTP and recorded both audit actions. The next call through the selected gateway completed with bidirectional RTP. PostgreSQL route rows matched their baselines, and the alternate and foreign routing actions matched through both changes. [Live fixture](../../scripts/qa-live-gateway-freeze.sh)

The first hosted run at `b85bfdf` reached the answered-call marker and stopped at the immediate channel lookup before freezing the gateway. The lookup by dialed number and context failed to identify a single caller UUID while the other tenant's call was active. A repeat at `8011320` passed the complete scenario. Later hosted receipts showed that the instrumented lookup could also miss an answered alternate call during the freeze. The fixture identifies the selected gateway's allowed calls and the second tenant's sustained bridge by SIP Call-ID and tenant domain for RTP measurements. The alternate gateway now supplies independent endpoint evidence through its answered SIP dialog and successful BYE while the second tenant's bridge stays active. [First hosted failure](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47195791515/job/144573389406#step:35:1) · [Passing hosted receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47197747747/artifacts/15771706449) · [Concurrent correlation receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47201376205/artifacts/15773682133)

CX07-016 and CX13-008 remain Partial. Native freeze controls and recovery after interrupted CDR delivery remain open. CX13-008 also needs fraud alert operator evidence.

### Managed outbound admission and spending reservations

The isolated FreeSWITCH, PostgreSQL, HTTPS callback and two synthetic SIP tenants exercised a prefix allowlist and denial precedence. A blocked destination received SIP 403. Two simultaneous attempts with a limit of one yielded one answered call with bidirectional RTP and one SIP 403. Replaying the admitted UUID through the callback kept one hold. With a free concurrent slot, a second call was denied for insufficient available funds. The other tenant's call carried RTP and accrued no reservation in the first tenant's records. The answered call finalized via FreeSWITCH XML CDR and posted one debit. A SIP 486 attempt produced an unanswered `USER_BUSY` CDR and released its hold without a debit. A subsequent caller carried RTP, then settled once. [Live call fixture](../../scripts/qa-live-outbound-admission.sh) · [Admission route regression](../../tests/Feature/OutboundAdmissionTest.php)

The managed gate is enabled per tenant. It applies prefix policy to the actual number sent to the managed gateway. Enable `mod_lua`, `mod_curl` and authenticated `mod_xml_cdr` delivery. Set the trusted HTTPS application origin in `NEXVARY_OUTBOUND_ADMISSION_URL` and an independent secret of at least 32 characters in `NEXVARY_OUTBOUND_ADMISSION_SECRET`. Apply policy through the scoped administrator route. Spending reservations use the selected rate and a configured maximum call duration. A completed answered call releases funds in the debit transaction. Unanswered calls release when their CDR arrives. Missing CDRs keep reservations held. Qualification still requires verifying replay of missed CDRs and operator recovery in that failure mode.

## G0.7 Signed messaging callbacks

Signed callback and duplicate handling checks passed.

## M01 Installer entry and compatibility reporting

Installer entry and compatibility reporting passed.

## M02 Observed gateway reconnect

Gateway reconnection passed.

### CX13-002 generic SIP transport acceptance

CX02-016 validation still spans several provisioning resources. CX13-002 was selected as the additional V1 criterion because the existing real IP-authentication and Digest tests left a specific transport gap. The existing gateway edit fixture now accepts a disposable TLS peer certificate for an additional live case. With no certificate path, it exercises the original UDP and TCP cases.

Both variants passed in the isolated PostgreSQL and FreeSWITCH 1.10.11 lab. Three runs of the TLS variant negotiated TLS 1.3 and delivered the expected caller identity in an INVITE. The peer sent SIP 486, received the ACK, and Sofia returned `USER_BUSY`. UDP and TCP produced the corresponding responses. Edits through the application changed the transport and proxy while preserving the encrypted credential. The lab used TLS on Sofia's external profile with disposable certificate material. The standard external profile in the public image required that lab configuration before the TLS gateway could send a call.

To repeat, use the existing isolated gateway fixture with the provisioned test tenants. Prepare an external Sofia profile with the lab TLS certificate and observe its TLS listener. On the switch host, run `bash scripts/qa-live-gateway-edits.sh` with `QA_SIP_GATEWAY_TLS_CERT` set to the synthetic peer's certificate and private key in a PEM file readable by the peer process. Keep the PEM and raw traces in private lab storage. [Gateway fixture](../../scripts/qa-live-gateway-edits.sh) · [Prior IP-authentication and Digest acceptance](../FEATURE-PARITY.md#d9)

CX13-002 advances to Verified for isolated generic SIP interoperability. The carrier account, destinations and release acceptance under CX13-025 remain open.

## M03 Forwarding and Follow Me

Forwarding and Follow Me passed scoped checks.

## M04 Managed Sofia startup checkpoint

Managed SIP profile startup passed.

## M04 Two-party secure media

Protected two-party media passed.

### CX02-013 managed TLS and two-party SRTP

The earlier [secure media test](../DEVELOPMENT-LOG.md#2026-12-01--v1-mission-3-secure-media-and-device-provisioning) proved a protected call to a switch echo route. The December 3 test used source `2cecafb2df1d8aedcaa1d37732d672a1392fabb9`, PostgreSQL, the public FreeSWITCH 1.10.11 binary with the current entrypoint, and three separately addressed Baresip 1.1.0 peers on a private Docker bridge. It used a disposable CA and independently generated SIP credentials.

| Check | Observed result |
| --- | --- |
| Application activation | The scoped Mobile API created the tenant's profile, activated it, and reported a matching listener. Mandatory SRTP and TLS-only were in effect. The plaintext TCP SIP port was closed. |
| Registration and signaling | Both call endpoints received SIP 200 over TLS and appeared as distinct TLS contacts on the same managed Sofia profile. The TLS listener negotiated TLS 1.3 with a verified hostname and certificate chain. The same TLS probe failed with the lab CA absent. |
| Protected media | Both call legs negotiated PCMU and SRTP. Sofia and Baresip reported AES_CM_128_HMAC_SHA1_80 on the initiating leg and AEAD_AES_256_GCM on the answering leg. |
| Audio in both directions | The initiating endpoint recorded the answering endpoint's 660 Hz tone. The answering endpoint recorded the initiating endpoint's 440 Hz tone. Each remote tone exceeded the local tone component by at least a factor of ten in the sampled audio. |
| Policy rejection | A third endpoint registered over TLS with its own identity. Its call offered plain RTP and received SIP 488 before the destination answered. |

To repeat in the isolated stack, issue switch and peer certificates from a disposable CA and prepare Sofia's certificate directory. Give the two call endpoints independent tenant extensions, enable TLS and mandatory SRTP through the scoped Mobile API and observe the activated listener. Use separate Baresip configurations with `sip_verify_server yes`, the lab CA, `mediaenc=srtp-mand`, PCMU and a TLS proxy. Use the `ausine` source at 48 kHz and the `aufile` player to check each peer's captured remote tone after hangup. Use the third TLS registration without media encryption to check the 488 result. Retain credentials, certificates, captures and raw logs in the private lab.

CX02-013 advances to Verified in V1 and engineering. This receipt covers isolated softphone interoperability. Public DNS and certificate renewal, external carrier service, signed Android and physical-device qualification are separate release gates.

### CX02-016 live validation before publication

The isolated lab loaded valid business-hours XML for two tenants through authenticated application requests. An update with reversed days and a closing time before its opening time returned HTTP 422 with both field errors. A foreign administrator's update returned 404. Both stored schedules, both managed files and both loaded dialplan contexts matched their pre-request state. The same owning administrator submitted a valid update. PostgreSQL and the loaded FreeSWITCH context reflected the change for that tenant, and the other context kept its previous configuration.

The live case and the existing business-hours suite passed 10 tests and 105 assertions. The live case checked the active context with ESL `xml_locate`. The fixture also checks compensation after a declined switch reload. [Business-hours regression](../../tests/Feature/PBX/BusinessHoursTest.php)

### CX02-016 ring group validation

The December 3 isolated Docker lab used the ring group Mobile API and the provisioning code at `151e7605453c58836c5f51b009a37171b1bbac85` with PostgreSQL and FreeSWITCH 1.10.11. Separate synthetic tenant administrators each published a group at the same number with different members. The owning tenant's update with a nine-second timeout and duplicate members returned HTTP 422 with field errors. A foreign administrator's otherwise valid update returned HTTP 404. After each rejection, both groups and their ordered members, the XML file digests and the loaded tenant dialplans matched the baseline.

SIPp called the prior destination after the rejections. An authorized update then changed the member and timeout and returned HTTP 200. PostgreSQL and the loaded dialplan matched the new values. The other tenant's snapshot matched its baseline. Two further SIP calls confirmed the updated route and the other tenant's route with bidirectional RTP. The existing validation and publication code passed the checks. Run the scenario with the isolated Compose SIP fixtures using `bash scripts/qa-live-ring-group-validation.sh`. [Live fixture](../../scripts/qa-live-ring-group-validation.sh)

### CX02-016 IVR destination validation

The two-tenant Mobile IVR fixture rejected foreign extensions, ring groups, queues and submenus, a disabled submenu, a self-cycle and a malformed queue ID. Each request returned HTTP 422 for the destination. An ESL counter recorded zero reloads. Both saved menus and their entries, published files and loaded configurations matched the initial snapshots after each attempt. An authorized update routed a new SIP call through the owning tenant's ring group. Three calls proved the retained route after rejection, the accepted route and the other tenant's retained route with bidirectional RTP. Run `bash scripts/qa-live-ivr-rollback.sh validation`. [Docker check at 9d7ef48](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47162396337/job/144453184117#step:44:1)

### CX02-017 IVR rollback after reload

The December 3 isolated lab used PostgreSQL, FreeSWITCH 1.10.11 and the Mobile IVR API at `bad9eda1253dab0ab5079a05d9a4656e4c0e3349`. A valid update changed the selected extension and the timeout. The fixture forwarded the first reload to the real switch, checked that the candidate entry was visible in the loaded configuration, then reported an unsuccessful acknowledgement to the application. The second reload followed the normal ESL path during compensation.

The API returned HTTP 503. The menu row and entry records, both XML file digests, the loaded menu and the loaded dialplan context matched the saved baseline. A SIP INFO call through the restored menu reached the previous destination and carried bidirectional RTP. The same update returned HTTP 200 on retry, applied the requested destination and carried bidirectional RTP on a new call. The other tenant's saved and loaded snapshots matched throughout. The same other-tenant SIP bridge carried RTP before the fault, after compensation and after retry.

The failure is injected at the acknowledgement boundary after a valid configuration reached the lab switch. It exercises the existing publication and compensation path. Run `bash scripts/qa-live-ivr-rollback.sh` with the isolated Compose SIP fixtures. As in hosted Docker, disable the voicemail query on registration on the disposable Sofia profile. [IVR rollback fixture](../../scripts/qa-live-ivr-rollback.sh) · [Prior SIP profile interruption evidence](#android-sip-profile-management-and-recovery)

### CX02-017 ring group rollback after reload

The two-tenant Docker fixture submitted a valid membership and timeout change through the Mobile ring group API. The genuine reload exposed the candidate bridge in `xml_locate` before the fixture returned a failed acknowledgement. HTTP 503 prompted a second genuine reload. Both tenants' saved rows and members, managed file digests and loaded contexts matched their baselines. A new SIPp call reached the previous member with bidirectional RTP. The same update returned HTTP 200 on retry, and subsequent calls reached the new member in the owning tenant and the unchanged member in the other tenant with bidirectional RTP. Run `bash scripts/qa-live-ring-group-validation.sh rollback`. [Docker check at 473045d](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47162046904/job/144451933090#step:49:1)

### CX02-016 and CX02-017 managed queue publication

Before publication, the queue controller rejected a foreign agent, duplicate membership, an unknown overflow destination and a malformed route number. The fixture compared both queue rows and memberships, four managed file digests per queue, loaded dialplans, and native tiers and statuses. An ESL counter recorded zero commands from the rejected edits. A call reached the original agent with two-way RTP.

The valid change moved the queue route and retained only the alternate agent. The real FreeSWITCH queue reload exposed the new route, overflow action and available tier before the fixture returned a failed acknowledgement. HTTP 503 restored both saved and loaded queues. Calls reached the original agent after recovery, the alternate after retry, and the unchanged agent in the second tenant with two-way RTP. The initial exercise found that `mod_callcenter` rejected the unquoted multiword agent status when removing a tier. The publisher now quotes `Logged Out`, and the live fixture covers removal, compensation and retry. Run `bash scripts/qa-live-managed-queue-publication.sh`. [Docker check at 202133b](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47163150879/job/144455902345#step:70:1)

### CX02-016 and CX02-017 dialplan rule publication

The two-tenant live fixture exercised the dialplan rule controller's required condition list, field and expression, allowed break values, regular expression check, required action list and application, and anti-action flag type. Eight rejected updates recorded zero reloads and preserved both rule rows, managed XML digests and loaded contexts. The first SIP call reached the baseline destination with bidirectional RTP.

The real reload exposed the candidate destination condition and bridge action before the fixture returned a failed acknowledgement. The initial exercise reproduced the application reporting HTTP 302 while keeping the modified rule. Rule publication now uses the existing locked configuration reconciler and wraps persistence in a transaction. The rerun returned HTTP 503 and restored both saved and loaded states. New SIP calls reached the original destination after recovery, the changed destination on retry and the unchanged destination in the second tenant. Each carried bidirectional RTP. Existing live tests also exercised create, disable and delete. Run `bash scripts/qa-live-dialplan-publication.sh`. [Hosted Docker runs](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/workflows/docker-integration-test.yml?query=branch%3Afeature%2Fcx-engineering-integration)

## M05 Web device inventory checkpoint

Scoped web device inventory and revocation passed.

## M05 Concurrent authenticator replacement checkpoint

Concurrent authenticator replacement passed.

### CX07-018 HTTPS sessions after authenticator replacement

The live loopback HTTPS fixture uses two Chromium contexts, PostgreSQL, Redis sessions and a disposable test administrator. It checks the session response header against the configured `Secure`, `HttpOnly`, `SameSite`, path, domain and lifetime settings. Recovery sign-in authorizes replacement. The requesting browser keeps access under a rotated session, its former cookie and the other browser's session are rejected on their next protected requests, and signing in with the new authenticator restores access. The ordinary mobile token stays valid, while the outstanding management pairing grant and the existing management device token are rejected on their next requests.

Docker run `47181519603` stopped in the two-browser sign-in phase. The diagnostic rerun at `bd268a6` resolved the first failing assertion. The active, verified synthetic account had MFA enabled, generation zero and zero issued tokens. Login returned HTTP 200, password submission redirected to `/mfa`, and MFA redirected to a dashboard that returned HTTP 200. The cookie attributes matched the policy. The session driver assertion failed because Docker had cached `file` before the test marked the application installed. The same behavior reproduced through local HTTPS, Nginx and PHP-FPM. At `0e714df`, CI marked the provisioned lab installed before Laravel warmed the configuration cache. The trace showed Redis, matching cookie attributes and a successful scenario for each criterion. [Original step](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47181519603/job/144521791871#step:33:1) · [Diagnostic receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47186010610/artifacts/15767305555) · [Redis rerun receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47187077942/artifacts/15766154204)

An earlier live run returned HTTP 429 on MFA recovery after issuing management pairing grants. MFA verification uses a distinct throttle bucket with its existing six-attempt limit. The rerun proved recovery within that limit. [Live fixture](../../scripts/qa-live-auth.mjs)

On December 3, the hosted Docker authentication step passed at `cc6a67dfcdde9fef8d065f9b8a3d7d71b1e4ce17` on matching PR merge tree `e0141963e69fc4fbe1ff9a406baae0d0a9c6ed65`. The Android API 35 emulator persisted a management device enrolled through the pairing screen. After factor replacement its next status request returned HTTP 401 and the app displayed the re-pair prompt. Entering a fresh authorized grant through the pairing screen restored management access. CX07-018 advances to Verified. [Docker authentication step](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188974019/job/144548812687#step:33:1) · [Sanitized receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188974019/artifacts/15765589638) · [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188973923)

At `69437b327d0dfd105c31204e6defd82f56ea556a`, the full Docker and Android workflows passed. The Docker authentication receipt recorded successful sessions and devices scenarios again, including both Android re-pair flows. [Full Docker recheck](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47191798005/job/144559007291) · [Docker authentication receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47191798005/artifacts/15769165979) · [Android recheck](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47191797999)

## M05 Android device inventory and recovery

Native device inventory and recovery passed on an emulator.

### CX07-005 Live paired device management

The two-tenant HTTPS fixture issues server-generated grants with the current password and TOTP. Ordinary devices receive only `mobile`; inventory managers receive only `mobile` and `mobile.devices.manage`. The ordinary token is denied inventory access, and a device manager is denied organization management. Each inventory shows only the owner's devices. A request for a foreign device item is rejected, and revocation of the other tenant's device returns HTTP 404. The other browser session and device remain active after revocation in the owning tenant.

The December 3 hosted run at `cc6a67d` used the pairing screen's manual QR input, the device inventory dialog and its revoke confirmation. The revoked bearer received HTTP 401 on its next status request. The foreign tenant kept its inventory and its mobile and browser access. Re-enrollment through the pairing screen used a fresh authorized grant and received a distinct device identity in the owner's inventory. CX07-005 advances to Verified. [Docker authentication step](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188974019/job/144548812687#step:33:1) · [Sanitized receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188974019/artifacts/15765589638)

An earlier API run hit the shared request bucket when issuing a recovery grant after pairing and revocation. Management grant issuance uses its own throttle bucket with the existing six-request limit. The hosted re-enrollment passed within that limit. [Live fixture](../../scripts/qa-live-auth.mjs)

## M06 Ring-group API checkpoint

Ring-group editing passed scoped web and emulator checks.

## M07 Native IVR

Bilingual IVR and native editing passed scoped checks.

### Android IVR and live prompt acceptance

The Android IVR editor and Mobile API support locale, greeting, invalid-entry and exit WAV paths, retries, timeout, and destination settings. The combined acceptance uses the actual Android editor, the tenant-scoped API and an isolated FreeSWITCH instance. It installs distinct synthetic WAV markers under the existing Arabic and English prompt trees. The caller-side probe decodes the received PCMU frames to identify the selected WAVs and their order. Earlier bilingual speech evidence covers the greeting variants. The focused PHP suite passed 8 tests and 126 assertions.

The hosted source `76d0e2e28359a10918ef0c01433c9c9e860e9182` matched PR merge tree `6daaab63f66dc6b6aa416d10c1da113490dac802`. Android created, edited, published and reopened menus for two tenants and exercised disabling and deleting a disposable menu. The reopened settings matched the switch menu and tenant dialplan. The Mobile API returned HTTP 403 for a user without management privileges and HTTP 404 for a manager from the other tenant. Both denials preserved the database and the two managed XML files.

Eight completed SIP calls matched their call and tenant CDRs and recorded media in both directions. In each tenant digit 1 connected the configured extension after the greeting. Invalid input played the configured invalid and exit WAVs after the greeting. A timeout played the configured exit WAV after the greeting. Digit 0 ended the call through the configured hangup action. Ring-group regression and the authenticated ESL boundary after restart also passed. All eight PR workflows succeeded. CX04-001 advances to Verified. [Docker and FreeSWITCH](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47098091516/job/144224327193) · [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47098091453) · [Cloud CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47098091461)

## M08 Number translation

Number translation and recovery passed.

## M08 Calendar routing

Time zone and holiday routing passed scoped checks.

## M08 Manual day/night routing

Manual routing and rollback passed scoped checks.

## M09 Interrupted SIP profile recovery

Interrupted SIP profile recovery passed.

## M09 SIP profile and phone provisioning APIs

SIP profile management and scoped provisioning passed.

### Android SIP profile management and recovery

At source `a72f1ad3f68fb783f07aeec7b6ec5a1f01d499ec` and matching PR merge tree `16c5aa5435ab0ef5008c807dcf118f9d7fdf6880`, the Android test created, activated, edited and reopened managed SIP profiles in two synthetic organizations. It also deactivated and deleted a disposable profile. The saved port and codec matched the managed XML and live Sofia listener. A foreign Mobile API edit returned HTTP 404 and preserved both organizations’ saved settings and listeners. Both organizations registered SIP endpoints and completed authenticated SIP calls through tenant-scoped echo routes with bidirectional RTP.

A test worker exited after Sofia reported the new listener and before the database committed the edit. The journal retained the last valid configuration. An early retry returned HTTP 503. Recovery restored the previous XML and listener and cleared the journal. The original call in the second organization remained connected with bidirectional RTP. A call after recovery and another after retry verified the restored and requested listeners respectively. CX02-011 is Verified for managed SIP profile administration and recovery. Native Debian and signed physical-device release qualification remain separate. Hosted PHP passed 467 tests and 5,152 assertions. Android CI completed 16 emulator tests. [Android and FreeSWITCH](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47114220253/job/144280740168#step:33:1) · [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47114220324/job/144280739224) · [PHP CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47114220246/job/144280740130)

The first hosted run passed Android management, refused a foreign edit and carried bidirectional RTP on the first tenant's call. The second tenant registered but its call did not reach the expected bridge. The recovery phase did not run. The follow-up fixture created two dedicated organizations to isolate call routing from the state left by other scenarios. The current fixture uses a dedicated echo route to measure received and sent RTP on each authenticated listener. A failed call reports a sanitized SIP outcome. The local switch kept an A channel briefly after the SIPp endpoints completed. The fixture waits for Sofia to report the listener idle before updating it, preserving the live-call guard. [First hosted run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47105429940/job/144249850872)

The local application fixture used a disposable database and relayed its managed profile writes to the isolated switch. It verified a live candidate before worker termination, HTTP 503 during the pending operation, restoration of the previous listener, and a successful retry. The second organization kept its same SIP call and received and sent RTP during interruption and recovery. Calls through the restored and retried listeners also carried bidirectional RTP.

### Docker SIP profile and queue fairness follow-up

The Docker run for `997e57ca813c949fba5b0fe9b2b011eaf83461eb` used the matching source tree `ff79cfbba72a3b606f4276ab471f8ab4702a0fb4`. Its first failure was the Android assertion waiting for the disposable profile to show as disabled. The instrumentation artifact confirmed a 20-second timeout before the interrupted-worker scenario. The previous run completed Android and worker recovery. The timeout alone does not establish the response from Sofia or an application regression. [Current Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47116654995/job/144289328379) · [Previous Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47114220253/job/144280740168)

Both runs completed the six comparable queue calls and failed the next fallback agent's registration. That registration uses source UDP port 5353. The workflow starts ADB in the earlier Android SIP profile step. In a disposable container, starting ADB opened UDP 5353 and SIPp reproduced the local bind failure. The fixture moves its sequential source ports to start at 18540. With ADB still using 5353, the isolated full fairness fixture passed all 14 calls, bidirectional RTP, matching CDRs, abandonment and switch restart. The `a233b69` run repeated the same Android deactivation timeout before the Sofia fix.

In a disposable FreeSWITCH 1.10.11 test, one of six idle listeners took 21 seconds to reply to `stop wait`. Sofia polls a shutdown flag that the worker clears during teardown. Missing that transition exceeds the application's 10-second ESL read timeout. This reproduced a mechanism for the Android timeout. The hosted artifact gives the assertion location and no ESL response. The service now uses `stop` with its existing idle guard, positive command acknowledgement and bounded observation of the stopped profile before removing XML and committing.

The six direct `stop` requests returned in under a second and all six synthetic TCP listeners closed. The real Mobile API on a local PostgreSQL app and isolated switch deactivated the disposable profile in 0.21 seconds. It saved the disabled state, observed the listener down and removed the managed XML. The focused SIP profile suite passed eight tests and 93 assertions, including tenant denial and rollback. These checks used the public FreeSWITCH 1.10.11 binary with the current entrypoint. A further isolated run passed the controlled worker interruption, continued RTP for the other organization, recovery of the prior listener and a successful retry. [Queue-only run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47122770618)

The full Docker job passed Android SIP profile management, interrupted-worker recovery and managed queue fairness together at source `2cecafb2df1d8aedcaa1d37732d672a1392fabb9` on matching PR merge tree `acb742149b424e4a0df0f31e49ce6341031c682f`. The same two scenarios passed at `e1a6188e55d784770fbcd43313847b1b37f9fa67` on matching PR merge tree `005031671e37dc5e9fceb14e3f6eb5c68e88e194`. [First full Docker verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47123667976/job/144314091012) · [Docker with the gateway fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47126556057/job/144324435811)

## M10 Web operator consultation

Web consultation passed completion, cancellation and busy recovery checks.

## M10 Android operator consultation

Native consultation passed on an emulator.

## M10 Direct extension pickup

Scoped pickup, cancellation and restart recovery passed.

## M11 Managed queue allocation

Scoped queue allocation and restart recovery passed.

## M12 Recording retention and deletion

Private access, retention and deletion retries passed.

## M12 Private Android playback

Private Android playback passed on an emulator.

## M12 Consent-controlled inbound recording

Two-party consent and scoped inbound recording passed.

## M13 Scoped WSS registration

Scoped browser registration passed.

## M13 Browser registration client

Bilingual Chromium registration and disconnect passed.

## M13 Short-lived TURN credentials

Temporary relay credentials and protected browser audio passed scoped checks.

## M13 Outbound browser calling

Outbound browser calling, two-way audio and call cleanup passed.

## M13 Browser call controls

Mute, keypad and hangup passed.

## M13 Incoming browser calls

Incoming calls, decline and browser-to-browser audio passed.

## M13 Hold and resume

Hold and resume passed from both sides of a call.

## M13 Browser reconnect

Reconnect with a fresh grant and cancellation of a pending retry passed.

## M13 Browser session revocation

Scoped session revocation passed. PHP passed 391 tests and 3,528 assertions. Four RTC checks passed. Continue with M14 messaging.

## M14 Web messaging

Arabic and English browser checks passed for sender selection, compose, message status and failed replies with a synthetic provider. PHP passed 392 tests and 3,587 assertions. Continue with durable dispatch and consent.

## M14 Durable message dispatch

Queued dispatch, duplicate prevention and retry passed with a synthetic provider. Chromium verified queued, sent and failed status in both languages. Continue with opt-out, rate limits and the native inbox.

## M14 Message consent

Signed opt-out and opt-in, scoped enforcement and older callback handling passed. Bilingual browser checks confirmed that an opted-out conversation cannot be replied to.

## M14 Message limits

The configurable organization limit passed tenant isolation, duplicate submission and recovery checks. Both browser locales displayed the limit when sending was blocked. Continue with the native inbox.

## M14 Native inbox

The native inbox lists scoped conversations and delivery states. PHP passed 396 tests and 3,657 assertions, including tenant isolation. Android unit tests and both debug APK builds passed. The hosted inbox emulator check passed. Authorized provider acceptance remains open. [Run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46810697879)

## M15 CRM contacts

Bilingual contact forms, details, edits and search passed. Scoped activity and organization selection passed. Continue with import, export and additional communication links.

## M15 Contact CSV

Bilingual browser CSV import and export passed for the selected organization. Invalid imports rolled back, and formula-like exported values were written as text. Continue with communication links.

## M15 Contact history

Scoped call and messaging links passed in both browser locales. Ambiguous phone matches were excluded. PHP passed 401 tests and 3,779 assertions.

## M15 Native contacts

The scoped mobile API passed contact creation, search, details and editing. PHP passed 402 tests and 3,796 assertions. Android unit tests and both debug APK builds passed. The hosted emulator passed. [Android run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46812558401)

## M16 Billing accounts

Bilingual account creation, editing and exact balances passed. Scoped contacts and rate currency were verified. Continue with debit entries and reconciliation.

## M16 Call debits

Opening balances and exact call debits passed scoped checks. The debit survived source removal in a fixture and prevented a duplicate charge. Bilingual browser checks passed. Continue with adjustments and reconciliation.

## M16 Adjustments and reconciliation

Exact adjustments, replay handling and mismatch detection passed. Bilingual browser checks passed. PHP passed 405 tests and 3,928 assertions. Continue with account assignment.

## M16 Account assignment

Scoped extension assignment and removal passed bilingual browser checks. A repeated call record kept its original account. Future outbound records used the updated assignment.

## M16 Draft invoices

Scoped invoice drafts from posted call debits passed, including exact totals and duplicate prevention. Bilingual browser checks and 407 PHP tests passed. Continue with account limits and native administration.

## M16 Spending limits

Scoped limit configuration and posted spending checks passed. Bilingual browser checks and 408 PHP tests passed. This checkpoint validated configuration and display.

## M16 Mobile billing

Scoped account, ledger, extension assignment, adjustment, limit and invoice operations passed mobile API checks. PHP passed 410 tests and Android passed 57 unit tests plus both debug builds. Bilingual enrollment UI passed browser checks. The hosted billing emulator passed. [Android run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46816712479)

## M16 Managed call admission

The isolated switch accepted refreshed eligibility, blocked exhausted or stale accounts, and preserved separate organization access. PHP passed 412 tests. Broader spending reservations, fraud alerts and native parity remain open. Continue with M17.

## M17 Drafts and simulation

Scoped API checks passed for draft versions, saved revisions, graph validation and schedule simulation. Continue with the visual editor and switch publication.

## M17 Visual web editor

Bilingual Chromium passed graph editing, movement, connections, scoped resources, templates, simulation and saved revisions. Day and night themes passed. Continue with verified switch publication.

## M17 Switch publication

The isolated switch verified saved workflow revisions, a call followed the compiled schedule, and rollback preserved the newer draft. Recovery and rejected publication passed scoped API tests. Administrative switch connections now require a configured secret. Continue with publication controls and inbound integration.

## M17 Web publication and inbound routing

Bilingual Chromium and isolated SIP calls verified publication review, rollback, preservation of newer drafts and scoped inbound workflows. Continue with native workflow management.

## M17 Native visual workflows

Scoped mobile grants, draft editing, simulation, revisions and publication checks passed the API suite. Bilingual enrollment passed Chromium. Mobile directory and communication reads require an organization. PHP passed 419 tests. Android passed 57 unit tests and built both debug packages. The hosted emulator passed. [Android run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46823556677)

## M18 Voicemail listings and deletion

Bilingual Chromium verified mailbox counts and selected-message deletion against the isolated switch. Cross-organization access was denied and the switch confirmed the entries were removed. Continue with protected playback and native voicemail.

## M18 Protected voicemail playback

Bilingual Chromium played switch-stored synthetic audio through protected byte ranges. Cross-organization media was denied, and the switch verified both read-state changes. The lab used read-only media access. Continue with native voicemail.

## M18 Native voicemail

The scoped API passed dashboard, playback, read state and deletion checks. PHP passed 424 tests and Android passed 57 unit tests and built both debug packages. Bilingual enrollment passed. The hosted Android emulator passed. The isolated SIP deposit is recorded below. [Android run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46826379991)

## M18 Voicemail email notices

A verified mailbox owner opted in and received a localized notice through an in-memory mail transport. The scheduled worker used explicit organization binding and passed the delivery check without a web session. The notice contained generic text. The checks covered cross-organization denial, duplicate prevention, failure, address changes and opt-out. PHP passed 427 tests and 4,431 assertions. The frontend build and bilingual translation checks passed. SMTP delivery remains open. Continue with conference calling.

## M18 Internal audio conferences

An isolated switch accepted four authenticated SIP calls into two organization rooms with identical dial codes. RTP contained the expected peer audio in all four directions. No foreign test tone appeared. The switch confirmed enabled and disabled configuration. Scoped HTTP checks covered authorization, unavailable engines and restoration after failed verification. Bilingual Chromium showed the page and unavailable state. PHP passed 430 tests and 4,478 assertions. Video conference acceptance remains open. Continue with the remaining call features and fax.

## M18 Announcement upload and preview

Scoped uploads accepted bounded PCM WAV files and rejected malformed files. Protected preview verified byte ranges, content integrity and organization isolation. Bilingual Chromium uploaded and played synthetic media, and foreign requests returned 404. PHP passed 432 tests and 4,530 assertions. Preview requires a provisioned private announcements directory. Continue with announcement call routing.

## M18 Announcement workflow playback

Two published workflows played the expected synthetic audio over authenticated SIP and continued to the next node. The isolated switch kept organization audio separate. Scoped resource selection, simulation and missing-media rejection passed. PHP passed 433 tests and 4,548 assertions. Bilingual Chromium saved and simulated the announcement branch. The Android editor compiled, 57 unit tests passed and the hosted emulator passed. [Android run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46830051268)

## M18 Isolated SIP voicemail deposit

The managed route answered a synthetic SIP call and recorded the caller audio in the selected organization mailbox. The stored WAV contained the source test tone. The other organization mailbox did not contain the message. Routing excludes disabled mailboxes. PHP passed 434 tests and 4,561 assertions. Earlier checkpoints cover protected playback, read state and deletion. Continue with the remaining call features.

## M18 Fax inbox and native reception

Bilingual Chromium created scoped inboxes and confirmed foreign access returned 404. The isolated fax engine received a synthetic one-page transfer through internal media and an authenticated G.711 SIP call. The native SIP call record produced a single scoped receipt through authenticated ingestion. The authorized download passed, and failed, missing and foreign documents were rejected. PHP passed 436 tests and 4,612 assertions. Android passed 57 unit tests. PDF conversion, outbound delivery, retry and independent endpoint interoperability remain open.

## M18 T.38 and G.711 fallback

The isolated SIP lab received one page after T.38 negotiation and one page after the audio-only peer refused T.38. The switch reported each transport outcome. Bilingual Chromium applied both inbox options; a foreign organization could not change the setting. Published workflows use the mode captured at publication. PHP passed 436 tests and 4,620 assertions. Continue with PDF and outbound fax.

## M18 PDF downloads for received fax

Bilingual Chromium downloaded a one-page PDF converted from the native fax TIFF. Both foreign PDF requests returned 404. The tests covered an unavailable converter, invalid conversion, private response headers and deletion of the temporary PDF. PHP passed 437 tests and 4,641 assertions. PDF conversion uses an explicitly configured libtiff converter. Continue with outbound fax.

## M18 Local outbound fax and retry

Bilingual Chromium converted an uploaded PDF and queued it for an eligible local SIP extension. The isolated switch reported a failed attempt. An explicit retry sent the page with G.711, and the authenticated native call record settled the job as delivered. Tests covered organization isolation, freeze, duplicate results and uncertain outcomes. PHP passed 439 tests and 4,707 assertions. Independent fax endpoints and carrier authorization remain open.

## Hosted RTC test setup

The hosted frontend job previously stopped because the RTC bridge dependencies were absent. A clean RTC package install followed by the same test command passed all four tests. The hosted frontend job passed after the RTC dependency step was added. The online scan still reports two unverified URI results. [Hosted run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46875746624)

## M18 Fax and voicemail SMTP notices

An isolated SMTP server received one Arabic notice for each service after a verified administrator opted in. A replay added no delivery. The notices contain generic text, and document access remains in the scoped application. Fax tests covered denied foreign subscription, failed receipts, prior receipts and changed recipient addresses. PHP passed 440 tests and 4,737 assertions. General SMTP and IMAP inbox workflows remain open.

## M19 Native installation detachment

A disposable installation fixture passed dry run, refusal of an overridden unit, rollback after Nginx validation failure, application data preservation and repeat application. The installer unit writers recreated the queue and scheduler. ShellCheck passed. Full host reinstall and recovery acceptance remain open.

## M19 Organization audit attribution and export

Events retain the organization recorded when they were written, including after an account changes organizations. Unattributed historical events remain visible to platform administrators. Bilingual Chromium downloaded scoped CSV metadata. Tests verified denied foreign export, safe action codes and omission of payloads and network addresses. PHP passed 441 tests and 4,791 assertions. Audit retention and tamper evidence remain open.

## M19 Encrypted native backup schedule

A disposable fixture validated a public recovery recipient, rejected a private key and verified the private destination. A synthetic payload encrypted and decrypted with the configured recipient. Timer creation, active-backup refusal and rollback after activation failure passed. ShellCheck passed. A full scheduled backup and restore on the target host remains open.

## M19 Scoped operations diagnostics

Bilingual Chromium displayed maintenance diagnostics and downloaded the organization-scoped JSON. Tests verified organization isolation, exclusion of historical failures outside the reporting window, prohibition for unauthorized roles and omission of detailed payloads. PHP passed 442 tests and 4,838 assertions. TypeScript, lint, translation consistency and the asset build passed. The export reports fax, outbound messaging and workflow totals. Infrastructure health and alert delivery remain open.

## M20 Organization Voice AI policy and retention

Bilingual Chromium saved and reloaded independent policies, starting from opt-out, while processing was unavailable. Role checks, submitted-organization forgery, policy audit attribution and repeat updates passed. The scheduled command purged expired content only from attributed finished sessions and preserved cost metadata. It applied retention to suspended or deleted organizations through their stored policy. PHP passed 444 tests and 4,906 assertions. TypeScript, lint, locale checks and the asset build passed. The monthly limit is stored policy. Per-participant consent capture, runtime spending enforcement, provider processing, human handoff and fallback remain open.

## M21 Release inventory and archive integrity

The local bundle workflow checked 89 web, 2 signaling bridge and 95 PHP runtime components against the lockfiles. Fixtures rejected a stale component version and an altered license declaration. Assembly and unpacking preserved the installer revision, three software inventories and third-party notices under archive checksums. The fixture rejected a missing notice checksum, and all seven installer revision checks passed. The candidate still requires hosted provenance, inventories for Android and the native runtime, integrated acceptance, publisher signatures and owner approval.

## M19 Audit detail retention and hold

Bilingual Chromium checked the hold default, dismissed one retention change, applied an explicit scoped change and restored the hold. The platform administrator manages the selected organization policy. The scheduled command removed expired payloads and network details in fixtures while preserving event identity, attribution, timestamps and unattributed historical rows. Repetition preserved the first removal timestamp. PHP passed 446 tests and 4,953 assertions, and frontend checks passed. Tamper evidence remains open.

## M21 Android runtime inventory and V1 matrix

The Gradle inventory task listed direct and transitive versions in a fixture and failed when a required component was missing. The local Android toolchain could not resolve its existing application plugin from the offline cache. The Android workflow pins its checkout and records the real release runtime component list with checksums. Release APK native library and license acceptance remain open. The 75-row V1 matrix check passed and rejected stale summary counts. [Pinned candidate and hosted evidence](../V1_CANDIDATE_QUALIFICATION.md)

## Platform administrator scope across web and mobile

Organization and account management, platform pairing and the host restart route use the existing platform-administrator rule. A tenant-bound administrator with a legacy superadmin role retained access to their own organization and account pages. Bilingual Chromium omitted platform controls and foreign records. API checks rejected a tenant-bound mobile grant and accepted a platform grant. The switch restart was not called. PHP passed 448 tests and 5,024 assertions.

## M19 Audit metadata checkpoints

The operator command generated a monthly checkpoint for one organization and verified it against a trusted digest. The fixture detected changed and deleted event metadata. Foreign events and retention of detail fields preserved the digest. The command rejected an open UTC month and invalid inputs. PHP passed 450 tests and 5,048 assertions. Independent custody and verification on the pinned host remain open. [Operator guide](../V1_OPERATOR_GUIDE.md#audit-metadata-checkpoints)

## Phase 0 Debian checkpoint

Exact source, merge tree, CI and the 110-file archive passed at `716b716`. Synthetic PostgreSQL recovery passed across independent lab clusters, including a target restart. A new scheduler regression detects unavailable systemd inspection. Coverage still generates Clover XML and uses an optional GitHub Actions upload. The clean source and restore hosts remain the blocking dependency for integrated native acceptance. The acceptance totals are unchanged. [Native Debian acceptance](CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md)

## CX04-003 Observed agent tier ordering

The previous configuration verification accepted stale tier priority, stale tier level and malformed tier data when the expected agent name was present. The four fixtures now exercise the exact assigned tier and all three rejection cases. Scoped PHP passed 11 tests and 71 assertions across managed assignment and agent availability. Full PHP passed 466 tests and 5,136 assertions. The isolated switch also confirmed the actual level and position fields in its tier response. The requirement remains Partial pending full live multi-agent distribution, abandonment and restart validation.

## CX03-005 and CX04-003 live acceptance scenarios

The Docker job now runs two live scenarios. Directed pickup exercises competing authenticated claims, foreign tenant denial, cancellation, bidirectional RTP and claim recovery after restarting the switch. Managed queue acceptance exercises two agents, changing application-managed presence, live RTP, caller abandonment and switch restart. YAML, PHP syntax and ShellCheck passed locally. The new hosted steps must complete before their live results can change an acceptance status. Baseline Android CI passed at `1622f7d`. The separate Docker run passed SIP/RTP, parking and ringing-group pickup before gateway instrumentation failed during Android Compose activity disposal. Android extension integration and the final ESL restart check were skipped. [Baseline Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46990302778) · [Baseline Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46990302847)

### Hosted result at 45a5eaa

GitHub tested source `45a5eaa412b294620b6f4230188e77acc5a57e33` on the matching PR merge tree `729b3b8efef682f391aa42fddd6d74ee5fa1f8e2`. Parking and both pickup steps passed. Exactly one of two eligible claimants won each ringing call. SIP cancellation and stale/foreign denial passed, and a fresh directed pickup after switch restart carried 70 incoming and 70 outgoing RTP packets on both endpoints over the measurement interval. CX03-005 moves from Partial to Verified.

The managed queue step failed before endpoint registration because fixture output did not contain the expected queue identity. The later failure keeps the overall Docker job failed and CX04-003 Partial. V1 totals stay unchanged because CX03-005 is a deferred V1 requirement. [Exact Docker run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46993346707/job/143865989639)

### Managed queue fixture follow-up

Two controlled Laravel failures verified a nonzero exit and a redacted stage diagnostic. Five command-response fixtures verified empty, active and abandoned lists and rejected malformed or unacknowledged responses. FreeSWITCH retains abandoned rows temporarily. The live check now counts active callers, verifies the abandoned call channel ended and waits for both configured tiers after restart.

Docker's application UID could not create the previous managed queue lock in the root-owned autoload directory. Startup now prepares the call center includes and grants write access to the managed subtree. A regression with actual application UID and GID confirmed access to the new lock and queue files, read-only catalog access, protected neighboring configuration and idempotent startup preparation.

### Hosted managed queue at 876e325

The hosted PR job used source `876e32556edcfd006990426d89aec98437ccbf7d` and matching merge tree `e99cbd670f855058445a54c55def762d711826bf`. The secure permissions, FIFO routing and abandonment, group and directed pickup, and managed queue steps all succeeded. The two-agent fixture changed presence through the application controller, verified the expected SIP endpoint and bidirectional RTP on each offer, checked removal of the abandoned caller from the active queue and repeated an offer after the switch restart with both tiers restored. CX04-003 advances to Verified. The engineering register is 65/226 and V1 is 39/75 Verified. The dedicated Android CI also passed on this source. Current native Debian qualification remains blocked. [Scoped Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46997503307/job/143880791408) · [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46997503564)

The full Docker job subsequently completed successfully. Both live Android instrumentation checks passed against FreeSWITCH, covering gateway and extension controls. The final authorized and denied TCP/ESL checks passed after switch and Docker restart. These results apply to the hosted topology at `876e325`. [Completed Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46997503307/job/143880791408)

### CX04-005 distribution acceptance

The V1 requirement covers managed distribution, strategy-appropriate fairness and unavailable agents. The existing ring-group receipts cover ordered and simultaneous ringing. The engineering scenario adds a fixed repeated sample with three agents in tenant A and a separate agent with the same extension number in tenant B. FreeSWITCH orders eligible agents by tier level, last bridge end, then position. The initial equal-idle call tests priority, the equal-position pair allows either initial order, and the second round must follow the observed oldest-idle order. Availability, a SIP busy rejection, concurrent waiting, cross-tenant denial, logout, re-entry, abandonment and restart are measured separately from the comparable sample. Completed calls require bidirectional RTP and a matching switch-generated XML CDR. The measurement uses a bounded synthetic batch. Sustained capacity remains an independent release gate. The added scenario requires a hosted result before its acceptance status changes.

The comparable second round waits for wrap-up to expire between calls. It must follow actual idle history while all three agents are eligible. A separate case holds two simultaneous bridges to different agents in the same tenant. CI preserves the Android and ESL results when the queue step fails, then applies the recorded queue outcome to the overall result.

The Composer audit for `9092502` reported one advisory in the locked Laravel 12.73.0 framework. The corrective batch updates Laravel alone to 12.74.0 and synchronizes the PHP runtime inventory. The locked Composer audit and all three runtime inventory comparisons pass locally. [Hosted advisory check](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47032072985/job/143999091759)

### V1 deferred status reconciliation

The audit at `977c7a8` found 35 stale statuses among 151 deferred requirements. The deferred table now follows the engineering register. The matrix check validates each derived status, group ownership, uniqueness, and coverage across all 226 IDs. The 75 required V1 IDs and both verification totals retain their recorded acceptance status.

### Hosted CX04-005 evidence at 9092502

The Docker workflow tested source `9092502f9a5ff5990163fa59e8b13d9dc9089872` on matching merge tree `17b0f1d5bf40354e9eedb37474e0d72aa74036f5`. It asserted initial priority order, either ordering for equal tier position and idle history, and the measured oldest-idle order once wrap-up elapsed. The functional run completed 14 calls with bidirectional RTP and matching switch CDRs, including two simultaneous bridges to different agents in one tenant. It confirmed that busy, logged-out and unavailable agents were excluded as applicable, each tenant used its own agent, a waiting caller could abandon the queue, and both tenants recovered after the restart interrupted a waiter. [Docker evidence](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47032073102/job/143999091591)

| Agent | Offers | Answers | Offer wait (ms) | Answer wait (ms) |
| --- | ---: | ---: | --- | --- |
| A1 | 2 | 2 | 0, 39 | 20, 60 |
| A2 | 2 | 2 | 19, 99 | 39, 119 |
| A3 | 2 | 2 | 79, 80 | 99, 100 |

The six comparable calls produced the counts above. In the separate rejection case, FreeSWITCH observed SIP busy at 1,480 ms and the fallback agent answered 119 ms later. CX04-005 advances to Verified in both matrices. Sustained capacity remains an independent release gate, and current-candidate native qualification remains blocked.

### CX04-004 managed agent state and allocation

The focused HTTP suite passed 16 tests and 127 assertions. The full PHP suite passed 467 tests and 5,152 assertions. The new two-tenant case used the real Laravel routes with a simulated provisioning boundary. It proved sign-in, break, return and sign-out, rejected sign-in while on break, and denied state and presence changes from an unrelated tenant and from a user without the admin role. The authorized mutations passed the expected persisted agent and membership state to provisioning.

The hosted Docker job at `78004fa3fe7fd90087d8410a4c394391319bcb29` tested the matching PR merge tree `11c4325dec6f4c6542be9e7cf6e8df338f68b61f`. Its managed presence scenario offered calls only to signed-in agents and restored configuration and availability after switch restart. Its fairness scenario passed allocation across two tenants, agent unavailability, simultaneous offers, and 14 completed calls with two-way RTP and matching switch CDRs. The same application, routes, lockfile and live fixtures support this acceptance update. CX04-004 advances to Verified. Skills-based allocation under CX04-014, sustained capacity, and native qualification remain open. [Managed queue job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47035793805/job/144011518644)

### Operator consultation and recovery

The existing attended-transfer test uses prepared SIP call legs. The operator acceptance scenario uses the Laravel HTTP kernel with scoped authentication, Redis for shared consultation state and three real SIP endpoints for each case. On `04e41aa48924c34e82cb06195fd998a6f1f20dc6`, the isolated local FreeSWITCH run used an existing synthetic destination. The consultation service, controller, routes, user model, switch client and Laravel version matched the pinned code. The hosted scenario provisions its own synthetic destination.

The answered consultation completed and ended the operator leg. The caller and destination then recorded RTP packet increases of 62/63 and 63/64 in the incoming/outgoing directions. The API refused completion while ringing, denied a duplicate start and returned 404 for foreign status and completion requests. On cancellation and on SIP 486 busy, the original bridge was restored and both legs continued to carry media. Packet increases after busy were 62/61 and 62/62. Teardown passed for all three SIP cases. The focused test run passed 27 tests and 226 assertions. CX03-001 advances to Verified for functional acceptance. [Prior hosted transfer job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47039752197/job/144024812862) · [Hosted operator workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47041886312)

### Live Android gateway instrumentation

The `cde4d9d9d22bb5976dad41af1dbd1acd3bc8b73b` Docker job passed managed queue presence and fairness. Its first failure was the live Android gateway test. A Retrofit response resumed Compose snapshot processing on an OkHttp worker, where lazy layout could not obtain a Choreographer without a looper. The live gateway test now dispatches the UI-facing responses to the main looper, as the live extension test already does. This keeps the real HTTPS and FreeSWITCH checks. The local Android build is blocked by the unavailable offline Android Gradle plugin. Hosted gateway, extension and final ESL checks provide the next evidence. [Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47039752197/job/144024812862)

### Android ring groups

The existing Compose test covers management with a substitute API. The existing Docker SIP scenario creates switch configuration directly through PHP. The new hosted test uses the Android management screen and the real Mobile API to save, edit, publish and reopen groups in two test organizations, with disable and delete on a disposable group. It then checks the published XML, the effects of denied Mobile API edits and the SIP, RTP and CDR results for the routes created by Android. The focused PHP suite passed 9 tests and 61 assertions.

At `13d6057f349c72e02d39b9e046004ef34cd943b3`, Android instrumentation passed. The fixture confirmed saved settings and switch XML and preserved both after HTTP 403 and 404 denials. The first SIP registration used the pre-rotation credential after the extension lifecycle exercise had persisted its replacement. The ring-group runner now receives the current credential only for that synthetic extension. The local Mobile API fixture and isolated switch completed six calls with bidirectional RTP and matching tenant and group CDRs. [First hosted run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47085056615/job/144178766713)

The corrected hosted run used source `af82dc2b3b88775a8c976b3a6492a2d372939b44` and matching PR merge tree `07752a73d402418ce13cdcff3b810245f4df6dab`. The Android-to-FreeSWITCH test passed for both synthetic tenants. It checked persisted member order, strategy, timeout, fallback and switch XML. SIP confirmed cancellation in simultaneous ringing, sequential progression after no answer, and the configured extension fallback. Each of the six answered calls reached the expected endpoint, carried RTP in both directions, and matched the call, tenant and ring group in the switch CDR. HTTP 403 and 404 denials preserved the stored settings and switch XML. CX04-002 advances to Verified. [Hosted Android and FreeSWITCH](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47089814822/job/144195456428)

## V1 partial-item review

The [closure ledger](V1-ACCEPTANCE-CLOSURE.md) records the current evidence, test scope and first remaining check for each of the 24 baseline Partial requirements.

### CX04-014 Queue skill and availability

The [isolated FreeSWITCH step at `9410f2a`](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47482801764/job/145557446890#step:75:1) passed. An agent with skill 1 could not sign into a queue requiring skill 2. The eligible alternate answered the offered call. Raising the first agent to skill 2 did not allow sign-in while on break. After setting the agent to available and signing in, FreeSWITCH delivered the next call. Both connected calls passed bidirectional RTP. The same fixture exercised abandonment and switch restart. The queue controllers, provisioning paths and fixture were unchanged through `babd49c`.

# CID-C acceptance ledger

PHP and web checks at e262a339d621029800c3ce03fefb425de5e1c468 with application changes through cb46cb33cb77e1d19a3faa12b9e19026303a767d. Android instrumentation and field worksheet follow at 89ca48ec128429d0655c49d29b3261858c633708. See [results](CX13-CID-C-TEST-RESULTS.md) and [final head checks](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/12/checks). P = observed pass in named environment, L = limited evidence, U = unexecuted. No skipped test counts. No row represents account verification, field qualification or production readiness.

| Test | Implementation and expected result | Environment and evidence | Actual | Status | Remaining work |
|---|---|---|---|---|---|
C01 | Update 14 migration compatibility | shell test-migrations | reviewed history accepted | L | package install
C02 | Preserve prior CID restrictions | PHP PhoneClientTest | fixture passed | P | managed verification
C03 | Retrieve synthetic SIP records | HTTP fake CarrierDiagnosticsTest | fixture passed | P | provider schema
C04 | Reject malformed envelope | HTTP fake | fixture passed | P | unexpected record variants
C05 | Reject missing scope before transport | HTTP fake | fixture passed | P | dedicated credential review
C06 | Map 401/403/429 | HTTP fake | fixture passed | P | real account outside scope
C07 | Fail closed on outage | synthetic 503 | fixture passed | P | network timeout
C08 | Exact reference and independent evidence | PHP normalized fixtures | fixture passed | P | provider binding
C09 | Block ambiguous references | PHP fixtures | fixture passed | P | real multi-leg calls
C10 | Pending then exact | PhoneClientTest | fixture passed | P | persistent ingestion
C11 | Collapse duplicates | PHP fixtures | fixture passed | P | durable replay
C12 | Bind separate A/B legs | SIPp lab | no independent live leg mapping | L | trusted trace
C13 | Recognize private request | admission and phone history | fixture passed | P | device assertion
C14 | Verify PAI and Privacy | SIPp loopback | see final PR job | L | external verification
C15 | SIP success does not imply acceptance | qa-carrier-evidence.mjs | inconclusive | P | none for fixture
C16 | Classify original display | PHP event fixture | fixture passed | P | consented observation
C17 | Classify different display | PHP event fixture | fixture passed | P | consented observation
C18 | Avoid carrier attribution | PHP recipient-only fixture | fixture passed | P | explicit trace
C19 | Prevent public retry | PhoneClientTest and Lua | local rejection covered | L | live device and carrier
C20 | Normal, private, normal | SIPp | see final PR job | L | handset
C21 | Allow 109/110, deny 111 | PHP phone review | fixture passed | P | handset
C22 | Isolate tenants | PHP scope and projection tests | fixture passed | P | managed account boundary
C23 | Isolate origin and extension | PHP phone history | fixture passed | P | device
C24 | Invalidate pending tickets | PHP suspension/logout | fixture passed | P | parallel requests
C25 | Logout second session independently | interleaved PHP requests | sequential interleaving | L | simultaneous browser and phone
C26 | Prevent duplicate debit | CallRatingTest and Docker | see final checks | L | restoration under load
C27 | Late provider evidence never writes charges | PHP fixture | fixture passed | P | external counterpart
C28 | Restrict export fields and formulas | Node qa-carrier-evidence | hostile inputs excluded | P | operator policy
C29 | Missing observation stays explicit | Node report | NOT_OBSERVED | P | none for fixture
C30 | Read previous seals after key rotation | in-memory PHP key ring | fixture passed | P | separate checkpoint custodian
C31 | Verify queue and transfer provenance | prior membership checks | transfer origin unavailable | L | authentic callback chain
C32 | Update during active RTP | disposable packaged deployment | unavailable | U | authorized isolated runner
C33 | Fail at migration and restore | Python interruption tests | 5 passed incl. rollback marker | L | full database and media
C34 | Preserve settings and pairing | previous signed APK required | unavailable | U | signed upgrade lab
C35 | Android JVM | debug Gradle at 89ca48e | testDebugUnitTest passed | P | signed compatibility
C36 | Android emulator | hosted API 35 at 89ca48e | two synthetic tests passed | P | signed upgrade and live groups
C37 | Arabic and English | Chromium qa-cid | 4 configurations passed | P | accessibility audit
C38 | Day and night | Chromium qa-cid | 4 configurations passed | P | handset parity
C39 | Full Docker workflow | PR checks | see head run and skipped jobs | L | six live Android gates
C40 | Verify presentation on consented networks | no owner authorization for calls | no calls | U | separate consent, budget and approval

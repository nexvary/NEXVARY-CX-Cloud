# Update 18 RC3 execution state

## Starting point

- Requested base: `integration/cx-update-18-rc2.1`.
- Observed remote HEAD before work: `36154214cb7b610a5ffb8a0115e711c67833d931` (2026-12-28).
- Working branch: `integration/cx-update-18-rc3`, created locally from that remote HEAD.
- The owner-provided RC2.1 acceptance files under `G:\NEXVARY-CX-Update18-RC2.1\` are not mounted here. The public repository says its inherited register has 253 requirements and 200 accepted decisions. It does not substantiate the user's cited 201/253 and 79.45% baseline. No revised percentage is asserted.
## RC3 checkpoint — HOLD

- 474ad461065cf16dee9898e35ce70ae532b29cfd — V12 PCM recording budget. Native and delivered audio identical at seven limits (5–120 s), run 52629058080. Docker 52629064246 and CI 52629058074 passed. Separate shorter-message and notification evidence still required.
- API 34 passed on 9d5e343 (52676876218). The PostgreSQL test step on job 163021218447 covered replay through the mobile account and concurrent last-minute reservations. The previous workflow was superseded.
- c312038 loopback 52677437674 passed 3/3 including 17 failure CDRs, Request-URI, bidirectional PCMA/PCMU, BYE and cutoff. No handset or carrier inference.
- c312038 PostgreSQL PHP 8.3 test step passed (job 163023739125), including serial paths. 11 local Lua admission cases passed with the new replay guards. B33 offline 5 tests / 9 cases only. No provider statement available.
- 4856988 CI and Docker passed. SwitchBridgeTree now consumes reciprocal uuid_br history/source from authenticated managed XML CDRs and confirmed two-way ESL attended transfers. Admission UUIDs must match both switch legs under one tenant, account and extension. Pending or contradictory evidence keeps bridge_wait on the hold and prevents independent rating. Never clear it automatically on timeout.
- Verify GatewayRetailTest on PostgreSQL, then run a real isolated two-gateway attended transfer and compare channel UUIDs, both raw CDRs, ledger and invoice. B-leg-only UUIDs, blind redirects lacking peer identifiers and conferences are not inferred. No field approval.
- Check short native deposit in 52677437594. Queue unload guard still needs interrupted-offer recovery. Plan/bundle previews remain isolated and customer email remains disabled.
- No carrier, production, signing or paid actions. X15 deferred. No change to private acceptance totals.

## RC3 checkpoint — gateway-safe settlement regression

- Starting HEAD: `4cb16b740c56fa0930ce0c90054f7af46366c6f8`.
- Root cause of the six PHP failures: `SwitchBridgeTree::capture` treated every reserved `gateway_id` as a gateway-specific tariff and required a matching `trunk_id` in the CDR. Legacy CDRs with no trunk and ordinary tariffs were sent to bridge review, so the controller skipped settlement, hold release, ledger posting and invoice eligibility. A general tariff can also legitimately use a trusted actual gateway different from the admission route; the tariff snapshot remains the price authority.
- The capture check now distinguishes general tariffs from gateway-bound pricing. `route_options`, `admitted_gateways`, and `gateway_window_id` remain strict; route-only `gateway_id` metadata does not turn a general tariff into a gateway tariff. Tenant, account, extension, UUID, destination, and pending/conflict bridge checks are unchanged.
- Local isolated PostgreSQL 16 / PHP 8.3 targeted regression run: six affected admission/phone cases passed (324 assertions). `GatewayRetailTest.php` passed (11 tests, 301 assertions), preserving gateway-specific rejection and transfer review coverage. A broader PhoneClient run also hit two unrelated tests that need GD, which this local PHP image lacks; no test expectations were changed.
- The billing fix has local regression evidence; no final Actions run has qualified the combined billing and Docker-fixture changes yet. No acceptance item is closed; owner baseline remains 202/253 (79.84%). The same-run two-gateway transfer-to-invoice qualification is still outstanding.
- Safety: local PostgreSQL container only; no production, carrier, external balance, signing key or paid service was touched.
- Docker run `52697186486` failed at `spending-and-isolation`: the 403 SIPp scenario ran before the first A-leg was stopped and its CDR posted, so the fixture had no `Posted Spend` to cap. The integration fixture now starts with `balance=10.00 GBP`, `monthly_limit=0.60 GBP`, and concurrency allowance 2. It verifies `reserved=0.60`, `posted=0`, `available=9.40`, then confirms the second simultaneous admission is denied for spending from the active hold. After the first live call is stopped and its actual CDR/ledger debit is confirmed, the fixture sets a separate monthly cap equal to actual posted spend, verifies another 403, then clears the cap. It checks the two spending-denial audit events. No ledger rows or spend are fabricated. The SIPp wrapper prints only final SIP status codes if an expected-denial scenario fails. The old run was superseded before completion.
- The six failing billing cases were green locally before the Docker fixture adjustment. Commit `96bf422082b68f1a75fcea4a916c5c23f04f8ff7` started CI and Docker; final Actions must run against the follow-up fixture commit before reporting a final result.
- Follow-up review found the first spend-cap repair still ran before the first CDR: the remote Docker job for `b547a52a9a0aea5891ff6380063d3a1b62206516` was started with that ordering and is not final evidence. The corrected fixture now applies the 0.60 GBP cap from account creation, explicitly snapshots balance/reserved/posted/available, asserts one spending denial from the active reservation, moves the second denial until after `fixture completed` confirms the real CDR debit, and checks the second audit denial. `bash -n`, PHP syntax and Pint pass locally; no fabricated ledger entries.
- On `b547a52a9a0aea5891ff6380063d3a1b62206516`, CI `52700815765` completed successfully (PHP 8.3 and 8.5 jobs passed). Docker `52700824597` reached the outbound-admission step with the earlier, incorrectly ordered spend-cap fixture; its step failed and job is still completing cleanup. The corrected fixture changes below this commit need a new Docker run.

## RC3 checkpoint — settlement states and live billing path

- Starting HEAD: `a4dff788ba16fe289bd7d5d267011b625f7f3e92`.
- `SwitchBridgeTree::capture` now validates CDR tenant, call UUID, account, extension, destination and admitted gateway before the no-edge/serial-path exits. It distinguishes an unreserved `bridge_uuid` gateway B-leg from `uuid_br`/ESL transfer evidence, retains incomplete transfer edges as `PENDING_BRIDGE`, and sends mismatched or malformed evidence to `CONFLICT_REVIEW` without standalone rating. Pending duplicate CDR deliveries retry matching; a compatible monotonic addition of peer evidence is accepted. Successful graphs move to `READY_FOR_SETTLEMENT`, and the rating transaction records `SETTLED` after ledger posting.
- `GatewayRetailTest.php` now covers the no-edge wrong-identity case, ordinary settlement, pending bridge and final settled states. Local PostgreSQL 16 / PHP 8.3 run: 11 cases, 301 assertions, no warnings or failures (the runner had an ephemeral empty `.env`, removed on exit). Pint and PHP syntax checks passed.
- Extended the existing Docker `qa-live-outbound-admission` qualification to replay settlement for three actual SIPp/FreeSWITCH CDR UUIDs, issue an invoice from the posted ledger debits, and compare its count with the mobile balance API. This requires the standard Docker Integration workflow; no local FreeSWITCH/SIPp image is available here. It does not yet exercise a transfer between both gateways in that same call lifecycle, nor replay the raw XML CDR body.
- B5/B28/B34/B36/B37/B38 remain partial pending a successful Docker run of the extended SIP lifecycle and an actual two-gateway transfer-to-invoice qualification. No acceptance item is closed in this checkpoint; owner baseline remains 202/253 (79.84%).

## RC3 checkpoint — automatic bridge evidence

- Starting HEAD: `cf33d99cba985930b377106245e2418fcf6ce951`.
- Added reciprocal authenticated CDR `bridge_uuid` as identity-only evidence when `uuid_br` is absent. The peer still must have a reservation within the same tenant, account and extension, and both legs must corroborate the edge before a serial path is committed.
- Added a safe review path for a CDR whose resolved extension or destination does not match its admission hold. The CDR remains pending and cannot be independently rated from the reservation UUID alone.
- Duplicate CDR delivery while bridge evidence is pending no longer settles a leg independently. Updated `GatewayRetailTest` with the reciprocal bridge UUID case and switch-faithful zero-billsec for an unconnected consultation; the connected transfer-chain consultation retains its actual billsec.
- Targeted local PostgreSQL 16 / PHP 8.3 run: `GatewayRetailTest.php` — 10 dataset cases, 273 assertions, no failures. `git diff --check` passed. This test posts controlled XML fixtures to the webhook; it is not a live FreeSWITCH/SIPp end-to-end call and does not close B5/B28/B34/B36/B37/B38.
- Remaining: validate these relationships against raw CDRs from a real isolated two-gateway FreeSWITCH transfer, plus invoice/ledger/Android balance and failure recovery in one call lifecycle. Acceptance counts remain at the owner-provided 202/253 baseline; no new item is marked closed.

## RC3 checkpoint — supplier cost separation

- `BridgeReconciliation` now accepts the existing `SupplierTariffs` contract as a separate input, prices each provider leg by gateway and UTC call-start day using the raw leg media duration, and leaves retail overlap allocation independent. Missing wholesale evidence is represented as unknown; `ProviderReconciliation::totals` no longer derives a zero-cost margin. Retail wallet posting remains separate from provider comparison. `NEXVARY_SUPPLIER_TARIFFS` is an optional private local path.
- Targeted Docker PHP 8.3 tests against isolated PostgreSQL 16: `BridgeReconciliationTest`, `SupplierTariffsTest`, and `ProviderProfitTest` passed (23 tests, 289 assertions); `GatewayRetailTest` passed (11 tests, 301 assertions). PHP syntax and `git diff --check` passed.
- No acceptance item is newly closed: the local environment has no FreeSWITCH/SIPp runtime, and this run did not produce a real same-call Gateway A→B CDR set or an invoice/mobile-balance result from such a call. Counts remain 202/253 (79.84%). Do not report the two-gateway financial qualification as complete.

## RC3 checkpoint — financial audit and Docker A→B scenario

- Added an immutable idempotent `call_financial_reconciliations` ledger, with separate rows for each switch leg and the complete call path. Rows retain the source fingerprint, supplier tariff fingerprint, supplier seconds, customer seconds, wholesale, retail, gross and qualification state. This record does not create or alter wallet debits.
- The targeted `GatewayRetailTest` path verifies exact per-gateway finance values and that the path's ten seconds of overlap are excluded only from retail: A supplier 60s/GBP 0.300000 vs retail 60s/GBP 0.600000; B supplier 30s/GBP 0.225000 vs retail 20s/GBP 0.400000; path wholesale GBP 0.525000, retail GBP 1.000000, gross GBP 0.475000. These are controlled CDR-fixture regression values, not a live SIP result.
- Added a Docker integration scenario using local SIPp gateway A/B endpoints, the existing outbound-admission fixture and authenticated CDR webhook. It preserves the dialled destination while moving the route from A to B, captures each actual mod_xml_cdr file privately, checks two-way RTP, issues the invoice, verifies Mobile Balance API, independently calculates decimal totals and replays raw XML normally, in reverse order and in five concurrent requests.
- Local Docker PHP 8.3 / PostgreSQL 16 targeted test: the transfer-path feature dataset passed (10 cases, 292 assertions); Bash syntax, PHP syntax and `git diff --check` passed. The FreeSWITCH/SIPp Docker workflow has not yet executed this new scenario. Acceptance remains 202/253 (79.84%); do not close B5/B28/B34/B36/B37/B38 until that workflow proves the live same-call transfer.

## RC3 financial qualification

- B5 and B37 — [b0adcb62 Docker step 30](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/52819306862/job/163500708102#step:30:1) succeeded before cancellation of the remaining job. Same destination and caller, A then B. Supplier/customer seconds 7/7 and 5/5. GBP buy 0.035 + 0.0375, sell 0.07 + 0.10, gross 0.0975. One debit and one invoice entry, mobile 10 → 9.83, unchanged after normal, reverse and concurrent XML replay. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/52819294074).
- [c4e8468b loopback](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/52845058066) verified 17 zero-usage failure CDRs and a 6s ALLOTTED_TIMEOUT with two BYEs at 5.781s elapsed. This separate media run does not establish wallet settlement or contractual failure fees.

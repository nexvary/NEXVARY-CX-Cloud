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

## RC3 checkpoint — automatic bridge evidence

- Starting HEAD: `cf33d99cba985930b377106245e2418fcf6ce951`.
- Added reciprocal authenticated CDR `bridge_uuid` as identity-only evidence when `uuid_br` is absent. The peer still must have a reservation within the same tenant, account and extension, and both legs must corroborate the edge before a serial path is committed.
- Added a safe review path for a CDR whose resolved extension or destination does not match its admission hold. The CDR remains pending and cannot be independently rated from the reservation UUID alone.
- Duplicate CDR delivery while bridge evidence is pending no longer settles a leg independently. Updated `GatewayRetailTest` with the reciprocal bridge UUID case and switch-faithful zero-billsec for an unconnected consultation; the connected transfer-chain consultation retains its actual billsec.
- Targeted local PostgreSQL 16 / PHP 8.3 run: `GatewayRetailTest.php` — 10 dataset cases, 273 assertions, no failures. `git diff --check` passed. This test posts controlled XML fixtures to the webhook; it is not a live FreeSWITCH/SIPp end-to-end call and does not close B5/B28/B34/B36/B37/B38.
- Remaining: validate these relationships against raw CDRs from a real isolated two-gateway FreeSWITCH transfer, plus invoice/ledger/Android balance and failure recovery in one call lifecycle. Acceptance counts remain at the owner-provided 202/253 baseline; no new item is marked closed.

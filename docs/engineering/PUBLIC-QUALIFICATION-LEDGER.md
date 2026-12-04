# Public qualification ledger

**Release decision:** Phase 0 OPEN · G0.0 APP_KEY closed for the known demo deployment · Production NO-GO.

## Evidence rules

| Classification | What the record can establish |
| --- | --- |
| SOURCE VERIFIED | Reviewed source, tests against the recorded source tree, and build or package provenance. |
| CONTAINER VERIFIED | Runtime behavior in the recorded disposable container or emulator topology. |
| NATIVE HOST VERIFIED | Behavior on a Debian 12 kernel and systemd guest or physical host, scoped to the verified services and scenarios. |
| EXTERNAL / OWNER VERIFIED | An independently obtained receipt from the authorized operator, provider, device owner, or custodian. |

Record the full source SHA, checkout tree, environment, sanitized outcome, remaining gap and requirement IDs. Attach only public workflow links and safe artifact links. Keep signed download URLs, raw logs, operational topology, tenant identifiers and incident material in the approved restricted channel. Request access from the project owner or incident custodian. The historical development record remains subject to retention and incident review.

## Candidate receipts

| Candidate | Classification | Observed outcome | Pending |
| --- | --- | --- | --- |
| `716b7160c93dc3a059349041bb93ee48a02fc0a3` | SOURCE VERIFIED | Twelve hosted workflows passed. The downloaded archive matched the pinned revision and all 110 manifest entries. | Exact native lifecycle and external closure. |
| `716b7160c93dc3a059349041bb93ee48a02fc0a3` | CONTAINER VERIFIED | Two fresh PostgreSQL clusters completed encrypted synthetic recovery and matched rows after database restart. | Host configuration, live SIP/RTP/CDR after reboot, scheduled full backup and native rollback. |
| `c40b43e485dbee73dc88d773bd40e651e42c7ea9` | SOURCE VERIFIED | Eight integration push workflows passed. The synthetic PR merge tree matched the source. The FreeSWITCH job built the image with publishing disabled. The pinned CI archive and checksum were verified by the previous lab. | Full PR-event workflow coverage on this revision and deployed G0.0 evidence. |
| `c40b43e485dbee73dc88d773bd40e651e42c7ea9` | CONTAINER VERIFIED | Hosted live SIP/RTP, tenant routing and the isolated ESL boundary passed. Dedicated Android emulator checks passed. | Docker-to-live-PBX Android instrumentation is PR-only. Native host completion and external receipts remain open. |
| `fba703848a761555ece2a56e5b61e9bf5d757823` | SOURCE VERIFIED | Source and synthetic PR merge trees matched. All 11 hosted workflows passed. The source guard, scans, dependency checks and pinned bundle verification passed. | Effective deployed APP_KEY and owner evidence. |
| `fba703848a761555ece2a56e5b61e9bf5d757823` | CONTAINER VERIFIED | Live SIP/RTP and the allowed/denied ESL TCP boundary passed in hosted Docker. Debug and emulator checks passed in hosted Android CI. | Native reboot, host firewall failure, scheduled recovery, and signed physical-device checks. |
| `8ae89306b3fe72425000f43a9378c0246c03247f` | CONTAINER VERIFIED | Scoped managed longest-idle offers and rollback on ESL loss. Encrypted PostgreSQL export restored into a fresh instance. | Full host recovery and scale/fairness across agent counts. |
| `876e32556edcfd006990426d89aec98437ccbf7d` | CONTAINER VERIFIED | The full hosted Docker job passed both pickup paths, two-agent managed distribution and restart, live Android gateway and extension controls, and the final ESL boundary after restart. | Integrated native qualification and independent release gates. [Completed Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46997503307/job/143880791408) |
| `9092502f9a5ff5990163fa59e8b13d9dc9089872` | CONTAINER VERIFIED | Fourteen completed managed SIP calls had bidirectional RTP and matching CDRs. The job verified fairness, concurrent answers in one tenant, restart and tenant isolation. | Sustained capacity and native qualification. [Completed Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47032073102/job/143999091591) |
| `af82dc2b3b88775a8c976b3a6492a2d372939b44` | CONTAINER VERIFIED | CX04-002 passed on matching merge tree `07752a73d402418ce13cdcff3b810245f4df6dab`. Android management and reopening, denied edits, and six live calls with bidirectional RTP and tenant-matched CDRs succeeded for two tenants. All eight PR workflows passed. | Native Debian and physical-device release qualification. [Completed Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47089814822/job/144195456428) |
| `76d0e2e28359a10918ef0c01433c9c9e860e9182` | CONTAINER VERIFIED | CX04-001 passed on matching merge tree `6daaab63f66dc6b6aa416d10c1da113490dac802`. Two tenants passed Android IVR management and reopening, denied edits and eight live calls with decoded prompt fixtures, bidirectional RTP and matching CDRs. All eight PR workflows passed. | Native Debian and physical-device release qualification. [Completed Docker job](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47098091516/job/144224327193) |
| `2cecafb2df1d8aedcaa1d37732d672a1392fabb9` | CONTAINER VERIFIED | The full Docker job passed on matching merge tree `acb742149b424e4a0df0f31e49ce6341031c682f`. Android SIP profiles, interrupted-worker recovery and queue fairness passed together. The same two scenarios passed in Docker at `e1a6188`. | Native Debian and external release qualification. [First full Docker verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47123667976/job/144314091012) · [Docker with the gateway fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47126556057/job/144324435811) |
| `cc6a67dfcdde9fef8d065f9b8a3d7d71b1e4ce17` | CONTAINER VERIFIED | The Docker authentication step passed on matching PR merge tree `e0141963e69fc4fbe1ff9a406baae0d0a9c6ed65`. CX07-018 proved live HTTPS and Android recovery after factor replacement. CX07-005 proved Android enrollment, inventory, revocation and re-enrollment against the live two-tenant Mobile API. | Native Debian and signed physical-device qualification. [Docker authentication step](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188974019/job/144548812687#step:33:1) · [Sanitized receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47188974019/artifacts/15765589638) |
| `69437b327d0dfd105c31204e6defd82f56ea556a` | CONTAINER VERIFIED | Full Docker and Android passed. The sanitized authentication receipt recorded both CX07-018 and CX07-005 with the same scope on matching PR merge tree `f54f40eba34ae3a8746c40d1645b660e73c40db6`. | Native Debian and signed physical-device qualification. [Full Docker recheck](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47191798005/job/144559007291) · [Android recheck](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47191797999) |
| `801132008a3482adc61a535c09df4aca1019e165` | CONTAINER VERIFIED | The scoped Docker push step verified SIP 503, alternate gateway media, continuous second-tenant media and the MFA-authorized lift. The earlier `b85bfdf` run stopped at the pre-freeze caller UUID lookup. | Broader controls under CX07-016 and CX13-008. [Selective freeze step](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47197747747/job/144580486570#step:35:1) · [Sanitized receipt](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47197747747/artifacts/15771706449) |

[Native Debian checkpoint](CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md) · [Run IDs, package digests and prior candidates](../V1_CANDIDATE_QUALIFICATION.md) · [External gates E01–E09](../ACCEPTANCE-BLOCKERS.md#external-gate-decisions)

## Reproduce scoped results

Run source checks from the pinned checkout. Use a disposable fixture or authorized lab for scripts that change state.

```sh
git rev-parse HEAD HEAD^{tree}
python3 scripts/check-app-key-literals.py
node scripts/check-runtime-sboms.mjs
bash installer/tests/test-backup-schedule.sh
bash installer/tests/test-upgrade-recovery.sh
```

From an extracted installer archive, run `sha256sum --check --strict SHA256SUMS` and compare `installer/RELEASE` with the intended SHA. Verify the archive against the matching hosted checksum before extraction. Use the [native operator procedure](../V1_OPERATOR_GUIDE.md) for host work.

## Acceptance reconciliation

The stable [engineering register](../FEATURE-PARITY.md) contains 226 IDs and [V1](../V1_RELEASE_SCOPE.md) contains 75. Verified totals are **77/226 engineering (34.07%)** and **51/75 V1 (68.00%)**. This ledger records scoped acceptance and outstanding release evidence. The original acceptance definitions and historical receipts remain in their registers.

| Acceptance IDs | Observed scope | Status and next action |
| --- | --- | --- |
| CX01-003, CX01-004 | Earlier native cross-revision recovery and isolated public-CA simulation are recorded in V1. | PARTIAL. Repeat recovery on the pinned host and obtain the prior-release and authorized public DNS/TLS receipts. |
| CX02-011 | Android-managed SIP profiles, isolated SIP and two-way RTP, and recovery of the prior Sofia listener after worker interruption. | VERIFIED. [SIP profile acceptance](CURRENT-ACCEPTANCE.md#android-sip-profile-management-and-recovery) |
| CX02-013 | Two independent TLS registrations, protected PCMU in both directions and SIP 488 for plain RTP. | VERIFIED in the isolated lab. [Managed TLS and SRTP](CURRENT-ACCEPTANCE.md#cx02-013-managed-tls-and-two-party-srtp) |
| CX02-016 | Business-hours, ring group, IVR destination, managed queue and dialplan rule rejection preserved saved and loaded configurations. Eligible routes carried live SIP with two-way RTP. | VERIFIED. [Business hours](CURRENT-ACCEPTANCE.md#cx02-016-live-validation-before-publication) · [Ring group validation](CURRENT-ACCEPTANCE.md#cx02-016-ring-group-validation) · [IVR destinations](CURRENT-ACCEPTANCE.md#cx02-016-ivr-destination-validation) · [Managed queues](CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-managed-queue-publication) · [Dialplan rules](CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-dialplan-rule-publication) |
| CX02-017 | IVR, ring group, managed queue and dialplan rule candidates reached the switch before injected failed acknowledgements. Compensation restored saved and loaded state. Live tenant routes and successful retries passed. | VERIFIED. [IVR](CURRENT-ACCEPTANCE.md#cx02-017-ivr-rollback-after-reload) · [Ring groups](CURRENT-ACCEPTANCE.md#cx02-017-ring-group-rollback-after-reload) · [Managed queues](CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-managed-queue-publication) · [Dialplan rules](CURRENT-ACCEPTANCE.md#cx02-016-and-cx02-017-dialplan-rule-publication) |
| CX13-002 | Synthetic generic gateway sent UDP, TCP and TLS INVITEs and handled the peer's final SIP response. Earlier IP-authentication and Digest cases passed. | VERIFIED in the isolated lab. Carrier qualification is tracked under CX13-025. [Gateway transports](CURRENT-ACCEPTANCE.md#cx13-002-generic-sip-transport-acceptance) |
| CX03-005 | Hosted SIP/RTP at `45a5eaa` proved parking, scoped directed and group pickup, competing claims, stale/foreign denial and fresh pickup after restart. | VERIFIED. [Exact Docker run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46993346707) |
| CX04-001, CX04-002 | Android IVR and ring-group management passed against the live switch in two tenants. | VERIFIED for functional scope. [IVR acceptance](CURRENT-ACCEPTANCE.md#android-ivr-and-live-prompt-acceptance) · [Ring-group acceptance](CURRENT-ACCEPTANCE.md#android-ring-groups) |
| CX07-003 | The operator API enforced the current role, tenant and explicit consultation ability. The original and consultation bridges continued carrying bidirectional RTP following denied actions. | PARTIAL. Finish per-action ACL and tenant checks across administrative areas. [Role and token evidence](CURRENT-ACCEPTANCE.md#cx07-003-operator-role-ownership-and-token-scope) |
| CX07-005 | Hosted Android pairing, inventory, active revocation and re-enrollment passed. The Mobile API confirmed scoped enrollment, cross-tenant denial and continuity for the other tenant. | VERIFIED. [Device evidence](CURRENT-ACCEPTANCE.md#cx07-005-live-paired-device-management) |
| CX07-011 | Scoped metadata checkpoint generation and comparison verified. | PARTIAL. Verify through an independent custodian. |
| CX07-016, CX13-008 | Selective gateway freeze returned SIP 503. The same-tenant alternate route and the other tenant's existing bridge carried RTP. The selected route carried media after a TOTP-authorized lift. | PARTIAL. General destination rules, concurrent-call limits, spending reservations, native controls and fraud alerts remain open. [Selective freeze](CURRENT-ACCEPTANCE.md#selective-gateway-freeze-and-authorized-lift) |
| CX07-018 | Two browser contexts and live HTTPS proved replacement, session rotation, cookie settings and scope-specific bearer revocation. Hosted Android recovered through the pairing screen. | VERIFIED. [Session evidence](CURRENT-ACCEPTANCE.md#cx07-018-https-sessions-after-authenticator-replacement) |
| G0.0 / E01 | Source containment and CI passed. The incident owner accepted the demo rotation receipt. | CLOSED for the known demo deployment. [Evidence and limits](../SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04) |

For queue qualification, exercise 2, 5 and 10 agents with concurrent calls, status changes, abandonment, timeout and restart on the same application source. Record offered, answered, rejected and abandoned calls, average and p95 wait, offers by agent, duplicate offers, availability and recovery time. Measure both RTP legs for answered calls and correlate CDRs to the synthetic tenant. Agree the workload and fairness criteria before making an acceptance decision.

For native recovery, run the pinned install, register two synthetic tenants, place calls, verify the encrypted scheduled backup, restore to an independent disposable target and reboot. Repeat calls and CDR checks before and after the upgrade, injected failure and rollback. Record installed service/package versions and effective socket/firewall outcomes privately and publish the sanitized gate result.

# V1 final execution

The integration branch and open draft PR #10 were at `80597eabc1ae24b32fa15d4624c52fda30489df3` on intake. Twelve hosted workflows passed there. The [V1 register](../V1_RELEASE_SCOPE.md) has 53/75 Verified (70.67%). The [engineering register](../FEATURE-PARITY.md) has 79/226 Verified (34.96%), 106 Partial, 37 Missing and 4 Blocked. The [acceptance review](V1-ACCEPTANCE-CLOSURE.md) retains earlier evidence and the original verification criteria.

The [execution metrics](../V1_RELEASE_SCOPE.md#execution-metrics) record the initial implementation and integration assessment of all 22 V1 Partial rows alongside their original criteria and evidence.

## December 7 engineering evidence

- CX07-003. PostgreSQL regressions exercised the platform owner's selected-organization scope for queue, agent, IVR and ring group configuration. They cover reads, writes, deletion, related-resource validation and denial before provisioning. The existing web roles and Mobile API checks still apply.
- CX07-003 and DID administration. A second batch extended selected-organization scoping to DID, inbound and outbound routes, extensions, gateways and SIP profiles. The DID create, edit and read-only detail pages passed 320 px Chromium checks in Arabic and English. The unassigned legacy gateway retains its read-only platform summary without metrics.
- CX07-016 and CX13-008. A settlement failure after CDR insertion rolled back the CDR and reservation finalization. Redelivery produced one CDR, one ledger debit and a released hold while the other tenant retained its own reservation. Deduplicated policy denials appear in the authorized administrator's call-freeze view with reason, organization and timestamp. Delivery to an external operator channel is pending.
- CX12-005, CX12-006, CX12-016 and CX12-017. Chromium at 320 px in Arabic and English confirmed the saved queue timeout, a read-only view, keyboard cancellation with focus restoration, and successful deletion after a simulated HTTP 503 and retry. The full PHP suite ran on PHP 8.4 and PostgreSQL 16 with 556 passing tests and 6,559 assertions. Frontend type checking, lint, translation checks, production build and four bridge tests passed.
- CX02-001 and CX04-006. In an isolated Docker lab, FreeSWITCH 1.10.11 and SIPp completed one call per synthetic tenant at the same time. Both were bridged 852 ms after the first originate. RTP counters increased on both call legs for both tenants and continued for the second tenant after terminating the first call. This run used the published image with a disposable configuration overlay to load call center and apply the repository's Sofia settings. The managed-agent delivery fixture did not pass in this lab. Sustained capacity, packet loss and jitter were outside the measured profile.
- CX01-003 and CX07-013. Installer command and upgrade-recovery fixtures passed. A checksummed PostgreSQL custom dump restored into an independent PostgreSQL 16 container and matched 10 synthetic tenant, user and extension rows. The complete encrypted native recovery and systemd upgrade cycle retain their own qualification requirements.

## Current priorities

1. Scope PBX configuration actions to the active organization and exercise two-tenant positive, denial and recovery paths.
2. Reuse passing live SIP, Android and recovery evidence where the paths are unchanged. Exercise remaining gaps with synthetic fixtures and isolated PostgreSQL, Redis, FreeSWITCH, browser and Android tooling as available.
3. Rehearse installation, upgrade, rollback and restore using available local or authorized CI environments. Record Docker and native Debian evidence separately.
4. Build and verify `v1.0.0-rc.1` only when its engineering gates pass. The owner has authorized the first-release policy. Use a migration-bearing reference revision or archive for upgrade rehearsal. Future releases should document supported source versions and rollback steps before publication.

## Qualification

Track carrier and public DNS/TLS cases, publisher signatures, physical Android testing, independent audit custody, and the production capacity and native qualification profile with their applicable criteria. These gates remain pending where the evidence requires them. The candidate and production decisions are NO-GO at intake. See the [candidate record](../V1_CANDIDATE_QUALIFICATION.md) and [external gate decisions](../ACCEPTANCE-BLOCKERS.md#external-gate-decisions).

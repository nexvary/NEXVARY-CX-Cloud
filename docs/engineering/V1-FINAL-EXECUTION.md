# V1 final execution

The integration branch and open draft PR #10 were at `80597eabc1ae24b32fa15d4624c52fda30489df3` on intake. Twelve hosted workflows passed there. The [V1 register](../V1_RELEASE_SCOPE.md) has 53/75 Verified (70.67%). The [engineering register](../FEATURE-PARITY.md) has 79/226 Verified (34.96%), 106 Partial, 37 Missing and 4 Blocked. The [acceptance review](V1-ACCEPTANCE-CLOSURE.md) retains earlier evidence and the original verification criteria.

The [execution metrics](../V1_RELEASE_SCOPE.md#execution-metrics) record the initial implementation and integration assessment of all 22 V1 Partial rows alongside their original criteria and evidence.

## Current priorities

1. Scope PBX configuration actions to the active organization and exercise two-tenant positive, denial and recovery paths.
2. Reuse passing live SIP, Android and recovery evidence where the paths are unchanged. Exercise remaining gaps with synthetic fixtures and isolated PostgreSQL, Redis, FreeSWITCH, browser and Android tooling as available.
3. Rehearse installation, upgrade, rollback and restore using available local or authorized CI environments. Record Docker and native Debian evidence separately.
4. Build and verify `v1.0.0-rc.1` only when its engineering gates pass. The owner has authorized the first-release policy. Use a migration-bearing reference revision or archive for upgrade rehearsal. Future releases should document supported source versions and rollback steps before publication.

## Qualification

Track carrier and public DNS/TLS cases, publisher signatures, physical Android testing, independent audit custody, and the production capacity and native qualification profile with their applicable criteria. These gates remain pending where the evidence requires them. The candidate and production decisions are NO-GO at intake. See the [candidate record](../V1_CANDIDATE_QUALIFICATION.md) and [external gate decisions](../ACCEPTANCE-BLOCKERS.md#external-gate-decisions).

# Outstanding acceptance dependencies

## Update 17

Keep carrier privacy, physical handset recovery, protected capture, queue continuity, mailbox isolation and fax delivery open. The release environment requires separate review before the literal Update 17 branch can be admitted. [Evidence and handoff](engineering/update17/README.md).

## Update 16.5

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-165) · Q 40/42, R 24/36, V 21/35, F 24/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-165). Historical rows below retain their original scope.

## Update 16.4

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-164) · Q 39/42, R 21/36, V 18/35, F 22/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-164). Historical rows below retain their original scope.

## Update 16.3

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-163) · Q 38/42, R 20/36, V 17/35, F 19/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-163). Historical rows below retain their original scope.

## Update 16.2

[Current engineering floors](engineering/CURRENT-ACCEPTANCE.md#update-162) · Q 33/42, R 17/36, V 15/35, F 12/39. [Evidence](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-162). Historical rows below retain their original scope.

[Update 16.1 acceptance and limitations](engineering/CURRENT-ACCEPTANCE.md#update-161) · [Development receipts](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-161).

[Update 16 Q/R/V/F acceptance](engineering/CURRENT-ACCEPTANCE.md#update-16) and [release handoff](engineering/PUBLIC-QUALIFICATION-LEDGER.md#update-16) track the new candidate separately from the historical IDs. Both Debian rehearsals passed. Development publication and signed Android emulator upgrade passed. Physical pairing retention remains open.

See the [CX requirement register](FEATURE-PARITY.md) for all requirements and the [public qualification ledger](engineering/PUBLIC-QUALIFICATION-LEDGER.md) for current evidence. Each row records the artifact or access needed to run the next acceptance test. Current engineering blockers and ordering are in the [source review](engineering/SOURCE-AUDIT-2026-12-01.md) and [active queue](engineering/INTEGRATION-BACKLOG.md). The engineering rows can progress with isolated lab resources while external gates remain open.

| Requirement | Dependency | Work already exercised | Evidence needed for acceptance | Owner action and next step |
| --- | --- | --- | --- | --- |
| G0.0 APP_KEY incident | Closed for the sole owner-confirmed demo deployment | Repository source containment and owner-accepted demo rotation receipt. | Historical Git-key match could not be established. A fresh authenticated sign-in remains untested in this review. | Development freeze lifted for draft PR #10. [Decision and evidence scope](SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04) |
| CX02-004, CX13-025 | Authorized carrier sandbox account and test numbers | Real Sofia and isolated Digest registrar, lifecycle and secret rotation | Carrier registration and call interoperability with the approved transports, destinations and caller IDs | Owner supplies scoped sandbox access and test destinations. Engineering records redacted SIP and RTP outcomes. |
| CX01-004 | Public DNS and certificate renewal in an authorized test zone | Native Debian 12 served trusted HTTPS with an unchanged preseeded certificate and redirected HTTP. Certbot with Nginx separately completed HTTP-01 issuance and renewal from an isolated Pebble CA. | Public hostname reachability, publicly trusted certificate issuance and renewal. | Owner supplies an authorized test DNS name and issuance access. |
| CX01-003 | Supported previously published version | The native Debian 12 upgrade ran between two actual Git revisions. The failed upgrade restored the earlier checkout, PostgreSQL, switch configuration and login, and the next upgrade succeeded. The project had zero GitHub releases and zero remote tags on 2026-11-30. | Repeat using a supported previously published version. | Owner identifies the supported previous release if one exists or records the first-release upgrade decision. |
| CX07-014 | Approved signed publisher release | Debian 12 applied the pinned CI archive after a real rollback. The updater also verified detached signatures, source compatibility and sequence enforcement with temporary lab keys. | Verify the approved publisher's signature on a supported release. | Owner approves the publisher public key, fingerprint channel and rotation and release-sequence policy. [Operator procedure](V1_OPERATOR_GUIDE.md#signed-update-policy) |
| CX10 release gate | Owner-controlled signing and physical devices | Debug APK, hosted emulator and TLS-backed extension and gateway scenarios | Signed APK install and lifecycle checks on the supported device matrix | Owner grants signing workflow access and provides the device matrix. Engineering records device outcomes and publishes the approved artifacts. |
| CX07-009 | Independent managed PBX pilot | Two separate Debian VMs proved read-only monitoring, a bounded loss of ESL, deduplicated alerts and recovery with continued bidirectional RTP. | Repeat on an independently operated managed PBX and verify delivery through the approved alert channel. | Owner supplies isolated, read-only pilot access and identifies the approved alert channel. |
| Load and HA release gate | Multiple isolated nodes and agreed capacity targets | Functional SIPp and RTP flows on one PBX | Measured concurrent-call, CPS, latency, interruption and recovery against agreed targets | Owner confirms resources and targets. Engineering records topology, call failure rates and recovery measurements. |

## External gate decisions

Use the [exact-source candidate record](V1_CANDIDATE_QUALIFICATION.md#candidate-fba7038--exact-source-qualification) and preserve the revision of each historical receipt. Each owner role below identifies where the missing evidence must come from.

| ID | Status and current evidence | Owner role | Engineering preparation | Required owner action and closure evidence | Production impact |
| --- | --- | --- | --- | --- | --- |
| E01 APP_KEY | CLOSED by the incident owner for the known demo deployment. | Incident owner and deployment operator | Maintain the source guard and preserve redacted evidence. | Retain the protected rotation receipt. Record custody or any later findings in the incident channel. | Production remains NO-GO under independent release gates. |
| E02 Carrier | OPEN. Synthetic trunk and media checks have isolated lab evidence. | Telephony owner | Run synthetic SIP, RTP and CDR regression. | Provide authorized carrier sandbox and test numbers. Record interoperability, caller ID, CDR and bidirectional media. | Blocks carrier acceptance. |
| E03 DNS/TLS | OPEN. Earlier native HTTPS and isolated ACME receipts exist. | DNS and certificate operator | Verify self-signed lab HTTPS and activation paths. | Provide an authorized public test zone. Verify reachability, publicly trusted issuance and renewal. | Blocks public TLS acceptance. |
| E04 Publisher signing | OPEN. Earlier update checks used temporary lab keys. | Release owner | Exercise pinned archive and signature validation. | Approve publisher identity, fingerprint distribution, rotation and release sequence. Verify an approved signature. | Blocks signed release acceptance. |
| E05 Physical Android | OPEN. Hosted debug and emulator checks passed at `fba7038`. | Mobile release owner | Rerun emulator and API checks. | Provide supported devices and authorized signing. Verify installed identity, permissions, SIP media, tenant boundaries and recovery. | Blocks the signed Android deliverable. |
| E06 Independent PBX pilot | OPEN. Earlier isolated virtual machines exercised bounded ESL loss and recovery. | Managed PBX owner | Recheck monitoring and permissions. | Provide independent read-only pilot access and an approved alert channel. Verify attribution, deduplication and recovery. | Blocks managed pilot acceptance. |
| E07 Independent audit custody | OPEN. Scoped checkpoint tests detect metadata drift. | Audit owner | Verify export and digest comparison. | Assign an independent custodian and verify a separately stored checkpoint after controlled changes. | Blocks independent custody acceptance. |
| E08 Capacity and HA | OPEN. Single-switch functional calls have isolated evidence. | Infrastructure and telephony owners | Measure bounded single-switch synthetic traffic. | Agree traffic profiles and service objectives, and provide isolated multi-node resources for capacity and recovery runs. | Blocks capacity and HA claims. |
| E09 Prior release policy | OPEN. Earlier native upgrade used Git revisions. | Release owner | Exercise upgrade and injected rollback between pinned revisions. | Identify a supported prior release or approve the first-commercial-release policy. | Blocks the published-version upgrade decision. |

Native Debian 12 remains BLOCKED — HOST ENVIRONMENT. It requires an authorized clean Debian 12 systemd source host with build and snapshot capacity, isolated SIP/RTP peers, test TLS, protected backup storage and an independent empty recovery host. The migration-bearing package pair passed archive preflight. [V1 native preflight](engineering/V1-ACCEPTANCE-CLOSURE.md#native-archive-preflight). The earlier PostgreSQL-only rehearsal also passed. The pinned installer, full scheduled backup, independent restore, post-reboot calls and CDR, and failed-upgrade rollback still require the native pair. [Native acceptance and resume point](engineering/CX-CLOUD-NATIVE-DEBIAN-ACCEPTANCE.md) · [Operator guide](V1_OPERATOR_GUIDE.md)

For follow-up findings, preserve deployment-linked evidence in authorized incident custody. See the [G0.0 closure decision](SECURITY-INCIDENTS.md#g00-closure-decision--2026-12-04) and the historical [read-only procedure](security/APP-KEY-INCIDENT-2026-12-01.md#read-only-verification-in-a-deployed-environment).

# Public qualification ledger

## Update 17

[Unsigned 898f883 build and independent checks](update17/continuation.md#independent-unsigned-receipts) on the draft branch. Source checks and isolated Debian rehearsals passed. Field qualification and protected signing remain open. There is no new public release.

Previous unsigned source b59c36c82fb4a416c8cc6c1cfde6dc6f84e2076c. The release environment does not admit feature/cx-update-17. No signing, publication, installed device upgrade or public discovery receipt. [Evidence and handoff](update17/README.md).

**Release decision:** Phase 0 OPEN · G0.0 APP_KEY closed for the known demo deployment · Production NO-GO.

## Update 16.5

2026-12-18 UTC · [source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/dcb5968a79625ed8f7bdc2311749291ad8997fb6) `dcb5968a79625ed8f7bdc2311749291ad8997fb6` on `feature/cx-update-16` · [acceptance](CURRENT-ACCEPTANCE.md#update-165). Upgrade signed Update 16.4 `bcfccb4df5b82aed958a974a881816fd95054635` to server sequence 22 and Android 1.0.16.5 Build 24.

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726012) passed with PostgreSQL on PHP 8.3 and 8.5, each 776 passed, 3 skipped, 11,615 assertions. Frontend, localization, security audit, installer and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726018) passed. Local PostgreSQL tests included queue, recording, mailbox and fax checks. See the acceptance matrix for separate FreeSWITCH loopback results.

One native archive passed [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726272/job/155282343307) and [Debian 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726272/job/155282343199) rehearsals. The isolated sequence 21→22 upgrade preserved tenant, extensions, CDR, route, MFA, SMTP, device token, queue, fax, WAVs, balance, tariff and invoice. Both tested invalid signatures and modified archives, reboot, two-way FreeSWITCH PCMU, backup failures and isolated restore of 78 tables. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726071) passed unit tests, release assembly, inventory and 33 emulator tests.

| Artifact | ZIP SHA-256 |
| --- | --- |
| [Server 17244778986](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726272/artifacts/17244778986) | `67bcf78520c2fe58abee14c5099c1d16fbb3d94c40f99956770139958f1bb04e` |
| [Android 17245927202](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50337726071/artifacts/17245927202) | `8f6a62dcddd271cb8b0c5be5cf7b942b1143aa6e860be787148d0fce9c70317b` |
| [Signed 17246546978](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50340801273/artifacts/17246546978) | `4c55aa7743f9571a32d1c03cf567ac0a41e0f7aa825efa96249eac5a827cde96` |

[Protected signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50340801273) by nexvary used `.github/workflows/release-signing.yml`, `source_sha=dcb5968a79625ed8f7bdc2311749291ad8997fb6`, `native_run=50337726272` and `android_run=50337726071`. Independent validation checked original publisher SPKI and Android certificate against the earlier release, native input equality, OpenSSL signature and tamper rejection, APK v2/v3 and unsigned entry comparison. Both Development tags resolve to the source above. The required reviewer approved the existing environment with admin bypass disabled.

- Publisher SPKI SHA-256 `f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299`
- Android certificate SHA-256 `151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd`

| Published download | SHA-256 |
| --- | --- |
| [Server 22](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-dcb5968/release.tar.gz) | `b366a4782cbf5c31c079538d81c84cdb970b143cc1ae2383c0ab357e0711657d` |
| [Manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-dcb5968/release.manifest) | `b6b311ab280f63faaf5e83ef477c960e05af5e9590720a494698118cc8d06224` |
| [Signature](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-dcb5968/release.sig) | `1e110f05ffd602b75fc1c160064ec1020581aca62a7cb2232b981188a9408a66` |
| [Android 24](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-24-dcb5968/NEXVARY-CX-Internal-24.apk) | `538b071105d946193b711e6d300301417689bb1059c8e8d9b3b56bce75fe02ff` |

[Public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50343485302) used `scripts/verify-update165-published.sh --emulator` with the signed APK digest. All seven public assets passed re-download checks. The published 16.4 controller selected 16.5 from Development in isolation. Build 24 replaced 23 in place on Android 15 with the same UID, first install timestamp and notification grant. No customer pairing or carrier calls were involved.

## Update 16.4

2026-12-18 UTC · [source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/bcfccb4df5b82aed958a974a881816fd95054635) `bcfccb4df5b82aed958a974a881816fd95054635` on `feature/cx-update-16` · [acceptance](CURRENT-ACCEPTANCE.md#update-164). Upgrade signed Update 16.3 `1fe815c9d093be730f9ccfcd4ae8890967e5acca` to server sequence 21 and Android 1.0.16.4 Build 23.

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329540116) passed with PostgreSQL on PHP 8.3 and 8.5, each 772 passed, 3 skipped, 11,529 assertions. Frontend, localization, security audit, installer and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329539963) passed. Local PostgreSQL tests included queue, recording, mailbox and fax checks. See the acceptance matrix for separate FreeSWITCH loopback results.

One native archive passed [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329540102/job/155253681708) and [Debian 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329540102/job/155253681938) rehearsals. The isolated sequence 20→21 upgrade preserved tenant, extensions, CDR, route, MFA, SMTP, device token, queue, fax, WAVs, balance, tariff and invoice. Both tested invalid signatures and modified archives, reboot, two-way FreeSWITCH PCMU, backup failures and isolated restore of 78 tables. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329540140) passed unit tests, release assembly, inventory and 33 emulator tests.

| Artifact | ZIP SHA-256 |
| --- | --- |
| [Server 17241129420](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329540102/artifacts/17241129420) | `75670b87e7bbbb3842e27877e93c7f42a58f25c0a23c8411c4a703ec79b979fe` |
| [Android 17241577654](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50329540140/artifacts/17241577654) | `c2d6fe193e16ceb2cf1a8e7bf73ff874dce5be32efcc762c12ec92d77dc17e0e` |
| [Signed 17242104149](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50332506577/artifacts/17242104149) | `27e3ae23ccffaa20befa0d4469ebf98296c8ac5eb6ad08060081b0d18e7d734b` |

[Protected signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50332506577) by nexvary used `.github/workflows/release-signing.yml`, `source_sha=bcfccb4df5b82aed958a974a881816fd95054635`, `native_run=50329540102` and `android_run=50329540140`. Independent validation checked original publisher SPKI and Android certificate against the earlier release, native input equality, OpenSSL signature and tamper rejection, APK v2/v3 and unsigned entry comparison. Both Development tags resolve to the source above. The required reviewer approved the existing environment with admin bypass disabled.

- Publisher SPKI SHA-256 `f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299`
- Android certificate SHA-256 `151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd`

| Published download | SHA-256 |
| --- | --- |
| [Server 21](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-bcfccb4/release.tar.gz) | `1c9faca2ce66f0e2c85309c323cf489483789e0d7ecf427babc80037ceb72422` |
| [Manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-bcfccb4/release.manifest) | `7a28b3ce48a88510a7a6a4d1127290bb87b78f96b187bcefbdbe7c82f723dd66` |
| [Signature](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-bcfccb4/release.sig) | `4984340e8a5cb55c6a229c882cd4f3c6d261872cb1a4c9812ad60f3a05af3fa4` |
| [Android 23](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-23-bcfccb4/NEXVARY-CX-Internal-23.apk) | `8c0b641aa129eca38d4603440beb290320db043017004335be69b7846eecb17e` |

[Public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50334784795) used `scripts/verify-update164-published.sh --emulator` with the signed APK digest. All seven public assets passed re-download checks. The published 16.3 controller selected 16.4 from Development in isolation. Build 23 replaced 22 in place on Android 15 with the same UID, first install timestamp and notification grant. No customer pairing or carrier calls were involved.

## Update 16.3

2026-12-18 UTC · [source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/1fe815c9d093be730f9ccfcd4ae8890967e5acca) `1fe815c9d093be730f9ccfcd4ae8890967e5acca` on `feature/cx-update-16` · [acceptance](CURRENT-ACCEPTANCE.md#update-163). Upgrade signed Update 16.2 `45ae1028a0de9f0b416a55a5d7ec2e1030b03e93` to server sequence 20 and Android 1.0.16.3 Build 22.

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548784) passed with PostgreSQL on PHP 8.3 and 8.5, each 770 passed, 3 skipped, 11,432 assertions. Frontend, localization, security audit, installer and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548668) passed. Local PostgreSQL tests included queue, recording, mailbox and fax checks. See the acceptance matrix for separate FreeSWITCH loopback results.

One native archive passed [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548715/job/155174044932) and [Debian 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548715/job/155174044950) rehearsals. The isolated sequence 19→20 upgrade preserved tenant, extensions, CDR, route, MFA, SMTP, device token, queue, fax, WAVs, balance, tariff and invoice. Both tested invalid signatures and modified archives, reboot, two-way FreeSWITCH PCMU, backup failures and isolated restore of 78 tables. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548746) passed unit tests, release assembly, inventory and 33 emulator tests.

| Artifact | ZIP SHA-256 |
| --- | --- |
| [Server 17231466434](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548715/artifacts/17231466434) | `3dd1e48e342d9fd61c36e7922ebd3bb9b39979664d3b27899ff55f86f37aafd9` |
| [Android 17231448229](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50306548746/artifacts/17231448229) | `0bd51a83b757d5c8d37fecacd0ea3c55421c8806dcfbb2057fafde9de72eb5de` |
| [Signed 17230679198](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50309386632/artifacts/17230679198) | `ef081cc358046a7b030a2c4fb930bb856b9a4b0bf74133c425b200ff90802a56` |

[Protected signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50309386632) by nexvary used `.github/workflows/release-signing.yml`, `source_sha=1fe815c9d093be730f9ccfcd4ae8890967e5acca`, `native_run=50306548715` and `android_run=50306548746`. Independent validation checked original publisher SPKI and Android certificate against the earlier release, native input equality, OpenSSL signature and tamper rejection, APK v2/v3 and unsigned entry comparison. Both Development tags resolve to the source above. The required reviewer approved the existing environment with admin bypass disabled.

- Publisher SPKI SHA-256 `f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299`
- Android certificate SHA-256 `151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd`

| Published download | SHA-256 |
| --- | --- |
| [Server 20](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-1fe815c/release.tar.gz) | `c3bf9a66f75e32531be67b033cbae18aba431fe8556e2803b08fc649493fa98d` |
| [Manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-1fe815c/release.manifest) | `e659f0fccdb6b7ce213d3232eb2045020c4554c15a9b86d1ed761ccc6a334761` |
| [Signature](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-1fe815c/release.sig) | `448effd912afda7fcdf5a4cbe5daf98a7e45f7c8c561bfebc99bc4b0ab23c68c` |
| [Android 22](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-22-1fe815c/NEXVARY-CX-Internal-22.apk) | `f918b897c0932c6a0b595bd5085dfbc8ca5596e42d137b139ec3efbd359e5086` |

[Public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50311449128) used `scripts/verify-update163-published.sh --emulator` with the signed APK digest. All seven public assets passed re-download checks. The published 16.2 controller selected 16.3 from Development in isolation. Build 22 replaced 21 in place on Android 15 with the same UID, first install timestamp and notification grant. No customer pairing or carrier calls were involved.

## Update 16.2

2026-12-18 UTC · [source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/45ae1028a0de9f0b416a55a5d7ec2e1030b03e93) `45ae1028a0de9f0b416a55a5d7ec2e1030b03e93` on `feature/cx-update-16` · [acceptance](CURRENT-ACCEPTANCE.md#update-162). Upgrade signed Update 16.1 `5ff84c8732b20c3f276549b11894d2800f8250b9` to server sequence 19 and Android 1.0.16.2 Build 21.

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238554012) passed with PostgreSQL on PHP 8.3 and 8.5, each 770 passed, 3 skipped, 11,398 assertions. Frontend, localization, security audit, installer and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238554016) passed. Local focused tests covered queue reporting and mobile recording and queue grants. Chromium validated bilingual chart reports, CSV and printed PDF using synthetic responses.

One native archive passed [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238553905/job/154945619774) and [Debian 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238553905/job/154945619813) rehearsals. The isolated sequence 18→19 upgrade preserved tenant, extensions, CDR, route, MFA, SMTP, device token, queue, fax, WAVs, balance, tariff and invoice. Both tested invalid signatures and modified archives, reboot, two-way FreeSWITCH PCMU, backup failures and isolated restore of 78 tables. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238553997) passed unit tests, release assembly, inventory and 31 emulator tests.

| Artifact | ZIP SHA-256 |
| --- | --- |
| [Server 17199988686](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238553905/artifacts/17199988686) | `0bbffcfe122c00ca8374c2c19e5abd4091c48dc3b6fc7d695097015a4510f679` |
| [Android 17201486279](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50238553997/artifacts/17201486279) | `ee0c8393181b6b2d8afc3696a5b056d91130afea053cbedcb45ef2fcde2a07c4` |
| [Signed 17200679691](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50240506660/artifacts/17200679691) | `f777e29b724fd5d4d4a85030fd054a68352309721924aa182080c620d82c8686` |

[Protected signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50240506660) by nexvary used `.github/workflows/release-signing.yml`, `source_sha=45ae1028a0de9f0b416a55a5d7ec2e1030b03e93`, `native_run=50238553905` and `android_run=50238553997`. Independent validation checked original publisher SPKI and Android certificate against the earlier release, native input equality, OpenSSL signature and tamper rejection, APK v2/v3 and unsigned entry comparison. Both Development tags resolve to the source above.

| Published download | SHA-256 |
| --- | --- |
| [Server 19](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-45ae102/release.tar.gz) | `77cec2e6c9042cfe293a6136ad0da0ad56e8c84305645a7cd0d2f7942d0f9857` |
| [Manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-45ae102/release.manifest) | `7ad8f3b194066d8efd40eb2ffe486e1dffc2bea781bc076ca6fde412b6ff78a2` |
| [Signature](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-45ae102/release.sig) | `3f476712339322bf4192dafd68808396e0bf3cd898278dec19933608627f11a4` |
| [Android 21](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-21-45ae102/NEXVARY-CX-Internal-21.apk) | `b21afe218f2126976f7efda50dc981c9356b293e3ba753c44c67b391a45b59d7` |

[Public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50241789455) used `scripts/verify-update162-published.sh --emulator` with the signed APK digest. All seven public assets passed re-download checks. The published 16.1 controller selected 16.2 from Development in isolation. Build 21 replaced 20 in place on Android 15 with the same UID, first install timestamp and notification grant. No customer pairing or carrier calls were involved.

## Update 16.1

2026-12-18 UTC · [Qualified source](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5ff84c8732b20c3f276549b11894d2800f8250b9) `5ff84c8732b20c3f276549b11894d2800f8250b9` on `feature/cx-update-16` · [Acceptance and recovery notes](CURRENT-ACCEPTANCE.md#update-161). Upgrade from signed Update 16 `5b641bced8551da07bb76abcb4d1468a9de0adbc` only. Server 17→18 and Android 1.0.16 (19) → 1.0.16.1 (20).

[CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389419) passed on PostgreSQL with PHP 8.3 and 8.5, each 770 passed, 3 skipped, 11,357 assertions. Frontend, security, installer and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389445) passed. The migration is an additive nullable timestamp. Local history and digest guards and all 15 managed recovery tests passed.

[Native qualification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389424) used one archive on [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389424/job/154925570721) and [Debian 13](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389424/job/154925570814). Both isolated VMs rejected invalid signatures and altered archives, preserved tenant, extensions, CDR, route, MFA, SMTP, device token, queue, fax, WAVs, balance, invoice and tariff. Two-way PCMU, reboot, HTTPS phone checks and isolated PostgreSQL restore of 78 tables passed. Full backup destination and incomplete archive checks failed safely. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389480) passed unit, assembly, inventory and 31 emulator tests.

| Input or output ZIP | SHA-256 |
| --- | --- |
| [Native 17197108557](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389424/artifacts/17197108557) | `04628453df4f663703e6fb329923877c306d0c1aa3c38a10335a9e935459c541` |
| [Android 17198932197](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50232389480/artifacts/17198932197) | `abd5c90c7a7c0bdb3d194bf4e3c80443a6ead17bc0babe8f5d33ac7afd5ef0b4` |
| [Signed 17197984727](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50234467074/artifacts/17197984727) | `307f006cb440b23d4090436fdc0c99ed0a756b3cbf7d0532db78fc3dc9fe434e` |

[Central signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50234467074) used the exact source above, `native_run=50232389424`, `android_run=50232389480` and ordinary protected review by nexvary on the existing release-signing environment. Independent inspection checked the original SPKI and Android certificate pinned below, APK v2/v3 and payload entries, native input equality, signature validity and modified-manifest refusal. No key replacement or administrative bypass.

| Development release asset | SHA-256 |
| --- | --- |
| [Server 18](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-5ff84c8/release.tar.gz) | `005a2212a8686a3e175b0e45afe4a3c2eeb4f2f87e0d4d14f9408bd5eb4a77dd` |
| [Manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-5ff84c8/release.manifest) | `67c3bb1ce4fff3947cf40a93545e200b6d95c33fd49be67f938b52a560d8db13` |
| [Signature](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-5ff84c8/release.sig) | `6e7b541f23d8d2b0610a2c97105d3c88b0225a3f965e8e52decf7368f75f215a` |
| [Build 20](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-20-5ff84c8/NEXVARY-CX-Internal-20.apk) | `05f7d82a97a1ef18f439311d7b9692addb35ee00117efbe61b07b427065deee1` |

[Public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50235808280) used `scripts/verify-update161-published.sh --emulator` with the signed APK digest. All seven assets were fetched again. Update 16’s published controller selected Update 16.1 on Development in isolation. Build 20 replaced Build 19 without uninstalling and retained UID, first install timestamp and notification grant on the clean Android 15 emulator. No real handset pairing, production change or carrier acceptance.

## Update 16

2026-12-18 UTC · [5b641bced8551da07bb76abcb4d1468a9de0adbc](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5b641bced8551da07bb76abcb4d1468a9de0adbc) · [acceptance](CURRENT-ACCEPTANCE.md#update-16). Local PostgreSQL 68 passed, 1247 assertions. TypeScript, scoped ESLint, Vite and migration review passed. [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189120140) passed on PHP 8.3 and 8.5, each with 768 passed, 3 skipped, 11338 assertions. Security audit, localization, installer and [secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189120127) passed.

[Debian 13.8](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189120119) and [Debian 12](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189857848) used the same unsigned native build under the existing disposable VM rehearsal. The second workflow checked out the pinned application source. Both rejected bad signatures and modified archives, upgraded 16→17 from published 4305eac, preserved tenant, extensions, route, credentials, device token, CDR, queue, synthetic WAVs, fax, tariff, invoice and balance. Both passed reboot, two-way PCMU, HTTPS phone checks and isolated PostgreSQL restore (78 tables). Full backup destination and incomplete archives failed safely. [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189120308) passed unit and release assembly, dependency inventory and 30 tests on an Android 15 emulator. This was a debug device suite.

GitHub artifact ZIP digests for central custody, expiring 2027-01-01 UTC. Neither digest is a signed download checksum.

| Input | Artifact | SHA-256 |
| --- | --- | --- |
| Server sequence 17 | [17179450359](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189120119/artifacts/17179450359) | `8a55fe184b61c36b411741e0d109f2aec7df718af8365376b09ce9657edfc2d6` |
| Android Build 19 | [17178863309](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50189120308/artifacts/17178863309) | `2e642c9bbf5c9de581f080dd113e65688eb9392e2256c2c34af7bc96fafe4160` |

**Development publication · 2026-12-18 UTC.** Added only `feature/cx-update-16` to the existing `release-signing` environment, preserving previous branches, reviewer, secrets and disabled administrative bypass. After checking the two input ZIPs, `nexvary` dispatched and approved [central signing](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50199255758) through protected review. Workflow `.github/workflows/release-signing.yml` at `f74f47af6b0358905f385cd632b7322095d35d5e` used `source_sha=5b641bced8551da07bb76abcb4d1468a9de0adbc`, `native_run=50189120119`, `android_run=50189120308`. [Signed ZIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50199255758/artifacts/17183252886) SHA-256 `bfe8148b6b3938099867e35f6bf2bc2f42637a34a32b2804b1006d1975dd412e`.

Independent checks matched the native files and APK payload entries against the qualified inputs. OpenSSL verified the manifest and rejected an altered copy. The previous release and Update 16 shared publisher SPKI SHA-256 `f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299` and Android v2/v3 signer certificate SHA-256 `151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd`.

| Published download | SHA-256 |
| --- | --- |
| [Server sequence 17](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-5b641bc/release.tar.gz) | `9a25ba7286666f7825a167e673724b0fdebc79525d6d1a938df024b50a8c5dbe` |
| [Manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-5b641bc/release.manifest) | `955acca447949d8889dbaa9e4e3d00568d5f03dd2bb65c1ed667681b54224900` |
| [Signature](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-5b641bc/release.sig) | `c59936defc9f33980ee0b07389e15a3335a698d3a120b9b6df79b0a903b4a824` |
| [Android 1.0.16 Build 19](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-19-5b641bc/NEXVARY-CX-Internal-19.apk) | `fc1e55195809f519e03af1d5e834dc0deb8447921580460fe07fa3f21ec67b0c` |

Both [server](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-5b641bc) and [Android](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-19-5b641bc) tags point to the qualified source. The [public verification](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50200703131) job ran `bash scripts/verify-update16-published.sh --emulator` with the signing receipt APK digest in `SIGNED_APK_SHA256`. All seven downloads passed checks. The shipped Update 15 controller selected Update 16 on Development in isolation. Android 15 retained UID, first install time and notification permission through `adb install -r` of Build 19 over Build 18. Physical pairing and carrier tests remain open. No live installation.

## Update 15 candidate

Immutable application source [4305eace44272e1d033269950646edaa72a7fd45](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4305eace44272e1d033269950646edaa72a7fd45). The first attempt at `0ecba2a7` exposed a render-time clock read, the need to unwind the dependent callback FK in the historical membership test and an outdated 14.1 lock digest in the guest fixture. Only the corrected source is a candidate.

- [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50003200854) passed on PHP 8.3 and 8.5 with 765 passed and three skipped per version. [Secret scanning](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50003200883) passed.
- [Server](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50003200963) passed the Debian 13.8 VM rehearsal from signed source 64ac074, sequence 15 to 16. The test publisher verified tamper rejection, retained data and device token, SIP media, reboot and isolated PostgreSQL restore of 76 tables. Unsigned artifact 17092630666 has ZIP SHA-256 `24d108892beb352f67fc8d81fe9a9e89a7659066f0a462b931de90feb5634f32` and native archive SHA-256 `3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da`.
- [Android CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50003200861) passed unit tests, internal release assembly and 30 Android 15 emulator tests. Unsigned artifact 17091459942 has ZIP SHA-256 `4ff47f1e07f794ff5363ad94aa72531a62ab8ca460e9f34ead757b5fa1e48050`.

The unsigned archives expire on 2026-12-31 UTC. Central signing awaits protected-ref review and custodian approval. Both releases remain unpublished. No physical-device upgrade, Debian 12 end-to-end upgrade or carrier verification is claimed. See the [Q matrix](CURRENT-ACCEPTANCE.md#stage-2--update-15).

### Update 15 release checkpoint

The four paired runs completed successfully on `4305eace44272e1d033269950646edaa72a7fd45`. The later branch head `17130d5a058884caf6a9175f04403fbf9a92885c` changed documentation only. Both downloaded artifact ZIPs matched the published Actions digests. The native archive passed its internal checksum inventory and retained the qualified revision. The manifest pins sequence 16, predecessor `64ac074c291dcb09fb4428586deef76777258f90` and the candidate archive digest. The APK inventory passed, and its metadata identified unsigned `com.nexvary.cx.internal` version 1.0.15 (18). The exact workflow preflight passed using both downloaded builds.

| Unsigned file | SHA-256 |
| --- | --- |
| Native archive | `3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da` |
| Native manifest | `bcdc6d8a37ae01c660c46928712c54ccdaba3a3320c0252d59920131221e00de` |
| Android APK | `79877383b361753cb7a2cb88d1738653856a025f49cbc1287a410b1af8b24c5e` |

The published Update 14.1 manifest verified against the original publisher SPKI pin and its archive matched the signed digest. Published Android Build 17 verified under APK Signature Schemes v2 and v3 against the original certificate pin.

**Historical pre-signing checkpoint (superseded by the signed-candidate receipt below).** The registered manual workflow accepts the Update 15 ref with sequence 16 and Android code 18. The protected environment currently allows only `feature/cx-update-14`, requires the owner review and disallows administrative bypass. Administrative access through the available session returned HTTP 403. The release engineer requested the authorized local browser session. The environment policy was left intact. Signing, public discovery and signed APK installation over Build 17 await that authorized session and owner approval.

### Update 15 signed-candidate receipt

2026-12-17 UTC. Owner authorized addition of exact `feature/cx-update-15` to the existing protected environment. The owner-authenticated local CLI checked the environment ID 31107147682, sole required reviewer `nexvary`, disabled admin bypass, explicit sole-owner self-review exception, original secret names and enabled flag. Only that exact branch was added; Update 14 remains allowed and no reviewer or secret was changed. All four original successful runs were rechecked; source 4305eace44272e1d033269950646edaa72a7fd45 and later docs-only head f4fe1a9d, native run 50003200963 and Android run 50003200861. [Authorized signing run 50131796572](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50131796572) passed. [Signed artifact 17152690634](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50131796572/artifacts/17152690634), ZIP SHA-256 `0ce20306fbe7a95faaa348e7cc3bcd0dc6ab6f415e892ee7a5b76117cc42890f`. Both original signer pins independently verified on the owner's authorized device; the native signature rejected a modified manifest, archive/inventory and source revision matched, and Android package/version and APK v2/v3 signatures matched.

| Signed candidate file | SHA-256 |
| --- | --- |
| release.tar.gz | `3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da` |
| release.manifest | `bcdc6d8a37ae01c660c46928712c54ccdaba3a3320c0252d59920131221e00de` |
| release.sig | `bccbb4ae418961d973d5a4951d61520e7333f86349da547ade6f74e0794b8f8e` |
| native-app-v1 | `0c484d8dab52316b095c673afd3a80c1bf08b50fdced300399e8720b484b801a` |
| NEXVARY-CX-Internal.apk | `14242ca00170d40c4379d9a62c5cfd295e7d818dbe8010cad168afe5d94cdcc6` |

**SIGNED AND PUBLISHED · FIELD NOT RUN**. Both non-draft Development prereleases were verified at immutable source `4305eace44272e1d033269950646edaa72a7fd45`. The original signatures and Android certificate pins are unchanged. Previous release bytes remain unchanged. Confirmed all seven asset SHA-256 digests against GitHub metadata in draft and after publication and independent unauthenticated re-download of each public URL.

| Published file | SHA-256 |
| --- | --- |
| [release.tar.gz](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-4305eac/release.tar.gz) | `3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da` |
| [release.manifest](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-4305eac/release.manifest) | `bcdc6d8a37ae01c660c46928712c54ccdaba3a3320c0252d59920131221e00de` |
| [release.sig](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-4305eac/release.sig) | `bccbb4ae418961d973d5a4951d61520e7333f86349da547ade6f74e0794b8f8e` |
| [native-app-v1](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-4305eac/native-app-v1) | `0c484d8dab52316b095c673afd3a80c1bf08b50fdced300399e8720b484b801a` |
| [SHA256SUMS.txt](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-4305eac/SHA256SUMS.txt) | `33a485e00f1da84e5c3aae2266b6aa61cddc9faa5a08c6811757a40324601355` |
| [NEXVARY-CX-Internal-18.apk](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-18-4305eac/NEXVARY-CX-Internal-18.apk) | `14242ca00170d40c4379d9a62c5cfd295e7d818dbe8010cad168afe5d94cdcc6` |
| [Android-SHA256SUMS.txt](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-18-4305eac/Android-SHA256SUMS.txt) | `5fa00daf56890d9e2643903006ff03d5494547d8d1d4bcb0773459df65aaa819` |

Both exact-candidate Development prereleases are now published: [server sequence 16](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-4305eac) (published 2026-12-17 19:07:14 UTC, [direct archive](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-4305eac/release.tar.gz), archive SHA-256 `3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da`) and [Android 1.0.15 code 18](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-18-4305eac) (published 19:07:11 UTC, [direct APK](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-18-4305eac/NEXVARY-CX-Internal-18.apk), SHA-256 `14242ca00170d40c4379d9a62c5cfd295e7d818dbe8010cad168afe5d94cdcc6`). All seven release assets matched the independently verified signed artifact and generated checksum files in GitHub release metadata before and after publication; an independent unauthenticated re-download verified all seven SHA-256 digests. Public Development index selected sequence 16. [Exact shipped Update 14.1 discovery](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50134934192) passed using the controller extracted from the verified published predecessor archive and public release index in an isolated request/framework harness, reporting installed 64ac074 and available cx-native-engineering-4305eac. [Exact signed Android upgrade](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50134257642) passed on fresh isolated Android API 35 emulator: installed Build 17, executed adb install -r Build 18, same application UID and firstInstallTime, no uninstall. No physical account or paired token involved. Live installation, physical pairing retention and authorized Telnyx CLIR remain FIELD NOT RUN. Q items remain open as recorded in Stage 2 matrix. No new signing keys, secrets, review bypass or main merge.

The qualification-only workflows were added on the development branch after exact candidate qualification; their additions and documentation do not replace the immutable published runtime. No live host change occurred.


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

## Update 14 Development releases

| Published asset | Source and version | Downloaded SHA-256 | Signing identity SHA-256 |
| --- | --- | --- | --- |
| [Server archive](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-3aa0c32/release.tar.gz) | `3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7`, sequence 14 from `027243f788ff4429e94caa660e43389b12158748` | `cd8786a5cea16647a92ad8ec6307d2e206fdd81898303e2d538b6f3d3e5177f9` | Publisher public key SPKI `f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299` |
| [Android APK](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-16-7325d41/NEXVARY-CX-Internal-16.apk) | `7325d41abfd5befddf61fa8771fd0732ac290267`, `com.nexvary.cx.internal`, 1.0.14, code 16 | `b23568e3f60134b9d10daf7f0bbfd7bdc6bb094cf590e395eb246e68fe3cd57d` | APK certificate `151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd` |

Checked the server manifests and both signatures against the pinned publisher key. Android 15 and 16 passed `apksigner verify` and reported the same signer. The downloaded Update 13 server archive recognized the published Update 14 entry on Development. [Stage 1 acceptance and remaining field gates](CURRENT-ACCEPTANCE.md#stage-1--update-14)

The subsequent Composer lock and SBOM changes at `fdfa8e2a33c99b3f6b462d6fb8519d7f084818fd` cleared the current audit. The signed development assets above still contain their original dependencies and feature set. Preserve the published digests. A successor requires qualification, the original signers and new release counters. [Composer and source CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49981022496)

The Stage 1 correction uses product version 14.1 and server replay sequence 15, with the published sequence 14 revision as its exact predecessor. Android 1.0.14.1 advances to code 17. At `e23ea7b137e390b33b924a1295f64aff8914f2a0` the local unsigned native archive SHA-256 was `c5d2bc7598b8c63542664c00dcd13684b043978235d6d42bf29be31418108aab`. The local unsigned Android archive from the same Android source was `ec86876b1b2d0191c9c4b010d13e52bd265e9f0bd4c23a0b1d248efac0e50ebb`. The [manual signing workflow](../../.github/workflows/release-signing.yml) accepts the exact source SHA and completed native and Android run IDs. It checks core CI, artifact provenance, the approved predecessor, version counters and original signing identities before handing signed files to the release custodian.

Activation requires the custodian's protected `release-signing` environment with owner review and the original signing material available only to that environment. After verifying those controls, the custodian sets `RELEASE_SIGNING_ENABLED` in the environment. GitHub dispatch requires the workflow entry point on the default branch. It is currently prepared on `feature/cx-update-14`. The exact-candidate native rehearsal passed under isolated test trust. The original signing access and field receipts remain pending. [Central release policy](../../AGENTS.md#central-release-signing-and-field-qualification-all-development-accounts) · [Native rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876589/job/154081253567)

The downloaded unsigned hosted archive at shared source `64ac074c291dcb09fb4428586deef76777258f90` has SHA-256 `9622cbb5b6ebf2ef04bd44f8432f922d3f0f72644d6dd1a7fa066fbe2488ae29`. The downloaded Actions artifact ZIP matched GitHub's digest `885fc054f7953b7d853374ef0b9847e0c33111b64efda9e31122b1d330a876de`. Both checksum inventories passed. The manifest and in-archive revision match the hosted source and the approved sequence 14 predecessor. [Hosted candidate artifact](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876589/artifacts/17085361820)

The matching unsigned hosted APK has SHA-256 `978e2e8034254431eca5e63b500874437c9fbb4eead308062021cd40236a3d11`. Its artifact ZIP matched GitHub's digest `59c436706d33e46cb8ce51c1050c5983012e33a8713bd32ae8a2d27b11df03b7`. The APK, source SHA, package identity and code 17 passed checks. Both downloads passed the signing preflight against the shared release source. [Hosted Android candidate artifact](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49986876564/artifacts/17085743455)

## Update 14.1 signing checkpoint

2026-12-17 UTC · **SIGNING BLOCKED · FIELD NOT RUN**. The [four successful runs](CURRENT-ACCEPTANCE.md#corrective-build-verification) still reference `64ac074c291dcb09fb4428586deef76777258f90`. Through `9ea78cf7` only documentation changed. Both artifact names and ZIP digests matched the receipts above. GitHub listed native artifact 17085361820 until 2026-12-31 05:50:51 UTC and Android artifact 17085743455 until 05:59:44 UTC on the same date. Recheck availability before dispatch.

[PR #13](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/13) adds only the exact candidate workflow to default base `37b587b9`. Both [push](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49989466091) and [PR](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49989510354) secret scans passed. At review, registration awaited owner approval. The workflow lookup returned HTTP 404 and the repository environment list returned zero entries. Repository secret metadata access returned HTTP 403. No restricted publisher channel was available to this session. This does not establish loss of either key.

**Owner-approved registration completed.** [Merge c0436de3](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/c0436de31ae1cbed5c994b74dbd59e15fccd2e8e) added only the candidate workflow. GitHub returned active workflow ID 457524694. The [merge push scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49989959910) passed. The separate [PR #1 history scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49989967795) towards master failed and requires restricted review. Its [preceding run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47366540301) also failed.

GitHub denied protected environment creation to the integration (HTTP 403). A subsequent lookup returned 404 and no dispatch occurred. The Update 14 server and Android assets identify `nexvary` as uploader. Upload attribution cannot establish original key storage. The custodian must confirm custody privately and bind the original signing material directly in the protected environment. Keep locations and values out of public records.

Before dispatch on `feature/cx-update-14`, verify required custodian review, trusted branch restriction and original identities in the protected environment. Use the paired run IDs above. No signed 14.1 outputs or final APK hash were available. The field endpoint returned HTTP 302 only. No authenticated inventory, device access, live change or carrier call occurred.

## Update 14.1 signed Development publication

2026-12-17 UTC · **SIGNED AND PUBLISHED · FIELD NOT RUN**. Supersedes the earlier blocked checkpoint above. The approved original signing identities were recovered on the authorized owner's device and matched the native SPKI and Android certificate pins in AGENTS.md. The protected `release-signing` Environment now has the designated owner reviewer, administrator bypass disabled, exact permitted branch `feature/cx-update-14`, and all five required secrets bound. Self-review prevention was not enabled because the owner is the sole designated reviewer. No secret values or private key locations are part of this record.

- Immutable source: `64ac074c291dcb09fb4428586deef76777258f90`.
- [Successful authorized signing run 49993400363](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49993400363), downloaded artifact ID 17088670663, ZIP SHA-256 `6049c8170b450f1b370e1a30714363850b144ee54ab8d04c195e0767e5b765ba`.
- [Native Development sequence 15 (Update 14.1)](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-native-engineering-64ac074), predecessor revision `3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7`, published 06:48:41 UTC. Archive SHA-256 `9622cbb5b6ebf2ef04bd44f8432f922d3f0f72644d6dd1a7fa066fbe2488ae29`; manifest SHA-256 `e72bf9cfcad50163b3c1db4bb12aa7900f791a1839ec8fd2225e743efd38eacf`; signature SHA-256 `43f7f70f957e62854f71c7ca273d3d4b57504cf8286f09ebe10f57112acb855b`; native signature independently verified with original pinned public key.
- [Android 1.0.14.1 (17)](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/tag/cx-android-engineering-17-64ac074), published 06:48:38 UTC; [direct APK](https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-android-engineering-17-64ac074/NEXVARY-CX-Internal-17.apk), SHA-256 `2f391a8837cbb35e9d8bd7cafbb05a9eeb2eeeda12cfdcdd6210185e89d139db`. Verified APK v2/v3 signature, original certificate pin, package `com.nexvary.cx.internal`, versionName and increasing versionCode.
- All seven release assets matched the local verified files' SHA-256 digests in GitHub release metadata before and after non-draft prerelease publication. Public release-index selection, filtering for eligible native engineering assets and sorting by publication date, selects the new sequence-15 server release above its sequence-14 predecessor. This is an index-based verification, not a request from the installed live CX server.
- Exact signed predecessor-to-successor installation on a physical paired device and authorized Telnyx field tests have not been performed. The owner completed the live native server installation; see the receipt below. The signing and publication blocker is closed; Stage 1 field acceptance remains open. Independent unauthenticated re-download of all seven public release assets completed successfully; each SHA-256 matched the original-signature-verified signed artifact files.

## Update 14.1 live installation receipt

On 2026-12-17 the owner completed the signed Update 14 → 14.1 installation through the live update center. Read-only Nginx inspection showed four HTTP 419 responses (CSRF/session-token validation, before password/OTP evaluation), then after a full page reload one HTTP 422 (validation reason not captured) and two HTTP 202 responses at 07:13:19 and 07:14:01 UTC. The UI reported the prepared signed update completed and after reload displayed the exact installed revision `64ac074c291dcb09fb4428586deef76777258f90`, with maintenance inactive. Eight systemd units (Nginx, PHP-FPM, queue, scheduler timer, FreeSWITCH, PostgreSQL, Redis, owner operation socket) were active. No authentication settings, passwords, routes or data were modified for diagnosis. This verifies the installed revision and service availability, not full live call/data acceptance. Improve the operation form's generic error handling in a qualified follow-up: distinguish 419 (refresh/re-authenticate), 422 (sanitized validation), 409 (runner rejected), 503 (runner unavailable); do not disable CSRF or MFA and do not automatically replay protected requests.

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

# Release decision

The integrated release remains on feature/release-1.0.0. Later product
work must qualify independently. [Lab candidate 0ac9846](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531)
is **INTEGRATION VERIFIED** for eight of eight named Debian guest cases.
[Acceptance](CX-CLOUD-TRIXIE-ACCEPTANCE.md) contains measurements, hashes,
a separate staged upgrade and its limitations. The overall historical
register remains unchanged. No production percentage follows from eight
guest passes.

- **FIELD TEST PENDING** for provider mail, outbound audio and real fax
  with owner approval. Keep external fax off until then.
- **BLOCKED** for public bootstrap and stable distribution. Internal keys
  and loopback URLs cannot be reused. Require approved signing, official
  asset downloads, independent verification and exact-byte rehearsals.
- For a running installation follow [the signed update path](MAIL-FAX.md).
  Inventory the installed revision, publisher trust, operations runner,
  sequence, modules and recoverability first. Compare accounts, existing
  extensions, gateways, NAT, media, TLS, routes, billing, recordings,
  permissions and tenant data before and after. Stop on unexpected drift.
  The lab covered a subset and a staged update. Never run a fresh install
  over customer data.
- Apply the [security gates](SECURITY-ACCEPTANCE.md) together with the
  [existing candidate record](../V1_CANDIDATE_QUALIFICATION.md).

## 2026-12-12 — Product increments after the candidate

[Release comparison](https://github.com/nexvary/NEXVARY-CX-Cloud/compare/13eb19446e3b493d37274a244a22d2f02ba52ca5...2436b1215437db66e1929e3b896cbf9288772819) and
[post-release comparison](https://github.com/nexvary/NEXVARY-CX-Cloud/compare/2436b1215437db66e1929e3b896cbf9288772819...c8ad336542365dc78b1bb54d9012d253700249e1)
have different scopes. The release branch ends at 2436b12, a documentation
change after the lab build. Neither navigation nor the SMS increments
below are included in that build. No approved production artifact exists
for these changes.

| Phase | Evidence | Limits |
| --- | --- | --- |
| 0 | 8/8 native guest scenarios passed. A separate guest exercised signed updates, rollback, SMTP, T.38 and a reboot. | Test signing only. The upgraded guest was a synthetic staged path. No field acceptance. |
| 1 | 15/15 requested homes mapped. Two redundant menu entries removed. | Coverage measures the inventory. Original register remains 79/226 and V1 53/75 verified. |
| 2 | 53/53 menu links assigned once. 8/8 visual variants and 4/4 visibility fixtures passed. [Web captures](../design/evidence/navigation) | Section dialogs preserve the underlying page. Dedicated analytics dashboards, all-page visual review, complete notification feeds and live authenticated regressions remain pending. |
| 3 | 25/25 SMS application tests and 2/2 localized [web compose cases](../design/evidence/sms) passed. | No price estimate, authorized business senders, independent organization provider accounts, mobile outbound grant or field delivery yet. |
| 4–10 | [Roadmap](../PRODUCT-ROADMAP.md) | No completion awarded for planned functions. |

### Change and check index

| Commit | Increment | Actions |
| --- | --- | --- |
| [f155f95](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f155f95f2c30215d9dd4ed5df3fdbc2d7ca30547) | SMTP credentials and verified owner mailbox | [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49004088950), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49004088831) |
| [88af9e5](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/88af9e52177b0e20030911afbee0ce2e3edfa33c) | Native fax, outbound policy and receipts | [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619587), [Debian success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619586), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619536), [panel success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49007619499), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49005470583), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49005470492) |
| [f00e171](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f00e1715a7b2f74e7b33f839bd3f28edcc23d4c7) | Sanitized SMTP errors | [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49008074450), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49008074383) |
| [16f7175](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/16f71751d16f7d5a12ebbe266e5af689c5698616) | Opt-in fax provisioning and rollback | [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49008503229), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49008503208), [panel failure](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49008503147) |
| [b6cd309](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/b6cd309bff7efc3fdded83f23c20caffc12970aa) | Fax reporting and scoped PDF consent | [CI cancelled](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009163417), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009163333), [panel success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009163313) |
| [cccf903](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/cccf9034325c6b551e39b8ea8255312574001a86) | Optional hostname and native checks | [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009307962), [Debian success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009307931), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009307927) |
| [0ac9846](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/0ac9846a88cca072873d8aefbd5f6887643aa125) | Numeric port and reboot probe | [Debian success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968531), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968510), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49009968501) |
| [2436b12](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/2436b1215437db66e1929e3b896cbf9288772819) | Acceptance, vision and roadmap | [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011017422), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011017330) |
| [64bf8a7](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/64bf8a7fd169e4db376156bf82c503a8934aac5d) | Workflow inventory and deduplication | [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011319044), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011319005) |
| [71cd0fe](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/71cd0fe30908d845271f63ac2d134e2102e90f30) | Localized navigation and browser coverage | [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011769781), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49011769742) |
| [f376d04](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/f376d042d6ccfff7559a76022f0426a912294d6a) | Profile-bound SMS retries | [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012023444), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012023435) |
| [5eda77f](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5eda77fb4541a9afb84279d7e9fbfe0067570a78) | SMS preview, limit and confirmation | [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012312091), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012312013) |
| [c8ad336](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/c8ad336542365dc78b1bb54d9012d253700249e1) | Android inbox search and manual refresh | [Android failure](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012569079), [CI success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012569055), [secrets success](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49012569044) |

The first 16f7175 hosted panel run failed at apply. The later b6cd309
panel run passed after lab preparation changed. Its superseded CI job
is listed as cancelled. The c8ad336 Android run built the APK and Gradle
completed 19 emulator tests. CI failed after Gradle during capture export.
The debug APK is a test artifact only. The corresponding web and server
checks passed with 642 tests, 8,748 assertions and three skips.

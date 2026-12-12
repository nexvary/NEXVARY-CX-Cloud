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

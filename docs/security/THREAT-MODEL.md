# NEXVARY CX Cloud threat model

This engineering review covers the self-hosted integration branch as of 29 November 2026. It uses synthetic accounts, isolated PostgreSQL and Redis, and a FreeSWITCH/SIPp lab. The requirement register separates these findings from acceptance on native hosts, Android devices and authorized providers. [Engineering evidence](../FEATURE-PARITY.md)

## Assets and boundaries

| Boundary | Data or authority | Expected controls |
| --- | --- | --- |
| Browser and Android → Laravel | Web sessions, device tokens, MFA, administrative changes and CDR access | TLS, browser CSRF protection, scope and current-role checks, tenant filtering on the server, and revocation |
| SIP endpoints and carriers → Sofia | SIP identity, call metadata, RTP and routing authority | SIP Digest on managed tenant profiles, scoped contact ownership, explicit dialplan contexts, and authorized transport and destination policies |
| Laravel → FreeSWITCH | ESL control, provisioned XML, directory credentials and recording references | Private authenticated ESL, validated parameters, protected file replacement and reload acknowledgement |
| Laravel → PostgreSQL, Redis and storage | Tenant records, session and lock state, CDRs and recording media | Private connectivity, separate permissions, tenant predicates and database constraints, retention and tested restore procedures |
| Providers and release builders → deployment | Webhooks, native code, container layers and signed mobile files | Provider authentication, replay handling, pinned source and checksums, dependency inventories and owner-controlled signing |

## Risks and acceptance

| Risk | Current evidence | Remaining acceptance |
| --- | --- | --- |
| A browser or mobile credential outlives its authorization | Active bearer accounts, expiry, revocation and current administrator roles are checked server-side. Chromium exercised password reset across two sessions, role removal, suspension, MFA completion, logout and idle expiry with Redis. | Verify native client recovery and reauthentication. Exercise existing browser sessions across MFA enrollment, replacement and recovery policy changes and confirm HTTPS cookie settings. |
| A caller, operator or agent affects another tenant | Direct SIP group pickup checked the authenticated tenant realm and member identity. Live transfer rejects foreign legs. PostgreSQL compound foreign keys enforce queue membership ownership. | Validate directed pickup ownership and alerting through arbitration. Verify tenant boundaries during live agent reservation, transfer cancellation and switch restart. |
| A malformed or rejected dialplan change alters live call routing | Blacklist patterns are validated, protected file replacement restores XML after reload failure, and live SIPp recorded rejection and allowed RTP separately for two tenants. | Expand negative configuration checks to IVR content, flow publishing, call limits and provider-specific transport. |
| Media, recordings or CDRs are exposed or attributed incorrectly | Authentic FreeSWITCH CDRs reached the tenant ingestion path over HTTPS. Existing SIP/RTP acceptance covers isolated PCMU scenarios and decoded hold audio. | Verify authorized playback, recording consent and deletion. Demonstrate authenticated WSS, DTLS-SRTP and bidirectional decoded browser audio. |
| Service interruption disables fencing or loses recoverable state | Existing switch and real Redis contention fixtures exercise separate call operations. PostgreSQL tested interrupted membership migration and reapplication. | Measure recovery time, failed-service behavior and restoration for Redis, PostgreSQL and recording storage. Run accepted capacity and failover scenarios on dedicated infrastructure. |
| A deployment uses a changed dependency or signing identity | Three CycloneDX manifests cover web, PHP and signaling runtime scope. FreeSWITCH's hold patch has pinned source provenance and a checked digest. | Verify the complete Android and native transitive inventories, build release provenance, authorized carrier behavior and owner-controlled signing. |

Use the evidence ledger to distinguish measured outcomes from release prerequisites. External dependencies remain tracked with their original requirement IDs. [Dependency review](DEPENDENCY-REVIEW.md) · [Release acceptance dependencies](../ACCEPTANCE-BLOCKERS.md)

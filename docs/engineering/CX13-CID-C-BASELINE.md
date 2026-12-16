# Caller identity diagnostics · 16 December 2026

Draft #12, feature/cx13-caller-identity-center into feature/cx-update-14. GitHub head 4d074130e59c87fdd5626ed54fe7546cd47bdb8b. The scratch checkout is partial. Compare edited files against this remote before commit. Phase 12 and production gates stay open.

- [CID-B](CALLER-IDENTITY-CX13-CID-B.md) and [architecture](CALLER-IDENTITY-ARCHITECTURE.md) define the authenticated review, session checks, registry seal, single-use selection, route and admission boundaries. Lua builds the authorized outbound identity. Never fall back on private denial.
- [CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49664095062) reported 764 passed, 3 skipped and 11,245 assertions per PHP version. [Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49664104354) recorded 81 successful steps and skipped live Android checks. Loopback PAI 1/1/1 and privacy 0/1/0 establish only the isolated wire sequence.
- Inspector joins decisions to tenant CDR and gateway. Authenticated last bridge status and a temporary synthetic SIPp timeline cannot identify downstream presentation. TelnyxService uses a shared encrypted credential. A tenant ID supplied by a browser is insufficient for account access.
- Android uses per-account options and existing call review. No carrier outcome is available through phone history. Internal version 1.0.14 (16).
- The historical Update 14 recipient observation is independent of CID-B and C. Local private classification, normal clearing and zero billable seconds cannot locate a rewrite. Keep customer identifiers and field evidence outside Git.
- Dependencies for further qualification include verified account/connection binding, trusted leg mapping, separately approved provider access, recipient consent, isolated restoration and audit custody. No live configuration or release changes.

# V1 dashboard sources

| Display | Organization and period | Source |
| --- | --- | --- |
| Active calls | Selected organization, current observation | Tenant-scoped FreeSWITCH channels. A reciprocal bridge counts once. Failed reads are unavailable and an observed empty switch is zero. |
| Calls today and the hourly API | Selected organization, start of day or previous hour through the observation time | PostgreSQL call records. Future records do not contribute to the totals, chart or recent list. |
| Open tickets | Selected organization, current state | Tickets whose status is open. |
| New SMS conversations | Selected organization, current state | Conversations marked new by the inbox workflow. |
| SIP gateways and service health | Selected organization for gateways, runtime scope for health | Stored gateway configuration and independent FreeSWITCH, PostgreSQL and bounded Redis probes. |

The PostgreSQL checks cover organization switching, future records, a failed CDR or gateways read, unaffected metrics, and recovery on retry. The Chromium checks cover localized counts and an unavailable switch for two organizations with different persisted totals. The [first hosted dashboard check](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47556950093/artifacts/15948831485) stopped because no owned row was observed in the CLI call summary despite successful reciprocal-bridge and RTP checks. The revised hosted fixture uses those independently verified live bridges as the expected count. It also compares persisted metrics directly with PostgreSQL before and after hangup. CX12-013 is Verified. The [hosted receipt at `39335dd36c3913a59e636623efdfdf57286bd1a9`](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47558417237/artifacts/15949845312) records reconciliation for both organizations while each had one active connection and again after hangup and ingestion. The independent bridge and bidirectional RTP samples establish the live reference. The persisted comparison queries PostgreSQL directly and confirms exactly one answered inbound CDR per call after replay.

# V1 dashboard sources

| Display | Organization and period | Source |
| --- | --- | --- |
| Active calls | Selected organization, current observation | Tenant-filtered FreeSWITCH calls. Failed reads are unavailable and an observed empty switch is zero. |
| Calls today and the hourly API | Selected organization, start of day or previous hour through the observation time | PostgreSQL call records. Future records do not contribute to the totals, chart or recent list. |
| Open tickets | Selected organization, current state | Tickets whose status is open. |
| New SMS conversations | Selected organization, current state | Conversations marked new by the inbox workflow. |
| SIP gateways and service health | Selected organization for gateways, runtime scope for health | Stored gateway configuration and independent FreeSWITCH, PostgreSQL and bounded Redis probes. |

Dashboard and FusionPBX tests passed 27 tests and 467 assertions on PostgreSQL. They exercise organization switching, a future record, observed zero and unavailable data, and health state. The hosted two-tenant journey now compares dashboard counts with FreeSWITCH and PostgreSQL both during live traffic and after hangup and CDR ingestion. Use the exact hosted receipt when evaluating CX12-013.

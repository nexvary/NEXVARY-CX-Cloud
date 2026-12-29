# RC3 qualification plan

Execute in the user-specified order on disposable isolated systems only.

1. Synthetic provider end-to-end SIP registration, admission, wallet authorization, FreeSWITCH routing, RTP, hangup and CDR; cover the listed SIP outcomes and duplicate events. No carrier credentials or paid calls.
2. PostgreSQL financial integration: reservation, affordable duration, CDR settlement, idempotency, concurrency, ledger, invoice, bundles, subscriptions, supplier reconciliation and authorized device alerts. Verify opening balance - actual charges + refunds + authorized adjustments = closing balance.
3. Android APIs 29-36, navigation, network transitions and SIP recovery; do not remove or clear an installed app. Physical OPPO validation only when connected and authorized.
4. Measure raw and delivered voicemail media at 5/8/10/15/30/60/120s, establish frame-based tolerance before the run, preserve originals.
5. Interrupt queue worker/distributor and agent at offer, replay events and prove one terminal assignment and no duplicate bridge.
6. Validate recording consent, transfer, interruption recovery, permissions, encryption and MinIO with synthetic calls.
7. Debian 13 then Debian 12 complete fresh/upgrade/migration/restart/backup/restore/rollback matrix.
8. Release APK lint and original certificate comparison; if original key is missing, only an explicitly unsigned artifact is allowed.
9. Preflight the integrated lab; short ramp at 1/5/10/20/30/60 only within host capacity, then a separately monitored 24-hour run on a persistent authorized host.
10. Internal caller privacy/rejection/failover matrix. No fallback to visible caller ID after privacy rejection; no field claim without an authorized receiving handset and supported provider.

Run focused suites only after relevant changes, then the repository's full suites once on the final candidate. Record skipped and unavailable tests explicitly.

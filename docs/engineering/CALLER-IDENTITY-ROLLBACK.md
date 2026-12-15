# Deployment recovery evidence

No new schema change in B. Preserve 2026_12_16_000001_create_caller_identity_records.php, both tables, prior keys, existing migration history, exact Composer lock and gateway configuration. The previous application does not understand global revocation. Never revert to it with outbound traffic enabled after a withdrawal.

1. In an isolated lab snapshot database, encrypted registry, configuration, media and release directory together. Retain a separate audit checkpoint.
2. Verify scripts/panel/test-migrations.sh and installer/tests/test-native-panel-interruption.py. The latter covers simulated application failures, including migration failure and rollback. These tests do not install a production package.
3. Check a fresh schema, then upgrade a restored prior installation. Compare tenant counts, ledger totals, registrations, route bindings and checkpoint before opening test traffic.
4. During a controlled RTP call record both endpoint counters and the original UUID. Apply the candidate without a restart. Require increasing packet counts, unbroken registration, one final debit and a matching CDR. Repeat with an injected failed migration in a disposable clone.
5. Restore the coordinated snapshot with traffic isolated. Validate checkpoint, settings and any later withdrawals before reopening. Never drop the registry to resolve a mismatch.

The guard and five interruption scenarios passed locally. The database test simulates removal and restoration of an anchored tip. Full package restoration, active-call deployment and live key rotation remain pending.

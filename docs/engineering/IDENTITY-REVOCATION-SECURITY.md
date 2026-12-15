# Revocation and audit custody

## Operator choices

Suspend a grant to withdraw its pool authorization. An independently approved gateway identity stays valid. For permanent withdrawal use Revoke on the pool record. This tenant action requires a confirmed password and fresh MFA under active admission. It seals the number in the encrypted registry, blocks re-verification and prevents policy removal. A legacy route without an attested identity must also stop because its outgoing number is unknown. Review affected paths before confirming. No automatic reactivation or raw SQL undo is provided.

## At admission

[Review](../../app/Services/Identity/Review.php) compares the saved scope, policy, tariff and browser roles with current data. BrowserRegistrationController checks the exact persisted session, password hash, tenant and MFA generations and platform session state. LoginController writes a short logout marker covering the ticket lifetime to protect against a concurrent request saving the old session. A mobile ticket still requires its live cache binding. The controller serializes final decisions and changes on the tenant row. The MFA proof binds the submitted channel and validated operation content. General account-wide MFA replay outside this module is not certified.

## Offline checkpoint

On a trusted administrative host run php scripts/cid-checkpoint.php TENANT_UUID. Preserve the resulting tenant, revision and seal in an independently access-controlled append-only store outside the application database. Never overwrite a known-good anchor during verification. Supply its local path as the second argument to validate that the old tip is still a prefix. Exit 1 means verification failed. Exit 2 means invalid command input. Only archive a newer head after a zero exit and a separate review of any unexpected changes.

[Registry](../../app/Services/Identity/Registry.php) checks ordinal continuity, authenticated seals and decrypted snapshot revision. The chain accepts configured previous encryption keys for old rows. Keep protected key backups and test a restored copy before retiring keys. A compromised application key, replacement of both anchor and database, and deletion after the most recent external observation are outside the guarantee. Ancillary audit rows and the CDR are not covered by the registry seal.

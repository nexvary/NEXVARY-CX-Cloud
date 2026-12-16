# Update 15 · unsigned candidate · PRODUCTION_BLOCKED

Preserve 10 → 11 → 12 → 13 → 14 → 15. Source 3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7. On feature/cx13-caller-identity-center the native scripts/panel/build.sh path produces sequence 15 and uses the existing publisher pin, checked-out target SHA and archive SHA-256. Set GITHUB_REF_NAME and GITHUB_WORKSPACE to the actual branch and clean checkout. Follow panel-candidate.yml with locked production dependencies and built assets. No release workflow, trust root or signature bypass changed. The panel-update workflow targets a different fixed rehearsal.

## Isolated checks

- Migration guard accepted reviewed additions and rejected changed history, missing, unknown, symlinked and modified files. Only the caller identity migration differs from Update 14.
- Disposable PostgreSQL 16 migrated the Update 14 schema, restored its dump into another database (71 migrations) and upgraded the original to 72 migrations. No customer data.
- Five native interruption, five managed operations and fifteen managed recovery tests passed. These do not certify a populated native restore or an uninterrupted RTP session.
- Android internal 1.0.14 (16) keeps its existing phone contract. Server changes are admin only. No original signed APK upgrade performed.

## Release gates

Rehearse the signed target on a populated disposable Update 14 host. Check routes, gateway registration, accounts, balances, media, audit, key continuity, paired sessions and one CDR and debit per call during RTP. Verify rollback against an independent current revocation checkpoint. Keep outbound disabled if withdrawals cannot be enforced. Require owner approval for account access, consented calls, official signing, publication, deployment and merge. No such actions performed.

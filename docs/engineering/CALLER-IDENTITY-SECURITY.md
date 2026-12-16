# Caller identity security review

## Trust boundaries

- A caller supplies a choice and destination. Only the server supplies the authorized E.164 number. An entered number starts pending. Independent review is mandatory. Store the evidence itself outside the app under access controls and enter a non-secret reference.
- Only the platform owner may use the existing Telnyx credential to import one active matching inventory record. The host is fixed. Unknown IDs, redirects and mismatched records fail closed. Import requires a different reviewer. No credentials go into the grant or audit entry.
- Writes require tenant agreement, authenticated admin, current password, MFA, confirmation, operation UUID and expected revision. A consumed code is bound to one operation for 150 seconds. Identical retries return the existing revision. Never reuse an operation ID for changed content.
- Encrypt snapshots and cached quotes. The HMAC covers revision, actor, operation, action, tenant, encrypted state and previous seal. A read checks its immediate link. Maintain protected backups and independent audit exports. This cannot detect truncation of the entire tail without an external checkpoint. Preserve the application key and test migration before rotation.
- The correlation digest and call UUID have independent per-tenant uniqueness constraints. Replays, suspension, line replacement, changed quote or gateway binding stop the call. No raw SIP values, passwords, MFA inputs, tickets or carrier payloads belong in screenshots or diagnostic exports.
- Legacy gateway CLI is a separate authorization. Suspending a pool grant alone does not disable an independently approved gateway default. Review both paths when revoking a number. Require dynamic selection on participating gateways when fallback is unacceptable.

## Security scan investigation

[Prior workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49581352998) and [first branch scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49647681208) remain historical evidence. Replaying Gitleaks 8.30.0 against the default foundation branch through c77436a covered 693 commits. One generic-api-key match in bd2ff5023, scripts/panel/rehearse.sh line 46 was a comparison with a public publisher key fingerprint. No private credential was identified in this finding. No allowlist, rule edits, suppression or history rewrite. Incremental checks cannot certify an entire history.

## Open controls

Validate browser logout, concurrent policy changes, MFA replay across channels, account reassignment, denied-call audit coverage, database retention and key rotation under controlled conditions. Require protected, redacted traces before adding a SIP ladder. Never upload raw SIP, bearer values or real telephone numbers to public CI.


## CX13-CID-B qualification follow-up

See [withdrawal and audit custody](IDENTITY-REVOCATION-SECURITY.md). Permanent withdrawal overrides the gateway default in protected native admission. Separate pool suspension remains available. The existing login audit and new denial events use the existing audit table.

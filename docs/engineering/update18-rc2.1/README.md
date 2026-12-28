# Update 18 RC2.1 engineering candidate

Draft against RC2 (#20). HOLD. No deployment, real traffic or public distribution.
The inherited register has 253 requirements and 200 accepted decisions. The owner's private delivery keeps the register, receipts and revisions. Module availability does not imply field acceptance.

## Boundaries

* Gateway windows apply after resolving the account and extension table. The optional fit-balance behavior remains off by default. Old quotes remain historical. A gateway mismatch needs manual reconciliation.
* Credit notes reference a posted usage refund. They cannot issue a second wallet credit or undo a cash payment. Archive recovery creates a disabled draft.
* Plan and bundle previews operate on isolated records. Monthly amounts use active seconds within each local calendar month. Grants are pinned at admission. The tools do not post wallet debits.
* The check-bridges command reads redacted serial call snapshots. Earlier active bridges win overlaps. It excludes consultation time and will not post experimental failure fees.
* The B33 fixture never dials. Invoice SMTP is restricted to disposable loopback test mailboxes. Low-balance claims require per-device authorization. Do not infer provider delivery from local headers.
* NEXVARY_VOICEMAIL_MAX_SECONDS is an opt-in application delivery limit. Retain original native audio, including any native overshoot. Do not infer raw capture compliance from bounded playback.

## Reproduction

Use throwaway isolated services and synthetic fixtures. Run the repository CI with PostgreSQL and PHP 8.3 and 8.5. See rc21-media.yml for the independent carrier, rc21-voicemail.yml for duration tests and rc2-pilot.yml for the limited SIP pilot. Before any media test run bash scripts/qa-live-outbound-admission.test.sh. Never mix runs or treat isolated suites as a continuous platform soak. Changes to the executable invalidate an earlier soak.

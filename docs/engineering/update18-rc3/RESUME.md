# Resume instructions

**HOLD** · 218/253 verified (86.17%). 10 newly verified after the four reconciliations. 35 open. [Current qualification](FINAL-STATE.md) · [Remaining](FINAL-REMAINING.csv). Earlier checkpoints follow.

Financial checkpoint: see STATE.md and the linked raw-CDR measurement receipts. Preserve the 253 original criteria. The owner baseline and the historical public snapshot differ. Check the final Docker job separately from each subtest. X15 deferred.

1. Fetch and check the latest `integration/cx-update-18-rc2.1` and `integration/cx-update-18-rc3`; preserve any newer valid commits before continuing.
2. Obtain the owner's original private RC2.1 acceptance CSV/evidence/QA from the authorized private location. Do not reconstruct it from public documentation.
3. Provision only disposable, isolated lab services and required toolchains. First inspect existing RC2.1 test workflows and guards; never target production or paid providers.
4. Update `STATE.md`, `REMAINING.csv` and `DECISIONS.md` after each completed phase with actual commit, command, environment and evidence references.
5. Complete the ten phases in order and defer the 24-hour soak until all executable changes, including phase 10, are stable.
6. Run final suites once, create requested delivery artifacts once in a private authorized location, push the safe branch and create a Draft PR. Keep decision HOLD unless evidence justifies staging.

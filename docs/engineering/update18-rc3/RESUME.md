# Resume instructions

Latest checkpoint: a gateway classification fix is staged after `4cb16b740c56fa0930ce0c90054f7af46366c6f8`. Review the newest checkpoint in `STATE.md`, run the full CI once after pushing the fix, and inspect the failing outbound-admission Docker step from old run `52697186486` when its logs are available. Do not mark B5/B28/B34/B36/B37/B38 closed without the same-call FreeSWITCH/SIPp transfer, raw CDR, settlement, invoice and Android-balance evidence.

1. Fetch and check the latest `integration/cx-update-18-rc2.1` and `integration/cx-update-18-rc3`; preserve any newer valid commits before continuing.
2. Obtain the owner's original private RC2.1 acceptance CSV/evidence/QA from the authorized private location. Do not reconstruct it from public documentation.
3. Provision only disposable, isolated lab services and required toolchains. First inspect existing RC2.1 test workflows and guards; never target production or paid providers.
4. Update `STATE.md`, `REMAINING.csv` and `DECISIONS.md` after each completed phase with actual commit, command, environment and evidence references.
5. Complete the ten phases in order and defer the 24-hour soak until all executable changes, including phase 10, are stable.
6. Run final suites once, create requested delivery artifacts once in a private authorized location, push the safe branch and create a Draft PR. Keep decision HOLD unless evidence justifies staging.

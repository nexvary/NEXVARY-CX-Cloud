# Update 18 RC3 execution state

## Starting point

- Requested base: `integration/cx-update-18-rc2.1`.
- Observed remote HEAD before work: `36154214cb7b610a5ffb8a0115e711c67833d931` (2026-12-28).
- Working branch: `integration/cx-update-18-rc3`, created locally from that remote HEAD.
- The owner-provided RC2.1 acceptance files under `G:\NEXVARY-CX-Update18-RC2.1\` are not mounted here. The public repository says its inherited register has 253 requirements and 200 accepted decisions. It does not substantiate the user's cited 201/253 and 79.45% baseline. No revised percentage is asserted.
## RC3 checkpoint — HOLD

- 474ad461065cf16dee9898e35ce70ae532b29cfd — V12 PCM recording budget. Native and delivered audio identical at seven limits (5–120 s), run 52629058080. Docker 52629064246 and CI 52629058074 passed. Separate shorter-message and notification evidence still required.
- API 34 passed on 20ef7ac (52626872338). Revalidate only API 34 for duration and localized call diagnostics.
- PostgreSQL regression targets: OutboundAdmissionTest, GatewayRetailTest and FreeSwitchCdrTest. Check wallet, ledger, invoice and mobile account after replay. Keep serial transfer and queue interruption evidence separate.
- Serial paths require explicit server binding before the first CDR. Test gateway snapshots, overlapping transfers, non-charging consultation, out-of-order arrivals and replay. Automatic switch binding is outstanding.
- Add a short native deposit with MWI and enforce gateway Request-URI and BYE checks on isolated endpoints. Verify CI before updating acceptance.
- No carrier, production, signing or paid actions. X15 deferred. No change to private acceptance totals.

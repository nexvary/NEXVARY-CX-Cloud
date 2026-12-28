# B33 isolated policy simulator

Use an isolated Python 3.11+ workspace. No dependencies, accounts, network or PBX are required.

```sh
cd tools/rc21/b33
python3 -B test_offline_policy.py -v
python3 -B offline_policy.py --offline-synthetic-only --fixture synthetic.json --new-audit first.jsonl
```

Each run requires a new audit path. The input format uses invented alphabetic labels only. The rule key includes a tenant, fictional country, gateway, policy and destination. Each exact match needs a synthetic review reference and separate explicit outcomes for funded, low and suspended accounts. A missing match produces review_required and no quote. Exempt yields a simulated zero cost. Deny does not return a cost. Neither outcome routes a call.

The JSON Lines output includes the policy digest, sequence, synthetic case, decision and review reference. Do not enter operational numbers or use these examples to direct real emergency traffic. No integration with admission, rating, routing or production accounts exists. Policy validation by jurisdiction and independent review remain pending.

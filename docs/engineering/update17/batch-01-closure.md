# Update 17 · Billing batch 01

Tested source [5e55d248362d163f949fa4aaee64b4c999d419a6](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/5e55d248362d163f949fa4aaee64b4c999d419a6) follows reviewed a35a9ff7. Previous package qualification remains on 0717ac55. Debian 13, PHP 8.4.27 with BCMath, disposable PostgreSQL 17 on loopback, synthetic records only.

Billing 39 → 42 of 86. Overall 166 → 169 of 253, 84 open. Core 119/152 and outbound 8/15 unchanged.

## B18

BLOCKED → VERIFIED · [Implementation](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/app/Services/Billing/RatingEngine.php) · [matches preview deltas to delayed postings across tariff boundaries](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/tests/Feature/ScheduledRateTest.php#L76)

`./vendor/bin/pest tests/Feature/ScheduledRateTest.php`

**Expected**  Current, proposed and delta match fixed vectors. Only positive durations post a debit at the applicable UTC version.

**Observed**  78/78 matched across 1/1, 30/6 and 60/60 with zero or seven cents setup. Preview wrote nothing. Zero posted nothing. Start inclusive and end exclusive passed.

**Scope**  Synthetic GBP tariff vectors only.

## B67

PARTIAL → VERIFIED · [Implementation](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/app/Services/Billing/RatingEngine.php) · [traces delayed versioned calls through unique debits to a posting-day draft](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/tests/Feature/BillingReconciliationTest.php#L47)

`./vendor/bin/pest tests/Feature/BillingReconciliationTest.php`

**Expected**  Each eligible UUID links to one original extension, version, charge, debit and invoice entry. Round once on the posting day.

**Observed**  Two GBP 0.004000 charges produced one 0.01 draft. Three retries and redrafting preserved uniqueness. Report matched both costs. Foreign and nonbillable calls excluded.

**Scope**  Invoice entries use billing_ledger_entry_id as primary key. Draft only, no issuance.

## B68

PARTIAL → VERIFIED · [Implementation](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/app/Http/Controllers/Billing/UsageReportController.php) · [ranks transferred and disabled extensions by currency across stable pages](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/tests/Feature/BillingReconciliationTest.php#L107)

`./vendor/bin/pest tests/Feature/BillingReconciliationTest.php`

**Expected**  Rank each extension once per currency, retaining account shares, disabled history, exact period boundaries and stable ties.

**Observed**  29 rows across 25 + 4, including 25 tied lines. GBP 1.670000 and USD 0.900000 remained separate. Counts, seconds, costs, permissions, repeated pages and tenant isolation passed.

**Scope**  Stable ordering for unchanged data. Lines without usage do not appear.

B67 follows [ledger posting](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/app/Services/Billing/BillingLedger.php) through [invoice drafting](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/app/Services/Billing/InvoiceDrafts.php). B68 shows the split in [Reports](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/5e55d248362d163f949fa4aaee64b4c999d419a6/resources/js/pages/Billing/Reports.tsx). Unattributed calls remain grouped by account.

## Execution

The focused files ScheduledRate, CallRating, SharedTariffAuthorization and BillingReconciliation passed with 7/597, 11/468, 6/117 and 2/120 tests/assertions respectively. Eight new Pest cases include six parameter sets and two integration journeys. The combined regression run below includes those files and passed 49 tests with 1,756 assertions.

```bash
./vendor/bin/pest tests/Feature/{ScheduledRate,CallRating,SharedTariffAuthorization,BillingReconciliation,CrmBilling,InvoiceTax,OutboundAdmission}Test.php
npm run typecheck
npm run lint
node scripts/check-translations.js
npm run build
cd docs/engineering/update17
python3 -m unittest -v test_acceptance test_cycles
```

TypeScript, ESLint, 1,660 translation keys, English/Arabic direction checks and production build passed. Vite warned about chunk size. A local React static render with layout and navigation stubs checked bilingual column headings, account shares, total and pagination text. No browser or device qualification. Four register tests passed. [GitHub Actions](https://github.com/nexvary/NEXVARY-CX-Cloud/actions?query=branch%3Afeature%2Fcx-update-17) are tracked separately. These results are local.

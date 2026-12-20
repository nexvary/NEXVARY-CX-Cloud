# Update 17 · Billing batch 02

[Source 777810a88851fe20b45e06b5d4eb71ebb2293153](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/777810a88851fe20b45e06b5d4eb71ebb2293153) follows [batch 01 evidence](batch-01-closure.md). The earlier package qualification remains limited to 0717ac55. No package, deployment or live-provider claim.

| ID | Decision | Implementation and executable evidence | Result and limit |
|---|---|---|---|
| B48 | PARTIAL → VERIFIED | [CLI](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/app/Console/Commands/Billing/ReconcileProvider.php), [comparison](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/app/Services/Billing/ProviderReconciliation.php), [gateway and debit test](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Feature/ProviderProfitTest.php#L83) | Two gateways named Transit remain distinct by UUID. The same extension moved to USD without moving GBP history. Matched sale and cost sums agree with the account. Synthetic inputs. |
| B71 | PARTIAL → PARTIAL | [Contract](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/app/Services/Billing/SupplierTariffs.php), [tariff vectors](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Unit/SupplierTariffsTest.php), [exceptions](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Feature/ProviderProfitTest.php#L178) | Contracted purchase cost reaches the report. No independently sourced, authorized supplier statement was supplied in the permitted inputs. |
| B72 | PARTIAL → VERIFIED | [Report](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/app/Services/Billing/ProfitReport.php), [controller](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/app/Http/Controllers/Billing/UsageReportController.php), [React](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/resources/js/pages/Billing/ProfitReport.tsx), [disputes](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Feature/ProviderProfitTest.php#L132), [Chromium](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/scripts/qa-provider-profit.mjs) | Matched subtotals exclude both sides of a dispute or missing cost. The account ratio is withheld for incomplete periods. Operator-recorded disputes only. |

Billing 42 → 44 of 86. Overall 169 → 171 of 253, 82 open. Core 119/152 and outbound 8/15 unchanged. The ordered IDs and eight historical fields were compared to e7d5bbfc. Only B48, B71 and B72 changed.

## Expected and observed

The [integration test](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Feature/ProviderProfitTest.php) uses literal expectations, separate retail and supplier prices, and synthetic posted calls. Each expected result below matched. Ratios use aggregate gross divided by aggregate retail, truncated to four decimal places.

| Scope | Retail | Purchase | Gross | Margin |
|---|---:|---:|---:|---:|
| GBP gateway A | 1.200000 | 0.750000 | 0.450000 | 37.5000% |
| GBP gateway B | 0.300000 | 0.360000 | -0.060000 | -20.0000% |
| GBP account | 1.500000 | 1.110000 | 0.390000 | 26.0000% |
| GBP zero sale | 0.000000 | 0.020000 | -0.020000 | n/a |
| USD unassigned | 0.200000 | 0.100000 | 0.100000 | 50.0000% |
| GBP precision | 0.002470 | 0.001000 | 0.001470 | 59.5141% |

- The profit view uses UTC start days, inclusive dates and an exclusive next midnight. A 23:59:59 call rated two days later stayed in its start day. The next midnight was excluded. [Posted sales](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/resources/js/pages/Billing/Reports.tsx) still use rated_at.
- The [two-day test](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Feature/ProviderProfitTest.php#L233) returned 27 gateways on pages of 25 and 2, covering 28 calls, with identical full-period totals. An absent day prevents a complete period. A late eligible call invalidates the previous day even before rating. Reconcile again to replace that day.
- One dispute and one missing purchase increased exclusions from zero to two without changing the matched 1.200000 sale or 0.450000 gross. Empty, stale and wholly excluded results have no financial totals. Extra rows, unpriced destinations, duration, cost, currency, duplicate UUIDs and missing ledger links have explicit checks. Invalid input publishes nothing. The last valid comparison remains the recorded snapshot.
- [Authorization](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/tests/Feature/ProviderProfitTest.php#L212) requires the existing admin route, a tenant and the web permission `billing.view-costs`. Grant separately using the existing Spatie permission model to approved administrators only. No automatic grants. A sales-only admin receives no profit or account list in Inertia. Foreign account access returns 404. The JSON representation is available with Accept application/json on `/billing/reports?view=profit&account_id=UUID&from=YYYY-MM-DD&to=YYYY-MM-DD`.
- The [additive migration](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/777810a88851fe20b45e06b5d4eb71ebb2293153/database/migrations/2026_12_20_000001_create_provider_reconciliations.php) records a revision by tenant, account, currency and UTC day. It stores canonical input hashes, call fingerprints, explicit disputes, per-call decisions and summaries. No raw CSV, local paths or destinations are stored. The web view reads the latest revision and checks current call and debit fingerprints. The account lock serializes publication with rating. Reordered inputs reused the revision. Earlier revisions survived changes.
- In a second isolated PostgreSQL database, two simultaneous identical publications waited on the account lock. A reader saw zero pending revisions. Both commands succeeded with one committed revision and one original debit. Rolling back only the new migration removed the snapshot table and retained the debit. Reapplying succeeded. Balances, charges, ledger entries, holds and invoices stayed unchanged through comparison and reporting.

## Local comparison and B71 evidence gap

Use isolated synthetic data only. For the example, substitute the UUID of a posted 60-second unassigned outbound call under prefix 44, with a GBP 1.200000 retail debit. Keep these two local inputs outside the repository.

```csv
uuid,answered_seconds,currency,wholesale
00000000-0000-4000-8000-000000000001,60,GBP,0.750000
```

```csv
gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds
unassigned,44,GBP,0.750000,0,1,1
```

```bash
php artisan nexvary:billing:reconcile "$TENANT" "$ACCOUNT" "$UTC_DAY" "$STATEMENT" --tariffs="$CONTRACT"
```

The default command is read-only. Add `--publish` to save a valid comparison, including incomplete outcomes. A mismatch still exits 1 without final margins. Invalid inputs exit 2. Publication always requires the independent contract. Add `--dispute=UUID` to a publication for an explicit local dispute and `--resolve=UUID` to close it. Disputes persist across subsequent imports. Cost differences alone do not open disputes. No external dispute synchronization was available.

B71 still needs one independently issued statement for an authorized account and UTC day, documented provenance and permission for local comparison, plus matching local call and contract evidence. Compare locally without exposing supplier data. Retain only an approved redacted result. Neither the synthetic rows above nor a statement's own expected_wholesale column supplies this evidence.

## Reproduction

Debian 13, PHP 8.4.27 with BCMath, disposable PostgreSQL 17 on loopback, Node 24.22.3 and Chromium 156. Verify the isolated testing database before running Pest.

```bash
set -euo pipefail
./vendor/bin/pest tests/Feature/{ScheduledRate,CallRating,SharedTariffAuthorization,BillingReconciliation,CrmBilling,InvoiceTax,OutboundAdmission}Test.php
./vendor/bin/pest tests/Feature/ProviderProfitTest.php tests/Unit/SupplierTariffsTest.php
npm run typecheck
npm run lint
node scripts/check-translations.js
npm run build
CX_PROFIT_BROWSER=1 QA_CHROMIUM_PATH=/usr/bin/chromium ./vendor/bin/pest tests/Feature/ProviderProfitTest.php --filter='ties independent'
(cd docs/engineering/update17 && python3 -m unittest -v test_acceptance test_cycles)
```

The previous 49 tests retained 1,756 assertions. Seven new Pest cases and one supplier unit test passed with 221 assertions. The browser rerun of one case passed with 77 assertions. Playwright loaded the production bundle using captured synthetic Laravel Inertia props with network requests intercepted locally. It checked Arabic RTL and English LTR for complete, incomplete and empty states, including the negative gateway margin. This exercised Chromium rendering separately from Laravel HTTP authorization. TypeScript, ESLint, all 1,691 translation keys and the build passed. Vite warned about bundle size and runtime image resolution. Four Python register and parser tests passed. Synthetic parser cycles do not represent calls.

## Source checks

[Push CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50580914257) · [Push secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50580914197) · [PR Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50580917740) · [PR secret scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50580917727). The draft tracks the separate evidence revision.

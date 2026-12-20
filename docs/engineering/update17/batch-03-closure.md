# Update 17 · Billing batch 03

[Source 48058a393ce10725cd2eede898120c88e9962002](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/48058a393ce10725cd2eede898120c88e9962002) follows [batch 02 evidence](batch-02-closure.md) on 14226889. The common ancestor with feature/cx-update-16 was 47eb5c3c. Prior package qualification stays tied to its original source.

| ID | Before → after | Evidence | Decision |
|---|---|---|---|
| B44 | PARTIAL → PARTIAL | [Balance checks](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/app/Services/Billing/BillingLedger.php), [PostgreSQL guard](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/database/migrations/2026_12_20_000002_guard_billing_ledger.php), [integrity tests](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/tests/Feature/LedgerIntegrityTest.php) | Direct SQL and Laravel writes were denied. The installation owner can still disable the guard. Deployment role separation remains open. |
| B61 | PARTIAL → VERIFIED | [Statement](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/app/Services/Billing/AccountStatement.php), [authorization](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/app/Http/Controllers/Billing/BillingAccountController.php), [React](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/resources/js/pages/Billing/Accounts/Statement.tsx), [period tests](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/tests/Feature/AccountStatementTest.php) | Period totals, actual hold events, bounded pages, tenant access and bilingual rendering passed. Unknown history is identified and incomplete positions are withheld. |

The register moved from 171 to 172 verified of 253, 81 open. Billing 45/86, core 119/152, outbound 8/15. All ordered IDs and eight historical fields were compared against 14226889. Only B44 and B61 changed. B71 still needs an independently authorized supplier statement. No changes to B45, Android, build counters, signing or release policy.

## Ledger integrity and limits

The initial test run produced eight failures and four passes. The old audit returned balanced for a deliberately imported intermediate 8.700000 instead of 8.800000, with the same correct 9.800000 total. It also missed an invalid opening, a sequence gap, an orphan reversal and a new unlinked charge. UPDATE, DELETE and TRUNCATE were accepted in the disposable transaction. All eight regressions now pass.

The audit walks an ordered joined query, checks the opening and every six-place running balance, validates original adjustment links and signed reversals, then checks for unlinked charges since opening. Pre-opening unlinked charges retain the legacy count. Without any ledger rows the status remains uninitialized. Posting still checks the indexed tail under the account lock. Existing uniqueness constraints cover sequences, operation IDs and reversal links. [Provider exceptions](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/tests/Feature/ProviderProfitTest.php#L206) use a transaction-local historical copy to preserve the invalid debit test. The protected ledger remains intact. Disposable worker fixtures [rebuild the schema](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/tests/RebuildTestDatabase.php) instead of truncating through foreign keys. The [admission fixture](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/scripts/qa-live-outbound-admission.php) retires posted accounts until environment teardown.

### PostgreSQL role probe

On a second disposable loopback database, a non-superuser database owner with no role or database creation privilege ran migrations and owned the table. A separate non-owner had read access, ledger INSERT and account balance/update timestamp writes. Neither role was changed outside the lab. Each statement below ran separately inside a rollback-only transaction via psql and Laravel DB::statement.

```sql
UPDATE billing_ledger_entries SET amount = 0;
DELETE FROM billing_ledger_entries;
TRUNCATE billing_ledger_entries CASCADE;
```

| Role | Direct SQL | Laravel | Trigger administration |
|---|---|---|---|
| Owner analogue | Three append-only errors | Three SQLSTATE 42501 errors | DISABLE TRIGGER allowed, immediately rolled back |
| Restricted analogue | Three permission errors | Three SQLSTATE 42501 errors | DISABLE TRIGGER denied |

The restricted role could still post adjustments and a linked reversal. Concurrent retries left a single reversal and one original invoice link. The [installer](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/installer/lib/app.sh#L458) assigns database ownership to the login used by the application. [Compose](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/compose.yaml#L196) uses DB_USERNAME for PostgreSQL initialization. An owner can alter the table. A bootstrap superuser is even more privileged. B44 requires a separately controlled migration owner, runtime roles without ownership, inherited DDL or superuser powers, and repetition of these checks against the supported deployment configurations. No production role was changed.

On upgrade, rollback and reapplication, ordered comparisons of the ledger, balance, invoices, invoice entry links and existing reservation fields were identical. The seeded reversal and invoice links both survived. A legacy hold with expiry in the past retained an unknown creation time. A rollback of the history migration drops the new historical copy. Preserve a database snapshot before rolling back any populated history.

## Account statements

[Account details](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/resources/js/pages/Billing/Accounts/Show.tsx) link to the read-only web route `/billing/accounts/{account}/statement`. Admin authorization and tenant scoping run in Laravel. Each selection and page covers one account and currency. The existing 20-row summary and mobile routes are unchanged. Posted movements use the tenant's local calendar converted to the configured storage zone, from first midnight inclusive to next midnight exclusive. The opening principal is counted once. Prior holds use recorded creation and release times, never expiry. [Admission](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/app/Services/PBX/OutboundAdmission.php) records creation and the [history trigger](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/database/migrations/2026_12_20_000003_record_billing_hold_history.php) captures release or cleanup. Periods predating capture and overlapping unknown starts do not claim complete coverage. Postpaid accounts show the current credit limit separately.

| Independently expected checkpoint · GBP | Ledger | Held | Available |
|---|---:|---:|---:|
| Opening | 10.000000 | 2.000000 | 8.000000 |
| Second hold | 10.000000 | 5.000000 | 5.000000 |
| Prior call released and debited | 8.800000 | 3.000000 | 5.800000 |
| Adjustment | 9.300000 | 3.000000 | 6.300000 |
| Reversal | 8.800000 | 3.000000 | 5.800000 |
| Closing | 9.800000 | 3.000000 | 6.800000 |

All checkpoints matched. Tests covered delayed rating and retries, release without debit, cleanup, a spanning hold, GBP and USD isolation, quiet periods and both 23- and 25-hour New York days. The two repeated 01:30 postings retained offsets -04:00 and -05:00. Forty-three tied entries returned in sequence across pages of 20, 20 and 3 with unchanged totals. A new posting invalidated an old page link and required reload. A [concurrent reader](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/tests/Feature/ConcurrentLedgerTest.php) waited on the writer and saw the committed 10.900000 balance. Read-only comparisons preserved charges, balances, holds, ledger and invoices.

## Reproduction and results

Debian 13, PHP 8.4.27 with BCMath, PostgreSQL 17.12 on loopback, Node 24.22.3, Chromium 156. Synthetic records only. Verify APP_ENV=testing, PostgreSQL on 127.0.0.1, a dedicated disposable nexvary_cx_test database, no DB_URL or DATABASE_URL, and an isolated CI worker before running. The concurrency suites rebuild that database. The lab explicitly enabled the repository's GITHUB_ACTIONS test gate after checking the target.

```bash
set -euo pipefail
export GITHUB_ACTIONS=true
./vendor/bin/pest tests/Feature/{LedgerIntegrity,AccountStatement,ConcurrentLedger}Test.php
./vendor/bin/pest tests/Feature/{ScheduledRate,CallRating,SharedTariffAuthorization,BillingReconciliation,CrmBilling,InvoiceTax,OutboundAdmission}Test.php
./vendor/bin/pest tests/Feature/{ProviderProfit,ConcurrentAdmission,FreeSwitchCdr}Test.php tests/Unit/SupplierTariffsTest.php
./vendor/bin/pest tests/Feature/{ConcurrentRecordingHold,ExtensionCommitFailure}Test.php
bash scripts/qa-live-outbound-admission.test.sh
npm run typecheck
npm run lint
node scripts/check-translations.js
npm run build
CX_STATEMENT_BROWSER=1 CX_PROFIT_BROWSER=1 QA_CHROMIUM_PATH=/usr/bin/chromium ./vendor/bin/pest tests/Feature/{AccountStatement,ProviderProfit}Test.php
(cd docs/engineering/update17 && python3 -m unittest -v test_acceptance test_cycles)
```

| Suite | Passed | Assertions |
|---|---:|---:|
| New integrity, statement and concurrency | 21 | 221 |
| Previous billing regression | 49 | 1,756 |
| Profit, admission race, CDR and tariff | 25 | 369 |
| Other committed fixture users | 3 | 25 |
| Total, zero skipped locally | 98 | 2,371 |

The browser rerun of 13 existing cases had 422 assertions and is excluded from the total. [Playwright](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/48058a393ce10725cd2eede898120c88e9962002/scripts/qa-account-statement.mjs) loaded the built application with synthetic Inertia responses captured by Laravel. Four statement states across Arabic RTL and English LTR verified negative signs, six decimals, currency and missing coverage. Six profit states also passed. Laravel authorization tests ran separately. All six prior financial references held, including the -20.0000% gateway loss, zero-sale undefined ratio and 59.5141% precision case. Dispute exclusion, missing cost and billing.view-costs remained covered. The shell fixture, TypeScript, ESLint, 1,720 translation keys, production build and four Python register/parser tests passed. Vite emitted bundle-size and runtime asset warnings. Parser examples are synthetic.

[Source push CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50588622904) · [Push scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50588622915) · [PR Docker](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50588625750) · [PR scan](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/50588625753). The [draft](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/14) tracks the separate documentation revision and job outcomes.

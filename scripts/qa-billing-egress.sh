#!/usr/bin/env bash
# Linux integration guard. Use a disposable PostgreSQL database via a Unix socket.
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ ${APP_ENV:-} != testing || ${DB_CONNECTION:-} != pgsql || ${DB_DATABASE:-} != *_test ||
      ${DB_HOST:-} != /* || -n ${DB_URL:-} || -n ${DATABASE_URL:-} || -f bootstrap/cache/config.php ]]; then
    echo "An uncached testing environment with a disposable *_test database on a local PostgreSQL socket is required." >&2
    exit 2
fi
umask 077
trace=$(mktemp)
trap 'rm -f "$trace"' EXIT
suite=(tests/Feature/{AccountStatement,BillingReconciliation,CallRating,CrmBilling,DestinationRating,FreeSwitchCdr,InvoiceReceipt,InvoiceTax,LedgerIntegrity,OutboundAdmission,ProviderProfit,ScheduledRate,SharedTariffAuthorization}Test.php)
# Observe socket metadata only. Include children and failed attempts, not request bodies.
strace -f -qq -o "$trace" -e trace=socket,connect php -d memory_limit=768M vendor/bin/pest --fail-on-skipped "${suite[@]}"
grep -q 'connect(.*AF_UNIX.*\.s\.PGSQL\.' "$trace" || { echo "Missing PostgreSQL trace control" >&2; exit 1; }
if grep -Eq 'socket\(AF_INET6?,|connect\(.*sa_family=AF_INET6?[,}]' "$trace"; then
    echo "Unexpected Internet socket or connection attempt during billing integration" >&2
    exit 1
fi
echo "PASS: ${#suite[@]} billing suites, PostgreSQL trace present, no IPv4/IPv6 sockets or connection attempts."

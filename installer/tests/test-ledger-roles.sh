#!/bin/bash
# Unprivileged, disposable local cluster. Never reuse caller connection settings.
set -euo pipefail
umask 077
[[ $EUID != 0 && -f vendor/autoload.php && ! -e bootstrap/cache/config.php ]]
unset PGHOSTADDR PGSERVICE PGOPTIONS PGDATABASE PGPASSWORD DATABASE_URL DB_URL
root=$(mktemp -d)
export PGHOST=$root PGPORT=55449 PGUSER=postgres PGDATABASE=postgres
export APP_ENV=testing APP_KEY="base64:$(openssl rand -base64 32)" APP_CONFIG_CACHE="$root/config.php"
export DB_HOST=127.0.0.1 DB_PORT=$PGPORT DB_DATABASE=nexvary_cx_clean_role_lab DB_CONNECTION=pgsql
export DB_USERNAME=$DB_DATABASE DB_PASSWORD=$(openssl rand -hex 32) CX_ROLE_LAB=$(openssl rand -hex 18)
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
initdb --auth-local=trust --auth-host=scram-sha-256 -D "$root/db" -U postgres >/dev/null
pg_ctl -D "$root/db" -o "-k $root -p $PGPORT -h 127.0.0.1 -c cx.lab=$CX_ROLE_LAB" -l "$root/log" start
trap 'pg_ctl -D "$root/db" -m fast stop && rm -rf -- "${root:?}"' EXIT
sql() { psql -XwqAt -v ON_ERROR_STOP=1 "$@"; }
[[ $(sql -c 'show data_directory') == "$root/db" ]]
printf "CREATE ROLE %s LOGIN PASSWORD '%s'; CREATE DATABASE %s OWNER %s;\n" \
    "$DB_USERNAME" "$DB_PASSWORD" "$DB_DATABASE" "$DB_USERNAME" | sql
export PGDATABASE=$DB_DATABASE
[[ $(PGPASSWORD="$DB_PASSWORD" sql -h "$DB_HOST" -U "$DB_USERNAME" -c 'show cx.lab') == "$CX_ROLE_LAB" ]]
policy() {
    sql -v database="$DB_DATABASE" -v runtime="$DB_USERNAME" -v mode=native -v phase="$1" \
        -v prepare="$2" -v compose=false -f installer/database/roles.sql >/dev/null
}
snapshot() {
    sql -c 'select * from billing_ledger_entries order by sequence; select * from billing_accounts order by id;
            select * from billing_invoice_entries order by billing_ledger_entry_id; select * from invoices order by id;' | sha256sum
}
export NX_MIGRATION_PASSWORD=$(openssl rand -hex 32)
# Old native owner, real migration set and retained data.
php artisan migrate --force --no-interaction >/dev/null
php installer/tests/ledger-seed.php
before=$(snapshot)
sql -c 'CREATE TABLE unrelated(id int)'
if policy prepare true 2>"$root/error"; then exit 1; fi
grep -q 'Unexpected relation' "$root/error"
[[ $(sql -c "select pg_get_userbyid(datdba) from pg_database where datname=current_database()") == "$DB_DATABASE" ]]
sql -c 'DROP TABLE unrelated'
sql -c "CREATE ROLE unexpected; GRANT unexpected TO $DB_DATABASE"
if policy prepare true 2>"$root/error"; then exit 1; fi
grep -q 'Review role' "$root/error"
sql -c "REVOKE unexpected FROM $DB_DATABASE"
policy prepare true
if PGPASSWORD="$DB_PASSWORD" sql -h "$DB_HOST" -U "$DB_USERNAME" -c 'SELECT 1' 2>"$root/error"; then exit 1; fi
grep -q 'not permitted to log in' "$root/error"
# Simulate interrupted deployment and retry, checking that only the fresh credential works.
old=$NX_MIGRATION_PASSWORD
NX_MIGRATION_PASSWORD=$(openssl rand -hex 32)
policy prepare true
if PGPASSWORD="$old" sql -h "$DB_HOST" -U "${DB_USERNAME}_migrate" -c 'SELECT 1' 2>"$root/error"; then exit 1; fi
grep -q 'password authentication failed' "$root/error"
php installer/database/session.php migrate <<<"$NX_MIGRATION_PASSWORD"
sql -c 'ALTER TABLE billing_ledger_entries DISABLE TRIGGER protect_billing_ledger'
if policy finish false 2>"$root/error"; then exit 1; fi
grep -q 'Ledger guard not verified' "$root/error"
[[ $(sql -c "select rolcanlogin from pg_roles where rolname='$DB_USERNAME'") == f ]]
sql -c 'ALTER TABLE billing_ledger_entries ENABLE ALWAYS TRIGGER protect_billing_ledger'
policy finish false
[[ $(snapshot) == "$before" ]]
[[ $(sql -c "select rolcanlogin from pg_roles where rolname='${DB_USERNAME}_migrate'") == f ]]
php artisan config:cache >/dev/null
! grep -Fq "$NX_MIGRATION_PASSWORD" "$APP_CONFIG_CACHE" || exit 1
unset NX_MIGRATION_PASSWORD old
php installer/database/session.php runtime
php installer/tests/ledger-denials.php
# Non-owner with DML permission reaches the statement trigger instead of failing at ACL checks.
sql -c "GRANT USAGE ON SCHEMA public TO unexpected; GRANT TRUNCATE ON billing_invoice_entries TO unexpected; GRANT SELECT,UPDATE,DELETE,TRUNCATE ON billing_ledger_entries TO unexpected"
for stmt in 'UPDATE billing_ledger_entries SET amount=0' 'DELETE FROM billing_ledger_entries' 'TRUNCATE billing_ledger_entries CASCADE'; do
    if sql -v VERBOSITY=verbose -c "BEGIN; SET ROLE unexpected; $stmt; ROLLBACK" 2>"$root/error"; then exit 1; fi
    grep -Eq '42501: +Billing ledger is append-only' "$root/error"
    [[ $(snapshot) == "$before" ]]
done
sql -c "BEGIN; SET ROLE ${DB_USERNAME}_owner; ALTER TABLE billing_ledger_entries DISABLE TRIGGER protect_billing_ledger; ROLLBACK"
php installer/database/session.php runtime
php installer/tests/ledger-seed.php
[[ $(sql -c 'select count(*) from billing_invoice_entries') == 2 ]]
[[ $(sql -c 'select count(*) from billing_accounts where balance=98.8') == 2 ]]
[[ $(sql -c 'select count(*) from billing_ledger_entries where reverses_id is not null') == 2 ]]
echo 'PASS retained ledger, guard, retry, authenticated service and financial posting'

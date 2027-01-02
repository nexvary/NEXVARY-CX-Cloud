#!/usr/bin/env bash
# Disposable CI service only. Backup first, then exercise recovery into separate databases.
set -euo pipefail
umask 077
[[ ${GITHUB_ACTIONS:-} == true && ${DB_HOST:-} == 127.0.0.1 && ${APP_ENV:-} == testing ]]
[[ ${PG_BOX:-} =~ ^[a-f0-9]{12,64}$ && $DB_DATABASE == cx18upgrade_test ]]
lab=$(mktemp -d)
trap 'rm -rf "$lab"' EXIT
pg() { docker exec -i "$PG_BOX" "$@"; }
sql() { pg psql -XAt -v ON_ERROR_STOP=1 -U "$DB_USERNAME" -d "$1" -c "$2"; }
backup() { pg pg_dump -Fc --no-owner -U "$DB_USERNAME" "$DB_DATABASE" > "$lab/$1"; }
recover() {
    pg createdb -U "$DB_USERNAME" "$2"
    pg pg_restore -e --no-owner -U "$DB_USERNAME" -d "$2" < "$lab/$1"
}
pg createdb -U "$DB_USERNAME" "$DB_DATABASE"
mkdir "$lab/old"
git archive fb3d3f8a5fc38534b624f48ac56bcae9adb9a920 database/migrations | tar -xf - -C "$lab/old"
php artisan migrate --force --realpath --path="$lab/old/database/migrations"
old=$(sql "$DB_DATABASE" 'SELECT count(*) FROM migrations')
((old > 0))
backup before
mkdir "$lab/rc1-source"
git archive fb0cc3dcf40239de88f5552aba06482396f53694 database/migrations | tar -xf - -C "$lab/rc1-source"
php artisan migrate --force --realpath --path="$lab/rc1-source/database/migrations"
rc1=$(sql "$DB_DATABASE" 'SELECT count(*) FROM migrations')
((rc1 > old))
backup rc1
mkdir "$lab/rc2-source"
git archive 391ff4eb713afaf8e81e75fe2eda58ef9112ddfa database/migrations | tar -xf - -C "$lab/rc2-source"
php artisan migrate --force --realpath --path="$lab/rc2-source/database/migrations"
rc2=$(sql "$DB_DATABASE" "SELECT count(*) FROM migrations")
((rc2 > rc1))
backup rc2
recover rc2 cx18rc2_test
[[ $(sql cx18rc2_test "SELECT count(*) FROM migrations") == "$rc2" ]]
mkdir "$lab/rc21-source"
git archive 36154214cb7b610a5ffb8a0115e711c67833d931 database/migrations | tar -xf - -C "$lab/rc21-source"
php artisan migrate --force --realpath --path="$lab/rc21-source/database/migrations"
rc21=$(sql "$DB_DATABASE" "SELECT count(*) FROM migrations")
((rc21 > rc2))
backup rc21
recover rc21 cx18rc21_test
[[ $(sql cx18rc21_test "SELECT count(*) FROM migrations") == "$rc21" ]]
[[ $(sql cx18rc21_test "SELECT to_regclass('public.invoice_credit_notes') IS NOT NULL") == t ]]
php artisan migrate --force
first=$(sql "$DB_DATABASE" 'SELECT count(DISTINCT migration) FROM migrations')
php artisan migrate --force
new=$(sql "$DB_DATABASE" 'SELECT count(*) FROM migrations')
((new > rc21 && new == first))
# Catch missing relation declarations before a Compose db-ready failure.
sql "$DB_DATABASE" "SELECT tablename FROM pg_tables WHERE schemaname='public'" > "$lab/relations"
python3 - "$lab/relations" <<'PYTHON'
from pathlib import Path
import re
import sys

roles = Path('installer/database/roles.sql').read_text()
policy = roles.split('allowed text[] := ARRAY[', 1)[1].split(']', 1)[0]
deployed = set(Path(sys.argv[1]).read_text().splitlines())
missing = deployed.difference(re.findall(r"'([a-z0-9_]+)'", policy))
if missing or 'fax_contacts' not in deployed:
    raise SystemExit(f'Unlisted public tables or missing fax directory: {sorted(missing)}')
PYTHON
[[ $(sql "$DB_DATABASE" "SELECT count(*) FROM information_schema.columns WHERE table_name='call_records' AND column_name='sip_failure'") == 1 ]]
sql "$DB_DATABASE" "INSERT INTO tariff_archives(id,rate_table_id,actor_id,currency,sha256,source_csv,imported_at)
VALUES(gen_random_uuid(),gen_random_uuid(),gen_random_uuid(),'GBP',encode(sha256('fixture'::bytea),'hex'),'fixture',now())"
backup after
recover rc1 cx18rc1_test
[[ $(sql cx18rc1_test 'SELECT count(*) FROM migrations') == "$rc1" ]]
php artisan migrate:rollback --force --step="$((new - rc1))"
[[ $(sql "$DB_DATABASE" 'SELECT count(*) FROM migrations') == "$rc1" ]]
if php artisan migrate:rollback --force --step=1 >"$lab/blocked" 2>&1; then exit 1; fi
grep -Fq 'Preserve tariff archives before rollback' "$lab/blocked"
recover before cx17rollback_test
[[ $(sql cx17rollback_test 'SELECT count(*) FROM migrations') == "$old" ]]
[[ $(sql cx17rollback_test "SELECT to_regclass('public.tariff_archives') IS NULL") == t ]]
recover after cx18recover_test
query="SELECT id || ':' || sha256 FROM tariff_archives WHERE sha256 = encode(sha256(convert_to(source_csv,'UTF8')),'hex')"
expected=$(sql "$DB_DATABASE" "$query")
[[ -n "$expected" && $(sql cx18recover_test "$query") == "$expected" ]]
[[ $(sql cx18recover_test 'SELECT count(*) FROM migrations') == "$new" ]]
[[ $(sql cx18recover_test "SELECT count(*) FROM information_schema.columns WHERE table_name='billing_ledger_entries' AND column_name='refund_of'") == 1 ]]
[[ $(sql cx18recover_test "SELECT to_regclass('public.invoice_credit_notes') IS NOT NULL") == t ]]
[[ $(sql cx18recover_test "SELECT to_regclass('public.fax_contacts') IS NOT NULL") == t ]]
echo "Verified schema upgrade $old -> $rc1 -> $rc2 -> $rc21 -> $new, repeat migration, blocked destructive rollback and five independent restores."

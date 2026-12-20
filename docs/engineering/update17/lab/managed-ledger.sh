#!/bin/bash
# Disposable PostgreSQL 16 container with --network none. No host database mounts.
set -euo pipefail
[[ $EUID == 0 && -e /.dockerenv && $(hostname) == cx-managed-lab ]]
[[ ! -e /etc/nexvary && ! -e /var/www/nexvary-cx && ! -e /srv/nexvary-cx-managed && ! -e /var/lib/postgresql/data/PG_VERSION ]]
[[ $(ls /sys/class/net) == lo && $1 =~ ^(fresh|upgrade)$ ]]
unset PGHOST PGHOSTADDR PGPORT PGUSER PGDATABASE PGSERVICE PGPASSWORD PGOPTIONS
app=/srv/nexvary-cx-managed
db=nexvary_cx_clean_rehearsal
svc=nexvary-cx-managed
case ${2:-managed} in
    managed) ;;
    native) app=/var/www/nexvary-cx; svc=nexvary ;;
    *) exit 64 ;;
esac
socket=/run/nexvary-cx-managed/fpm.sock
fpm=$(command -v php-fpm || command -v php-fpm8.4)
cat /etc/debian_version
php -r 'echo PHP_VERSION,PHP_EOL;'
mkdir -p "$app" /etc/nexvary /run/nexvary-cx-managed /srv/previous
useradd -r -U -M -s /usr/sbin/nologin "$svc"
runuser -u postgres -- initdb -D /var/lib/postgresql/data -U postgres --auth-local=peer --auth-host=scram-sha-256 >/dev/null
pgctl(){ runuser -u postgres -- pg_ctl -D /var/lib/postgresql/data -o '-h 127.0.0.1' -l /var/lib/postgresql/data/log "$@"; }
pgctl start
[[ $(runuser -u postgres -- psql -XAtd postgres -c 'show data_directory') == /var/lib/postgresql/data ]]
sql(){ runuser -u postgres -- psql -XwAtq -v ON_ERROR_STOP=1 -d "$db" "$@"; }
pw=$(openssl rand -hex 32)
printf "CREATE ROLE %s LOGIN PASSWORD '%s'; CREATE DATABASE %s OWNER %s;\n" "$db" "$pw" "$db" "$db" | runuser -u postgres -- psql -Xq -v ON_ERROR_STOP=1 -d postgres
[[ $(sql -c 'select current_database(),current_user') == "$db|postgres" ]]
cd "$app"
tar -xf /fixtures/b34fe45.tar
tar -C /srv/previous -xf /fixtures/dcb5968.tar
cmp composer.lock /srv/previous/composer.lock
cp -a /dependencies vendor
cat >.env <<EOF
APP_ENV=testing
APP_KEY=base64:$(openssl rand -base64 32)
CACHE_STORE=array
QUEUE_CONNECTION=sync
SESSION_DRIVER=array
DB_HOST="127.0.0.1"
DB_PORT=5432
DB_CONNECTION=pgsql
DB_DATABASE="$db"
DB_USERNAME="$db"
DB_PASSWORD="$pw"
EOF
cat >cx-fpm.conf <<EOF
[global]
daemonize = no
error_log = /tmp/cx-fpm.log
[cx]
user = $svc
group = $svc
listen = $socket
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 8
clear_env = yes
EOF
cat >identity.php <<'PHP'
<?php
if (PHP_SAPI !== 'fpm-fcgi' || gethostname() !== 'cx-managed-lab') exit(1);
foreach (['DB_USERNAME'=>'nexvary_cx_clean_rehearsal','DB_DATABASE'=>'nexvary_cx_clean_rehearsal',
          'DB_HOST'=>'127.0.0.1','DB_PORT'=>'5432'] as $key=>$value) putenv("$key=$value");
$argv=['session.php','runtime'];
require 'installer/database/session.php';
if (!$app->configurationIsCached()) exit(2);
foreach (['UPDATE billing_ledger_entries SET amount=0','DELETE FROM billing_ledger_entries',
          'TRUNCATE billing_ledger_entries CASCADE',
          'ALTER TABLE billing_ledger_entries DISABLE TRIGGER protect_billing_ledger',
          'DROP TRIGGER protect_billing_ledger ON billing_ledger_entries',
          'ALTER FUNCTION reject_billing_ledger_change() RENAME TO changed',
          'ALTER TABLE billing_ledger_entries OWNER TO nexvary_cx_clean_rehearsal_owner',
          'SET ROLE nexvary_cx_clean_rehearsal_owner','SET ROLE nexvary_cx_clean_rehearsal_migrate'] as $sql) {
    DB::beginTransaction();
    try { DB::unprepared($sql); exit(3); }
    catch (PDOException $e) {
        if (($e->errorInfo[0]??'')!=='42501' || str_contains($e->getMessage(),'ledger is append-only')) exit(4);
    } finally { DB::rollBack(); }
}
echo "PASS cached FPM 9 privilege denials\n";
PHP
cat >observer.php <<'PHP'
<?php
register_shutdown_function(static function () {
    $app = Illuminate\Container\Container::getInstance();
    if (!$app->configurationIsCached()) exit(11);
    $row = $app['db']->selectOne('select session_user as login, current_user as effective, current_database() as db');
    if ($row->login !== $row->effective || $row->db !== $row->login) exit(12);
    echo 'PASS cached '.$_SERVER['argv'][1].' '.$row->login.PHP_EOL;
});
PHP
permissions(){
    mkdir -p bootstrap/cache storage/{logs,framework/sessions,framework/views,framework/cache/data}
    chown -R root:$svc .
    chmod -R g+rX,g-w,o-rwx .
    chown -R $svc:$svc bootstrap/cache storage
}
permissions
snap(){ sql -c 'select jsonb_strip_nulls(to_jsonb(e)) from billing_ledger_entries e order by sequence;
select id,balance from billing_accounts order by id; select * from billing_invoice_entries order by billing_ledger_entry_id;
select * from invoices order by id;select * from call_charges order by id' | sha256sum; }
seed(){
    runuser -u "$svc" -- php < /lab/managed-seed.php
    [[ $(sql -c 'select count(*) from billing_invoice_entries') == 1 ]]
    [[ $(sql -c 'select balance from billing_accounts') == 98.800000 ]]
}
if [[ $1 == upgrade ]]; then
    (cd /srv/previous; cp -a "$app"/{vendor,.env} .; permissions
     runuser -u "$svc" -- php artisan migrate --force >/dev/null
     seed)
    before=$(snap)
    changes=$(python3 - <<'PY'
import runpy
from pathlib import Path
files=runpy.run_path('installer/managed-update.py')['migration_plan'](Path('/srv/previous'),Path.cwd())
assert len(files)==7
for file in files:
    print('--path=database/migrations/'+str(file))
PY
)
    mapfile -t paths <<<"$changes"
    if bash installer/database/native.sh php migrate --path=unreviewed; then exit 1; else test "$?" = 69; fi
    [[ $(sql -c "select rolcanlogin from pg_roles where rolname='$db'") == f ]]
    echo 'PASS interrupted, login disabled'
    bash installer/database/native.sh php migrate "${paths[@]}"
    [[ $(snap) == "$before" ]]
else
    bash installer/database/native.sh php migrate
    seed
    before=$(snap)
fi
runuser -u "$svc" -- php artisan config:cache
probe(){
    "$fpm" --nodaemonize --fpm-config "$app/cx-fpm.conf" &
    master=$!
    for i in {1..50}; do [[ -S $socket ]] && break; sleep .1; done
    result=$(SCRIPT_FILENAME="$app/identity.php" REQUEST_METHOD=GET cgi-fcgi -bind -connect "$socket")
    grep -F 'PASS cached FPM 9 privilege denials' <<<"$result"
    grep -F '"guard":"A"' <<<"$result"
    kill -QUIT "$master"
    wait "$master"
    runuser -u "$svc" -- php -d "auto_prepend_file=$app/observer.php" artisan queue:work database --once --sleep=0 |
        grep -Fx "PASS cached queue:work $db"
    runuser -u "$svc" -- php -d "auto_prepend_file=$app/observer.php" artisan schedule:run --no-interaction |
        grep -Fx "PASS cached schedule:run $db"
    [[ $(snap) == "$before" ]]
}
for phase in first restarted recovered; do
    probe
    if [[ $phase == first ]]; then pgctl restart; fi
    if [[ $phase == restarted ]]; then bash installer/database/native.sh php status; fi
done
umask 077
dir=/etc/nexvary/owner-restore
mkdir "$dir"
openssl req -x509 -newkey rsa:2048 -nodes -subj /CN=lab.invalid -days 1 -keyout "$dir/recovery.key" -out /etc/nexvary/backup-recipient.pem 2>/dev/null
runuser -u postgres -- pg_dump -Fc "$db" | openssl cms -encrypt -binary -outform DER -aes256 -out "$dir/database.dump.p7m" /etc/nexvary/backup-recipient.pem
restored=$(python3 - <<'PY'
import runpy
managed=runpy.run_path('installer/managed-update.py')
ops=runpy.run_path('installer/managed-operations.py')
print(ops['restore_snapshot'](managed,'nexvary_cx_clean_rehearsal'))
PY
)
[[ $restored =~ ^nexvary_cx_restore_[0-9a-f]{16}$ ]]
test "$(sql -c "select d.datallowconn,r.rolcanlogin,r.rolpassword is null from pg_database d join pg_authid r on d.datdba=r.oid where d.datname='$restored'")" = 'f|f|t'
test "$before" = "$(snap)"
echo 'PASS verification copy quarantined, service snapshot unchanged'

# A second restore from the verified ciphertext exercises a service recovery.
# No changes to the source or to the quarantined verification target.
source_db=$db
db=nexvary_cx_clean_recovered
pw=$(openssl rand -hex 32)
printf "CREATE ROLE %s NOLOGIN PASSWORD '%s'; CREATE DATABASE %s OWNER %s TEMPLATE template0; REVOKE CONNECT ON DATABASE %s FROM PUBLIC;\n" \
    "$db" "$pw" "$db" "$db" "$db" | runuser -u postgres -- psql -Xq -v ON_ERROR_STOP=1 -d postgres
[[ $(sql -c 'select current_database(),current_user') == "$db|postgres" ]]
openssl cms -decrypt -binary -inform DER -in "$dir/database.dump.p7m" \
    -recip /etc/nexvary/backup-recipient.pem -inkey "$dir/recovery.key" |
    runuser -u postgres -- pg_restore --role="$db" --no-owner --no-privileges --single-transaction --exit-on-error -d "$db"
[[ $(snap) == "$before" ]]
[[ $(sql -c "select rolcanlogin from pg_roles where rolname='$db'") == f ]]
# FPM is stopped. Move the old configuration and cache into private custody.
mv .env "$dir/source.env"
mv bootstrap/cache/config.php "$dir/source-cache.php"
sed -e "s/$source_db/$db/g" -e '/^DB_PASSWORD=/d' "$dir/source.env" >.env
printf 'DB_PASSWORD="%s"\n' "$pw" >>.env
chown root:$svc .env
chmod 640 .env
sed -i "s/$source_db/$db/g" identity.php
bash installer/database/native.sh php status
runuser -u "$svc" -- php artisan config:cache
bash installer/database/native.sh php runtime
probe
db=$source_db
[[ $(snap) == "$before" ]]
echo 'PASS independent service recovery, protected writes and retained source'

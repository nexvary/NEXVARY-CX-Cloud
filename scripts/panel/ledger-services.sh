#!/bin/bash
# Post-reboot check on the disposable VM only. Observe existing Laravel processes
# at shutdown without replacing their connection, application code or config cache.
set -euo pipefail
[[ $EUID == 0 && $(hostname) == cx-isolated ]]
cmp /etc/nexvary/installed_revision /root/lab/panel/target
cd /var/www/nexvary-cx
test -s bootstrap/cache/config.php
bash installer/database/native.sh php8.3 runtime
root=$(mktemp -d /run/cx-identity.XXXXXXXX)
chmod 755 "$root"
# Keep the observer root-owned. The worker has ProtectSystem=strict and
# ReadWritePaths limited to application storage, including at shutdown.
results=$(mktemp -d "$PWD/storage/cx-lab.XXXXXXXX")
chown nexvary:nexvary "$results"
ln -s "$results" "$root/results"
cli=/etc/php/8.3/cli/conf.d/99-cx-lab.ini
fpm=/etc/php/8.3/fpm/conf.d/99-cx-lab.ini
[[ ! -e $cli && ! -e $fpm ]]
cleanup() {
    rm -f "$cli" "$fpm"
    systemctl restart php8.3-fpm nexvary-queue
    rm -rf -- "${root:?}" "${results:?}"
}
trap cleanup EXIT
cat >"$root/probe.php" <<'PHP'
<?php
register_shutdown_function(static function () {
    if (!class_exists(Illuminate\Container\Container::class, false)) {
        return;
    }
    $service = PHP_SAPI === 'fpm-fcgi' ? 'web' : ($_SERVER['argv'][1] ?? '');
    if (!in_array($service, ['web', 'queue:work', 'schedule:run'], true)) {
        return;
    }
    $app = Illuminate\Container\Container::getInstance();
    if (!$app->bound('db') || !$app->configurationIsCached()) {
        return;
    }
    $row = $app['db']->selectOne(<<<'SQL'
        SELECT session_user AS login, current_user AS effective, current_database() AS db,
               pg_get_userbyid(d.datdba) AS db_owner, pg_get_userbyid(n.nspowner) AS schema_owner,
               pg_get_userbyid(c.relowner) AS table_owner, pg_get_userbyid(p.proowner) AS function_owner
        FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_proc p ON p.oid=t.tgfoid
        JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_database d ON d.datname=current_database()
        WHERE c.oid='public.billing_ledger_entries'::regclass AND p.oid='public.reject_billing_ledger_change()'::regprocedure
          AND t.tgname='protect_billing_ledger' AND t.tgenabled='A' AND t.tgtype=58
        SQL);
    if ($row && [$row->login, $row->effective, $row->db] === array_fill(0, 3, 'nexvary_cx')
        && [$row->db_owner, $row->schema_owner, $row->table_owner, $row->function_owner]
            === array_fill(0, 4, 'nexvary_cx_owner')) {
        file_put_contents(__DIR__.'/results/'.$service, 'nexvary_cx');
    }
});
PHP
chmod 644 "$root/probe.php"
printf 'auto_prepend_file=%s/probe.php\n' "$root" >"$cli"
cp "$cli" "$fpm"
chmod 644 "$cli" "$fpm"
systemctl restart php8.3-fpm nexvary-queue
curl --disable --noproxy '*' --retry 4 --retry-all-errors -fsS --max-time 10 \
    --resolve pbx.nexvary.test:443:127.0.0.1 https://pbx.nexvary.test/api/health >/dev/null
systemctl start nexvary-scheduler.service
sleep 5
systemctl stop nexvary-queue
for service in web queue:work schedule:run; do
    [[ $(<"$root/results/$service") == nexvary_cx ]]
    echo "PASS cached $service session_user=current_user=nexvary_cx owners=nexvary_cx_owner guard=A"
done
cleanup
trap - EXIT
systemctl is-active --quiet php8.3-fpm nexvary-queue nexvary-scheduler.timer
bash installer/database/native.sh php8.3 runtime

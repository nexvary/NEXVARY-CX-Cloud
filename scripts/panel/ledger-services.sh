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
install -d -o nexvary -g nexvary -m 700 "$root/results"
cli=/etc/php/8.3/cli/conf.d/99-cx-lab.ini
fpm=/etc/php/8.3/fpm/conf.d/99-cx-lab.ini
[[ ! -e $cli && ! -e $fpm ]]
cleanup() {
    rm -f "$cli" "$fpm"
    systemctl restart php8.3-fpm nexvary-queue
    rm -rf -- "${root:?}"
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
    $row = $app['db']->selectOne('select session_user as login, current_user as role, current_database() as db');
    if ([$row->login, $row->role, $row->db] === array_fill(0, 3, 'nexvary_cx')) {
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
    echo "PASS cached $service session_user=current_user=nexvary_cx"
done
cleanup
trap - EXIT
systemctl is-active --quiet php8.3-fpm nexvary-queue nexvary-scheduler.timer
bash installer/database/native.sh php8.3 runtime

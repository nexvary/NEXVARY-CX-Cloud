#!/bin/bash
# Disposable CI guest only. Use the installed runtime and the earlier application source.
set -euo pipefail
cd /root/lab
[[ $EUID == 0 && $(hostname) == cx-isolated && $PWD == /root/lab ]]
source installer/lib/ui.sh
source installer/lib/app.sh
[[ $(< /etc/nexvary/installed_revision) == de17469bf7dab753712659b4403d9498e8eb4f95 ]]
systemctl stop nexvary-queue nexvary-scheduler.timer php8.3-fpm
stage=$(mktemp -d /var/www/.lab-XXXXXXXX)
tar -xzf panel/source.tar.gz -C "$stage"
app=$NX_APP_DIR
cmp "$app/composer.lock" "$stage/composer.lock"
diff -qr "$app/database/migrations" "$stage/database/migrations"
mv "$app/vendor" "$app/storage" "$app/.env" "$stage/"
if [[ -L $app/public/storage ]]; then mv "$app/public/storage" "$stage/public/"; fi
nx_set_permissions "$stage"
mv "$app" /root/lab/host-baseline
mv "$stage" "$app"
NX_DEPLOYED_COMMIT=$(<panel/from)
nx_record_installed_sha
(cd "$app"; for job in package:discover config:cache route:cache view:cache; do
  runuser -u nexvary -- php8.3 artisan "$job" --no-interaction >/dev/null
done)
systemctl start php8.3-fpm nexvary-queue nexvary-scheduler.timer
echo "Staged source application $NX_DEPLOYED_COMMIT on disposable packaged Debian host"

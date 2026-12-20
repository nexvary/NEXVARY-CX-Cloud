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
if [[ -f panel/previous-sequence ]]; then
  # The verified sequence 11 archive includes its own audited vendor tree (Predis 3.8.1).
  echo "b7ef805423a17300b64fa40592a705150be9399e96794ad6975221f1d7799fe5  $app/composer.lock" | sha256sum -c -
  lock=d9a0e6d84e3943688ebd4164be6cbb1e4269ea73d43bb14cd18c3828c9256cfd
  if [[ $(<panel/from) == 64ac074c291dcb09fb4428586deef76777258f90 || $(<panel/from) == 4305eace44272e1d033269950646edaa72a7fd45 || $(<panel/from) == 5b641bced8551da07bb76abcb4d1468a9de0adbc || $(<panel/from) == 5ff84c8732b20c3f276549b11894d2800f8250b9 || $(<panel/from) == 45ae1028a0de9f0b416a55a5d7ec2e1030b03e93 || $(<panel/from) == 1fe815c9d093be730f9ccfcd4ae8890967e5acca || $(<panel/from) == bcfccb4df5b82aed958a974a881816fd95054635 || $(<panel/from) == dcb5968a79625ed8f7bdc2311749291ad8997fb6 ]]; then
    lock=634ba7276d708cbd7fa5cc5d1bfcb8f73a5bd0b86adf6c33f3d6c933555ce287
  fi
  echo "$lock  $stage/composer.lock" | sha256sum -c -
  [[ $(head -n1 "$stage/.nexvary-php-audit") == "$lock" ]]
  [[ $(<"$stage/.nexvary-version") == "$(<panel/from)" && -s $stage/vendor/autoload.php ]]
  for file in "$app"/database/migrations/*.php; do cmp "$file" "$stage/database/migrations/${file##*/}"; done
  echo development > "$stage/.nexvary-channel"
else
  cmp "$app/composer.lock" "$stage/composer.lock"
  diff -qr "$app/database/migrations" "$stage/database/migrations"
  mv "$app/vendor" "$stage/"
fi
mv "$app/storage" "$app/.env" "$stage/"
if [[ -L $app/public/storage ]]; then mv "$app/public/storage" "$stage/public/"; fi
nx_set_permissions "$stage"
mv "$app" /root/lab/host-baseline
mv "$stage" "$app"
NX_DEPLOYED_COMMIT=$(<panel/from)
nx_record_installed_sha
(cd "$app"
runuser -u nexvary -- php8.3 artisan package:discover --no-interaction >/dev/null
if [[ -f /root/lab/panel/previous-sequence ]]; then
  runuser -u nexvary -- php8.3 artisan migrate --force --no-interaction >/dev/null
fi
for job in config:cache route:cache view:cache; do
  runuser -u nexvary -- php8.3 artisan "$job" --no-interaction >/dev/null
done)
systemctl start php8.3-fpm nexvary-queue nexvary-scheduler.timer
echo "Staged source application $NX_DEPLOYED_COMMIT on disposable packaged Debian host"

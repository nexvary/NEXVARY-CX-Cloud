#!/bin/bash
# Signed, prebuilt application-only payload. Called by UPDATE-NEXVARY.sh.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
[[ $EUID == 0 && $# == 2 && "$1" =~ ^[0-9a-f]{40}$ && "$2" =~ ^[0-9a-f]{40}$ && "$1" != "$2" ]]
base=$(cd -- "$(dirname -- "$0")" && pwd -P)
source "$base/installer/lib/ui.sh"
source "$base/installer/lib/app.sh"
source "$base/installer/lib/operations.sh"
source "$base/installer/lib/panel-fax.sh"
fax_site=/etc/nginx/conf.d/nexvary-cx.conf
fax_pool=/etc/php/8.3/fpm/pool.d/nexvary-cx.conf
fax_request=/etc/nexvary/panel-fax-target
exec 9>>/run/nexvary/install.lock
flock -n 9
nx_op_probe /
[[ "$NX_OP_LAYOUT" == native && "$NX_OP_SCHEME" == https && "$NX_OP_REVISION" == "$1" ]]
[[ $(<"$base/installer/RELEASE") == "$2" && $(<"$base/app/.nexvary-version") == "$2" ]]
app=$NX_APP_DIR
[[ ! -L /var/www && $(stat -c '%u' /var/www) == 0 && $(stat -c '%u' "$app") == 0 ]]
[[ -d "$app/storage" && ! -L "$app/storage" && ! -e "$app/storage/framework/down" ]]
[[ -f "$app/.env" && ! -L "$app/.env" && $(stat -c %u "$app/.env") == 0 ]]
[[ ! -e "$base/app/.env" && ! -L "$base/app/.env" && ! -e "$base/app/storage" ]]
[[ ! -e /etc/nexvary/panel-pending ]]
nx_op_verify ''
switch_pid=$(systemctl show --property MainPID --value freeswitch.service)
[[ $switch_pid =~ ^[1-9][0-9]*$ ]]
# Admit unchanged migration history and reviewed additive migrations.
# Never automatically reverse a migration or overwrite database contents.
old="$app/database/migrations"
new="$base/app/database/migrations"
for file in "$old"/*.php; do cmp -s "$file" "$new/${file##*/}"; done
for file in "$new"/*.php; do
  if [[ ${file##*/} == 2026_12_12_230000_add_sms_sender_id.php ]]; then
    echo "b3c3210b570fcafaa66e8137f146af876aece40e5e14235798dccc8268bcab44  $file" | sha256sum --check --strict --quiet
    continue
  fi
  [[ -f "$old/${file##*/}" || ${file##*/} == 2026_12_12_180000_create_mfa_devices.php ||
     ${file##*/} == 2026_12_12_210000_add_fax_destination.php ||
     ${file##*/} == 2026_12_12_220000_add_fax_mail_options.php ]]
done
stage=$(mktemp -d /var/www/.nexvary-panel.XXXXXXXX)
trap 'rm -rf -- "${stage:?}"' EXIT
next="$stage/next"
cp -a "$base/app" "$next"
install -m 0640 -o root -g nexvary "$app/.env" "$next/.env"
channel=/etc/nexvary/panel-channel
if [[ -e "$channel" || -L "$channel" ]]; then
  [[ -f "$channel" && ! -L "$channel" && $(stat -c %u:%a "$channel") == 0:644 ]]
  [[ $(<"$channel") =~ ^(stable|development|beta|enterprise)$ ]]
  # Copy just this public preference, without granting FPM access to /etc/nexvary.
  install -m 0640 -o root -g nexvary "$channel" "$next/.nexvary-channel"
fi
if [[ -e "$fax_request" || -L "$fax_request" ]]; then
  [[ -f "$fax_request" && ! -L "$fax_request" && $(stat -c '%u:%a:%h' "$fax_request") == 0:600:1 &&
     $(<"$fax_request") == "$2" ]]
  nx_panel_fax_prepare "$stage"
fi
if [[ -L "$app/public/storage" ]]; then cp -a "$app/public/storage" "$next/public/storage"; fi
nx_set_permissions "$next"
mv -T "$next/storage" "$stage/unused"
artisan() (cd "$app"; runuser -u nexvary -- php8.3 artisan "$@" --no-interaction >/dev/null 2>&1)
restore() {
  trap - EXIT
  set -e
  if [[ -d "$stage/previous" ]]; then
    systemctl stop nexvary-queue nexvary-scheduler.timer
    if [[ -d "$app/storage" ]]; then mv -T "$app/storage" "$stage/previous/storage"; fi
    if [[ -d "$next/storage" ]]; then mv -T "$next/storage" "$stage/previous/storage"; fi
    if [[ -d "$app" ]]; then mv -T "$app" "$stage/failed"; fi
    mv -T "$stage/previous" "$app"
  fi
  if [[ -e "$stage/revert-limits" ]]; then nx_panel_fax_switch "$stage" before; fi
  systemctl reload php8.3-fpm
  artisan up
  systemctl start nexvary-queue nexvary-scheduler.timer
  nx_op_verify ''
  unlink /etc/nexvary/panel-pending
  exit 1
}
# Leave a durable location for manual recovery on power loss or failed restore.
printf '%s\n' "$stage" > /etc/nexvary/panel-pending
trap restore EXIT
artisan down --retry=15
systemctl stop nexvary-scheduler.timer nexvary-queue
for _ in {1..60}; do
  if ! systemctl is-active --quiet nexvary-scheduler.service; then break; fi
  sleep 1
done
if systemctl is-active --quiet nexvary-scheduler.service; then exit 1; fi
mv -T "$app" "$stage/previous"
mv -T "$stage/previous/storage" "$next/storage"
mv -T "$next" "$app"
artisan migrate --force
artisan config:cache
artisan route:cache
artisan view:cache
if [[ -e "$stage/site.after" ]]; then nx_panel_fax_switch "$stage" after; fi
systemctl reload php8.3-fpm
artisan up
systemctl start nexvary-queue nexvary-scheduler.timer
nx_op_verify ''
[[ $(systemctl show --property MainPID --value freeswitch.service) == "$switch_pid" ]]
NX_DEPLOYED_COMMIT=$2
nx_record_installed_sha
trap - EXIT
if [[ -e "$stage/site.after" ]]; then unlink "$fax_request"; fi
unlink /etc/nexvary/panel-pending
# The previous code is no longer needed. The live storage directory has moved.
rm -rf -- "${stage:?}"

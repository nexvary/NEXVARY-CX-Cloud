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
# Only fixed stage and reason codes enter the diagnostic stream.
phase=preflight
reason=precondition_failed
trap 'printf "panel_failure stage=%s reason=%s\n" "$phase" "$reason" >&2' ERR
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
reason=source_health_failed
nx_op_verify ''
reason=switch_pid_invalid
switch_pid=$(systemctl show --property MainPID --value freeswitch.service)
[[ $switch_pid =~ ^[1-9][0-9]*$ ]]
# Admit unchanged migration history and reviewed additive migrations.
# Never automatically reverse a migration or overwrite database contents.
phase=admission
reason=history_changed
old="$app/database/migrations"
new="$base/app/database/migrations"
[[ -d "$old" && ! -L "$old" && -d "$new" && ! -L "$new" ]]
for file in "$old"/*.php; do
  [[ -f "$file" && ! -L "$file" ]]
  cmp -s "$file" "$new/${file##*/}"
done
reason=unreviewed_migration
declare -A reviewed=(
  [2026_12_20_000001_create_provider_reconciliations.php]=95723bea7af16f4be45abf09e36873a4ce38e19bf7694c64e39acaf9eb319351
  [2026_12_20_000002_guard_billing_ledger.php]=469c0e2ba395a36240b80fa87335cbb56116116ac73db4e9f5006230386bed93
  [2026_12_20_000003_record_billing_hold_history.php]=16a2fcb636ad3d417cef6b193a885cf1a96b77fda6a47be4c3712d868eeb2a80
  [2026_12_19_000003_create_voicemail_folders.php]=d00dfff7fd456d3d9f2e192ae0dbf9c0663789085c7f822911899ae79beed2c0
  [2026_12_19_000001_add_monthly_billing_limit.php]=61b8b9c19d54ca7c8e9a9aaf4e2b3f5abfd8310f1365b59eb15e1ffa98d7df43
  [2026_12_19_000002_link_billing_reversals.php]=0b66fee75163cd03190b6d293f44559dd36b762d6258410ebc546079f3cf9b02
  [2026_12_18_220000_bind_outbound_reservation_retries.php]=74cdb31cf7c3a21ab87ac94d4d2ad3d085287e07a6528fa6560920242ace385d
  [2026_12_18_050000_seal_recordings.php]=43fa56979fc0dbce9da791551c0b4156a20b5610c0f7f6af3668568a9bcab16d
  [2026_12_18_000002_media_controls.php]=d691f061adf53e4fadc87ff8201d500eba3b7044bccbb3cbc4a72a34c69ac417
  [2026_12_18_000001_contact_center.php]=737f68c295a7d1abffecb2bbd40acdb523247575a50ecceff6b37fbd0d0fc4c7
  [2026_12_15_200000_scope_phone_cdr.php]=82a29cc0353a499260e3b11cf738888933a98594b7e7fb9f743edfac437d7855
  [2026_12_15_030000_add_fax_source_digest.php]=66ff7a7a1cb26d4a85efb4e1587d419c5d5b18e215ce829ab182366a13fbd11d
  [2026_12_15_050000_schedule_billing_rate_versions.php]=150160d1d2975808a3a177d87374f8e6583d6a41dcaf990a8b0571cba8f1a858
  [2026_12_15_000001_queue_wrap_up.php]=17ec15ee23ac56785d44d57113333c7b859332970800a775b3b469cbee68ba0e
  [2026_12_14_160000_create_recording_controls.php]=79d31fe06421af6728c4bbbde972c4874f1a3032c58ea523ae2fde779e99cf67
  [2026_12_12_180000_create_mfa_devices.php]=88c1b879032843a232c84977bca5961014f2642992fd590f0ee0763e4f4792ce
  [2026_12_12_210000_add_fax_destination.php]=0fa5b11c7f2930ffc9f568261fe3d910077459fe26e32ce9944194a29962f6e1
  [2026_12_12_220000_add_fax_mail_options.php]=dc4bee70dfeadb037f3895222ecc339019c98e10709d0dba468b44c9418ec704
  [2026_12_12_230000_add_sms_sender_id.php]=b3c3210b570fcafaa66e8137f146af876aece40e5e14235798dccc8268bcab44
  [2026_12_13_060000_create_phone_messages.php]=e4e69fe89c6cce18b66754a9bce5635a4993dc8a2e79b1faae771ee848e4c013
  [2026_12_13_070000_bind_phone_message_participants.php]=aa014634d3acec228a69391b6fe528889011e87c2b898fae1513735328e33cda
)
for file in "$new"/*.php; do
  name=${file##*/}
  [[ -f "$file" && ! -L "$file" && "$name" =~ ^[a-zA-Z0-9_]+\.php$ ]]
  [[ -f "$old/$name" || -n ${reviewed[$name]:-} ]]
done
reason=digest_mismatch
for name in "${!reviewed[@]}"; do
  printf '%s  %s\n' "${reviewed[$name]}" "$new/$name" | sha256sum --check --strict --quiet
done
phase=staging
reason=staging_failed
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
  phase=rollback
  reason=restore_failed
  set -e
  if [[ -d "$stage/previous" ]]; then
    systemctl stop nexvary-queue nexvary-scheduler.timer
    if [[ -d "$app/storage" ]]; then mv -T "$app/storage" "$stage/previous/storage"; fi
    if [[ -d "$next/storage" ]]; then mv -T "$next/storage" "$stage/previous/storage"; fi
    if [[ -d "$app" ]]; then mv -T "$app" "$stage/failed"; fi
    mv -T "$stage/previous" "$app"
  fi
  if [[ -e "$stage/revert-limits" ]]; then nx_panel_fax_switch "$stage" before; fi
  bash "$app/installer/database/native.sh" php8.3 runtime || exit 1
  systemctl reload php8.3-fpm
  artisan up
  systemctl start nexvary-queue nexvary-scheduler.timer
  nx_op_verify ''
  unlink /etc/nexvary/panel-pending
  echo 'panel_rollback=verified'
  exit 1
}
# Leave a durable location for manual recovery on power loss or failed restore.
printf '%s\n' "$stage" > /etc/nexvary/panel-pending
trap restore EXIT
phase=activation
reason=switch_failed
artisan down --retry=15
systemctl stop nexvary-scheduler.timer nexvary-queue
for _ in {1..60}; do
  if ! systemctl is-active --quiet nexvary-scheduler.service; then break; fi
  sleep 1
done
if systemctl is-active --quiet nexvary-scheduler.service; then reason=scheduler_busy; false; fi
mv -T "$app" "$stage/previous"
mv -T "$stage/previous/storage" "$next/storage"
mv -T "$next" "$app"
phase=migrate
reason=migration_failed
# Consume all output privately. Only report a known PostgreSQL diagnostic.
if (cd "$app" && bash installer/database/native.sh php8.3 migrate) 2>&1 |
  awk '/SQLSTATE\[42P07\]/{duplicate=1} /billing_rate_versions/{billing=1}
       END {if (duplicate && billing) print "panel_conflict=billing_rate_versions_duplicate_relation"}'; then
  phase=cache
  reason=cache_failed
else
  false
fi
artisan config:cache
bash "$app/installer/database/native.sh" php8.3 runtime
artisan route:cache
artisan view:cache
phase=services
reason=restart_failed
if [[ -e "$stage/site.after" ]]; then nx_panel_fax_switch "$stage" after; fi
systemctl reload php8.3-fpm
artisan up
systemctl start nexvary-queue nexvary-scheduler.timer
phase=verification
reason=health_check_failed
nx_op_verify ''
[[ $(systemctl show --property MainPID --value freeswitch.service) == "$switch_pid" ]]
NX_DEPLOYED_COMMIT=$2
nx_record_installed_sha
trap - EXIT
if [[ -e "$stage/site.after" ]]; then unlink "$fax_request"; fi
unlink /etc/nexvary/panel-pending
# The previous code is no longer needed. The live storage directory has moved.
rm -rf -- "${stage:?}"

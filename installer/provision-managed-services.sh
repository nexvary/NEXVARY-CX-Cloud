#!/usr/bin/env bash
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin

test "$EUID" -eq 0
source_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
app_unit=/etc/systemd/system/nexvary-cx-managed.service
test -f "$app_unit" && test ! -L "$app_unit"
test "$(stat -c '%u' "$app_unit")" = 0
php_version="$(sed -nE 's|^ExecStart=/usr/sbin/php-fpm(8\.[34]) --nodaemonize --fpm-config /srv/nexvary-cx-managed/cx-fpm.conf$|\1|p' "$app_unit")"
case "$php_version" in 8.3|8.4) ;; *) exit 64 ;; esac
test -x "/usr/bin/php$php_version"
case "${1:-}" in
  operations|notifications) ;;
  *) printf 'Usage: provision-managed-services.sh operations|notifications\n' >&2; exit 64 ;;
esac
test "$#" -eq 1

for directory in /etc/nexvary /usr/local/lib/nexvary; do
  test ! -L "$directory"
  if [[ ! -e "$directory" ]]; then install -d -m 0755 "$directory"; fi
  test "$(stat -c '%u' "$directory")" = 0
  permissions="$(stat -c '%a' "$directory")"
  (( (8#$permissions & 8#022) == 0 ))
done

install_unit() {
  install -m 0644 "$source_dir/managed-services/$1" "/etc/systemd/system/$1"
}

if [[ "$1" == operations ]]; then
  for helper in managed-operations.py managed-update.py legacy-clean.py; do
    install -m 0644 "$source_dir/$helper" "/usr/local/lib/nexvary/$helper"
  done
  install -m 0755 "$source_dir/../UPDATE-NEXVARY.sh" /usr/local/lib/nexvary/UPDATE-NEXVARY.sh
  install_unit nexvary-cx-operations.socket
  install_unit nexvary-cx-operations@.service
  systemctl daemon-reload
  systemctl enable --now nexvary-cx-operations.socket
else
  test -x /usr/bin/redis-server
  install -m 0644 "$source_dir/managed-services/notification-redis.conf" /etc/nexvary/notification-redis.conf
  install_unit nexvary-cx-notification-redis.service
  install_unit nexvary-cx-notifications@.service
  install_unit nexvary-cx-notifications@.timer
  systemctl daemon-reload
  systemctl enable --now nexvary-cx-notification-redis.service
  for attempt in {1..20}; do
    if runuser -u nexvary-cx-managed -- redis-cli -s /run/nexvary-cx-notification-redis/redis.sock ping >/dev/null 2>&1; then
      break
    fi
    sleep .25
  done
  test "$(runuser -u nexvary-cx-managed -- redis-cli -s /run/nexvary-cx-notification-redis/redis.sock ping)" = PONG
  install -m 0644 /dev/null /etc/nexvary/managed-notifications.enabled
  systemctl enable --now "nexvary-cx-notifications@$php_version.timer"
fi

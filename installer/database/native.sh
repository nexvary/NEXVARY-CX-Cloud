#!/bin/bash
# Root orchestrates the local socket only. PHP runs in a private copy, never as postgres.
set -euo pipefail
umask 077
[[ $EUID == 0 && $1 =~ ^(php|php8\.[34])$ && $2 =~ ^(migrate|status|runtime)$ ]]
cd "$(dirname "$0")/../.."
php=$1
action=$2
shift 2
[[ -f .env && ! -L .env && $(stat -c %u .env) == 0 ]]
db=$(sed -nE "s/^DB_DATABASE=['\"]?([a-z0-9_]+)['\"]?$/\1/p" .env)
[[ $db =~ ^nexvary_cx(_clean_[a-z0-9_]{1,30})?$ ]]
service=nexvary
if [[ $PWD == /srv/nexvary-cx-managed ]]; then service=nexvary-cx-managed; fi
for pair in "DB_USERNAME=$db" DB_HOST=127.0.0.1 DB_CONNECTION=pgsql; do
    [[ $(grep "^${pair%=*}=" .env | tr -d "\"'") == "$pair" ]]
done
! grep -Eq '^DB_URL=.+' .env || exit 64
if grep -q '^DB_PORT=' .env; then [[ $(grep '^DB_PORT=' .env | tr -d "\"'") == DB_PORT=5432 ]]; fi
export DB_DATABASE=$db DB_HOST=127.0.0.1 DB_PORT=5432 DB_USERNAME=$db
if [[ $action == runtime ]]; then
    exec runuser -u "$service" -- "$php" installer/database/session.php runtime
fi
exec 8>"/run/$db-migration.lock"
flock -n 8
[[ $(stat -c %u .) == 0 && ! -L installer && ! -L installer/database ]]
worker=nexvary-migrate
if ! id "$worker" >/dev/null 2>&1; then
    useradd -r -U -M -s /usr/sbin/nologin "$worker"
fi
[[ $(getent passwd "$worker" | cut -d: -f7) == /usr/sbin/nologin && $(id -Gn "$worker") == "$worker" ]]
stage=$(mktemp -d /var/tmp/nexvary-migration.XXXXXXXX)
trap 'rm -rf -- "${stage:?}"' EXIT
# Exclude service-writable caches, logs, uploads, storage links and live configuration caches.
tar --exclude=bootstrap/cache -cf - app bootstrap config database routes vendor resources lang installer/database .env artisan composer.json |
    tar -xf - -C "$stage"
mkdir -p "$stage"/{bootstrap/cache,storage/framework/{cache/data,sessions,views},storage/logs}
chown -R "$worker:$worker" "$stage"
secret=$(openssl rand -hex 32)
policy() {
    # psql reads its secret from stdin. It never appears in argv or systemd unit data.
    { printf "\\setenv NX_MIGRATION_PASSWORD %s\n" "$secret"; cat installer/database/roles.sql; } |
        runuser -u postgres -- psql -Xwq -v ON_ERROR_STOP=1 -h /var/run/postgresql -p 5432 -d "$db" \
        -v database="$db" -v runtime="$db" -v mode=native -v phase="$1" -v prepare="$2" -v compose=false >/dev/null
}
policy prepare true
(cd "$stage" && printf '%s\n' "$secret" | runuser -u "$worker" -- "$php" installer/database/session.php "$action" "$@")
secret=''
policy finish false
runuser -u "$service" -- "$php" installer/database/session.php runtime

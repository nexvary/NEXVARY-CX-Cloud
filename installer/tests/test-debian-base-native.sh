#!/bin/bash
set -euo pipefail

# This test makes temporary changes to base services in an isolated guest.
[[ "$EUID" == 0 && "${NX_DISPOSABLE_DEBIAN_GUEST:-}" == yes &&
   "$(ps -p 1 -o comm=)" == systemd && ! -e /etc/nexvary && ! -e /var/www/nexvary-cx ]]
installer=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
source "$installer/lib/ui.sh"
source "$installer/lib/debian.sh"
source "$installer/lib/fresh.sh"

fixture=$(mktemp -d)
conf=/etc/postgresql/16/main/postgresql.conf
hba=/etc/postgresql/16/main/pg_hba.conf
nginx_extra=/etc/nginx/conf.d/nexvary-base-test.conf
php_extra=/etc/php/8.3/fpm/pool.d/nexvary-base-test.conf
pbx_marker=/etc/asterisk
db_table=nexvary_base_test
db_role=nexvary_base_test
redis_key=nexvary-base-test
[[ ! -e "$nginx_extra" && ! -L "$nginx_extra" && ! -e "$php_extra" && ! -L "$php_extra" &&
   ! -e "$pbx_marker" && ! -L "$pbx_marker" ]]
NX_FRESH_PROFILE=debian-base
nx_fresh_conflict 0
printf 'PASS Debian %s stock service admission\n' "$(cat /etc/debian_version)"

cp -p -- "$conf" "$fixture/original-postgresql"
cp -p -- "$hba" "$fixture/original-hba"
role_added=no table_added=no database_added=no redis_added=no pbx_added=no
cleanup() {
  if [[ "$role_added" == yes ]]; then nx_base_pg_query postgres -c "DROP ROLE IF EXISTS $db_role" >/dev/null || true; fi
  if [[ "$table_added" == yes ]]; then nx_base_pg_query postgres -c "DROP TABLE IF EXISTS public.$db_table" >/dev/null || true; fi
  if [[ "$database_added" == yes ]]; then nx_base_pg_query postgres -c "DROP DATABASE IF EXISTS $db_table" >/dev/null || true; fi
  if [[ "$redis_added" == yes ]]; then redis-cli --raw DEL "$redis_key" >/dev/null || true; fi
  if [[ "$pbx_added" == yes ]]; then rmdir -- "$pbx_marker"; fi
  rm -f -- "$nginx_extra" "$php_extra"
  cp -p -- "$fixture/original-postgresql" "$conf"
  cp -p -- "$fixture/original-hba" "$hba"
  systemctl restart postgresql@16-main.service
  rm -rf -- "$fixture"
}
trap cleanup EXIT

reject() {
  local description="$1"
  shift
  if (set -e; "$@") > "$fixture/rejection" 2>&1; then
    printf 'Unexpected admission for %s\n' "$description" >&2
    exit 1
  fi
  grep -F -- "$description" "$fixture/rejection"
}

reject 'Conflicting listener(s)' bash -c 'source "$1/lib/ui.sh"; source "$1/lib/fresh.sh"; nx_fresh_conflict 0' bash "$installer"
reject 'The Debian base profile requires the standard fresh installation paths' \
  bash "$installer/nexvary-install.sh" --profile=debian-base
reject 'Supply only one installation profile' \
  bash "$installer/nexvary-install.sh" --profile=debian-base --profile=debian-base --fresh-only
if [[ -r "$installer/RELEASE" ]]; then
  # The guarded entry clears inherited flags. Occupied base ports must be
  # refused before source download or package installation in strict mode.
  reject 'Conflicting listener(s)' env NX_FRESH_PROFILE=debian-base \
    bash "$installer/nexvary-install.sh" --fresh-only --domain=pbx.nexvary.test --https=self
fi

printf '# synthetic custom configuration\n' > "$nginx_extra"
reject 'Only the package default Nginx site is supported' nx_fresh_conflict 0
rm -- "$nginx_extra"
ln -s www.conf "$php_extra"
reject 'Custom PHP-FPM configuration or pools' nx_fresh_conflict 0
rm -- "$php_extra"
mkdir -- "$pbx_marker"
pbx_added=yes
reject 'Existing application or PBX state' nx_fresh_conflict 0
rmdir -- "$pbx_marker"
pbx_added=no

pg_conftool 16 main set max_wal_size 2GB
reject 'Effective PostgreSQL configuration differs' nx_fresh_conflict 0
cp -p -- "$fixture/original-postgresql" "$conf"
printf '\nhost all all 192.0.2.0/24 reject\n' >> "$hba"
reject 'Effective PostgreSQL configuration differs' nx_fresh_conflict 0
cp -p -- "$fixture/original-hba" "$hba"

nx_base_pg_query postgres -c "CREATE ROLE $db_role NOLOGIN"
role_added=yes
reject 'Existing PostgreSQL data, roles or activity' nx_fresh_conflict 0
nx_base_pg_query postgres -c "DROP ROLE $db_role"
role_added=no
nx_base_pg_query postgres -c "CREATE TABLE public.$db_table (id integer)"
table_added=yes
reject 'Existing PostgreSQL data, roles or activity' nx_fresh_conflict 0
nx_base_pg_query postgres -c "DROP TABLE public.$db_table"
table_added=no
nx_base_pg_query postgres -c "CREATE DATABASE $db_table"
database_added=yes
reject 'Existing PostgreSQL data, roles or activity' nx_fresh_conflict 0
nx_base_pg_query postgres -c "DROP DATABASE $db_table"
database_added=no

[[ "$(redis-cli --raw SET "$redis_key" synthetic NX)" == OK ]]
redis_added=yes
reject 'Existing Redis data or credentials' nx_fresh_conflict 0
[[ "$(redis-cli --raw DEL "$redis_key")" == 1 ]]
redis_added=no
# No persistence artifact should be created by this short fixture.
nx_fresh_conflict 0

pg_conftool 16 main set listen_addresses '*'
systemctl restart postgresql@16-main.service
[[ "$(nx_base_pg_query postgres -c 'SHOW listen_addresses')" == '*' ]]
nx_fresh_conflict 0
cp -p -- "$conf" "$fixture/pre-confinement"
NX_FRESH_DIR="$fixture/state"
install -d -m 0700 "$NX_FRESH_DIR"
nx_install_postgresql_debian
nx_base_pg_local_only
[[ "$(stat -c '%u:%g:%a' "$NX_FRESH_DIR/postgresql.conf.before")" == 0:0:600 ]]
cmp -- "$fixture/pre-confinement" "$NX_FRESH_DIR/postgresql.conf.before"
first_pid=$(systemctl show -p MainPID --value postgresql@16-main.service)
nx_install_postgresql_debian
[[ "$(systemctl show -p MainPID --value postgresql@16-main.service)" == "$first_pid" ]]
cmp -- "$fixture/pre-confinement" "$NX_FRESH_DIR/postgresql.conf.before"
printf 'PASS Debian %s PostgreSQL confinement and root-only retry copy\n' "$(cat /etc/debian_version)"

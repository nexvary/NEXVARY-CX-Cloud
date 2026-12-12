#!/bin/bash
# Admission for the explicitly selected Debian package baseline.

nx_base_protected_mode() {
  local mode
  mode=$(stat -c %a -- "$1") || return 1
  (( (8#$mode & 8#022) == 0 ))
}

nx_base_packaged_file() {
  local file="$1" package expected actual relative
  shift
  [[ -f "$file" && ! -L "$file" && "$(stat -c %u -- "$file")" == 0 ]] || return 1
  nx_base_protected_mode "$file" || return 1
  relative=${file#/}
  actual=$(md5sum -- "$file") || return 1
  for package in "$@"; do
    expected=$(dpkg-query -W -f='${Conffiles}\n' "$package" 2>/dev/null |
      awk -v file="$file" '$1 == file && NF == 2 {print $2}') || return 1
    if [[ -z "$expected" ]]; then
      expected=$(dpkg-query --control-show "$package" md5sums 2>/dev/null |
        awk -v file="$relative" '$2 == file {print $1}') || return 1
    fi
    [[ -n "$expected" && "$expected" == "${actual%% *}" ]] && return 0
  done
  return 1
}

nx_base_conffiles() {
  local package="$1" entries file checksum status
  entries=$(dpkg-query -W -f='${Conffiles}\n' "$package") ||
    nx_fatal "Cannot inspect package configuration for $package."
  while read -r file checksum status; do
    [[ -n "$file" && "$status" != obsolete ]] || continue
    [[ "$checksum" =~ ^[a-f0-9]{32}$ && -f "$file" && ! -L "$file" ]] &&
      nx_base_protected_mode "$file" ||
      nx_fatal "Missing or unsafe package configuration $file."
    local actual
    actual=$(md5sum -- "$file") || nx_fatal "Cannot verify package configuration $file."
    [[ "${actual%% *}" == "$checksum" ]] ||
      nx_fatal "Modified service configuration $file requires operator review."
  done <<< "$entries"
}

nx_base_only_entries() {
  local directory="$1" actual
  shift
  [[ -d "$directory" && ! -L "$directory" ]] || return 1
  nx_base_protected_mode "$directory" || return 1
  actual=$(find "$directory" -mindepth 1 -maxdepth 1 -printf '%f\n' | LC_ALL=C sort) || return 1
  [[ "$actual" == "$(printf '%s\n' "$@" | LC_ALL=C sort)" ]]
}

nx_base_unit() {
  local unit="$1" path overrides
  shift
  path=$(systemctl show -p FragmentPath --value "$unit") || return 1
  overrides=$(systemctl show -p DropInPaths --value "$unit") || return 1
  [[ -n "$path" && -z "$overrides" && "$(systemctl show -p NeedDaemonReload --value "$unit")" == no ]] || return 1
  path=$(realpath -e -- "$path") || return 1
  [[ "$path" == /usr/lib/systemd/system/* ]] || return 1
  nx_base_packaged_file "$path" "$@" || nx_base_packaged_file "/lib/systemd/system/${path##*/}" "$@"
}

# Only preserve known upstream PHARs. Never invoke a pre-existing local tool.
nx_base_local_composer() {
  local path=/usr/local/bin/composer parent digest
  for parent in /usr/local /usr/local/bin; do
    [[ -d "$parent" && ! -L "$parent" && "$(stat -c '%u:%g:%a' "$parent")" == 0:0:755 ]] || return 1
  done
  [[ ! -e "$path" && ! -L "$path" ]] && return 0
  [[ -f "$path" && ! -L "$path" && "$(stat -c '%u:%g:%a:%h' "$path")" == 0:0:755:1 ]] || return 1
  digest=$(sha256sum -- "$path") || return 1
  # https://getcomposer.org/download/2.11.2/composer.phar.sha256sum
  [[ "${digest%% *}" == dd158c0afd41d15fac89e1b4e47b5d42911fe316c3687cd5edac98319b25d028 ||
     "${digest%% *}" == "${NX_FRESH_COMPOSER_SHA256:-}" ]]
}

nx_base_php_modules() {
  local entry module source candidate path package priority
  local -a expected=()
  [[ -d /etc/php/8.3/mods-available && ! -L /etc/php/8.3/mods-available ]] || return 1
  for path in /etc/php/8.3/mods-available/* /etc/php/8.3/mods-available/.[!.]* /etc/php/8.3/mods-available/..?*; do
    [[ -e "$path" || -L "$path" ]] || continue
    [[ -f "$path" && ! -L "$path" && "$(stat -c %u -- "$path")" == 0 && "${path##*/}" =~ ^([a-zA-Z0-9_-]+)\.ini$ ]] ||
      return 1
    module=${BASH_REMATCH[1]}
    source=''
    for candidate in /usr/share/php8.3-*/*/"$module.ini"; do
      [[ -f "$candidate" && ! -L "$candidate" ]] || continue
      package=${candidate#/usr/share/}
      package=${package%%/*}
      if nx_base_packaged_file "$candidate" "$package" && cmp -s -- "$path" "$candidate"; then
        source=$candidate
        break
      fi
    done
    # Sury ships these two extensions as direct dpkg conffiles, without
    # a /usr/share template. Keep the same priority and link checks below.
    if [[ -z "$source" && ( "$module" == igbinary || "$module" == redis ) ]]; then
      package="php8.3-$module"
      [[ "$(dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null)" == installed ]] &&
        nx_base_packaged_file "$path" "$package" || return 1
      source=$path
    fi
    [[ -n "$source" ]] || return 1
    priority=$(sed -nE 's/^;[[:space:]]*priority=([0-9]{2})[[:space:]]*$/\1/p' "$source")
    entry="${priority:-20}-$module.ini"
    expected+=("$entry")
    [[ -L "/etc/php/8.3/fpm/conf.d/$entry" && "$(realpath -e "/etc/php/8.3/fpm/conf.d/$entry")" == "$path" ]] || return 1
  done
  (( ${#expected[@]} > 0 )) && nx_base_only_entries /etc/php/8.3/fpm/conf.d "${expected[@]}"
}

nx_base_pg_query() {
  local database="$1"
  shift
  runuser -u postgres -- env -i PATH=/usr/bin:/bin psql -XwAt -v ON_ERROR_STOP=1 \
    -h /var/run/postgresql -p 5432 -d "$database" "$@" 2>/dev/null
}

nx_base_pg_settings() {
  local result
  result=$(nx_base_pg_query postgres <<'SQL'
WITH stock(name, setting) AS (VALUES
  ('data_directory','/var/lib/postgresql/16/main'),
  ('hba_file','/etc/postgresql/16/main/pg_hba.conf'),
  ('ident_file','/etc/postgresql/16/main/pg_ident.conf'),
  ('external_pid_file','/var/run/postgresql/16-main.pid'),
  ('port','5432'), ('max_connections','100'),
  ('unix_socket_directories','/var/run/postgresql'),
  ('ssl','on'), ('ssl','off'),
  ('ssl_cert_file','/etc/ssl/certs/ssl-cert-snakeoil.pem'),
  ('ssl_key_file','/etc/ssl/private/ssl-cert-snakeoil.key'),
  ('shared_buffers','128MB'), ('dynamic_shared_memory_type','posix'),
  ('max_wal_size','1GB'), ('min_wal_size','80MB'),
  ('log_line_prefix','%m [%p] %q%u@%d '), ('log_timezone','Etc/UTC'), ('log_timezone','UTC'),
  ('cluster_name','16/main'), ('datestyle','iso, mdy'),
  ('timezone','Etc/UTC'), ('timezone','UTC'), ('default_text_search_config','pg_catalog.english'),
  ('listen_addresses','*'), ('listen_addresses','localhost'),
  ('listen_addresses','127.0.0.1,::1'), ('listen_addresses','127.0.0.1, ::1')
)
SELECT current_setting('config_file') = '/etc/postgresql/16/main/postgresql.conf'
 AND current_setting('server_version_num')::int BETWEEN 160000 AND 169999
 AND current_setting('data_directory') = '/var/lib/postgresql/16/main'
 AND current_setting('hba_file') = '/etc/postgresql/16/main/pg_hba.conf'
 AND current_setting('ident_file') = '/etc/postgresql/16/main/pg_ident.conf'
 AND current_setting('external_pid_file') = '/var/run/postgresql/16-main.pid'
 AND current_setting('port') = '5432'
 AND current_setting('unix_socket_directories') = '/var/run/postgresql'
 AND current_setting('listen_addresses') IN ('*','localhost','127.0.0.1,::1','127.0.0.1, ::1')
 AND current_setting('max_connections') = '100'
 AND current_setting('shared_buffers') = '128MB'
 AND current_setting('cluster_name') = '16/main'
 AND current_setting('dynamic_shared_memory_type') = 'posix'
 AND current_setting('max_wal_size') = '1GB'
 AND current_setting('min_wal_size') = '80MB'
 AND (current_setting('ssl') = 'off' OR
      (current_setting('ssl_cert_file') = '/etc/ssl/certs/ssl-cert-snakeoil.pem'
       AND current_setting('ssl_key_file') = '/etc/ssl/private/ssl-cert-snakeoil.key'))
 AND (pg_stat_file(current_setting('hba_file'))).modification <= pg_conf_load_time()
 AND (pg_stat_file(current_setting('ident_file'))).modification <= pg_conf_load_time()
 AND NOT EXISTS (
   SELECT FROM pg_file_settings f WHERE f.error IS NOT NULL
     OR f.sourcefile IS DISTINCT FROM current_setting('config_file')
     OR NOT (
       EXISTS (SELECT FROM stock s WHERE s.name=f.name AND s.setting=f.setting)
       OR (f.name IN ('lc_messages','lc_monetary','lc_numeric','lc_time')
           AND f.setting IN ('C','C.UTF-8','C.utf8','en_US.UTF-8','en_US.utf8'))
     )
 )
 AND NOT EXISTS (SELECT FROM pg_file_settings GROUP BY name HAVING count(*) > 1)
 AND NOT EXISTS (
   SELECT FROM pg_settings WHERE source IN ('command line','environment variable')
     OR (sourcefile IS NOT NULL AND sourcefile <> current_setting('config_file'))
     OR (pending_restart AND name <> 'listen_addresses')
     OR (source = 'configuration file' AND name NOT IN ('listen_addresses','config_file')
         AND NOT EXISTS (SELECT FROM pg_file_settings f WHERE lower(f.name)=lower(pg_settings.name)))
 );
SQL
  ) || return 1
  [[ "$result" == t ]]
}

nx_base_pg_hba() {
  local rules stock
  rules=$(nx_base_pg_query postgres -c "
    SELECT concat_ws('|',type,database,user_name,COALESCE(address,''),COALESCE(netmask,''),
           auth_method, COALESCE(options::text,''), COALESCE(error,''))
      FROM pg_hba_file_rules ORDER BY line_number") || return 1
  stock=$(cat <<'HBA'
local|{all}|{postgres}|||peer||
local|{all}|{all}|||peer||
host|{all}|{all}|127.0.0.1|255.255.255.255|scram-sha-256||
host|{all}|{all}|::1|ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff|scram-sha-256||
local|{replication}|{all}|||peer||
host|{replication}|{all}|127.0.0.1|255.255.255.255|scram-sha-256||
host|{replication}|{all}|::1|ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff|scram-sha-256||
HBA
  )
  [[ "$rules" == "$stock" ]]
}

nx_base_pg_inventory() {
  local result database
  result=$(nx_base_pg_query postgres -c "
    SELECT (SELECT array_agg(datname::text ORDER BY datname) FROM pg_database)
             = ARRAY['postgres','template0','template1']
       AND NOT EXISTS (SELECT FROM pg_database WHERE datdba <> 10 OR datistemplate <> (datname <> 'postgres')
                       OR datallowconn <> (datname <> 'template0') OR datconnlimit <> -1
                       OR (datname = 'postgres' AND datacl IS NOT NULL)
                       OR (datistemplate AND datacl::text IS DISTINCT FROM '{=c/postgres,postgres=CTc/postgres}'))
       AND NOT EXISTS (SELECT FROM pg_authid WHERE (oid >= 16384 OR rolname !~ '^pg_' OR rolcanlogin) AND rolname <> 'postgres')
       AND EXISTS (SELECT FROM pg_authid WHERE oid=10 AND rolname='postgres' AND rolsuper AND rolcanlogin
                   AND rolreplication AND rolcreatedb AND rolcreaterole AND rolbypassrls AND rolinherit
                   AND rolpassword IS NULL AND rolconnlimit = -1 AND rolvaliduntil IS NULL)
       AND (SELECT count(*) FROM pg_auth_members) = 3
       AND NOT EXISTS (
         SELECT FROM pg_auth_members WHERE roleid NOT IN (3374,3375,3377) OR member<>3373 OR grantor<>10
           OR admin_option OR NOT inherit_option OR NOT set_option
       )
       AND NOT EXISTS (SELECT FROM pg_db_role_setting)
       AND NOT EXISTS (SELECT FROM pg_stat_activity WHERE pid<>pg_backend_pid() AND backend_type='client backend')
       AND NOT EXISTS (SELECT FROM pg_replication_slots)
       AND NOT EXISTS (SELECT FROM pg_prepared_xacts)
       AND NOT EXISTS (SELECT FROM pg_tablespace WHERE oid >= 16384)") || return 1
  [[ "$result" == t ]] || return 1
  for database in postgres template1; do
    result=$(nx_base_pg_query "$database" -c "
      SELECT NOT EXISTS (SELECT FROM pg_namespace WHERE nspname NOT IN ('pg_catalog','pg_toast','information_schema','public'))
         AND NOT EXISTS (SELECT FROM pg_class WHERE oid >= 16384 OR relnamespace='public'::regnamespace)
         AND NOT EXISTS (SELECT FROM pg_proc WHERE oid >= 16384 OR pronamespace='public'::regnamespace)
         AND NOT EXISTS (SELECT FROM pg_type WHERE oid >= 16384 OR typnamespace='public'::regnamespace)
         AND NOT EXISTS (SELECT FROM pg_extension WHERE extname<>'plpgsql')
         AND NOT EXISTS (SELECT FROM pg_event_trigger)
         AND NOT EXISTS (SELECT FROM pg_publication)
         AND NOT EXISTS (SELECT FROM pg_foreign_server)
         AND NOT EXISTS (SELECT FROM pg_default_acl)
         AND NOT EXISTS (SELECT FROM pg_largeobject_metadata)") || return 1
    [[ "$result" == t ]] || return 1
  done
}

nx_base_postgres_check() {
  local main=/etc/postgresql/16/main data=/var/lib/postgresql/16/main file clusters
  clusters=$(pg_lsclusters --no-header) || nx_fatal 'Cannot inspect PostgreSQL clusters.'
  awk 'NF { count++; if ($1==16 && $2=="main" && $3==5432 && $4=="online" && $5=="postgres" &&
       $6=="/var/lib/postgresql/16/main" && $7=="/var/log/postgresql/postgresql-16-main.log") stock++ }
       END {exit !(count==1 && stock==1)}' <<< "$clusters" ||
    nx_fatal 'Debian base requires one stock online PostgreSQL 16/main cluster.'
  nx_base_only_entries /etc/postgresql 16 &&
    nx_base_only_entries /etc/postgresql/16 main &&
    nx_base_only_entries "$main" conf.d environment pg_ctl.conf pg_hba.conf pg_ident.conf postgresql.conf start.conf &&
    nx_base_only_entries "$main/conf.d" ||
    nx_fatal 'Custom PostgreSQL configuration paths require operator review.'
  for file in "$main"/{environment,pg_ctl.conf,pg_hba.conf,pg_ident.conf,postgresql.conf,start.conf} "$data/postgresql.auto.conf"; do
    [[ -f "$file" && ! -L "$file" && "$(stat -c %U -- "$file")" =~ ^(root|postgres)$ ]] &&
      nx_base_protected_mode "$file" || nx_fatal 'Missing or unsafe PostgreSQL configuration file.'
  done
  # The stock auto file has two comments. Refuse overrides, includes and start hooks.
  if grep -Eq '^[[:space:]]*[^[:space:]#]' "$data/postgresql.auto.conf" "$main/environment" "$main/pg_ident.conf" ||
     ! [[ "$(sed -E '/^[[:space:]]*(#.*)?$/d' "$main/start.conf")" == auto ]] ||
     ! [[ "$(sed -E '/^[[:space:]]*(#.*)?$/d; s/[[:space:]]//g' "$main/pg_ctl.conf")" == "pg_ctl_options=''" ]] ||
     grep -Eq '^[[:space:]]*include' "$main/pg_hba.conf" ||
     grep -Ei '^[[:space:]]*include' "$main/postgresql.conf" | grep -Eivq "^[[:space:]]*include_dir[[:space:]]*=[[:space:]]*'conf\.d'([[:space:]]*(#.*)?)$"; then
    nx_fatal 'Custom PostgreSQL includes, startup options or overrides require operator review.'
  fi
  nx_base_unit postgresql.service postgresql-common &&
    nx_base_unit postgresql@16-main.service postgresql-common &&
    nx_base_pg_settings && nx_base_pg_hba ||
    nx_fatal 'Effective PostgreSQL configuration differs from the Debian base profile.'
  nx_base_pg_inventory || nx_fatal 'Existing PostgreSQL data, roles or activity require operator review.'
}

nx_base_redis_check() {
  local mainpid keyspace binding config clients key value
  nx_base_only_entries /var/lib/redis || nx_fatal 'Existing Redis data requires operator review.'
  mainpid=$(systemctl show -p MainPID --value redis-server.service) || nx_fatal 'Cannot inspect Redis.'
  if [[ "$mainpid" == 0 ]]; then
    [[ -z "$(ss -H -lnpt 'sport = :6379')" ]] || nx_fatal 'An unmanaged Redis listener requires operator review.'
    return 0
  fi
  keyspace=$(env -u REDISCLI_AUTH redis-cli --raw INFO keyspace | tr -d '\r') ||
    nx_fatal 'Cannot inspect the running Redis keyspace.'
  [[ "$keyspace" == '# Keyspace' ]] || nx_fatal 'Existing Redis data or credentials require operator review.'
  binding=$(env -u REDISCLI_AUTH redis-cli --raw CONFIG GET bind) ||
    nx_fatal 'Cannot inspect Redis binding.'
  [[ "$binding" == $'bind\n127.0.0.1 -::1' || "$binding" == $'bind\n127.0.0.1 ::1' ]] ||
    nx_fatal 'Redis must listen only on loopback.'
  while read -r key value; do
    config=$(env -u REDISCLI_AUTH redis-cli --raw CONFIG GET "$key") || nx_fatal 'Cannot inspect Redis runtime settings.'
    [[ "$config" == "$key"$'\n'"$value" ]] || nx_fatal 'Custom Redis runtime settings require operator review.'
  done <<'REDIS'
dir /var/lib/redis
dbfilename dump.rdb
appendonly no
protected-mode yes
REDIS
  clients=$(env -u REDISCLI_AUTH redis-cli --raw CLIENT LIST TYPE normal) || nx_fatal 'Cannot inspect Redis clients.'
  [[ -n "$clients" && "$clients" != *$'\n'* && "$clients" == *'cmd=client|list '* ]] ||
    nx_fatal 'Connected Redis clients require operator review.'
}

nx_base_socket_pids() {
  local owners="$1" unit="$2" executable="$3" group pid
  [[ "$owners" =~ pid=[0-9]+ ]] || return 1
  group=$(systemctl show -p ControlGroup --value "$unit") || return 1
  [[ "$group" == /* ]] || return 1
  while [[ "$owners" =~ pid=([0-9]+) ]]; do
    pid=${BASH_REMATCH[1]}
    owners=${owners#*"pid=$pid"}
    [[ "/proc/$pid/exe" -ef "$executable" ]] &&
      grep -Fqx "0::$group" "/proc/$pid/cgroup" || return 1
  done
}

nx_base_listener_owners() {
  local protocol address port owners unit executable
  while read -r protocol address owners; do
    port=${address##*:}
    case "$port" in
      80) unit=nginx.service; executable=/usr/sbin/nginx ;;
      5432) unit=postgresql@16-main.service; executable=/usr/lib/postgresql/16/bin/postgres ;;
      6379) unit=redis-server.service; executable=/usr/bin/redis-server ;;
      *) continue ;;
    esac
    [[ "$protocol" == tcp ]] || return 1
    if [[ "$port" == 6379 && "$address" != 127.0.0.1:6379 && "$address" != '[::1]:6379' ]]; then return 1; fi
    nx_base_socket_pids "$owners" "$unit" "$executable" || return 1
  done < <(awk '{print $1,$5,substr($0,index($0,"users:"))}' <<< "$1")
}

nx_fresh_debian_base_check() {
  local listeners="$1" package path php_socket
  for package in nginx nginx-common php8.3-fpm postgresql-16 postgresql-common redis-server redis-tools; do
    [[ "$(dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null)" == installed ]] ||
      nx_fatal "Debian base requires the installed package $package."
  done
  [[ -z "$(dpkg --audit)" ]] || nx_fatal 'Unfinished package changes require operator review.'
  for package in nginx nginx-common php8.3-fpm postgresql-16 postgresql-common redis-server; do
    nx_base_conffiles "$package"
  done
  nx_base_unit nginx.service nginx-common nginx &&
    nx_base_unit php8.3-fpm.service php8.3-fpm &&
    nx_base_unit redis-server.service redis-server ||
    nx_fatal 'Custom base-service systemd units require operator review.'
  nx_base_listener_owners "$listeners" ||
    nx_fatal 'A base-service listener is outside its expected package unit.'
  nx_base_only_entries /etc/nginx/sites-enabled default &&
    nx_base_only_entries /etc/nginx/sites-available default &&
    nx_base_only_entries /etc/nginx/conf.d &&
    nx_base_only_entries /etc/nginx/modules-enabled &&
    [[ -L /etc/nginx/sites-enabled/default &&
       "$(readlink -f /etc/nginx/sites-enabled/default)" == /etc/nginx/sites-available/default ]] ||
    nx_fatal 'Only the package default Nginx site is supported.'
  if ! nx_base_only_entries /var/www/html; then
    nx_base_only_entries /var/www/html index.nginx-debian.html &&
      [[ -f /var/www/html/index.nginx-debian.html && ! -L /var/www/html/index.nginx-debian.html ]] &&
      nx_base_packaged_file /usr/share/nginx/html/index.html nginx-common nginx &&
      cmp -s /var/www/html/index.nginx-debian.html /usr/share/nginx/html/index.html ||
      nx_fatal 'Existing web content requires operator review.'
  fi
  nx_base_only_entries /etc/php/8.3/fpm/pool.d www.conf &&
    nx_base_packaged_file /etc/php/8.3/fpm/pool.d/www.conf php8.3-fpm &&
    [[ -f /etc/php/8.3/fpm/php.ini && ! -L /etc/php/8.3/fpm/php.ini ]] &&
    nx_base_protected_mode /etc/php/8.3/fpm/php.ini &&
    nx_base_packaged_file /usr/lib/php/8.3/php.ini-production php8.3-common &&
    cmp -s /etc/php/8.3/fpm/php.ini /usr/lib/php/8.3/php.ini-production &&
    nx_base_php_modules ||
    nx_fatal 'Custom PHP-FPM configuration or pools require operator review.'
  [[ "$listeners" != *'"php-fpm'* ]] || nx_fatal 'PHP-FPM must use its Debian Unix socket.'
  php_socket=$(ss -H -lxnp | awk '$5 == "/run/php/php8.3-fpm.sock" {print}') ||
    nx_fatal 'Cannot inspect the PHP-FPM socket.'
  if systemctl is-active --quiet php8.3-fpm.service || [[ -n "$php_socket" ]]; then
    nx_base_socket_pids "$php_socket" php8.3-fpm.service /usr/sbin/php-fpm8.3 ||
      nx_fatal 'The expected PHP-FPM socket is not owned by the package unit.'
  fi
  if [[ -e /etc/apache2 || -L /etc/apache2 ]]; then
    nx_base_only_entries /etc/apache2 conf-available &&
      nx_base_only_entries /etc/apache2/conf-available php8.3-fpm.conf &&
      nx_base_packaged_file /etc/apache2/conf-available/php8.3-fpm.conf php8.3-fpm ||
      nx_fatal 'Existing Apache configuration requires operator review.'
  fi
  for package in nexvary freeswitch asterisk; do
    if getent passwd "$package" >/dev/null; then nx_fatal "Existing service account $package requires operator review."; fi
  done
  for path in /etc/freeswitch /var/lib/freeswitch /usr/bin/freeswitch /usr/local/freeswitch /usr/local/freeswitch-dependencies \
    /usr/src/freeswitch-build /usr/local/bin/freeswitch /usr/local/bin/fs_cli \
    /etc/systemd/system/freeswitch.service /var/www/fusionpbx /etc/fusionpbx \
    /usr/share/fusionpbx /usr/local/fusionpbx /var/www/nexvary-cx /opt/nexvary-cx \
    /etc/asterisk /var/lib/asterisk /usr/sbin/asterisk /etc/freepbx.conf \
    /srv/nexvary /srv/cx /etc/nexvary /etc/ssl/nexvary \
    /etc/systemd/system/nexvary-queue.service; do
    [[ ! -e "$path" && ! -L "$path" ]] || nx_fatal "Existing application or PBX state at $path requires operator review."
  done
  nx_base_postgres_check
  nx_base_redis_check
}

nx_base_pg_local_only() {
  local addresses listeners
  addresses=$(nx_base_pg_query postgres -c "SHOW listen_addresses") || return 1
  [[ "$addresses" == '127.0.0.1,::1' || "$addresses" == '127.0.0.1, ::1' ]] || return 1
  listeners=$(ss -H -lntup 'sport = :5432') || return 1
  awk '$5 == "127.0.0.1:5432" {v4=1}
       $5 == "[::1]:5432" {v6=1}
       $5 != "127.0.0.1:5432" && $5 != "[::1]:5432" {bad=1}
       END {exit !(v4 && v6 && !bad)}' <<< "$listeners" && nx_base_listener_owners "$listeners"
}

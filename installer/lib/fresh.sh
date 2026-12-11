#!/bin/bash
# Admission and progress for the pinned standalone fresh installer.
# shellcheck disable=SC2034 # State is shared with the installer entry point.

nx_fresh_debian_base_check() {
  local package entry path expected actual listener_dump databases roles
  local -a required=(nginx nginx-common php8.3-fpm postgresql-16 redis-server redis-tools)
  for package in "${required[@]}"; do
    [[ "$(dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null || true)" == installed ]] ||
      nx_fatal "The Debian base profile requires the installed package $package."
  done

  # Only accept unmodified package defaults; custom vhosts, PHP pools, or DB
  # settings need a reviewed migration path rather than silent adoption.
  for package in nginx nginx-common php8.3-fpm postgresql-16 redis-server; do
    while IFS= read -r entry; do
      [[ "$entry" =~ ^([^[:space:]]+)[[:space:]]+([a-f0-9]{32})([[:space:]].*)?$ ]] || continue
      path="${BASH_REMATCH[1]}"
      expected="${BASH_REMATCH[2]}"
      [[ -f "$path" && ! -L "$path" ]] || continue
      if [[ "$package" == postgresql-16 && "$path" == /etc/postgresql/16/main/postgresql.conf ]]; then
        continue
      fi
      actual=$(md5sum -- "$path") || nx_fatal "Cannot verify packaged configuration $path."
      [[ "${actual%% *}" == "$expected" ]] || nx_fatal "Modified service configuration $path requires operator review."
    done < <(dpkg-query -W -f='${Conffiles}\n' "$package" 2>/dev/null)
  done

  [[ -L /etc/nginx/sites-enabled/default &&
     "$(readlink -f /etc/nginx/sites-enabled/default)" == /etc/nginx/sites-available/default ]] ||
    nx_fatal 'The Debian default Nginx site is not the sole enabled site.'
  [[ -d /etc/nginx/sites-enabled ]] || nx_fatal 'The Debian Nginx site directory is missing.'
  local enabled_count
  enabled_count=$(find /etc/nginx/sites-enabled -mindepth 1 -maxdepth 1 -printf x | wc -c)
  [[ "$enabled_count" == 1 ]] || nx_fatal 'Custom Nginx sites require operator review.'

  local pool_count
  pool_count=$(find /etc/php/8.3/fpm/pool.d -mindepth 1 -maxdepth 1 -type f -printf x 2>/dev/null | wc -c)
  [[ "$pool_count" == 1 && -f /etc/php/8.3/fpm/pool.d/www.conf ]] ||
    nx_fatal 'Custom PHP-FPM pools require operator review.'
  for package in nexvary freeswitch; do
    if getent passwd "$package" >/dev/null; then nx_fatal "Existing service account $package requires operator review."; fi
  done

  listener_dump=$(ss -H -lntup 2>/dev/null) || nx_fatal 'Unable to inspect service listeners.'
  awk '{ port=$5; sub(/^.*:/,"",port); process=substr($0,index($0,"users:"));
    if ((port==80 && process !~ /^users:\(\("nginx",/) ||
         (port==5432 && process !~ /^users:\(\("postgres",/) ||
         (port==6379 && process !~ /^users:\(\("redis-server",/)) bad=1 }
    END { exit bad }' <<< "$listener_dump" ||
    nx_fatal 'A base-service port is owned by an unexpected process.'

  local clusters
  clusters=$(pg_lsclusters --no-header 2>/dev/null) || nx_fatal 'Cannot inspect PostgreSQL clusters.'
  [[ "$(awk '$1==16 && $2=="main" && $3==5432 && $4=="online" && $6=="/var/lib/postgresql/16/main" {n++} END {print n+0}' <<< "$clusters")" == 1 &&
     "$(awk 'NF {n++} END {print n+0}' <<< "$clusters")" == 1 ]] ||
    nx_fatal 'The Debian base profile requires exactly one online PostgreSQL 16/main cluster on port 5432.'
  databases=$(runuser -u postgres -- psql -XwAt -h /var/run/postgresql -p 5432 -d postgres \
    -c 'SELECT datname FROM pg_database WHERE datistemplate=false ORDER BY datname' 2>/dev/null) ||
    nx_fatal 'Cannot inventory existing PostgreSQL databases.'
  [[ "$databases" == $'postgres' ]] || nx_fatal 'Existing PostgreSQL databases require operator review.'
  roles=$(runuser -u postgres -- psql -XwAt -h /var/run/postgresql -p 5432 -d postgres \
    -c "SELECT rolname FROM pg_roles WHERE rolcanlogin AND rolname !~ '^pg_' ORDER BY rolname" 2>/dev/null) ||
    nx_fatal 'Cannot inventory existing PostgreSQL login roles.'
  [[ "$roles" == postgres ]] || nx_fatal 'Existing PostgreSQL login roles require operator review.'
  local pg_settings unknown_pg_settings
  pg_settings=$(runuser -u postgres -- psql -XwAt -h /var/run/postgresql -p 5432 -d postgres \
    -c "SELECT current_setting('listen_addresses'), current_setting('port'), current_setting('max_connections'), current_setting('shared_buffers')" 2>/dev/null) ||
    nx_fatal 'Cannot verify PostgreSQL network and resource settings.'
  [[ "$pg_settings" == $'*|5432|100|128MB' || "$pg_settings" == $'localhost|5432|100|128MB' ]] ||
    nx_fatal 'PostgreSQL settings differ from the approved local base profile.'
  unknown_pg_settings=$(runuser -u postgres -- psql -XwAt -h /var/run/postgresql -p 5432 -d postgres \
    -c "SELECT count(*) FROM pg_file_settings WHERE sourcefile='/etc/postgresql/16/main/postgresql.conf' AND (error IS NOT NULL OR name NOT IN ('data_directory','hba_file','ident_file','external_pid_file','port','max_connections','unix_socket_directories','ssl','shared_buffers','dynamic_shared_memory_type','max_wal_size','min_wal_size','listen_addresses','cluster_name','include_dir'))" 2>/dev/null) ||
    nx_fatal 'Cannot verify the PostgreSQL configuration file.'
  [[ "$unknown_pg_settings" == 0 && ! -s /etc/postgresql/16/main/postgresql.auto.conf ]] ||
    nx_fatal 'Custom PostgreSQL settings require operator review.'
  if [[ -d /etc/postgresql/16/main/conf.d ]]; then
    [[ -z "$(find /etc/postgresql/16/main/conf.d -mindepth 1 -maxdepth 1 -print -quit)" ]] ||
      nx_fatal 'Custom PostgreSQL configuration fragments require operator review.'
  fi
  [[ ! -e /var/lib/redis/dump.rdb && ! -e /var/lib/redis/appendonly.aof &&
     ! -e /var/lib/redis/appendonlydir ]] || nx_fatal 'Existing Redis data requires operator review.'

  for path in /etc/freeswitch /usr/local/freeswitch /usr/local/freeswitch-dependencies \
    /usr/src/freeswitch-build /usr/local/bin/freeswitch /usr/local/bin/fs_cli \
    /etc/systemd/system/freeswitch.service /var/www/fusionpbx /etc/fusionpbx \
    /usr/share/fusionpbx /usr/local/fusionpbx /var/www/nexvary-cx /opt/nexvary-cx \
    /etc/nexvary /etc/systemd/system/nexvary-queue.service; do
    [[ ! -e "$path" && ! -L "$path" ]] || nx_fatal "Existing application or PBX state at $path requires operator review."
  done
}

nx_fresh_conflict() {
  local previous="$1" listeners suspicious path
  for path in /var/www/fusionpbx /usr/share/fusionpbx /etc/fusionpbx /usr/local/fusionpbx; do
    [[ ! -e "$path" && ! -L "$path" ]] || nx_fatal 'FusionPBX inventory detected. Use the read-only legacy assessment.'
  done
  listeners=$(ss -H -lntup 2>/dev/null) || nx_fatal 'Unable to inspect local TCP and UDP listeners.'
  suspicious=$(awk -v step="$previous" '{
    port = $5; sub(/^.*:/, "", port)
    if (port ~ /^(80|443|5432|6379|8021|5060|5061|5070|5080|5081|7443)$/ ||
        ($1 == "udp" && port >= 16384 && port <= 32768)) {
      process = substr($0, index($0, "users:"))
      if ((step >= 1 || profile == "debian-base") && port == 80 && process ~ /^users:\(\("nginx",/) next
      if (step >= 5 && port == 443 && process ~ /^users:\(\("nginx",/) next
      if ((step >= 1 || profile == "debian-base") && port == 5432 && process ~ /^users:\(\("postgres",/) next
      if ((step >= 1 || profile == "debian-base") && port == 6379 && process ~ /^users:\(\("redis-server",/) next
      if (step >= 3 && process ~ /^users:\(\("freeswitch",/ &&
          port !~ /^(80|443|5432|6379)$/) next
      print $1, port
    }
  }' profile="${NX_FRESH_PROFILE:-}" <<< "$listeners" | sort -u)
  [[ -z "$suspicious" ]] || nx_fatal "Conflicting listener(s), protocol and port: ${suspicious//$'\n'/, }."

  if (( previous == 0 )); then
    if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
      nx_fresh_debian_base_check
      return 0
    fi
    for path in /etc/freeswitch /usr/local/freeswitch /usr/local/freeswitch-dependencies \
      /usr/src/freeswitch-build /usr/local/bin/freeswitch /usr/local/bin/fs_cli /etc/nginx /etc/apache2 /etc/redis /etc/postgresql \
      /var/lib/postgresql /var/lib/redis /etc/php /etc/ssl/nexvary \
      /etc/systemd/system/freeswitch.service; do
      [[ ! -e "$path" && ! -L "$path" ]] || nx_fatal "Existing service files at $path require operator review."
    done
    if [[ "${NX_OS_CODENAME:-}" == trixie && ( -e /usr/local/bin/composer || -L /usr/local/bin/composer ) ]]; then
      nx_fatal 'An existing local Composer executable requires operator review.'
    fi
    local account
    for account in nexvary freeswitch postgres redis; do
      if getent passwd "$account" >/dev/null; then nx_fatal "Existing service account $account requires operator review."; fi
    done
  fi
}

nx_fresh_preflight() {
  local runtime source_path memory path free_kib tool
  nx_fresh_platform || nx_fatal 'The two-command fresh installer requires Debian 12 or Debian 13.8, amd64.'
  runtime=$(systemctl show --property=SystemState --value 2>/dev/null) ||
    nx_fatal 'An operational systemd host is required.'
  [[ "$runtime" == running || "$runtime" == degraded ]] || nx_fatal 'An operational systemd host is required.'
  for tool in ss git curl openssl; do
    command -v "$tool" >/dev/null || nx_fatal "Missing base tool $tool. Prepare the documented Debian prerequisites."
  done
  (( $(nproc) >= 2 )) || nx_fatal 'At least two vCPUs are required for the standalone build.'
  memory=$(nx_fs_memory_kib)
  [[ "$memory" =~ ^[0-9]+$ ]] && (( memory >= 1800000 )) ||
    nx_fatal 'At least 2 GB RAM is required for the standalone build.'
  local -A checked_filesystems=()
  for path in /var/www /usr/local /usr/src /var/cache /var/tmp /opt; do
    while [[ ! -d "$path" ]]; do path=$(dirname -- "$path"); done
    read -r source_path free_kib < <(df -Pk -- "$path" | awk 'NR==2 {print $1, $4}') ||
      nx_fatal "Unable to inspect available disk space at $path."
    [[ -v checked_filesystems[$source_path] ]] && continue
    checked_filesystems[$source_path]=1
    [[ "$free_kib" =~ ^[0-9]+$ ]] && (( free_kib >= 20 * 1024 * 1024 )) ||
      nx_fatal "Less than 20 GiB available on the filesystem for $path."
  done
  if ! getent ahosts "$NX_DOMAIN" >/dev/null; then
    nx_fatal 'The hostname does not resolve on the host. Configure local resolution for CDR delivery before installing.'
  fi
}

nx_fresh_check_source() (
  local target="$1" repository="${2:-$NX_REPO_URL}" label="${3:-application}" probe resolved
  command -v git >/dev/null || nx_fatal 'Git is required to verify the application source. Run the bootstrap first.'
  probe=$(mktemp -d) || nx_fatal 'Could not stage the application source check.'
  trap 'rm -rf -- "$probe"' EXIT
  export GIT_TERMINAL_PROMPT=0
  if ! git -C "$probe" init --quiet --bare ||
     ! timeout --kill-after=5s 60s git -C "$probe" fetch --quiet --depth=1 --filter=tree:0 \
       "$repository" "$target" >/dev/null 2>&1 ||
     ! resolved=$(git -C "$probe" rev-parse --verify 'FETCH_HEAD^{commit}' 2>/dev/null) ||
     [[ "$resolved" != "$target" ]]; then
    nx_fatal "Could not fetch the pinned $label commit $target. Verify availability from the approved source before retrying."
  fi
)

nx_fresh_write_progress() {
  local next="$1" pending
  pending=$(mktemp -- "$NX_FRESH_DIR/.progress.XXXXXX")
  printf '%s %s\n' "$NX_FRESH_ID" "$next" > "$pending"
  mv -Tf -- "$pending" "$NX_FRESH_DIR/progress"
  NX_FRESH_STEP="$next"
}

nx_fresh_admit() {
  local release="$1" mode="${2:-}" identity='' layout="$NX_OP_LAYOUT" app_url
  NX_FRESH_ID=$(printf '%s\n' "$release" "$NX_DOMAIN" "$NX_HTTPS" "${NX_CERTBOT_EMAIL:-}" "${NX_FRESH_PROFILE:-}" | sha256sum)
  NX_FRESH_ID="${NX_FRESH_ID%% *}"
  NX_FRESH_STEP=1
  if [[ -e "$NX_FRESH_DIR" || -L "$NX_FRESH_DIR" ]]; then
    [[ -d "$NX_FRESH_DIR" && ! -L "$NX_FRESH_DIR" && -O "$NX_FRESH_DIR" &&
       "$(stat -c %a -- "$NX_FRESH_DIR")" == 700 ]] || nx_fatal 'Unsafe installation state directory.'
  fi
  if [[ -e "$NX_FRESH_DIR/progress" || -L "$NX_FRESH_DIR/progress" ]]; then
    [[ -f "$NX_FRESH_DIR/progress" && ! -L "$NX_FRESH_DIR/progress" && -O "$NX_FRESH_DIR/progress" ]] ||
      nx_fatal 'Unsafe installation progress file.'
    read -r identity NX_FRESH_STEP < "$NX_FRESH_DIR/progress"
    [[ "$identity" == "$NX_FRESH_ID" && "$NX_FRESH_STEP" =~ ^[1-8]$ ]] ||
      nx_fatal 'An existing installation attempt has different release or options. Use status and review the host.'
    case "$layout" in
      fresh|unclassified|legacy|native) ;;
      *) nx_fatal 'The installation inventory changed. Review status before retrying.' ;;
    esac
    if [[ -e /opt/nexvary-cx || -L /opt/nexvary-cx || ${#NX_OP_LEGACY_PATHS[@]} -ne 0 ]]; then
      nx_fatal 'A legacy deployment appeared after the first attempt. Inspect it before retrying.'
    fi
    if [[ "$layout" == native && ( "$NX_OP_DOMAIN" != "$NX_DOMAIN" || "$NX_OP_REVISION" != "$release" ) ]]; then
      nx_fatal 'The installed domain or revision has changed. Use status and review the host.'
    fi
    if [[ -e "$NX_APP_DIR" || -L "$NX_APP_DIR" ]]; then
      (( NX_FRESH_STEP >= 4 )) && [[ -d "$NX_APP_DIR" && ! -L "$NX_APP_DIR" &&
        -d "$NX_APP_DIR/.git" && ! -L "$NX_APP_DIR/.git" && -f "$NX_APP_DIR/artisan" ]] &&
        [[ "$(git -c "safe.directory=$NX_APP_DIR" -C "$NX_APP_DIR" rev-parse --verify HEAD 2>/dev/null)" == "$release" ]] ||
        nx_fatal 'The application checkout is incomplete or its revision changed. Review the owned staging directories.'
      if [[ -e "$NX_APP_DIR/.env" || -L "$NX_APP_DIR/.env" ]] || (( NX_FRESH_STEP >= 5 )); then
        app_url=$(nx_op_env_value APP_URL "$NX_APP_DIR/.env")
        [[ "$app_url" == "http://$NX_DOMAIN" || "$app_url" == "https://$NX_DOMAIN" ]] ||
          nx_fatal 'The application URL or configuration changed. Review the host before retrying.'
      fi
    elif (( NX_FRESH_STEP >= 5 )); then
      nx_fatal 'The previously deployed application tree is missing. Review recovery before retrying.'
    fi
    if (( NX_FRESH_STEP == 8 )); then
      [[ "$layout" == native && "$NX_OP_SCHEME" == https ]] || nx_fatal 'The completed installation needs operator review.'
      return 0
    fi
    if [[ "$mode" != precheck ]]; then nx_fresh_conflict "$NX_FRESH_STEP"; fi
  else
    [[ "$layout" == fresh ]] || nx_fatal 'The deployment is no longer eligible for a fresh installation. Use status or the reviewed maintenance procedure.'
    [[ "$mode" != precheck ]] || return 0
    nx_fresh_conflict 0
    if nx_has_existing_certificate && [[ "$NX_HTTPS" != existing-cert ]]; then
      nx_fatal 'An existing certificate was found. Review it and use --https=existing-cert to reuse it.'
    fi
    if [[ "$NX_HTTPS" == existing-cert ]]; then
      local certificate
      certificate=$(nx_existing_certificate_path)
      nx_validate_existing_certificate "$NX_DOMAIN" "$certificate/fullchain.pem" "$certificate/privkey.pem" ||
        nx_fatal 'The existing certificate or private key failed validation.'
    fi
    install -d -m 0700 -- "$NX_FRESH_DIR"
    nx_fresh_write_progress 1
  fi
}

nx_fresh_phase() {
  local number="$1" name="$2"
  shift 2
  if (( NX_FRESH_STEP > number )); then
    nx_info "stage=$name result=previously_completed"
    return 0
  fi
  NX_STAGE="$name"
  nx_section "stage=$name result=started"
  "$@"
  nx_fresh_write_progress "$((number + 1))"
  nx_ok "stage=$name result=completed"
}

nx_fresh_freeswitch() {
  nx_create_app_user
  # Recover a completed source installation whose service did not start.
  if [[ -s /etc/nexvary/freeswitch.conf && -x "$NX_FS_INSTALL_PREFIX/bin/freeswitch" &&
        -f /etc/systemd/system/freeswitch.service && ! -L /etc/systemd/system/freeswitch.service ]]; then
    systemctl daemon-reload
    systemctl enable freeswitch --now
  elif nx_fs_published_for_run; then
    nx_activate_built_freeswitch
  else
    [[ ! -e /etc/freeswitch && ! -L /etc/freeswitch ]] ||
      nx_fatal 'An unmanaged FreeSWITCH configuration appeared. Review it before retrying.'
    nx_install_freeswitch_from_source
  fi
  nx_verify_freeswitch
}

nx_fresh_app() {
  local target="$1" elapsed=0
  if [[ ! -d "$NX_APP_DIR" ]]; then nx_deploy_app "$target"; fi
  nx_generate_env
  until pg_isready -q -h 127.0.0.1 -p 5432; do
    (( elapsed < 30 )) || nx_fatal 'PostgreSQL did not become ready. Review the PostgreSQL unit.'
    elapsed=$((elapsed + 1))
    sleep 1
  done
  local server_version
  server_version=$(runuser -u postgres -- psql -XwAt -h /var/run/postgresql -p 5432 \
    -d postgres -c 'show server_version_num' 2>/dev/null) ||
    nx_fatal 'Could not identify the local PostgreSQL cluster on port 5432.'
  [[ "$server_version" =~ ^16[0-9]{4}$ ]] || nx_fatal 'PostgreSQL 16 must own local port 5432.'
  nx_configure_postgresql
  nx_configure_redis
  nx_set_permissions
  nx_run_migrations
  nx_fresh_create_owner
  if [[ -n "${NX_APP_STAGE:-}" ]]; then nx_finalize_app_deploy; fi
}

nx_fresh_open_owner_terminal() {
  [[ "${NX_OWNER_INTERACTIVE:-0}" == 1 && -z "${CI:-}" ]] ||
    nx_fatal 'Use an interactive SSH terminal to receive the initial owner credential.'
  exec 8>/dev/tty || nx_fatal 'The initial owner credential requires an accessible terminal.'
  [[ -t 8 ]] || nx_fatal 'The initial owner credential requires an accessible terminal.'
}

nx_fresh_create_owner() {
  local password_file="$NX_FRESH_DIR/owner-password.pending" staged
  if [[ ! -e "$password_file" && ! -L "$password_file" ]]; then
    staged=$(mktemp "$NX_FRESH_DIR/.owner-password.XXXXXX")
    if ! openssl rand -hex 32 > "$staged" || ! grep -Eq '^[0-9a-f]{64}$' "$staged"; then
      rm -f -- "$staged"
      nx_fatal 'Secure initial owner password generation failed.'
    fi
    mv -Tf -- "$staged" "$password_file"
  fi
  [[ -f "$password_file" && ! -L "$password_file" && -O "$password_file" &&
     "$(stat -c %a -- "$password_file")" == 600 &&
     "$(wc -c < "$password_file")" == 65 ]] ||
    nx_fatal 'The pending owner credential is unsafe. Keep the installer state for recovery.'
  runuser -u "$NX_APP_USER" -- php8.3 "$NX_APP_DIR/artisan" nexvary:install-native-owner \
    < "$password_file" >/dev/null 2>&1 ||
    nx_fatal 'Initial owner provisioning failed. The credential and progress remain protected for the same attempt.'
}

nx_fresh_display_owner() {
  local password_file="$NX_FRESH_DIR/owner-password.pending" descriptor
  [[ -e "$password_file" || -L "$password_file" ]] || return 0
  [[ -t 8 && -f "$password_file" && ! -L "$password_file" && -O "$password_file" &&
     "$(stat -c %a -- "$password_file")" == 600 ]] ||
    nx_fatal 'Reconnect from an interactive SSH terminal to recover the pending owner credential.'
  exec {descriptor}< "$password_file"
  # Consume the on-disk copy before delivery. The terminal is the only output.
  rm -- "$password_file"
  if ! { printf '\nInitial owner login: nexvary.com\nInitial owner password: '; cat <&"$descriptor"; } >&8; then
    nx_fatal 'Owner credential delivery failed. The installed account requires local operator recovery.'
  fi
  exec {descriptor}<&-
}

nx_fresh_web() {
  nx_configure_php_fpm
  case "$NX_HTTPS" in
    existing-cert) nx_configure_nginx_https ;;
    self) nx_configure_https_selfsigned ;;
    certbot)
      if nx_has_existing_certificate; then
        nx_configure_nginx_https
      else
        local acme_result=0
        # This nginx was installed on the blank host by this transaction.
        # Give port 80 to the temporary standalone ACME listener only.
        systemctl stop nginx
        certbot certonly --standalone --non-interactive --agree-tos \
          --email "$NX_CERTBOT_EMAIL" -d "$NX_DOMAIN" >/dev/null 2>&1 || acme_result=$?
        systemctl start nginx
        (( acme_result == 0 )) ||
          nx_fatal 'Certbot failed. Confirm public DNS and inbound TCP/80. Review the private Certbot log.'
        nx_configure_nginx_https
      fi ;;
  esac
  [[ "${NX_HTTPS_ACTIVE:-}" == yes ]] || nx_fatal 'HTTPS has not been activated. Correct the certificate error and retry.'
  [[ -f "$NX_FS_INSTALL_PREFIX/mod/mod_xml_cdr.so" ]] ||
    nx_fatal 'The native FreeSWITCH XML CDR module is missing.'
  nx_prepare_native_cdr
  nx_cache_app
}

nx_fresh_services() {
  nx_install_queue_worker
  nx_install_scheduler
}

nx_fresh_verify() {
  local certificate ca=''
  NX_OP_DOMAIN="$NX_DOMAIN"
  NX_OP_SCHEME=https
  certificate=$(nx_native_tls_directory "$NX_DOMAIN") || nx_fatal 'The active TLS files failed validation.'
  if [[ "$certificate" == /etc/ssl/nexvary/* ]]; then ca="$certificate/fullchain.pem"; fi
  nx_op_verify "$ca" || nx_fatal 'Local acceptance failed. Use sudo nexvary diagnose.'
}

nx_fresh_finalize() {
  nx_fresh_verify
  NX_DEPLOYED_COMMIT=$(git -c "safe.directory=$NX_APP_DIR" -C "$NX_APP_DIR" rev-parse --verify HEAD)
  [[ "$NX_DEPLOYED_COMMIT" == "$1" ]] || nx_fatal 'The installed checkout no longer matches the pinned commit.'
  nx_record_installed_sha
  rm -f -- "$NX_FRESH_DIR/database-password"
}

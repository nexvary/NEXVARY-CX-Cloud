#!/bin/bash
# Admission and progress for the pinned standalone fresh installer.
# shellcheck disable=SC2034 # State is shared with the installer entry point.

# shellcheck source=installer/lib/debian-base.sh
source "$(dirname -- "${BASH_SOURCE[0]}")/debian-base.sh"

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

  if (( previous <= 1 )) && [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
    nx_fresh_debian_base_check "$listeners"
    nx_base_local_composer || nx_fatal 'An existing local Composer executable requires operator review.'
    return 0
  fi

  if (( previous == 0 )); then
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

nx_fresh_summary() {
  local system=unavailable dns=unresolved path free source_path
  local -A seen=()
  system=$(systemctl show --property=SystemState --value 2>/dev/null) || system=unavailable
  nx_section "Host requirements and detected resources"
  nx_info "Required: Debian 12 or 13.8 amd64, systemd, 2 vCPUs, 2 GB RAM (1800000 KiB effective), 20 GiB free per filesystem"
  nx_info "Detected: ${NX_OS_ID:-unknown} $(cat /etc/debian_version 2>/dev/null || echo unknown) $(dpkg --print-architecture), systemd=$system, vCPUs=$(nproc), effective_RAM_KiB=$(nx_fs_memory_kib)"
  for path in /var/www /usr/local /usr/src /var/cache /var/tmp /opt; do
    while [[ ! -d "$path" ]]; do path=$(dirname -- "$path"); done
    if read -r source_path free < <(df -Pk -- "$path" | awk 'NR==2 {print $1, $4}'); then
      [[ ! -v seen[$source_path] ]] || continue
      seen[$source_path]=1
      nx_info "Disk: path=$path free_KiB=$free required_KiB=20971520"
    else
      nx_warn "Cannot read free space at $path"
    fi
  done
  getent ahosts "$NX_DOMAIN" >/dev/null && dns=resolved
  nx_info "DNS: $NX_DOMAIN local_resolution=$dns | TLS: $NX_HTTPS"
  case "$NX_HTTPS" in
    certbot) nx_info 'ACME requires public DNS pointing here, inbound TCP 80 and a valid email. Local resolution alone cannot confirm public access.' ;;
    existing-cert) nx_info 'The existing certificate must match the domain and private key and pass chain validation.' ;;
    self) nx_warn 'Self-signed HTTPS is for isolated tests. Browsers will not trust it by default.' ;;
  esac
  nx_info "Checking existing services and port ownership (profile=${NX_FRESH_PROFILE:-strict}). Review conflicts before retrying."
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
  (( $(nproc) >= 2 )) || nx_fatal 'At least two vCPUs are required for installation.'
  memory=$(nx_fs_memory_kib)
  [[ "$memory" =~ ^[0-9]+$ ]] && (( memory >= 1800000 )) ||
    nx_fatal 'At least 2 GB RAM is required for installation.'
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
  local -a options=("$release" "$NX_DOMAIN" "$NX_HTTPS" "${NX_CERTBOT_EMAIL:-}")
  if [[ -n "${NX_FRESH_PROFILE:-}" ]]; then options+=("$NX_FRESH_PROFILE"); fi
  if [[ -n "${NX_FRESH_PCRE2:-}" ]]; then options+=("pcre2=$NX_FRESH_PCRE2"); fi
  if [[ -n "${NX_FRESH_SMTP_HOST:-}" ]]; then options+=("smtp=$NX_FRESH_SMTP_HOST"); fi
  NX_FRESH_ID=$(printf '%s\n' "${options[@]}" | sha256sum)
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
    if [[ "$mode" != precheck || ( "${NX_FRESH_PROFILE:-}" == debian-base && "$NX_FRESH_STEP" == 1 ) ]]; then
      nx_fresh_conflict "$NX_FRESH_STEP"
    fi
  else
    [[ "$layout" == fresh ]] || nx_fatal 'The deployment is no longer eligible for a fresh installation. Use status or the reviewed maintenance procedure.'
    nx_fresh_conflict 0
    if [[ "$mode" == precheck ]]; then
      return 0
    fi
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

# Whole-second phase samples from KVM run 48962196693, commit 023ae6e.
# Estimate remaining stages only. Network and ACME latency are not calibrated.
nx_fresh_eta() {
  local stage=$1 remaining=0 index ram
  local -a durations
  [[ "${NX_HTTPS:-}" == existing-cert && "$(nproc)" == 2 && "$stage" =~ ^[1-7]$ ]] || return 1
  ram=$(nx_fs_memory_kib) || return 1
  [[ "$ram" =~ ^[0-9]+$ ]] && (( ram >= 1800000 && ram <= 2097152 )) || return 1
  case "${NX_OS_CODENAME:-}:${NX_FRESH_PROFILE:-strict}:${NX_FRESH_PCRE2:-}" in
    trixie:debian-base:) durations=(11 3 7 6 3 1 0) ;;
    trixie:strict:10.49) durations=(37 1 7 7 4 1 0) ;;
    bookworm:debian-base:) durations=(12 3 9 8 3 1 0) ;;
    bookworm:strict:10.49) durations=(27 0 9 6 4 0 0) ;;
    *) return 1 ;;
  esac
  for ((index=stage-1; index<7; index++)); do
    remaining=$((remaining + durations[index]))
  done
  (( remaining > 0 )) || return 1
  printf '~%ss (lab estimate, network varies)' "$(( (remaining + 9) / 10 * 10 ))"
}

nx_fresh_phase() {
  local number="$1" name="$2"
  shift 2
  if (( NX_FRESH_STEP > number )); then
    nx_info "stage=$name result=previously_completed"
    return 0
  fi
  local started=$SECONDS eta
  eta=$(nx_fresh_eta "$number") || eta=unavailable
  NX_STAGE="$name"
  nx_section "stage=$name result=started progress=$(( (number - 1) * 100 / 7 ))% ($((number-1))/7 stages) ETA=$eta"
  "$@"
  nx_fresh_write_progress "$((number + 1))"
  nx_ok "stage=$name result=completed progress=$((number * 100 / 7))% ($number/7 stages) elapsed_seconds=$((SECONDS - started))"
}

nx_fresh_freeswitch() {
  nx_create_app_user
  # Bind retries to the same signed binary package, including after activation failed.
  local names digest marker="$NX_FS_INSTALL_PREFIX/.nexvary-package"
  names=$(nx_package_files "$NX_RELEASE_COMMIT" "$NX_OS_CODENAME")
  digest=$(sha256sum < "$INSTALLER_DIR/native/${names%%$'\n'*}")
  if [[ -e "$NX_FS_INSTALL_PREFIX" || -L "$NX_FS_INSTALL_PREFIX" ]]; then
    [[ ! -L "$NX_FS_INSTALL_PREFIX" && -f "$marker" && ! -L "$marker" && -O "$marker" &&
       "$(<"$marker")" == "$digest" ]] && nx_fs_published_for_run ||
      nx_fatal 'Existing FreeSWITCH runtime does not match the verified package.'
  fi
  if [[ -s /etc/nexvary/freeswitch.conf && -x "$NX_FS_INSTALL_PREFIX/bin/freeswitch" &&
        -f /etc/systemd/system/freeswitch.service && ! -L /etc/systemd/system/freeswitch.service ]]; then
    systemctl daemon-reload
    systemctl enable freeswitch --now
  elif nx_fs_published_for_run; then
    nx_activate_built_freeswitch
  else
    [[ ! -e /etc/freeswitch && ! -L /etc/freeswitch ]] ||
      nx_fatal 'An unmanaged FreeSWITCH configuration appeared. Review it before retrying.'
    if ! id freeswitch >/dev/null 2>&1; then
      useradd --system --user-group --home-dir "$NX_FS_INSTALL_PREFIX" --no-create-home \
        --shell /usr/sbin/nologin --comment 'FreeSWITCH softswitch' freeswitch
    fi
    nx_unpack_native_freeswitch "$INSTALLER_DIR" "$NX_RELEASE_COMMIT" "$NX_OS_CODENAME" ||
      nx_fatal 'The signed FreeSWITCH package could not be staged safely.'
    nx_activate_built_freeswitch
  fi
  nx_verify_freeswitch
}

nx_fresh_app() {
  local target="$1" elapsed=0
  if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
    nx_base_pg_local_only || nx_fatal 'PostgreSQL must remain confined to loopback before application setup.'
  fi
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

# Debian's admitted default site and the managed HTTPS site serve the same
# HTTP-01 path. Keep Nginx on port 80 for both issuance and future renewals.
nx_fresh_issue_certbot() {
  local path root=/var/www/html
  for path in /var/www "$root" "$root/.well-known" "$root/.well-known/acme-challenge"; do
    if [[ ! -e "$path" && ! -L "$path" && "$path" == "$root/"* ]]; then continue; fi
    [[ -d "$path" && ! -L "$path" && -O "$path" ]] && nx_base_protected_mode "$path" ||
      nx_fatal 'The HTTP challenge path is missing or unsafe. Review the Debian webroot.'
  done
  systemctl is-active --quiet nginx ||
    nx_fatal 'Nginx must serve the HTTP challenge on port 80. Review its status.'
  certbot certonly --webroot --webroot-path "$root" --non-interactive --agree-tos \
    --deploy-hook '/usr/sbin/nginx -t && /usr/bin/systemctl reload nginx' \
    --email "$NX_CERTBOT_EMAIL" -d "$NX_DOMAIN" >/dev/null 2>&1 ||
    nx_fatal 'Certbot failed. Confirm public DNS and inbound TCP/80. Review the private Certbot log.'
}

nx_fresh_web() {
  nx_configure_php_fpm
  case "$NX_HTTPS" in
    existing-cert) nx_configure_nginx_https ;;
    self) nx_configure_https_selfsigned ;;
    certbot)
      if ! nx_has_existing_certificate; then nx_fresh_issue_certbot; fi
      nx_configure_nginx_https ;;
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
  nx_op_sofia fax && [[ -x /usr/bin/gs && -x /usr/bin/tiff2pdf && ! -L /var/lib/nexvary-fax &&
    $(stat -c '%U:%G:%a' /var/lib/nexvary-fax) == root:nexvary-pbx:2770 ]] &&
    runuser -u "$NX_APP_USER" -- test -w /var/lib/nexvary-fax &&
    runuser -u freeswitch -- test -w /var/lib/nexvary-fax ||
    nx_fatal 'Native fax requires mod_spandsp, both converters and writable private storage.'
  nx_ok 'Local fax prerequisites verified. Provider delivery requires separate testing.'
  if [[ -n "${NX_FRESH_SMTP_HOST:-}" ]]; then
    [[ $(nx_op_env_value NEXVARY_SMTP_ADMIN_HOSTS "$NX_APP_DIR/.env") == "$NX_FRESH_SMTP_HOST" ]] ||
      nx_fatal 'SMTP host approval does not match the installation request.'
    nx_info 'SMTP host approved. Complete credentials and recipient verification in Email settings.'
  else
    nx_info 'SMTP delivery not tested. Authorize a host with NEXVARY_SMTP_ADMIN_HOSTS before configuration.'
  fi
}

nx_fresh_finalize() {
  nx_fresh_verify
  NX_DEPLOYED_COMMIT=$(git -c "safe.directory=$NX_APP_DIR" -C "$NX_APP_DIR" rev-parse --verify HEAD)
  [[ "$NX_DEPLOYED_COMMIT" == "$1" ]] || nx_fatal 'The installed checkout no longer matches the pinned commit.'
  nx_record_installed_sha
  rm -f -- "$NX_FRESH_DIR/database-password"
  if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then rm -f -- "$NX_FRESH_DIR/composer.phar"; fi
}

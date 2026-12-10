#!/usr/bin/env bash
# OS and hardware detection module

set -euo pipefail

# ── Outputs (populated by nx_detect_os) ───────────────────────────────────────
NX_OS_ID=''         # e.g. debian, centos
NX_OS_CODENAME=''   # e.g. bookworm, trixie, stream9
NX_OS_VERSION=''    # e.g. 12, 13, 9, 10
NX_ARCH=''          # amd64 | arm64
NX_PKG_MGR=''       # apt | dnf
NX_SUPPORTED=''     # yes | partial | no

# Minimum requirements
readonly NX_MIN_RAM_MB=1024
readonly NX_MIN_DISK_GB=10
readonly NX_MIN_PHP='8.3'

# ── OS detection ──────────────────────────────────────────────────────────────

nx_detect_os() {
  if [[ ! -f /etc/os-release ]]; then
    NX_SUPPORTED='no'
    nx_error "/etc/os-release not found — cannot detect OS"
    return 1
  fi

  # shellcheck source=/dev/null
  source /etc/os-release

  NX_OS_ID="${ID:-unknown}"
  NX_OS_VERSION="${VERSION_ID:-unknown}"
  NX_OS_CODENAME="${VERSION_CODENAME:-}"

  NX_ARCH="$(uname -m)"
  case "$NX_ARCH" in
    x86_64)   NX_ARCH='amd64' ;;
    aarch64)  NX_ARCH='arm64' ;;
    *)        NX_ARCH="$NX_ARCH" ;;
  esac

  case "$NX_OS_ID" in
    debian)
      NX_PKG_MGR='apt'
      case "$NX_OS_VERSION" in
        12)
          NX_OS_CODENAME='bookworm'
          NX_SUPPORTED='yes'
          ;;
        13)
          NX_OS_CODENAME='trixie'
          NX_SUPPORTED='yes'
          ;;
        11)
          NX_OS_CODENAME='bullseye'
          NX_SUPPORTED='partial'
          nx_warn "Debian 11 (Bullseye) is nearing EOL. Consider upgrading to Debian 12."
          ;;
        *)
          NX_SUPPORTED='no'
          nx_warn "Debian $NX_OS_VERSION is not a supported release."
          ;;
      esac
      ;;

    ubuntu)
      NX_PKG_MGR='apt'
      case "$NX_OS_VERSION" in
        24.04) NX_OS_CODENAME='noble';    NX_SUPPORTED='yes' ;;
        22.04) NX_OS_CODENAME='jammy';    NX_SUPPORTED='partial' ;;
        *)
          NX_SUPPORTED='partial'
          nx_warn "Ubuntu $NX_OS_VERSION is not an explicitly tested release."
          ;;
      esac
      ;;

    centos|rhel|rocky|almalinux|fedora)
      # RHEL-family distributions are not supported.
      # Owner decision (Stage 2): NEXVARY CX Cloud supports Debian 12/13 and
      # Ubuntu 24.04 LTS only. CentOS and all RHEL-based variants are excluded
      # from the current release.
      NX_SUPPORTED='no'
      nx_error "NEXVARY CX Cloud does not support $NX_OS_ID $NX_OS_VERSION."
      nx_error "Supported platforms: Debian 12, Debian 13, Ubuntu 24.04 LTS."
      return 1
      ;;

    *)
      NX_SUPPORTED='no'
      nx_error "Unsupported OS: $NX_OS_ID $NX_OS_VERSION"
      return 1
      ;;
  esac
}

# Fresh installation has stricter platform requirements than inventory and maintenance.
nx_fresh_platform() {
  [[ "$NX_OS_ID:$NX_ARCH" == debian:amd64 &&
     "$(dpkg --print-architecture 2>/dev/null)" == amd64 ]] || return 1
  case "$NX_OS_VERSION:$NX_OS_CODENAME" in
    12:bookworm) return 0 ;;
    13:trixie) [[ -r /etc/debian_version && "$(< /etc/debian_version)" == 13.8 ]] ;;
    *) return 1 ;;
  esac
}

# ── Hardware checks ────────────────────────────────────────────────────────────

nx_check_hardware() {
  local ram_mb disk_gb ram_ok disk_ok
  ram_mb="$(awk '/MemTotal/ { printf "%d", $2/1024 }' /proc/meminfo 2>/dev/null || echo 0)"
  disk_gb="$(df -BG / 2>/dev/null | awk 'NR==2 { gsub(/G/,"",$4); print $4 }' || echo 0)"

  ram_ok='yes'; disk_ok='yes'
  if [[ "$ram_mb" -lt "$NX_MIN_RAM_MB" ]]; then
    nx_warn "RAM: ${ram_mb}MB available, ${NX_MIN_RAM_MB}MB recommended. Installation may fail on low-memory systems."
    ram_ok='warn'
  else
    nx_ok "RAM: ${ram_mb}MB available"
  fi

  if [[ "$disk_gb" -lt "$NX_MIN_DISK_GB" ]]; then
    nx_error "Disk: ${disk_gb}GB free, minimum ${NX_MIN_DISK_GB}GB required."
    disk_ok='no'
  else
    nx_ok "Disk: ${disk_gb}GB free on /"
  fi

  if [[ "$disk_ok" == 'no' ]]; then
    nx_fatal "Insufficient disk space. Free at least ${NX_MIN_DISK_GB}GB on / and re-run."
  fi
}

# ── Privilege checks ──────────────────────────────────────────────────────────

nx_check_network() {
  nx_info "Checking network connectivity…"
  if ! curl --silent --max-time 10 --head https://packages.sury.org/ > /dev/null 2>&1 &&
     ! curl --silent --max-time 10 --head https://packages.microsoft.com/ > /dev/null 2>&1; then
    nx_warn "Could not reach external package repositories. Ensure outbound HTTPS (port 443) is allowed."
  else
    nx_ok "Network: outbound HTTPS reachable"
  fi
}

# ── Security framework detection ──────────────────────────────────────────────

nx_detect_security() {
  local selinux='' apparmor=''

  if command -v getenforce &>/dev/null; then
    selinux="$(getenforce 2>/dev/null || echo 'unknown')"
    if [[ "$selinux" == 'Enforcing' ]]; then
      nx_info "SELinux is Enforcing. The installer will configure necessary contexts — not disable SELinux."
    fi
  fi

  if [[ -d /sys/kernel/security/apparmor ]]; then
    apparmor='active'
    nx_info "AppArmor is active. Required profiles will be installed."
  fi

  if [[ -z "$selinux" && -z "$apparmor" ]]; then
    nx_info "No mandatory access control framework detected."
  fi
}

# ── Conflict detection ─────────────────────────────────────────────────────────

nx_check_conflicts() {
  local conflicts=()

  for svc in nginx apache2 httpd; do
    if systemctl is-active --quiet "$svc" 2>/dev/null; then
      conflicts+=("$svc is currently running (port 80/443 may be in use)")
    fi
  done

  for port in 80 443 5432 6379 8021 5060; do
    if ss -ltnp 2>/dev/null | grep -q ":${port}\b"; then
      nx_warn "Port $port is already in use. Verify no conflicting service is bound to it."
    fi
  done

  if [[ ${#conflicts[@]} -gt 0 ]]; then
    for c in "${conflicts[@]}"; do
      nx_warn "$c"
    done
    nx_warn "Existing web server detected. The installer will reconfigure it safely."
  fi
}

# ── Print summary ──────────────────────────────────────────────────────────────

nx_print_detection_summary() {
  nx_section "System Detection"
  nx_info "OS:           $NX_OS_ID $NX_OS_VERSION ($NX_OS_CODENAME)"
  nx_info "Architecture: $NX_ARCH"
  nx_info "Package mgr:  $NX_PKG_MGR"
  nx_info "Support:      $NX_SUPPORTED"
}

# ── Existing installation detection ──────────────────────────────────────────
# Outputs:
#   NX_EXISTING_INSTALL  'yes'|'no'
#   NX_EXISTING_VERSION  commit SHA of installed version (if readable)
#   NX_EXISTING_APP_DIR  path to detected installation

NX_EXISTING_INSTALL='no'
NX_EXISTING_VERSION=''
NX_EXISTING_APP_DIR=''

nx_detect_existing_install() {
  local candidate_dirs=('/var/www/nexvary-cx' '/opt/nexvary-cx' "${NX_APP_DIR:-}")
  local found_dir=''

  for d in "${candidate_dirs[@]}"; do
    [[ -z "$d" ]] && continue
    if [[ -f "${d}/artisan" && -f "${d}/.env" ]]; then
      found_dir="$d"
      break
    fi
  done

  if [[ -z "$found_dir" ]]; then
    NX_EXISTING_INSTALL='no'
    return 0
  fi

  NX_EXISTING_INSTALL='yes'
  NX_EXISTING_APP_DIR="$found_dir"

  # Attempt to read the pinned commit SHA written at deploy time
  local version_file="${found_dir}/.nexvary-version"
  if [[ -f "$version_file" ]]; then
    NX_EXISTING_VERSION="$(tr -d '[:space:]' < "$version_file")"
  fi

  # Fallback: read from git if the app dir is a git working tree
  if [[ -z "$NX_EXISTING_VERSION" && -d "${found_dir}/.git" ]]; then
    NX_EXISTING_VERSION="$(git -C "$found_dir" rev-parse HEAD 2>/dev/null || true)"
  fi

  nx_info "Existing NEXVARY CX Cloud installation detected: ${found_dir}"
  if [[ -n "$NX_EXISTING_VERSION" ]]; then
    nx_info "Installed version: ${NX_EXISTING_VERSION}"
  fi
}

nx_check_upgrade_safety() {
  # Called when NX_EXISTING_INSTALL=yes.
  # If --upgrade-from= was not passed, ask interactively.
  if [[ "${NX_UPGRADE_FROM:-}" == '' ]]; then
    if [[ "${NX_YES:-}" == '1' ]]; then
      nx_warn "--upgrade-from not set; proceeding with upgrade (--yes mode)."
      return 0
    fi
    nx_warn "An existing installation was detected."
    if ! nx_confirm "Upgrade the existing installation?"; then
      nx_fatal "Installation cancelled. Run with --upgrade-from=<sha> to confirm."
    fi
  fi

  # Version mismatch guard
  if [[ -n "$NX_EXISTING_VERSION" && -n "${NX_RELEASE_COMMIT:-}" ]]; then
    if [[ "$NX_EXISTING_VERSION" == "$NX_RELEASE_COMMIT" ]]; then
      nx_warn "Installed version matches this bundle — reinstalling the same version."
    fi
  fi
}

nx_copy_upgrade_configuration() {
  local source_dir="$1" destination_dir="$2" relative source_path destination_path
  for relative in '.env' 'storage/installation-settings' 'storage/app/freeswitch-conf' 'storage/app/backups'; do
    source_path="${source_dir}/${relative}"
    destination_path="${destination_dir}/${relative}"
    [[ -e "$source_path" || -L "$source_path" ]] || continue
    mkdir -p -- "$(dirname -- "$destination_path")" || return 1
    cp -aT -- "$source_path" "$destination_path" || return 1
  done
}

nx_upgrade_freeswitch_configuration() {
  local configured=''
  if [[ -r /etc/nexvary/freeswitch.conf ]]; then
    configured=$(sed -n 's/^FREESWITCH_CONF_DIR=//p' /etc/nexvary/freeswitch.conf | head -n 1)
  fi
  case "$configured" in
    /etc/freeswitch|/usr/local/freeswitch/conf)
      printf '%s\n' "$configured"
      ;;
    *)
      if [[ -d /usr/local/freeswitch/conf && ! -d /etc/freeswitch ]]; then
        printf '%s\n' /usr/local/freeswitch/conf
      else
        printf '%s\n' /etc/freeswitch
      fi
      ;;
  esac
}

nx_managed_pbx_directories() {
  printf '%s\n' directory dialplan dialplan/public sip_profiles/external ivr_menus
}

nx_allow_pbx_group_traversal() {
  local directory
  for directory in "$@"; do
    if runuser -u "${NX_APP_USER:-nexvary}" -- test -x "$directory"; then
      continue
    fi
    [[ -d "$directory" && ! -L "$directory" ]] ||
      nx_fatal "The managed FreeSWITCH ancestor $directory is missing or symbolic."
    if ! command -v setfacl >/dev/null; then
      DEBIAN_FRONTEND=noninteractive apt-get -y -q install acl
    fi
    setfacl -m g:nexvary-pbx:--x "$directory"
  done
}

nx_backup_nginx_tls_paths() {
  local nginx_config="$1" certificate resolved
  [[ -r "$nginx_config" ]] || return 0

  while IFS= read -r certificate; do
    case "$certificate" in
      /etc/letsencrypt/live/*|/etc/ssl/nexvary/*) ;;
      *) return 1 ;;
    esac
    [[ "$(realpath -ms -- "$certificate")" == "$certificate" && -f "$certificate" && -r "$certificate" ]] || return 1
    resolved=$(realpath -e -- "$certificate") || return 1
    case "$resolved" in
      /etc/letsencrypt/live/*|/etc/letsencrypt/archive/*|/etc/ssl/nexvary/*) ;;
      *) return 1 ;;
    esac

    printf '%s\n' "$certificate"
    if [[ "$resolved" != "$certificate" ]]; then
      printf '%s\n' "$resolved"
    fi
  done < <(awk '$1 == "ssl_certificate" || $1 == "ssl_certificate_key" { sub(/;$/, "", $2); print $2 }' "$nginx_config")
}

nx_dump_native_postgresql() {
  local app_dir="$1" app_user="$2" destination="$3" target port database
  # Laravel may override .env with the encrypted settings saved by the wizard.
  # Resolve the active connection as the application user without printing its credentials.
  if ! target=$(sudo -u "$app_user" env NX_POSTGRES_APP_DIR="$app_dir" php 2>/dev/null <<'PHP'
<?php
if (!chdir(getenv('NX_POSTGRES_APP_DIR'))) {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config = $app->make('db')->connection()->getConfig();
if (($config['driver'] ?? null) !== 'pgsql'
    || !in_array($config['host'] ?? null, ['127.0.0.1', 'localhost', '::1', '/var/run/postgresql'], true)) {
    exit(1);
}
$port = filter_var($config['port'] ?? 5432, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
$database = $config['database'] ?? '';
if ($port === false || !is_string($database) || !preg_match('/^[a-zA-Z0-9_.-]{1,63}$/D', $database)) {
    exit(1);
}
echo "$port $database\n";
PHP
  ) || [[ ! "$target" =~ ^([0-9]{1,5})\ ([a-zA-Z0-9_.-]{1,63})$ ]]; then
    nx_error "Could not identify the application's local PostgreSQL database. Use the database operator's backup procedure for externally managed PostgreSQL."
    return 1
  fi
  port="${BASH_REMATCH[1]}"
  database="${BASH_REMATCH[2]}"
  local connection=(--no-password --host=/var/run/postgresql --port="$port" --username=postgres --dbname="$database")
  if ! (umask 077; runuser -u postgres -- pg_dump "${connection[@]}" --format=custom --no-owner --no-privileges > "$destination") ||
    ! pg_restore --list "$destination" >/dev/null; then
    nx_error "Could not create and validate the PostgreSQL archive."
    return 1
  fi
  runuser -u postgres -- psql "${connection[@]}" --no-psqlrc -Atq -c 'show server_version_num'
}

nx_backup_config_before_upgrade() {
  local backup_root="${1:-/var/backups/nexvary}"
  local fs_config="${2:-$(nx_upgrade_freeswitch_configuration)}"
  local database_required="${3:-no}"
  local source_revision="${4:-}"
  local app_dir="${NX_EXISTING_APP_DIR:-/var/www/nexvary-cx}"
  local stage backup_dir

  [[ -z "$source_revision" || "$source_revision" =~ ^[a-f0-9]{40}$ ]] || return 1
  if [[ -L "$backup_root" ]] || ! (umask 077; mkdir -p -- "$backup_root") ||
    [[ ! -O "$backup_root" ]] || ! chmod 0700 -- "$backup_root"; then
    nx_error "Unable to secure the pre-upgrade backup directory."
    return 1
  fi

  stage="$(mktemp -d -- "$backup_root/.pre-upgrade-$(date +%Y%m%d-%H%M%S).XXXXXX")" || return 1
  backup_dir="${backup_root}/${stage##*/.}"
  if ! nx_copy_upgrade_configuration "$app_dir" "$stage" ||
    { [[ -n "$source_revision" ]] && ! printf '%s\n' "$source_revision" > "$stage/source-revision"; } ||
    { [[ "$database_required" == yes ]] &&
      ! nx_dump_native_postgresql "$app_dir" "${NX_APP_USER:-nexvary}" "${stage}/database.dump" > "${stage}/postgres-server-version"; } ||
    { [[ -d "$fs_config" ]] && ! tar -czf "${stage}/freeswitch-conf.tar.gz" -C / -- "${fs_config#/}"; } ||
    ! (cd "$stage" && find . -type f ! -path './SHA256SUMS' -print0 | sort -z |
       xargs -0 -r sha256sum > SHA256SUMS) ||
    ! mv -T -- "$stage" "$backup_dir"; then
    rm -rf -- "$stage"
    nx_error "Pre-upgrade backup failed."
    return 1
  fi

  nx_ok "Pre-upgrade backup written to: ${backup_dir}" >&2
  printf '%s\n' "$backup_dir"
}

nx_rollback_config() {
  local backup_dir="${1:-}"
  local backup_root="${2:-/var/backups/nexvary}"
  local app_dir="${NX_EXISTING_APP_DIR:-/var/www/nexvary-cx}"

  if [[ -z "$backup_dir" && -d "$backup_root" ]]; then
    backup_dir="$(find "$backup_root" -maxdepth 1 -name 'pre-upgrade-*' -type d | sort | tail -1)" || return 1
  fi

  if [[ -z "$backup_dir" || ! -d "$backup_dir" || -L "$backup_dir" || ! -O "$backup_dir" ]]; then
    nx_error "No trusted backup directory found for rollback."
    return 1
  fi

  if [[ -s "$backup_dir/SHA256SUMS" ]] &&
      ! (cd "$backup_dir" && sha256sum --check --strict --quiet SHA256SUMS); then
    nx_error "The pre-upgrade snapshot failed checksum verification."
    return 1
  fi
  if [[ -f "$backup_dir/freeswitch-conf.tar.gz" ]] &&
      ! tar -tzf "$backup_dir/freeswitch-conf.tar.gz" >/dev/null; then
    nx_error "The FreeSWITCH archive could not be verified. Configuration was left untouched."
    return 1
  fi

  nx_warn "Rolling back configuration from: ${backup_dir}"
  if ! nx_copy_upgrade_configuration "$backup_dir" "$app_dir" ||
    { [[ -f "${backup_dir}/freeswitch-conf.tar.gz" ]] &&
      ! tar -xzf "${backup_dir}/freeswitch-conf.tar.gz" -C /; }; then
    nx_error "Configuration rollback failed. Review the backup and target before restarting services."
    return 1
  fi

  nx_ok "Configuration restored. Review database and service state before restarting."
}

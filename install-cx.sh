#!/usr/bin/env bash
set -euo pipefail
umask 077

usage() {
  cat <<'HELP'
NEXVARY CX Cloud — native installation and maintenance
  install --domain=FQDN [--https=self|certbot|existing-cert] [--profile=debian-base | --pcre2=10.49] [--certbot-email=EMAIL] [--smtp-host=FQDN]
  status | diagnose [--ca-file=FILE]
  --check | --status | --verify [--ca-file=FILE]
  --dry-run [--for=install|upgrade|repair|backup|rollback] [operation options]
  --upgrade --bundle=ARCHIVE --upgrade-from=SHA [--sha256=DIGEST |
      --manifest=FILE --signature=FILE]
  --repair [--ca-file=FILE]
  --backup --recovery-key=PUBLIC_KEY --output-dir=PRIVATE_DIRECTORY
  --clean-plan --domain=FQDN --new-database=nexvary_cx_clean_NAME
  --clean-install --domain=FQDN --new-database=nexvary_cx_clean_NAME
      --approve-plan=SHA256 [--recovery-key=FILE --output-dir=DIRECTORY]
  --clean-plan|--clean-install --profile=legacy-fusionpbx --domain=FQDN
      --new-database=nexvary_cx_clean_NAME [--approve-plan=SHA256|prompt]
  --rollback --snapshot=/var/backups/nexvary/pre-upgrade-NAME
  --help

Run host inventory with sudo. Upgrade inherits the detected domain and
certificate mode. Container, legacy, ambiguous and managed-PBX deployments
require their own reviewed procedure. Repair starts inactive application
services only. Rollback restores configuration from an explicit same-revision
snapshot and requires stopped application and switch services.
HELP
}

fail() { printf '[ERROR] %s\n' "$*" >&2; exit 1; }
directory="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
mode="${1:---help}"
case "$mode" in
  install)
    if [[ "${2:-}" == --help || "${2:-}" == -h ]]; then usage; exit 0; fi
    mode=--install ;;
  status) mode=--status ;;
  diagnose) mode=--diagnose ;;
  upgrade|repair|rollback) mode="--$mode" ;;
  backup)
    if [[ "${2:-}" == --schedule || "${2:-}" != --recovery-key=* ]]; then
      shift
      exec bash "$directory/installer/nexvary-install.sh" backup "$@"
    fi
    mode=--backup ;;
  uninstall)
    shift
    exec bash "$directory/installer/nexvary-install.sh" uninstall "$@" ;;
  --help|-h) usage; exit 0 ;;
esac
case "$mode" in
  --check|--status|--verify|--diagnose|--dry-run|--install|--upgrade|--repair|--backup|--rollback|--clean-plan|--clean-install) shift ;;
  *) usage >&2; fail 'Select a supported operation.' ;;
esac

declare -A options=()
allowed='for domain https certbot-email bundle upgrade-from sha256 manifest signature recovery-key output-dir snapshot ca-file new-database approve-plan profile pcre2 smtp-host'
for arg in "$@"; do
  [[ "$arg" =~ ^--([a-z0-9-]+)=(.+)$ ]] || fail 'Options must have the form --name=value.'
  key="${BASH_REMATCH[1]}"
  value="${BASH_REMATCH[2]}"
  [[ " $allowed " == *" $key "* && ! -v options[$key] && "$value" != *[[:cntrl:]]* ]] ||
    fail 'Unknown, repeated or invalid option.'
  options[$key]="$value"
done

operation="${mode#--}"
if [[ "$operation" == dry-run ]]; then
  operation="${options[for]:-}"
  unset 'options[for]'
  case "$operation" in
    ''|install|upgrade|repair|backup|rollback) ;;
    *) fail 'Unsupported dry-run operation.' ;;
  esac
fi
case "$operation" in
  '') [[ "$mode" == --dry-run ]] || fail 'Missing operation.'; allowed='' ;;
  check|status) allowed='' ;;
  verify|diagnose|repair) allowed='ca-file' ;;
    install) allowed='domain https certbot-email profile pcre2 smtp-host' ;;
  upgrade) allowed='bundle upgrade-from sha256 manifest signature' ;;
  backup) allowed='recovery-key output-dir' ;;
  rollback) allowed='snapshot' ;;
  clean-plan) allowed='domain new-database profile' ;;
  clean-install) allowed='domain new-database approve-plan recovery-key output-dir profile' ;;
  *) fail 'Unsupported dry-run operation.' ;;
esac
for key in "${!options[@]}"; do
  [[ " $allowed " == *" $key "* ]] || fail "Option --$key is not valid for this operation."
done

[[ $EUID -eq 0 ]] || fail 'Run host inventory and maintenance with sudo.'
# Use the same detector and recovery helpers as the native installer.
nx_error() { printf '[ERROR] %s\n' "$*" >&2; }
nx_warn() { printf '[WARN] %s\n' "$*" >&2; }
nx_ok() { printf '%s\n' "$*"; }
# shellcheck source=installer/lib/detect.sh
source "$directory/installer/lib/detect.sh"
# shellcheck source=installer/lib/operations.sh
source "$directory/installer/lib/operations.sh"

nx_detect_os || true
fresh_platform_supported=no
if nx_fresh_platform; then fresh_platform_supported=yes; fi
nx_op_probe /
release=''
if [[ -f "$directory/installer/RELEASE" && ! -L "$directory/installer/RELEASE" ]]; then
  release=$(<"$directory/installer/RELEASE")
  [[ "$release" =~ ^[a-f0-9]{40}$ ]] || fail 'The bundle release marker is invalid.'
fi
printf 'platform=%s %s (%s)\nsupported=%s\nfresh_platform_supported=%s\ndeployment=%s\ninstalled_revision=%s\npbx_mode=%s\n' \
  "$NX_OS_ID" "$NX_OS_VERSION" "$NX_ARCH" "$NX_SUPPORTED" "$fresh_platform_supported" \
  "$NX_OP_LAYOUT" "$NX_OP_REVISION" "$NX_OP_MODE"
if [[ -n "$NX_OP_DOMAIN" ]]; then printf 'local_origin=%s://%s\n' "$NX_OP_SCHEME" "$NX_OP_DOMAIN"; fi
if [[ -n "$release" ]]; then printf 'bundle_revision=%s\n' "$release"; fi
for detected_app in "${NX_OP_LEGACY_PATHS[@]}"; do printf 'legacy_app_path=%q\n' "$detected_app"; done

case "$operation" in
  check|'')
    case "$NX_OP_LAYOUT" in
      native) printf '%s\n' 'Plan: verify the native deployment, take an encrypted backup, and use a pinned upgrade bundle.' ;;
      fresh)
        [[ "$fresh_platform_supported" == yes ]] ||
          fail 'The two-command fresh installer requires Debian 12 or Debian 13.8, amd64.'
        printf '%s\n' 'Plan: fresh native installation after host and release checks.' ;;
      *) fail 'Inventory requires manual classification before any native operation.' ;;
    esac
    [[ "$NX_SUPPORTED" == yes ]] || fail 'The detected platform requires operator review.'
    exit ;;
  status|diagnose)
    if [[ -r /var/lib/nexvary-installer/progress && ! -L /var/lib/nexvary-installer/progress ]]; then
      read -r _ progress_step < /var/lib/nexvary-installer/progress || true
      if [[ "${progress_step:-}" =~ ^[1-8]$ ]]; then printf 'fresh_next_stage=%s\n' "$progress_step"; fi
    fi
    if [[ "$NX_OP_LAYOUT" == native ]]; then
      for service in nginx php8.3-fpm postgresql redis-server freeswitch nexvary-queue nexvary-scheduler.timer; do
        nx_op_service "$service" || true
      done
    fi
    if [[ "$operation" == diagnose && "$NX_OP_LAYOUT" == native ]]; then
      nx_op_verify "${options[ca-file]:-}"
      exit
    fi
    exit ;;
esac

[[ "$NX_SUPPORTED" == yes ]] || fail 'This operation requires a supported native operating system.'
if [[ "$operation" == clean-plan || "$operation" == clean-install ]]; then
  domain="${options[domain]:-}"
  database="${options[new-database]:-}"
  nx_op_domain "$domain" || fail 'Supply a fully qualified domain name.'
  [[ -n "$release" ]] || fail 'Use a verified installer bundle with a pinned revision.'
  if [[ -v options[profile] ]]; then
    [[ "${options[profile]}" == legacy-fusionpbx ]] || fail 'Unknown clean installation profile.'
    [[ ! -v options[recovery-key] && ! -v options[output-dir] ]] || fail 'This profile protects recovery files in /srv.'
    [[ "$NX_OS_ID" == debian && "$NX_OS_VERSION" == 13 && "$NX_OP_LAYOUT" =~ ^(legacy|fresh)$ ]] ||
      fail 'The legacy FusionPBX profile requires an unambiguous Debian 13 host.'
    command -v python3 >/dev/null || fail 'The legacy profile requires Debian python3.'
    legacy_args=("--domain=$domain" "--database=$database" "--revision=$release")
    if [[ "$operation" == clean-plan ]]; then
      exec python3 -I "$directory/installer/legacy-clean.py" plan "${legacy_args[@]}"
    fi
    [[ -v options[approve-plan] ]] || fail 'Review and approve the current plan.'
    install -d -o root -g root -m 0750 /run/nexvary
    exec 7>>/run/nexvary/operations.lock
    flock -n 7 || fail 'Another unified installer operation is active.'
    exec 9>>/run/nexvary/install.lock
    flock -n 9 || fail 'The native installer is active.'
    exec python3 -I "$directory/installer/legacy-clean.py" install "${legacy_args[@]}" "--approve-plan=${options[approve-plan]}"
  fi

  # shellcheck source=installer/lib/uninstall.sh
  source "$directory/installer/lib/uninstall.sh"
  # shellcheck source=installer/lib/nginx.sh
  source "$directory/installer/lib/nginx.sh"
  # shellcheck source=installer/lib/clean.sh
  source "$directory/installer/lib/clean.sh"
  plan=$(nx_clean_plan "$domain" "$database") || fail 'Clean installation admission failed.'
  plan=$(printf 'target_revision=%s\n%s' "$release" "$plan")
  digest=$(printf '%s\n' "$plan" | sha256sum)
  digest=${digest%% *}
  printf '%s\nplan_sha256=%s\n' "$plan" "$digest"
  if [[ "$operation" == clean-plan ]]; then exit 0; fi
  [[ "${options[approve-plan]:-}" == "$digest" ]] ||
    fail 'Pass the owner-approved digest of the current removal and installation plan.'
  layout="$NX_OP_LAYOUT"
  args=("--domain=$domain" "--clean-database=$database")
  tls=--https=self
  if [[ "$layout" == native ]]; then
    [[ -f "${options[recovery-key]:-}" && -r "${options[recovery-key]}" ]] || fail 'Supply the recovery public key.'
    output="${options[output-dir]:-}"
    [[ -d "$output" && ! -L "$output" && -O "$output" && "$(realpath -e -- "$output")" == "$output" &&
       "$(stat -c %a -- "$output")" == 700 ]] || fail 'Supply an existing root-only backup directory.'
    if [[ "$NX_OP_SCHEME" == https ]]; then
      cert_dir=$(nx_native_tls_directory "$domain") || fail 'Review the active certificate.'
      if [[ "$cert_dir" == /etc/letsencrypt/* ]]; then tls=--reuse-cert; fi
    fi
  fi
  install -d -o root -g root -m 0750 /run/nexvary
  exec 7>>/run/nexvary/operations.lock
  flock -n 7 || fail 'Another unified installer operation is active.'
  exec 9>>/run/nexvary/install.lock
  flock -n 9 || fail 'The native installer is active.'
  nx_op_probe /
  current=$(nx_clean_plan "$domain" "$database") || fail 'The installation inventory changed.'
  [[ "$(printf 'target_revision=%s\n%s' "$release" "$current")" == "$plan" ]] ||
    fail 'The installation inventory has changed. Review a new plan.'
  if [[ "$layout" == native ]]; then
    nx_clean_archive_native "${options[recovery-key]}" "$output" "$directory/installer" ||
      fail 'The backup or detachment failed. Review the printed recovery state before retrying.'
  fi
  exec 9>&-
  unset NX_APP_DIR NX_APP_USER NX_RELEASE_COMMIT NX_INSTALL_REF NX_DOMAIN NX_HTTPS NX_UPGRADE_FROM NX_FS_SKIP NX_YES
  exec bash "$directory/INSTALL-NEXVARY.sh" "${args[@]}" "$tls"
fi

case "$operation:$NX_OP_LAYOUT" in
  install:*|upgrade:native|repair:native|backup:native|rollback:native|verify:native) ;;
  *) fail 'The detected deployment does not support this native operation.' ;;
esac

ca_key='ca-file'
ca="${options[$ca_key]:-}"
[[ -z "$ca" || -f "$ca" && -r "$ca" ]] || fail 'CA file is unreadable.'
case "$operation" in
  install)
    domain="${options[domain]:-}"
    nx_op_domain "$domain" || fail 'Supply a valid fully qualified domain name.'
    domain="${domain,,}"
    tls="${options[https]:-self}"
    case "$tls" in self|certbot|existing-cert) ;; *) fail 'Use self, certbot or existing-cert for HTTPS.' ;; esac
    if [[ "$tls" == certbot ]]; then
      [[ "${options[certbot-email]:-}" =~ ^[a-zA-Z0-9_.+%-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$ ]] ||
        fail 'Certbot requires an email address.'
    else
      [[ ! -v options[certbot-email] ]] || fail 'An email is only used with --https=certbot.'
    fi
    [[ "$fresh_platform_supported" == yes ]] ||
      fail 'The two-command fresh installer requires Debian 12 or Debian 13.8, amd64.'
    if [[ -v options[smtp-host] ]]; then
      nx_op_domain "${options[smtp-host]}" || fail 'Supply one approved SMTP hostname without credentials or port.'
    fi
    if [[ -v options[pcre2] ]]; then
      [[ "${options[pcre2]}" == 10.49 && ! -v options[profile] ]] ||
        fail 'The pinned PCRE2 transition is only available on the strict fresh profile.'
    fi
    if [[ -v options[profile] ]]; then
      [[ "${options[profile]}" == debian-base ]] || fail 'Unknown installation profile.'
    fi
    if [[ "$NX_OP_LAYOUT" != fresh &&
       ( ! -s /var/lib/nexvary-installer/progress || "$NX_OP_LAYOUT" =~ ^(mixed|container|managed-pbx|fusionpbx)$ ) ]]; then
      fail 'The detected deployment does not support this native operation. Use status and follow the maintenance runbook.'
    fi
    [[ -n "$release" ]] || fail 'Run install from a verified installer bundle with a pinned revision.'
    ;;
  upgrade)
    [[ "${options[upgrade-from]:-}" == "$NX_OP_REVISION" ]] || fail 'Supply the exact detected revision in --upgrade-from.'
    [[ -n "$release" && "$release" != "$NX_OP_REVISION" ]] || fail 'Upgrade requires a different pinned target revision.'
    [[ -f "${options[bundle]:-}" ]] || fail 'Supply the target installer archive.'
    update_args=("--bundle=${options[bundle]}" "--upgrade-from=$NX_OP_REVISION" "--target=$release"
      "--domain=$NX_OP_DOMAIN" --managed-only)
    if [[ "$NX_OP_SCHEME" == https ]]; then
      # shellcheck source=installer/lib/nginx.sh
      source "$directory/installer/lib/nginx.sh"
      nx_native_tls_directory "$NX_OP_DOMAIN" >/dev/null ||
        fail 'The existing HTTPS configuration requires operator review.'
      update_args+=(--reuse-cert)
    fi
    for key in sha256 manifest signature; do
      if [[ -v options[$key] ]]; then update_args+=("--$key=${options[$key]}"); fi
    done
    ;;
  backup)
    [[ -f "${options[recovery-key]:-}" && -r "${options[recovery-key]}" ]] || fail 'Supply the recovery public key.'
    output="${options[output-dir]:-}"
    [[ -d "$output" && ! -L "$output" && -O "$output" && "$(stat -c %a -- "$output")" == 700 ]] ||
      fail 'Supply an existing root-owned backup directory with mode 0700.'
    ;;
  rollback)
    snapshot="${options[snapshot]:-}"
    [[ "$snapshot" =~ ^/var/backups/nexvary/pre-upgrade-[a-zA-Z0-9.-]+$ &&
      -d "$snapshot" && ! -L "$snapshot" && -O "$snapshot" &&
      "$(realpath -- "$snapshot")" == "$snapshot" && "$(stat -c %a -- "$snapshot")" == 700 &&
      -f "$snapshot/SHA256SUMS" && ! -L "$snapshot/SHA256SUMS" &&
      -f "$snapshot/source-revision" && ! -L "$snapshot/source-revision" &&
      "$(<"$snapshot/source-revision")" == "$NX_OP_REVISION" ]] ||
      fail 'Select an explicit private snapshot from the currently installed revision.'
    (cd "$snapshot" &&
      grep -Eq '^[a-f0-9]{64}  \./source-revision$' SHA256SUMS &&
      grep -Eq '^[a-f0-9]{64}  \./\.env$' SHA256SUMS &&
      { [[ ! -e freeswitch-conf.tar.gz && ! -L freeswitch-conf.tar.gz ]] ||
        grep -Eq '^[a-f0-9]{64}  \./freeswitch-conf\.tar\.gz$' SHA256SUMS; } &&
      { [[ ! -e storage/installation-settings && ! -L storage/installation-settings ]] ||
        grep -Eq '^[a-f0-9]{64}  \./storage/installation-settings$' SHA256SUMS; } &&
      sha256sum --check --strict --quiet SHA256SUMS) || fail 'Snapshot checksum verification failed.'
    ;;
esac

if [[ "$mode" == --dry-run ]]; then
  if [[ "$operation" == upgrade ]]; then
    bash "$directory/UPDATE-NEXVARY.sh" --check-only "${update_args[@]}"
  fi
  printf 'dry_run=validated operation=%s\n' "$operation"
  exit 0
fi
if [[ "$operation" == verify ]]; then nx_op_verify "$ca"; exit; fi

install -d -o root -g root -m 0750 /run/nexvary
if [[ "$operation" == install ]]; then
  install_args=(--fresh-only "--domain=$domain" "--https=$tls")
  if [[ -v options[smtp-host] ]]; then install_args+=("--smtp-host=${options[smtp-host],,}"); fi
  if [[ -v options[pcre2] ]]; then install_args+=(--pcre2=10.49); fi
  if [[ -v options[profile] ]]; then install_args+=("--profile=${options[profile]}"); fi
  if [[ -v options[certbot-email] ]]; then install_args+=("--certbot-email=${options[certbot-email]}"); fi
  if [[ -f "$directory/installer/native-key.sha256" ]]; then
    # shellcheck source=installer/lib/ui.sh
    source "$directory/installer/lib/ui.sh"
    # shellcheck source=installer/lib/fresh.sh
    source "$directory/installer/lib/fresh.sh"
    # shellcheck source=installer/lib/install-session.sh
    source "$directory/installer/lib/install-session.sh"
    nx_install_attach "$directory" "$release" "${install_args[@]}"
    exit 0
  fi
fi
exec 7>>/run/nexvary/operations.lock
flock -n 7 || fail 'A unified installer operation is active.'
if [[ "$operation" =~ ^(repair|backup|rollback)$ ]]; then
  exec 9>>/run/nexvary/install.lock
  flock -n 9 || fail 'The native installer is active.'
  previous_revision="$NX_OP_REVISION"
  nx_op_probe /
  [[ "$NX_OP_LAYOUT" == native && "$NX_OP_REVISION" == "$previous_revision" ]] ||
    fail 'The detected deployment changed before the lock was acquired.'
fi
# Select the standard deployment paths and explicit release options.
unset NX_APP_DIR NX_APP_USER NX_RELEASE_COMMIT NX_INSTALL_REF NX_DOMAIN NX_HTTPS NX_UPGRADE_FROM \
  NX_FS_SKIP NX_CERTBOT_EMAIL NX_YES NX_EXISTING_APP_DIR NX_FRESH_PROFILE
case "$operation" in
  install)
    exec bash "$directory/INSTALL-NEXVARY.sh" "${install_args[@]}" ;;
  upgrade) exec bash "$directory/UPDATE-NEXVARY.sh" "${update_args[@]}" ;;
  backup) exec bash "$directory/installer/nexvary-backup.sh" "${options[recovery-key]}" "$output" ;;
  repair)
    for service in postgresql redis-server freeswitch; do nx_op_service "$service" || fail 'Review the unavailable infrastructure unit.'; done
    nginx -t -q || fail 'Nginx configuration needs operator review.'
    inactive_units=()
    for service in php8.3-fpm nginx nexvary-queue nexvary-scheduler.timer; do
      if ! nx_op_service "$service"; then
        [[ "$(timeout 8 systemctl show "$service" --property=LoadState --value)" == loaded ]] ||
          fail "Unit $service is missing."
        inactive_units+=("$service")
      fi
    done
    if (( ${#inactive_units[@]} )); then systemctl start "${inactive_units[@]}"; fi
    nx_op_verify "$ca" ;;
  rollback)
    for service in php8.3-fpm nginx nexvary-queue nexvary-scheduler.timer nexvary-scheduler.service freeswitch; do
      [[ "$(timeout 8 systemctl show "$service" --property=ActiveState --value)" == inactive ]] ||
        fail "Stop $service in the authorized maintenance window before restoring configuration."
    done
    NX_EXISTING_APP_DIR=/var/www/nexvary-cx nx_rollback_config "$snapshot" ;;
esac

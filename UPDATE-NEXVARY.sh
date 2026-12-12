#!/usr/bin/env bash
# NEXVARY CX Cloud — Upgrade Script
#
# Unpacks a versioned release bundle and runs its installer in upgrade mode.
# This script is a thin wrapper; the bundle's own installer handles all
# application changes (migrations, caches, service restarts).
#
# Usage:
#   sudo bash UPDATE-NEXVARY.sh \
#       --bundle=/path/to/nexvary-cx-*.tar.gz \
#       --sha256=<digest-from-trusted-release-source> \
#       --domain=your.domain.com \
#       --upgrade-from=<currently-installed-sha>
#
# Find the currently installed SHA:
#   cat /etc/nexvary/installed_revision
#
# The digest must come from the trusted release source independently of the local archive.
# When /etc/nexvary/update-publisher.pem is provisioned, pass --manifest and
# --signature for the detached signed manifest. The signature becomes mandatory.

set -euo pipefail
umask 077

BUNDLE_PATH=''
BUNDLE_SHA256=''
MANIFEST_PATH=''
SIGNATURE_PATH=''
DOMAIN_ARG=''
UPGRADE_FROM=''
EXPECTED_TARGET=''
CHECK_ONLY=false
MANAGED_FUSIONPBX=false
NATIVE_PANEL=false
EXTRA_ARGS=()

for _arg in "$@"; do
  case "$_arg" in
    --bundle=*)       BUNDLE_PATH="${_arg#*=}" ;;
    --sha256=*)       BUNDLE_SHA256="${_arg#*=}" ;;
    --manifest=*)     MANIFEST_PATH="${_arg#*=}" ;;
    --signature=*)    SIGNATURE_PATH="${_arg#*=}" ;;
    --domain=*)       DOMAIN_ARG="$_arg" ;;
    --target=*)       EXPECTED_TARGET="${_arg#*=}" ;;
    --check-only)     CHECK_ONLY=true ;;
    --native-panel)   NATIVE_PANEL=true ;;
    --managed-fusionpbx) MANAGED_FUSIONPBX=true ;;
    --managed-only)   EXTRA_ARGS+=("$_arg") ;;
    --upgrade-from=*) UPGRADE_FROM="${_arg#*=}" ;;
    --https=*|--certbot-email=*|--sw-token=*|--skip-freeswitch|--reuse-cert|--verbose|--yes)
      EXTRA_ARGS+=("$_arg") ;;
    --help|-h)
      printf 'Usage: sudo bash UPDATE-NEXVARY.sh --bundle=<tarball> --upgrade-from=<sha> [--domain=<fqdn>]\n'
      printf '  Signed updates: --manifest=<file> --signature=<file>\n'
      printf '  --check-only validates the archive without running the installer.\n'
      printf '  --managed-fusionpbx updates the dedicated /srv application with a signed package.\n'
      printf '  Legacy updates: --sha256=<trusted SHA-256>\n'
      exit 0 ;;
    *)
      printf '[ERROR] Unknown option: %s\n' "$_arg" >&2
      exit 1 ;;
  esac
done
unset _arg

# ── Require root ──────────────────────────────────────────────────────────────
if [[ "$(id -u)" -ne 0 ]]; then
  printf '[ERROR] This script must be run as root.\n' >&2
  exit 1
fi

# ── Require --bundle ──────────────────────────────────────────────────────────
if [[ -z "$BUNDLE_PATH" ]]; then
  printf '[ERROR] --bundle=<tarball> is required.\n' >&2
  printf '  sudo bash UPDATE-NEXVARY.sh --bundle=/path/to/nexvary-cx-*.tar.gz --domain=... --upgrade-from=<sha>\n' >&2
  exit 1
fi

if [[ ! -f "$BUNDLE_PATH" ]]; then
  printf '[ERROR] Bundle file not found: %s\n' "$BUNDLE_PATH" >&2
  exit 1
fi

PUBLISHER_KEY='/etc/nexvary/update-publisher.pem'
UPDATE_SEQUENCE='/etc/nexvary/update-sequence'
INSTALLED_MARKER='/etc/nexvary/installed_revision'
if $MANAGED_FUSIONPBX; then
  INSTALLED_MARKER='/srv/nexvary-cx-managed/.git/HEAD'
fi
SIGNED_UPDATE=false
if $NATIVE_PANEL || $MANAGED_FUSIONPBX || [[ -e "$PUBLISHER_KEY" || -L "$PUBLISHER_KEY" || -e "$UPDATE_SEQUENCE" || -L "$UPDATE_SEQUENCE" ||
      -n "$MANIFEST_PATH" || -n "$SIGNATURE_PATH" ]]; then
  SIGNED_UPDATE=true
elif [[ ! "$BUNDLE_SHA256" =~ ^[A-Fa-f0-9]{64}$ ]]; then
  printf '[ERROR] --sha256=<64-character digest from the trusted release source> is required.\n' >&2
  exit 1
fi

# ── Require --upgrade-from ────────────────────────────────────────────────────
if [[ -z "$UPGRADE_FROM" ]]; then
  printf '[ERROR] --upgrade-from=<sha> is required.\n' >&2
  _installed="$({ tr -d '[:space:]' <"$INSTALLED_MARKER"; } 2>/dev/null || true)"
  if [[ -n "$_installed" ]]; then
    printf '  Currently installed: %s\n' "$_installed" >&2
    printf '  Add: --upgrade-from=%s\n' "$_installed" >&2
  fi
  unset _installed
  exit 1
fi

if [[ ! "$UPGRADE_FROM" =~ ^[a-f0-9]{40}$ ]]; then
  printf '[ERROR] --upgrade-from must be the installed 40-character commit SHA.\n' >&2
  exit 1
fi

if [[ -n "$EXPECTED_TARGET" && ! "$EXPECTED_TARGET" =~ ^[a-f0-9]{40}$ ]]; then
  printf '[ERROR] --target must be a 40-character commit SHA.\n' >&2
  exit 1
fi

# ── Verify installed SHA matches --upgrade-from ───────────────────────────────
_installed="$({ tr -d '[:space:]' <"$INSTALLED_MARKER"; } 2>/dev/null || true)"
if [[ "$_installed" != "$UPGRADE_FROM" && ( -n "$_installed" || "$SIGNED_UPDATE" == true || -n "$EXPECTED_TARGET" ) ]]; then
  printf '[ERROR] Version mismatch:\n' >&2
  printf '  Installed    : %s\n' "$_installed" >&2
  printf '  --upgrade-from: %s\n' "$UPGRADE_FROM" >&2
  printf '  Run: cat /etc/nexvary/installed_revision\n' >&2
  unset _installed
  exit 1
fi
INSTALLED_REVISION="$_installed"
unset _installed

# ── Read domain from existing .env if not provided ────────────────────────────
if [[ -z "$DOMAIN_ARG" && -f /var/www/nexvary-cx/.env ]]; then
  _env_domain="$(grep '^APP_URL=' /var/www/nexvary-cx/.env 2>/dev/null | \
    sed -E 's|^APP_URL=https?://||; s|/$||' | tr -d '[:space:]' || echo '')"
  if [[ -n "$_env_domain" && "$_env_domain" != 'localhost' ]]; then
    DOMAIN_ARG="--domain=${_env_domain}"
    printf '[INFO] Domain from existing .env: %s\n' "$_env_domain"
  fi
  unset _env_domain
fi

# ── Verify and unpack the same private copy ─────────────────────────────────────
WORK_DIR="$(mktemp -d /tmp/nexvary-update-XXXXXX)"
sequence_stage=''
trap 'rm -rf -- "$WORK_DIR"; if [[ -n "$sequence_stage" ]]; then rm -f -- "$sequence_stage"; fi' EXIT
cp -- "$BUNDLE_PATH" "$WORK_DIR/archive.tar.gz"
actual_digest=$(sha256sum -- "$WORK_DIR/archive.tar.gz")
actual_digest=${actual_digest%% *}

update_error() {
  printf '[ERROR] %s No installer was run.\n' "$1" >&2
  exit 1
}

trusted_update_file() {
  local identity permissions
  [[ -f "$1" && ! -L "$1" ]] || return 1
  read -r identity permissions < <(stat -c '%u %a' -- "$1") || return 1
  [[ "$identity" == 0 ]] && (( (8#$permissions & 8#022) == 0 ))
}

if $SIGNED_UPDATE; then
  trusted_update_file "$PUBLISHER_KEY" || update_error 'The configured publisher key is missing or has unsafe ownership or permissions.'
  [[ -f "$MANIFEST_PATH" && -f "$SIGNATURE_PATH" ]] || update_error '--manifest and --signature are both required for signed updates.'
  if ! $CHECK_ONLY; then
    install -d -o root -g root -m 0750 /run/nexvary
    exec 8>>/run/nexvary/update.lock
    flock -n 8 || update_error 'Another signed update is running.'
  fi
  trusted_update_file "$INSTALLED_MARKER" || update_error 'The installed revision marker is unsafe.'
  [[ "$(tr -d '[:space:]' <"$INSTALLED_MARKER")" == "$INSTALLED_REVISION" ]] ||
    update_error 'The installed revision changed before the signed update acquired its lock.'

  cp -- "$MANIFEST_PATH" "$WORK_DIR/release.manifest"
  cp -- "$SIGNATURE_PATH" "$WORK_DIR/release.sig"
  cp -- "$PUBLISHER_KEY" "$WORK_DIR/publisher.pem"
  openssl dgst -sha256 -verify "$WORK_DIR/publisher.pem" -signature "$WORK_DIR/release.sig" \
    "$WORK_DIR/release.manifest" >/dev/null 2>&1 || update_error 'The publisher signature failed verification.'
  fingerprint=$(openssl pkey -pubin -in "$WORK_DIR/publisher.pem" -outform DER | sha256sum)
  mapfile -t release < "$WORK_DIR/release.manifest"
  hex_commit='[a-f0-9]{40}'
  if [[ "${#release[@]}" != 6 || "${release[0]}" != 'schema=nexvary-update-v1' ||
        "${release[1]}" != "publisher_key_sha256=${fingerprint%% *}" ||
        ! "${release[2]}" =~ ^sequence=[1-9][0-9]{0,8}$ ||
        ! "${release[3]}" =~ ^from_revision=$hex_commit$ ||
        ! "${release[4]}" =~ ^target_revision=$hex_commit$ ||
        ! "${release[5]}" =~ ^archive_sha256=[a-f0-9]{64}$ ]]; then
    update_error 'The signed manifest has an unsupported format or publisher identity.'
  fi
  [[ "${release[3]#*=}" == "$INSTALLED_REVISION" ]] || update_error 'The signed update is incompatible with the installed revision.'
  target_revision="${release[4]#*=}"
  sequence="${release[2]#*=}"
  signed_digest="${release[5]#*=}"
  [[ -z "$BUNDLE_SHA256" || "${BUNDLE_SHA256,,}" == "$signed_digest" ]] || update_error 'The supplied digest differs from the signed manifest.'
  BUNDLE_SHA256="$signed_digest"

  if [[ -e "$UPDATE_SEQUENCE" || -L "$UPDATE_SEQUENCE" ]]; then
    trusted_update_file "$UPDATE_SEQUENCE" || update_error 'The update sequence file is unsafe.'
    previous=$(< "$UPDATE_SEQUENCE")
    [[ "$previous" =~ ^[1-9][0-9]{0,8}\ $hex_commit\ [a-f0-9]{64}$ ]] || update_error 'The update sequence file is invalid.'
    highest=${previous%% *}
    if ((sequence < highest)) || { ((sequence == highest)) && [[ "$previous" != "$sequence $target_revision $signed_digest" ]]; }; then
      update_error 'The signed update would downgrade or reuse a release sequence.'
    fi
  fi
fi

if [[ "$actual_digest" != "${BUNDLE_SHA256,,}" ]]; then
  printf '[ERROR] The bundle SHA-256 does not match the trusted digest. No installer was run.\n' >&2
  exit 1
fi

printf '[INFO] Verified bundle SHA-256. Unpacking %s\n' "$BUNDLE_PATH"
mkdir "$WORK_DIR/bundle"
tar -xzf "$WORK_DIR/archive.tar.gz" -C "$WORK_DIR/bundle" --strip-components=1 --no-same-owner --no-same-permissions

if ! (cd "$WORK_DIR/bundle" && sha256sum --check --strict --quiet SHA256SUMS); then
  printf '[ERROR] The verified bundle does not contain a valid file manifest.\n' >&2
  exit 1
fi

INSTALLER="${WORK_DIR}/bundle/INSTALL-NEXVARY.sh"
if [[ ! -f "$INSTALLER" ]]; then
  printf '[ERROR] Bundle does not contain INSTALL-NEXVARY.sh\n' >&2
  exit 1
fi

if [[ -n "$EXPECTED_TARGET" ]] || $SIGNED_UPDATE; then
  marker="$WORK_DIR/bundle/installer/RELEASE"
  [[ -f "$marker" && ! -L "$marker" ]] || update_error 'The bundle has no regular release marker.'
  bundle_revision=$(<"$marker")
  [[ -z "$EXPECTED_TARGET" || "$bundle_revision" == "$EXPECTED_TARGET" ]] ||
    update_error 'The installer revision does not match the expected target.'
  if $SIGNED_UPDATE; then
    [[ "$bundle_revision" == "$target_revision" ]] ||
      update_error 'The installer revision does not match the signed target.'
  fi
fi

if $MANAGED_FUSIONPBX && [[ ! -f "$WORK_DIR/bundle/installer/managed-update.py" || -L "$WORK_DIR/bundle/installer/managed-update.py" ]]; then
  update_error 'The signed bundle does not contain the managed updater.'
fi

if $NATIVE_PANEL; then
  if $MANAGED_FUSIONPBX || [[ "$target_revision" == "$UPGRADE_FROM" ||
       ! -f "$WORK_DIR/bundle/installer/NATIVE-APP" || -L "$WORK_DIR/bundle/installer/NATIVE-APP" ||
       ! -s "$WORK_DIR/bundle/app/public/build/manifest.json" || ! -s "$WORK_DIR/bundle/app/vendor/autoload.php" ]]; then
    update_error 'Expected a distinct prebuilt native application update.'
  fi
elif [[ -e "$WORK_DIR/bundle/installer/NATIVE-APP" ]]; then
  update_error 'This application update requires the native panel.'
fi

if $CHECK_ONLY; then
  printf '[INFO] Upgrade archive verified. No installer was run.\n'
  exit 0
fi

LOG=$(mktemp "/var/log/nexvary-update-$(date +%Y%m%d-%H%M%S).XXXXXX.log")
exec > >(tee -a "$LOG") 2>&1

if $SIGNED_UPDATE; then
  # Keep the highest admitted sequence even when an installer fails. The exact
  # same archive can be retried after rollback without authorizing an older one.
  sequence_stage=$(mktemp /etc/nexvary/.update-sequence-XXXXXX)
  printf '%s %s %s\n' "$sequence" "$target_revision" "$signed_digest" > "$sequence_stage"
  mv -f -- "$sequence_stage" "$UPDATE_SEQUENCE"
  sequence_stage=''
  printf '[INFO] Verified publisher signature and admitted release sequence %s.\n' "$sequence"
fi

if $NATIVE_PANEL; then
  bash "$INSTALLER" "$UPGRADE_FROM" "$target_revision"
  exit
fi

if $MANAGED_FUSIONPBX; then
  python3 -I "$WORK_DIR/bundle/installer/managed-update.py" upgrade --source "$UPGRADE_FROM" --target "$target_revision"
  exit
fi

# ── Build installer argument list ─────────────────────────────────────────────
INSTALLER_ARGS=()
[[ -n "$DOMAIN_ARG" ]] && INSTALLER_ARGS+=("$DOMAIN_ARG")
INSTALLER_ARGS+=("--upgrade-from=${UPGRADE_FROM}")
if [[ ${#EXTRA_ARGS[@]} -gt 0 ]]; then
  INSTALLER_ARGS+=("${EXTRA_ARGS[@]}")
fi

# ── Delegate to bundle installer ──────────────────────────────────────────────
printf '[INFO] Delegating to bundle installer\n'
bash "$INSTALLER" "${INSTALLER_ARGS[@]}"

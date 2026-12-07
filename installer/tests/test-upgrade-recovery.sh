#!/usr/bin/env bash
set -euo pipefail

installer_lib="$(cd "$(dirname "${BASH_SOURCE[0]}")/../lib" && pwd)"
source "$installer_lib/detect.sh"
source "$installer_lib/app.sh"

nx_ok() { printf 'OK %s\n' "$*"; }
nx_info() { printf 'INFO %s\n' "$*"; }
nx_warn() { printf 'WARN %s\n' "$*" >&2; }
nx_error() { printf 'ERROR %s\n' "$*" >&2; }
nx_fatal() { nx_error "$@"; exit 1; }
nx_step() { :; }
nx_spinner_start() { :; }
nx_spinner_stop() { :; }
nx_log_passthrough() { cat; }

sandbox="$(mktemp -d)"
trap 'rm -rf -- "$sandbox"' EXIT
export NX_EXISTING_APP_DIR="$sandbox/app"
backup_root="$sandbox/backups"
fs_config="$sandbox/freeswitch"

# The installer runs this check before any service packages or backup root exist.
nx_recover_install "$backup_root"
test ! -e "$backup_root"

mkdir -p "$NX_EXISTING_APP_DIR/storage/app/freeswitch-conf" "$fs_config"
printf 'original-app\n' > "$NX_EXISTING_APP_DIR/.env"
printf 'original-settings\n' > "$NX_EXISTING_APP_DIR/storage/installation-settings"
printf 'original-generated\n' > "$NX_EXISTING_APP_DIR/storage/app/freeswitch-conf/tenant.xml"
printf 'original-switch\n' > "$fs_config/profile.xml"
snapshot="$(nx_backup_config_before_upgrade "$backup_root" "$fs_config")"
test -d "$snapshot"
test "$(stat -c %a "$backup_root" "$snapshot" | sort -u)" = 700
grep -Fxq original-settings "$snapshot/storage/installation-settings"
(cd "$snapshot" && sha256sum --check --strict --quiet SHA256SUMS)
grep -Fq ./freeswitch-conf.tar.gz "$snapshot/SHA256SUMS"

# A completed installation includes the database and version in the manifest.
nx_dump_native_postgresql() {
    [[ "$1" == "$NX_EXISTING_APP_DIR" ]] || return 1
    printf 'fixture dump\n' > "$3"
    printf '160016\n'
}
printf -v snapshot_revision '%040d' 7
database_snapshot="$(nx_backup_config_before_upgrade "$backup_root" "$fs_config" yes "$snapshot_revision")"
test "$(<"$database_snapshot/source-revision")" = "$snapshot_revision"
grep -Fq './source-revision' "$database_snapshot/SHA256SUMS"
test "$(<"$database_snapshot/postgres-server-version")" = 160016
grep -Fq './database.dump' "$database_snapshot/SHA256SUMS"
(cd "$database_snapshot" && sha256sum --check --strict --quiet SHA256SUMS)
rm -r -- "$database_snapshot"

if (nx_dump_native_postgresql() { printf 'incomplete' > "$3"; return 72; };
    nx_backup_config_before_upgrade "$backup_root" "$fs_config" yes); then
    printf '%s\n' 'A failed database backup was reported as a successful snapshot.' >&2
    exit 1
fi
test "$(find "$backup_root" -mindepth 1 -maxdepth 1 -type d -printf '%f\n')" = "${snapshot##*/}"

# A failed archive leaves neither a completed snapshot nor a partial directory.
if (tar() { return 71; }; nx_backup_config_before_upgrade "$backup_root" "$fs_config"); then
    printf '%s\n' 'An archive failure was reported as a successful backup.' >&2
    exit 1
fi
test "$(find "$backup_root" -mindepth 1 -maxdepth 1 -type d -printf '%f\n')" = "${snapshot##*/}"

# A migration failure reports the original snapshot without creating a second copy.
sudo() { return 42; }
export NX_PRE_UPGRADE_BACKUP="$snapshot"
if (nx_run_migrations) > "$sandbox/migration.log" 2>&1; then
    printf '%s\n' 'A failed migration was reported as successful.' >&2
    exit 1
fi
grep -Fq "Pre-migration backup: $snapshot" "$sandbox/migration.log"
test "$(find "$backup_root" -mindepth 1 -maxdepth 1 -type d -printf '%f\n')" = "${snapshot##*/}"

printf 'changed\n' > "$NX_EXISTING_APP_DIR/.env"
printf 'changed\n' > "$NX_EXISTING_APP_DIR/storage/installation-settings"
printf 'changed\n' > "$NX_EXISTING_APP_DIR/storage/app/freeswitch-conf/tenant.xml"
printf 'changed\n' > "$fs_config/profile.xml"
nx_rollback_config "$snapshot"
grep -Fxq original-app "$NX_EXISTING_APP_DIR/.env"
grep -Fxq original-settings "$NX_EXISTING_APP_DIR/storage/installation-settings"
grep -Fxq original-generated "$NX_EXISTING_APP_DIR/storage/app/freeswitch-conf/tenant.xml"
grep -Fxq original-switch "$fs_config/profile.xml"

printf 'unrestored current configuration\n' > "$NX_EXISTING_APP_DIR/.env"
printf 'invalid archive\n' > "$snapshot/freeswitch-conf.tar.gz"
if nx_rollback_config "$snapshot"; then
    printf '%s\n' 'A failed extraction was reported as a successful rollback.' >&2
    exit 1
fi
grep -Fxq 'unrestored current configuration' "$NX_EXISTING_APP_DIR/.env"
# Legacy snapshots also undergo archive validation before applying configuration.
rm "$snapshot/SHA256SUMS"
if nx_rollback_config "$snapshot"; then
    printf '%s\n' 'An invalid legacy archive was accepted.' >&2
    exit 1
fi
grep -Fxq 'unrestored current configuration' "$NX_EXISTING_APP_DIR/.env"
printf '%s\n' 'Installer recovery fixtures passed.'

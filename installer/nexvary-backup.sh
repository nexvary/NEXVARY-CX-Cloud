#!/usr/bin/env bash
# Export the native standalone installation to a recovery key held off the server.
set -euo pipefail
umask 077

fail() { printf '%s\n' "$*" >&2; exit 1; }
nx_error() { printf '%s\n' "$*" >&2; }

if [[ $# -ne 2 || "${1:-}" == --help ]]; then
  printf 'Usage: sudo bash installer/nexvary-backup.sh <recovery-public-key> <private-output-directory>\n'
  if [[ "${1:-}" == --help ]]; then
    exit 0
  fi
  exit 2
fi
[[ $EUID -eq 0 ]] || fail 'Run the native backup as root.'
[[ -f "$1" && -r "$1" ]] || fail 'A readable OpenPGP recovery public key is required.'
recipient=$(realpath -- "$1")
output="$2"
[[ -d "$output" && ! -L "$output" && -O "$output" && "$(stat -c %a "$output")" == 700 ]] ||
  fail 'The backup destination must be a root-owned directory with mode 0700.'
output=$(realpath -- "$output")

# shellcheck source=installer/lib/detect.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/detect.sh"
revision_file=/etc/nexvary/installed_revision
app_dir=/var/www/nexvary-cx
switch_dir=$(nx_upgrade_freeswitch_configuration)
[[ -f "$revision_file" && -f "$app_dir/.env" && -f "$switch_dir/freeswitch.xml" ]] ||
  fail 'A managed standalone NEXVARY installation is required.'
revision=$(<"$revision_file")
[[ "$revision" =~ ^[0-9a-f]{40}$ ]] || fail 'The installed source revision is invalid.'
case "$output/" in
  "$app_dir/"*|"$switch_dir/"*|/etc/nexvary/*|/etc/ssl/nexvary/*|/etc/letsencrypt/*|/etc/redis/*|/usr/local/freeswitch/*|/usr/share/freeswitch/sounds/*|/var/lib/freeswitch/*)
    fail 'The backup destination must be outside the files being backed up.'
    ;;
esac

stage=$(mktemp -d -- "$output/.backup-$(date -u +%Y%m%dT%H%M%SZ).XXXXXX")
trap 'rm -rf -- "$stage"' EXIT
plain="$stage/private"
publish="$stage/publish"
mkdir -m 0700 "$plain" "$publish" "$stage/gnupg"

postgres_version=$(nx_dump_native_postgresql "$app_dir" nexvary "$plain/database.dump")
printf 'format=1\nsource_commit=%s\npostgres_server_version=%s\nswitch_config=%s\ncreated_at=%s\n' \
  "$revision" "$postgres_version" "$switch_dir" "$(date -u +%FT%TZ)" > "$plain/RECOVERY"

paths=(
  etc/nexvary
  "${app_dir#/}/.env"
  "${switch_dir#/}"
)
for path in \
  "$app_dir/storage/installation-settings" \
  "$app_dir/storage/app/freeswitch-conf" \
  "$app_dir/storage/app/public" \
  "$app_dir/storage/app/private" \
  /usr/local/freeswitch/sounds /usr/share/freeswitch/sounds /etc/ssl/nexvary \
  /usr/local/freeswitch/recordings /usr/local/freeswitch/storage \
  /var/lib/freeswitch/recordings /var/lib/freeswitch/storage \
  /etc/redis/redis.conf /etc/redis.conf \
  /etc/nginx/conf.d/nexvary-cx.conf \
  /etc/php/8.3/fpm/pool.d/nexvary-cx.conf \
  /etc/systemd/system/php8.3-fpm.service.d/90-nexvary-standalone-pbx.conf \
  /etc/systemd/system/php-fpm.service.d/90-nexvary-standalone-pbx.conf \
  /etc/systemd/system/freeswitch.service \
  /etc/systemd/system/freeswitch.service.d/90-nexvary-pbx-identity.conf \
  /etc/systemd/system/nexvary-queue.service \
  /etc/systemd/system/nexvary-scheduler.service \
  /etc/systemd/system/nexvary-scheduler.timer; do
  if [[ -e "$path" || -L "$path" ]]; then
    paths+=("${path#/}")
  fi
done
tls_paths=$(nx_backup_nginx_tls_paths /etc/nginx/conf.d/nexvary-cx.conf) ||
  fail 'The active Nginx certificate or private key could not be protected in the recovery archive.'
while IFS= read -r path; do
  [[ -n "$path" ]] || continue
  paths+=("${path#/}")
done <<< "$tls_paths"

tar -C / -czf "$plain/host-config.tar.gz" -- "${paths[@]}"
tar -tzf "$plain/host-config.tar.gz" >/dev/null
(
  cd "$plain"
  sha256sum RECOVERY database.dump host-config.tar.gz > SHA256SUMS
  sha256sum --check --quiet SHA256SUMS
)
tar -C "$plain" -cf - -- RECOVERY SHA256SUMS database.dump host-config.tar.gz |
  gpg --homedir "$stage/gnupg" --batch --quiet --output "$publish/recovery.tar.gpg" \
    --encrypt --recipient-file "$recipient"
(
  cd "$publish"
  sha256sum recovery.tar.gpg > SHA256SUMS
  sha256sum --check --quiet SHA256SUMS
)
destination="$output/nexvary-${stage##*/.}"
mv -T -- "$publish" "$destination"
printf 'Encrypted recovery export written to %s\n' "$destination"

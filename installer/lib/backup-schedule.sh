#!/usr/bin/env bash

nx_backup_public_key() (
  set -euo pipefail
  umask 077
  local key=$1 key_inspection
  [[ -f "$key" && -r "$key" && "$(stat -c %s -- "$key")" -le 1048576 ]] || exit 1
  key_inspection=$(mktemp -d)
  trap 'rm -rf -- "$key_inspection"' EXIT
  gpg --homedir "$key_inspection" --batch --with-colons --show-keys -- "$key" 2>/dev/null |
    awk -F: '
      $1 == "pub" { public_keys++ }
      $1 == "sec" || $1 == "ssb" { private_keys++ }
      ($1 == "pub" || $1 == "sub") && $2 !~ /[erd]/ && $12 ~ /[eE]/ { candidates++ }
      END { exit !(public_keys == 1 && private_keys == 0 && candidates > 0) }
    '
)

nx_backup_schedule_write() {
  local root=$1 output=$2 service="$1/nexvary-backup.service" timer="$1/nexvary-backup.timer"
  cat > "$service" <<UNIT
[Unit]
Description=NEXVARY CX Cloud encrypted native recovery export
After=postgresql.service

[Service]
Type=oneshot
User=root
UMask=0077
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=strict
ProtectHome=read-only
ReadWritePaths=$output
ExecStart=/usr/bin/bash /etc/nexvary-backup/nexvary-backup.sh /etc/nexvary-backup/recipient.asc $output
UNIT
  cat > "$timer" <<'UNIT'
[Unit]
Description=Schedule the NEXVARY CX Cloud encrypted recovery export

[Timer]
OnCalendar=daily
Persistent=true
RandomizedDelaySec=15m
Unit=nexvary-backup.service

[Install]
WantedBy=timers.target
UNIT
}

nx_backup_schedule_apply() (
  set -euo pipefail
  umask 077
  local root=$1 installer=$2 key=$3 output=$4 file stage original drop_ins
  local was_active=false was_enabled=false
  local -a files=(etc/nexvary-backup/nexvary-backup.sh etc/nexvary-backup/lib/detect.sh
    etc/nexvary-backup/recipient.asc etc/systemd/system/nexvary-backup.service etc/systemd/system/nexvary-backup.timer)

  [[ "$(realpath -m -- "$root/etc/nexvary-backup/lib")" == "$root/etc/nexvary-backup/lib" &&
    "$(realpath -e -- "$root/etc/systemd/system")" == "$root/etc/systemd/system" ]] || exit 1
  for file in nexvary-backup.service nexvary-backup.timer; do
    if ! drop_ins=$(systemctl show -p DropInPaths --value "$file") || [[ -n "$drop_ins" ]]; then
      printf '%s\n' 'Could not confirm that the scheduled backup units have no overrides.' >&2
      exit 1
    fi
  done
  mkdir -p -- "$root/etc/nexvary-backup/lib"
  [[ -O "$root/etc/nexvary-backup" && "$(stat -c %a -- "$root/etc/nexvary-backup")" == 700 ]] || exit 1
  stage=$(mktemp -d "$root/etc/nexvary-backup/.stage.XXXXXX")
  original="$stage/previous"
  mkdir -- "$original"
  trap 'rm -rf -- "$stage"' EXIT

  for file in "${files[@]}"; do
    [[ ! -L "$root/$file" ]] || exit 1
    if [[ -e "$root/$file" ]]; then
      [[ -f "$root/$file" ]] || exit 1
      mkdir -p -- "$original/${file%/*}"
      cp -pa -- "$root/$file" "$original/$file"
    fi
  done
  if [[ -f "$root/etc/systemd/system/nexvary-backup.service" ]]; then
    grep -Fxq 'Description=NEXVARY CX Cloud encrypted native recovery export' "$root/etc/systemd/system/nexvary-backup.service" || exit 1
  fi
  if [[ -f "$root/etc/systemd/system/nexvary-backup.timer" ]]; then
    grep -Fxq 'Description=Schedule the NEXVARY CX Cloud encrypted recovery export' "$root/etc/systemd/system/nexvary-backup.timer" || exit 1
  fi
  systemctl is-active --quiet nexvary-backup.timer && was_active=true
  systemctl is-enabled --quiet nexvary-backup.timer && was_enabled=true
  if systemctl is-active --quiet nexvary-backup.service; then
    printf 'Wait for the current encrypted backup to finish.\n' >&2
    exit 1
  fi

  nx_backup_schedule_write "$stage" "$output"
  install -m 0600 -- "$key" "$stage/recipient.asc"
  nx_backup_public_key "$stage/recipient.asc"
  install -m 0600 -- "$installer/nexvary-backup.sh" "$stage/nexvary-backup.sh"
  install -m 0600 -- "$installer/lib/detect.sh" "$stage/detect.sh"

  # Bash calls this handler through the EXIT trap.
  # shellcheck disable=SC2317,SC2329
  nx_backup_schedule_rollback() {
    local rc=$? item failed=false
    trap - EXIT
    if (( rc != 0 )); then
      systemctl stop nexvary-backup.timer || failed=true
      if ! $was_enabled; then systemctl disable nexvary-backup.timer || failed=true; fi
      for item in "${files[@]}"; do
        if [[ -f "$original/$item" ]]; then
          cp -pa -- "$original/$item" "$root/$item" || failed=true
        else
          rm -f -- "$root/$item" || failed=true
        fi
      done
      systemctl daemon-reload || failed=true
      if $was_active; then systemctl start nexvary-backup.timer || failed=true; fi
      if $failed; then
        printf 'Schedule rollback requires review of the protected snapshot at %s.\n' "$original" >&2
        exit "$rc"
      fi
    fi
    rm -rf -- "$stage"
    exit "$rc"
  }
  trap nx_backup_schedule_rollback EXIT

  if $was_active; then systemctl stop nexvary-backup.timer; fi
  install -m 0600 -- "$stage/nexvary-backup.sh" "$root/etc/nexvary-backup/nexvary-backup.sh"
  install -m 0600 -- "$stage/detect.sh" "$root/etc/nexvary-backup/lib/detect.sh"
  install -m 0600 -- "$stage/recipient.asc" "$root/etc/nexvary-backup/recipient.asc"
  install -m 0644 -- "$stage/nexvary-backup.service" "$root/etc/systemd/system/nexvary-backup.service"
  install -m 0644 -- "$stage/nexvary-backup.timer" "$root/etc/systemd/system/nexvary-backup.timer"
  systemctl daemon-reload
  systemctl enable --now nexvary-backup.timer
)

nx_backup_schedule() {
  local root=$1 installer=$2 key=$3 output=$4 mode=$5
  [[ "$output" =~ ^(/[A-Za-z0-9_.-]+)+$ && -d "$output" && -O "$output" && ! -L "$output" &&
    "$(realpath -e -- "$output")" == "$output" && "$(stat -c %a -- "$output")" == 700 ]] || {
    printf 'Specify a private, administrator-owned backup directory.\n' >&2
    return 1
  }
  case "$output/" in
    /var/www/nexvary-cx/*|/etc/nexvary/*|/etc/nexvary-backup/*|/etc/freeswitch/*|/etc/redis/*|/etc/ssl/nexvary/*|/etc/letsencrypt/*|/var/lib/freeswitch/*|/usr/local/freeswitch/*|/usr/share/freeswitch/sounds/*)
      printf 'Use a backup directory outside the installation data.\n' >&2
      return 1 ;;
  esac
  nx_backup_public_key "$key" || { printf 'Specify one usable OpenPGP public encryption key.\n' >&2; return 1; }
  if [[ "$mode" == plan ]]; then
    printf 'Plan a daily encrypted native recovery export to %s.\n' "$output"
  else
    nx_backup_schedule_apply "$root" "$installer" "$key" "$output"
  fi
}

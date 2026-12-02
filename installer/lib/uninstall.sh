#!/usr/bin/env bash
# Detach the managed native application while preserving the installation tree.

nx_uninstall_present() {
  [[ -e "$1" || -L "$1" ]]
}

nx_uninstall_validate() {
  local root=$1 app=$2 file
  shift 2
  [[ -f "$app/public/index.php" && -f "$app/composer.json" && ! -L "$app/composer.json" && "$(realpath -e -- "$app")" == "$app" ]] &&
    LC_ALL=C grep -Eq '"name"[[:space:]]*:[[:space:]]*"nexvary/nexvary-cx-cloud"' "$app/composer.json" || return 1

  for file in "$@"; do
    local path="$root/$file"
    nx_uninstall_present "$path" || continue
    [[ -d "${path%/*}" && "$(realpath -e -- "${path%/*}")" == "${path%/*}" ]] || return 1
    case "$file" in
      etc/systemd/system/nexvary-queue.service)
        [[ -f "$path" && ! -L "$path" ]] && grep -Fxq "WorkingDirectory=$app" "$path" &&
          grep -Eq '^ExecStart=/usr/bin/php artisan queue:work([[:space:]]|$)' "$path" || return 1
        ;;
      etc/systemd/system/nexvary-scheduler.service)
        [[ -f "$path" && ! -L "$path" ]] && grep -Fxq "WorkingDirectory=$app" "$path" &&
          grep -Eq '^ExecStart=/usr/bin/php artisan schedule:run([[:space:]]|$)' "$path" || return 1
        ;;
      etc/systemd/system/nexvary-scheduler.timer)
        [[ -f "$path" && ! -L "$path" ]] && grep -Fxq 'Unit=nexvary-scheduler.service' "$path" &&
          grep -Eq '^Description=NEXVARY CX Cloud' "$path" || return 1
        ;;
      etc/nginx/conf.d/nexvary-cx.conf)
        [[ -f "$path" && ! -L "$path" ]] &&
          grep -Eq '^# NEXVARY CX Cloud .* Nginx (HTTPS )?configuration$' "$path" &&
          grep -Fq "root $app/public;" "$path" || return 1
        ;;
      etc/nginx/sites-enabled/nexvary-cx.conf)
        [[ -L "$path" && "$(readlink -- "$path")" == "$root/etc/nginx/conf.d/nexvary-cx.conf" ]] || return 1
        ;;
      *) return 1 ;;
    esac
  done
}

nx_uninstall_apply() (
  set -euo pipefail
  umask 077
  local root=$1 state=$2
  shift 2
  local archive file unit unit_state nginx_changed=false
  local -a running=() enabled=() enabled_runtime=() stop_units=()
  local -a disabled=() disabled_runtime=() stopped=() removed=()

  [[ "$(realpath -m -- "$state")" == "$state" ]] || exit 1
  mkdir -p -- "$state"
  [[ ! -L "$state" && -O "$state" && "$(stat -c %a -- "$state")" == 700 && "$(realpath -e -- "$state")" == "$state" ]] || exit 1
  archive=$(mktemp -d "$state/detached.XXXXXX")
  for file in "$@"; do
    mkdir -p -- "$archive/${file%/*}"
    cp -a -- "$root/$file" "$archive/$file"
    case "$file" in
      etc/nginx/*) nginx_changed=true ;;
    esac
  done

  for unit in nexvary-scheduler.timer nexvary-scheduler.service nexvary-queue.service; do
    [[ -f "$archive/etc/systemd/system/$unit" ]] || continue
    [[ "$(systemctl show -p FragmentPath --value "$unit")" == "$root/etc/systemd/system/$unit" &&
      -z "$(systemctl show -p DropInPaths --value "$unit")" ]] || {
      printf 'A managed unit has an unexpected loaded definition. No services were changed.\n' >&2
      exit 1
    }
    stop_units+=("$unit")
    unit_state=$(systemctl is-active "$unit" 2>/dev/null || true)
    case "$unit_state" in active|activating|reloading) running+=("$unit");; esac
    unit_state=$(systemctl is-enabled "$unit" 2>/dev/null || true)
    case "$unit_state" in
      enabled) enabled+=("$unit") ;;
      enabled-runtime) enabled_runtime+=("$unit") ;;
    esac
  done
  printf '%s\n' "${running[@]}" > "$archive/active-units"
  printf '%s\n' "${enabled[@]}" > "$archive/enabled-units"
  printf '%s\n' "${enabled_runtime[@]}" > "$archive/runtime-enabled-units"

  # Bash calls this handler through the EXIT trap.
  # shellcheck disable=SC2317,SC2329
  nx_uninstall_rollback() {
    local rc=$? failed=false item
    trap - EXIT
    (( rc != 0 )) || return 0
    for item in "${removed[@]}"; do
      if nx_uninstall_present "$root/$item" || ! cp -a -- "$archive/$item" "$root/$item"; then
        failed=true
      fi
    done
    systemctl daemon-reload || failed=true
    for item in "${disabled[@]}"; do systemctl enable "$item" || failed=true; done
    for item in "${disabled_runtime[@]}"; do systemctl enable --runtime "$item" || failed=true; done
    for item in "${stopped[@]}"; do systemctl start "$item" || failed=true; done
    if $nginx_changed && systemctl is-active --quiet nginx; then
      if ! nginx -t || ! systemctl reload nginx; then failed=true; fi
    fi
    if $failed; then
      printf 'Uninstall rollback requires review of the protected snapshot at %s.\n' "$archive" >&2
    else
      printf 'Uninstall failed and the managed configuration was restored. Snapshot %s\n' "$archive" >&2
    fi
    exit "$rc"
  }
  trap nx_uninstall_rollback EXIT

  for unit in "${stop_units[@]}"; do
    for file in "${running[@]}"; do
      if [[ "$file" == "$unit" ]]; then stopped+=("$unit"); break; fi
    done
    systemctl stop "$unit"
  done
  for unit in "${enabled[@]}"; do
    disabled+=("$unit")
    systemctl disable "$unit"
  done
  for unit in "${enabled_runtime[@]}"; do
    disabled_runtime+=("$unit")
    systemctl disable --runtime "$unit"
  done
  for file in "$@"; do
    rm -- "$root/$file"
    removed+=("$file")
  done
  systemctl daemon-reload
  if $nginx_changed; then
    nginx -t
    if systemctl is-active --quiet nginx; then systemctl reload nginx; fi
  fi
  printf 'Managed NEXVARY configuration archived at %s. Application data remains in place.\n' "$archive"
)

nx_uninstall() {
  local root=$1 app=$2 state=$3 mode=$4 path
  local -a candidates=(
    etc/systemd/system/nexvary-queue.service
    etc/systemd/system/nexvary-scheduler.service
    etc/systemd/system/nexvary-scheduler.timer
    etc/nginx/sites-enabled/nexvary-cx.conf
    etc/nginx/conf.d/nexvary-cx.conf
  )
  local -a selected=()
  nx_uninstall_validate "$root" "$app" "${candidates[@]}" || {
    printf 'Unable to verify ownership of the native installation configuration.\n' >&2
    return 1
  }
  for path in "${candidates[@]}"; do
    if nx_uninstall_present "$root/$path"; then selected+=("$path"); fi
  done
  if [[ ${#selected[@]} == 0 ]]; then
    printf 'Managed NEXVARY services and web configuration are already detached.\n'
  elif [[ "$mode" == plan ]]; then
    printf 'Managed configuration to archive:\n'
    printf '  /%s\n' "${selected[@]}"
    printf 'The application tree, database, backups, and shared services are preserved.\n'
  else
    nx_uninstall_apply "$root" "$state" "${selected[@]}"
  fi
}

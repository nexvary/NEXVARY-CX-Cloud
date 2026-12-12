#!/bin/bash
# shellcheck disable=SC2034 # Interactive state is shared with the terminal-only credential helpers.
# The transient system service owns the installation. Only the attached terminal
# can consume the pending owner password after a successful worker exit.
nx_install_worker() {
  grep -qxF '0::/system.slice/nexvary-fresh.service' /proc/self/cgroup
}

nx_install_attach() (
  local bundle=$1 revision=$2 state=/run/nexvary/fresh unit=nexvary-fresh.service
  local identity status stream
  shift 2
  umask 077
  [[ -d /run/nexvary && ! -L /run/nexvary && -O /run/nexvary &&
     "$(stat -c %a /run/nexvary)" == 750 ]] || nx_fatal 'Unsafe installer runtime directory.'
  [[ ! -L "$state" ]] || nx_fatal 'Unsafe installation session.'
  mkdir -m 0700 "$state" 2>/dev/null || {
    [[ -d "$state" && -O "$state" && "$(stat -c %a "$state")" == 700 ]] ||
      nx_fatal 'Unsafe installation session.'
  }
  exec 6>>"$state/client.lock"
  flock -n 6 || nx_fatal 'Another installation terminal is already attached.'
  NX_OWNER_INTERACTIVE=0
  if [[ -t 0 && -t 1 ]]; then NX_OWNER_INTERACTIVE=1; fi
  nx_fresh_open_owner_terminal
  identity=$(printf '%s\0' "$bundle" "$revision" "$@" | sha256sum)
  status=$(systemctl show --property=ActiveState --value "$unit") ||
    nx_fatal 'Cannot determine the installation service state.'
  case "$status" in
    inactive)
      printf '%s\n' "$identity" > "$state/request"
      : > "$state/output"
      : > "$state/result"
      systemd-run --quiet --collect --unit="$unit" --property=Type=exec \
        --property=UMask=0077 --property=StandardOutput=null --property=StandardError=null \
        /bin/bash "$bundle/installer/install-worker.sh" "$@" ||
        nx_fatal 'Could not start the isolated installation service.'
      nx_info 'Installation continues if SSH disconnects. Repeat the same install command to reconnect.'
      ;;
    active|activating|deactivating)
      [[ -f "$state/request" && "$(<"$state/request")" == "$identity" ]] ||
        nx_fatal 'An installation with a different release or options is active.'
      nx_info 'Reconnected to the installation in progress.'
      ;;
    *) nx_fatal 'Review the installation service before retrying.' ;;
  esac

  exec {stream}< "$state/output"
  while :; do
    cat <&"$stream"
    status=$(systemctl show --property=ActiveState --value "$unit") ||
      nx_fatal 'Cannot read service state. Reconnect with the same install command.'
    case "$status" in
      active|activating|deactivating) sleep 2 ;;
      inactive|failed) break ;;
      *) nx_fatal 'Unexpected installation service state.' ;;
    esac
  done
  cat <&"$stream"
  [[ "$status" == inactive && "$(<"$state/result")" == 0 ]] ||
    nx_fatal 'Installation did not complete. Review the failure and retry with the same options.'
  NX_FRESH_DIR=/var/lib/nexvary-installer
  [[ -d "$NX_FRESH_DIR" && ! -L "$NX_FRESH_DIR" && -O "$NX_FRESH_DIR" &&
     "$(stat -c %a "$NX_FRESH_DIR")" == 700 ]] || nx_fatal 'Unsafe installation state directory.'
  nx_fresh_display_owner
)

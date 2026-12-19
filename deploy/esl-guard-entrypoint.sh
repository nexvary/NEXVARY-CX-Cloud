#!/usr/bin/env bash
set -euo pipefail

active_stamp=/run/nexvary-esl/boot-id
if [[ ! -r "$active_stamp" || "$(<"$active_stamp")" != "$(< /proc/sys/kernel/random/boot_id)" ]]; then
  printf 'The host ESL firewall must be applied before FreeSWITCH starts.\n' >&2
  exit 1
fi

# CI mounts the checked-out script, whose Git mode does not mark it executable.
exec /bin/bash /docker-entrypoint.sh "$@"

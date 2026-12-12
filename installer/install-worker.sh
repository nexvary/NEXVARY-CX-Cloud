#!/bin/bash
set -euo pipefail
umask 077
installer=$(cd -- "$(dirname -- "$0")" && pwd -P)
# shellcheck source=installer/lib/install-session.sh
source "$installer/lib/install-session.sh"
[[ "$EUID" == 0 ]] && nx_install_worker || exit 1
state=/run/nexvary/fresh
exec >>"$state/output" 2>&1
exec 7>>/run/nexvary/operations.lock
flock -n 7 || { echo 'A unified installer operation is active.'; exit 1; }
result=0
bash "$installer/../INSTALL-NEXVARY.sh" "$@" || result=$?
printf '%s\n' "$result" > "$state/result"
exit "$result"

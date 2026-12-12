#!/bin/bash
# The only ESL verbs in the native update path must be read-only.
set -euo pipefail
files=(installer/lib/operations.sh installer/native-panel-apply.sh installer/lib/panel-fax.sh)
if grep -Ei 'sofia.*(restart|rescan|stop|start)|systemctl[[:space:]]+(restart|stop|reload).*freeswitch' "${files[@]}"; then
  exit 1
fi
mapfile -t commands < <(grep -h 'fs_cli ' "${files[@]}" | sed -n "s/.*fs_cli -x '\([^']*\)'.*/\1/p")
[[ $(grep -h 'fs_cli ' "${files[@]}" | wc -l) == 2 && ${#commands[@]} == 2 ]]
[[ ${commands[0]} == 'module_exists mod_spandsp' && ${commands[1]} == 'sofia status' ]]
echo 'PASS native panel ESL limited to module and profile status'

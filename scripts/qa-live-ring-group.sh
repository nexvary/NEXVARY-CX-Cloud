#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

group() {
    run_app_fixture scripts/qa-live-ring-group.php "$1"
}

cleanup() {
    cleanup_calls
    group delete >/dev/null || true
}
trap cleanup EXIT
trap 'echo "Ring group lab failed at line $LINENO" >&2' ERR

group enable
endpoint a 1001 5123 6332 440
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5124 6336 550 scripts/qa-ring-reject-endpoint.xml
rejection_pid=${pids[-1]}
endpoint a 1001 5125 6340 660
before=$(date +%s%3N)
[[ "$(fs "uuid_transfer $caller 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
peer=''
for _ in {1..50}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    if [[ "$peer" =~ ^[0-9a-f-]{36}$ && "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]; then break; fi
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]
elapsed=$(( $(date +%s%3N) - before ))
((elapsed >= 1300))
wait "$rejection_pid"
printf 'The first priority answered busy before the next member connected (%d ms).\n' "$elapsed"
verify_media "$caller" "$peer" 'Ordered member bridge'

endpoint b 1001 5126 6344 770
foreign=$(originate b 1001); channels+=("$foreign")
[[ "$(fs "uuid_transfer $foreign 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
sleep 1
[[ "$(fs "uuid_exists $foreign")" == false ]]

group disable
endpoint a 1002 5127 6348 550
disabled=$(originate a 1002); channels+=("$disabled")
[[ "$(fs "uuid_transfer $disabled 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
sleep 1
[[ "$(fs "uuid_exists $disabled")" == false ]]
[[ "$(fs "uuid_getvar $caller signal_bond")" == "$peer" ]]
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Disabling the route preserved the connected call. Foreign tenant access was rejected.'

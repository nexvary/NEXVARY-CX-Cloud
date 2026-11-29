#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

control() {
    run_app_fixture scripts/qa-live-hold.php "$@"
}

call_state() {
    fs "uuid_dump $1" | awk '/^Channel-Call-State: / { print $2; exit }'
}

trap cleanup_calls EXIT
trap 'echo "Hold/resume lab failed at line $LINENO" >&2' ERR

endpoint a 1001 5136 6380 440 scripts/qa-live-hold-endpoint.xml
endpoint a 1002 5137 6384 550
endpoint b 1001 5138 6388 770
caller=$(originate a 1001); channels+=("$caller")
peer=$(originate a 1002); channels+=("$peer")
foreign=$(originate b 1001); channels+=("$foreign")
[[ "$(fs "uuid_bridge $caller $peer")" == +OK* ]]
wait_var "$caller" signal_bond "$peer"
verify_media "$caller" "$peer" 'Before hold'

[[ "$(control hold "$foreign")" == false ]]
[[ "$(control resume "$foreign")" == false ]]
[[ "$(call_state "$foreign")" == ACTIVE ]]

[[ "$(control hold "$caller")" == true ]]
[[ "$(call_state "$caller")" == HELD ]]
[[ "$(control hold "$caller")" == false ]]
[[ "$(fs "uuid_getvar $caller signal_bond")" == "$peer" ]]
# Confirm both legs remain up through the held interval before resuming.
sleep 1
[[ "$(call_state "$caller")" == HELD ]]
[[ "$(fs "uuid_exists $peer")" == true ]]

[[ "$(control resume "$caller")" == true ]]
[[ "$(call_state "$caller")" != HELD ]]
[[ "$(control resume "$caller")" == false ]]
wait_var "$caller" signal_bond "$peer"
verify_media "$caller" "$peer" 'After resume'

[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
if [[ "$(fs "uuid_exists $peer")" == true ]]; then
    fs "uuid_kill $peer NORMAL_CLEARING" >/dev/null
fi
[[ "$(fs "uuid_kill $foreign NORMAL_CLEARING")" == +OK ]]
[[ "$(control hold "$caller")" == false ]]
[[ "$(control resume "$caller")" == false ]]
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Hold and resume preserved the bridge and released the SIP dialogs. Foreign and ended calls were denied.'

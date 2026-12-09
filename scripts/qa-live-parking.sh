#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

call() {
    run_app_fixture scripts/qa-live-parking.php "$1" "ci-tenant-$2" "${3:-}" "${4:-}"
}

trap cleanup_calls EXIT
trap 'echo "Parking lab failed at line $LINENO" >&2' ERR

endpoint a 1001 5093 6100 440
endpoint a 1002 5094 6104 550
endpoint b 1001 5096 6112 770
parked=$(originate a 1001); channels+=("$parked")
original_peer=$(originate a 1002); channels+=("$original_peer")
foreign=$(originate b 1001); channels+=("$foreign")
echo 'SIPp registered and answered real calls for both synthetic tenants.'
[[ "$(fs "uuid_bridge $parked $original_peer")" == "+OK $original_peer" ]]
wait_var "$parked" signal_bond "$original_peer"
verify_media "$parked" "$original_peer" 'Before park'
[[ "$(call park a "$foreign")" == '""' ]]
[[ "$(call park a "$parked")" == '"700"' ]]
[[ "$(call park a "$parked")" == '"700"' ]]
start=$SECONDS
[[ "$(call park b "$foreign")" == '"700"' ]]
[[ "$(call list a)" == "[{\"slot\":\"700\",\"uuid\":\"$parked\"}]" ]]
[[ "$(call list b)" == "[{\"slot\":\"700\",\"uuid\":\"$foreign\"}]" ]]
[[ "$(call pickup a "$foreign" 700)" == false ]]
endpoint a 1002 5095 6108 660
retriever=$(originate a 1002); channels+=("$retriever")
[[ "$(call pickup a "$retriever" 700)" == true ]]
wait_var "$parked" signal_bond "$retriever"
wait_var "$retriever" signal_bond "$parked"
verify_media "$parked" "$retriever" 'After pickup'
[[ "$(call list a)" == '[]' ]]
[[ "$(call list b)" == "[{\"slot\":\"700\",\"uuid\":\"$foreign\"}]" ]]
[[ "$(call pickup a "$retriever" 700)" == false ]]
[[ "$(call hangup a "$parked")" == true ]]

# Reuse a cleared slot after the upstream module's five-second cleanup interval.
sleep 6
endpoint a 1001 5097 6116 440
reused=$(originate a 1001); channels+=("$reused")
[[ "$(call park a "$reused")" == '"700"' ]]
[[ "$(call list a)" == "[{\"slot\":\"700\",\"uuid\":\"$reused\"}]" ]]
[[ "$(call hangup a "$reused")" == true ]]
echo 'Same-slot tenant isolation, idempotent park, exact pickup and slot reuse passed.'

# Verify FreeSWITCH expires the other tenant's held call and removes its slot.
while [[ "$(fs "uuid_exists $foreign")" == true && $((SECONDS-start)) -lt 135 ]]; do sleep 2; done
[[ $((SECONDS-start)) -ge 110 ]]
[[ "$(fs "uuid_exists $foreign")" == false ]]
[[ "$(call list b)" == '[]' ]]
for uuid in "${channels[@]}"; do
    [[ "$(fs "uuid_exists $uuid")" == false ]]
done
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Parking timeout, both tenant lots and clean SIP call teardown verified.'

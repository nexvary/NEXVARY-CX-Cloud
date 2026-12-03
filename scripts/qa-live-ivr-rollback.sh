#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

rollback() {
    run_app_fixture scripts/qa-live-ivr-rollback.php "$1"
}

cleanup() {
    cleanup_calls
    rollback delete
}
trap cleanup EXIT
trap 'printf "IVR rollback lab failed at line %s.\n" "$LINENO" >&2' ERR

open_call() {
    local tenant=$1 menu=$2 caller_number=$3 destination=$4 port=$5 media_port=$6
    local domain="ci-tenant-$tenant.pbx.test"
    endpoint_with_current_contact "$tenant" "$caller_number" "$port" "$media_port" 440 "$test_dir/ivr-digit.xml"
    call_pids=("${pids[-1]}")
    caller=$(originate "$tenant" "$caller_number")
    channels+=("$caller")
    endpoint_with_current_contact "$tenant" "$destination" "$((port+1))" "$((media_port+4))" 550
    call_pids+=("${pids[-1]}")
    [[ "$(fs "uuid_transfer $caller $menu XML $domain")" == +OK ]]
    wait_var "$caller" current_application_data "nexvary-ivr-$menu"
    for _ in {1..50}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
        sleep .15
    done
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$peer")
    [[ "$(fs "uuid_getvar $peer dialed_user")" == "$destination" ]]
    [[ "$(fs "uuid_getvar $peer dialed_domain")" == "$domain" ]]
}

close_call() {
    local id=$1 pid
    shift
    [[ "$(fs "uuid_kill $id NORMAL_CLEARING")" == +OK ]]
    for pid in "$@"; do wait "$pid"; done
}

setup=$(rollback setup)
mapfile -t menus <<< "$setup"
[[ ${#menus[@]} == 2 && "${menus[0]}" =~ ^[0-9a-f-]{36}$ && "${menus[1]}" =~ ^[0-9a-f-]{36}$ ]]
sed 's/__DIGIT__/1/' scripts/qa-ivr-endpoint.xml > "$test_dir/ivr-digit.xml"

if [[ ${1:-rollback} == validation ]]; then
    rollback reject-destinations
    open_call a "${menus[0]}" 1001 1002 18752 12408
    verify_media "$caller" "$peer" 'IVR baseline route after destination rejection'
    close_call "$caller" "${call_pids[@]}"
    rollback publish-destination
    open_call a "${menus[0]}" 1002 1001 18754 12416
    verify_media "$caller" "$peer" 'IVR call routed to the accepted ring group destination'
    close_call "$caller" "${call_pids[@]}"
    open_call b "${menus[1]}" 1001 1002 18750 12400
    verify_media "$caller" "$peer" 'Other tenant IVR retained its destination'
    close_call "$caller" "${call_pids[@]}"
    exit
fi

open_call b "${menus[1]}" 1001 1002 18750 12400
other_caller=$caller other_peer=$peer other_pids=("${call_pids[@]}")
verify_media "$other_caller" "$other_peer" 'Other tenant IVR bridge before failure'

rollback fail-after-reload
[[ "$(fs "uuid_getvar $other_caller signal_bond")" == "$other_peer" ]]
verify_media "$other_caller" "$other_peer" 'Same other tenant IVR bridge after rollback'
open_call a "${menus[0]}" 1001 1002 18752 12408
verify_media "$caller" "$peer" 'Call via the restored IVR destination'
close_call "$caller" "${call_pids[@]}"

rollback retry
open_call a "${menus[0]}" 1002 1001 18754 12416
verify_media "$caller" "$peer" 'Call via the IVR destination applied on retry'
close_call "$caller" "${call_pids[@]}"
[[ "$(fs "uuid_getvar $other_caller signal_bond")" == "$other_peer" ]]
verify_media "$other_caller" "$other_peer" 'Same other tenant IVR bridge after retry'
close_call "$other_caller" "${other_pids[@]}"

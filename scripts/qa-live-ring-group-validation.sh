#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

validation() {
    run_app_fixture scripts/qa-live-ring-group-validation.php "$1"
}

cleanup() {
    cleanup_calls
    validation delete
}
trap cleanup EXIT
trap 'printf "Ring group validation lab failed at line %s.\n" "$LINENO" >&2' ERR

route_call() {
    local tenant=$1 caller_number=$2 destination=$3 port=$4 media_port=$5 label=$6
    local domain="ci-tenant-$tenant.pbx.test" caller peer caller_pid destination_pid
    endpoint_with_current_contact "$tenant" "$caller_number" "$port" "$media_port" 440
    caller_pid=${pids[-1]}
    caller=$(originate "$tenant" "$caller_number"); channels+=("$caller")
    endpoint_with_current_contact "$tenant" "$destination" "$((port+1))" "$((media_port+4))" 550
    destination_pid=${pids[-1]}
    [[ "$(fs "uuid_transfer $caller 5678 XML $domain")" == +OK ]]
    for _ in {1..35}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
        sleep .15
    done
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$peer")
    [[ "$(fs "uuid_getvar $peer dialed_user")" == "$destination" ]]
    [[ "$(fs "uuid_getvar $peer dialed_domain")" == "$domain" ]]
    verify_media "$caller" "$peer" "$label"
    [[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
    wait "$caller_pid"
    wait "$destination_pid"
}

case "${1:-validation}" in
    validation) stage=reject; route_label='Owning tenant route after rejected updates' ;;
    rollback) stage=fail-after-reload; route_label='Owning tenant route after rollback' ;;
    *) exit 2 ;;
esac
validation setup
validation "$stage"
route_call a 1001 1002 18740 12320 "$route_label"
validation update
route_call a 1002 1001 18742 12328 'Owning tenant route after valid update'
route_call b 1002 1001 18744 12336 'Other tenant route after valid update'

#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

rule() {
    run_app_fixture scripts/qa-live-dialplan.php "$@"
}

cleanup() {
    cleanup_calls
    rule delete a >/dev/null || true
    rule delete b >/dev/null || true
}
trap cleanup EXIT
trap 'echo "Dialplan lab failed at line $LINENO" >&2' ERR

route_call() {
    local tenant=$1 caller_number=$2 destination=$3 port=$4 media_port=$5
    local domain="ci-tenant-$tenant.pbx.test" caller peer caller_pid recipient_pid

    endpoint "$tenant" "$caller_number" "$port" "$media_port" 440
    caller_pid=${pids[-1]}
    caller=$(originate "$tenant" "$caller_number")
    channels+=("$caller")
    if [[ -n "$destination" ]]; then
        endpoint "$tenant" "$destination" "$((port+1))" "$((media_port+4))" 550
        recipient_pid=${pids[-1]}
    fi

    [[ "$(fs "uuid_transfer $caller 5293 XML $domain")" == +OK ]]
    if [[ -z "$destination" ]]; then
        for _ in {1..25}; do
            [[ "$(fs "uuid_exists $caller")" == false ]] && break
            sleep .1
        done
        [[ "$(fs "uuid_exists $caller")" == false ]]
        wait "$caller_pid"
        printf 'Tenant %s has no active route for 5293.\n' "$tenant"
        return
    fi

    for _ in {1..35}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
        sleep .15
    done
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$peer")
    [[ "$(fs "uuid_getvar $peer dialed_user")" == "$destination" ]]
    [[ "$(fs "uuid_getvar $peer dialed_domain")" == "$domain" ]]
    verify_media "$caller" "$peer" "Tenant $tenant routed 5293 to $destination"
    [[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
    wait "$caller_pid"
    wait "$recipient_pid"
}

rule enable a
route_call b 1002 '' 5160 6460
rule enable b
route_call a 1001 1002 5161 6464
route_call b 1002 1001 5163 6472
rule disable a
route_call a 1001 '' 5165 6480
route_call b 1002 1001 5166 6484
rule delete b
route_call b 1002 '' 5168 6492

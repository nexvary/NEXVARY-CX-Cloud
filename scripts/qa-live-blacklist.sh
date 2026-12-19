#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

rule() {
    run_app_fixture scripts/qa-live-blacklist.php "$@"
}

cleanup() {
    cleanup_calls
    rule delete >/dev/null || true
}
trap cleanup EXIT
trap 'echo "Blacklist lab failed at line $LINENO" >&2' ERR

blocked() {
    local caller=$1 destination=$2 port=$3
    local -a media_options=(-mp 6796)
    if [[ "$sipp_help" == *-min_rtp_port* ]]; then
        media_options=(-min_rtp_port 6796 -max_rtp_port 6799)
    fi
    cp scripts/qa-blacklist-uac.xml "$test_dir/blacklist.xml"
    "${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$test_dir/blacklist.xml" -i "$client_ip" -mi "$client_ip" -bind_local \
        -key caller "$caller" -key domain ci-tenant-a.pbx.test -s "$destination" \
        -au "$caller" -ap "$CI_SIP_PASS_A" -p "$port" "${media_options[@]}" -m 1 -t u1 -timeout 7 -nostdin \
        >"$test_dir/blocked-$port.log" 2>&1 || {
        tail -n 28 "$test_dir/blocked-$port.log" >&2
        return 1
    }
    printf 'Tenant A rejected authenticated call %s → %s with SIP 603 before answer.\n' "$caller" "$destination"
}

allowed() {
    local tenant=$1 port=$2 media=$3 origin=${4:-1001} destination=${5:-1002} caller peer='' caller_pid recipient_pid
    local domain="ci-tenant-$tenant.pbx.test"
    endpoint "$tenant" "$origin" "$port" "$media" 440
    caller_pid=${pids[-1]}
    caller=$(originate "$tenant" "$origin")
    channels+=("$caller")
    endpoint "$tenant" "$destination" "$((port + 1))" "$((media + 4))" 550
    recipient_pid=${pids[-1]}
    [[ "$(fs "uuid_transfer $caller $destination XML $domain")" == +OK ]]
    for _ in {1..35}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
        sleep .1
    done
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$peer")
    [[ "$(fs "uuid_getvar $peer dialed_user")" == "$destination" ]]
    [[ "$(fs "uuid_getvar $peer dialed_domain")" == "$domain" ]]
    verify_media "$caller" "$peer" "Allowed call for tenant $tenant"
    [[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
    wait "$caller_pid"
    wait "$recipient_pid"
}

rule legacy
rule outbound
rule assert-replaced
echo 'Re-saving the synthetic legacy blacklist replaced its old dialplan file.'
blocked 1001 1002 5250
allowed b 5251 6760
allowed a 5258 6776 1002 1001
rule inbound
blocked 1001 1002 5253
rule both
blocked 1001 1002 5254
blocked 1002 1001 5255
rule disable
allowed a 5256 6768
rule outbound
blocked 1001 1002 5260
rule delete
allowed a 5261 6784

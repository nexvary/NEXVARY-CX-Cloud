#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

run=$(openssl rand -hex 6)
fixture() { run_app_fixture scripts/qa-live-gateway-freeze.php "$1" "$run"; }
cleanup() {
    cleanup_calls
    fixture cleanup >/dev/null
}
trap cleanup EXIT
stage=setup
trap 'printf "Gateway freeze check failed during %s at line %s.\n" "$stage" "$LINENO" >&2' ERR

media_arguments() {
    media_options=(-mp "$1")
    if [[ "$sipp_help" == *-min_rtp_port* ]]; then
        media_options=(-min_rtp_port "$1" -max_rtp_port "$(($1 + 3))")
    fi
}

start_gateway() {
    local gateway_port=$1 media_port=$2 call_count=$3 scenario="$test_dir/endpoint-$1.xml"
    local -a media_options sipp_endpoint=("${client[@]}" sipp)
    sed "s|__TONE__|$test_dir/550.ulaw|" scripts/qa-parking-endpoint.xml > "$scenario"
    if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
        sipp_endpoint=("${client[@]}" sh -c 'echo "$$" > "$1"; shift; exec "$@"' sh "$test_dir/endpoint-$gateway_port.pid" sipp)
    fi
    media_arguments "$media_port"
    # The synthetic gateway peers share the FreeSWITCH network namespace.
    "${sipp_endpoint[@]}" -aa -sf "$scenario" -i 127.0.0.1 -mi 127.0.0.1 -bind_local \
        -p "$gateway_port" "${media_options[@]}" -m "$call_count" -t u1 -timeout 100 -nostdin > "$test_dir/peer-$gateway_port.log" 2>&1 &
    gateway_pid=$!
    pids+=("$gateway_pid")
    for _ in {1..30}; do
        [[ -n $("${client[@]}" ss -Hlun "sport = :$gateway_port") ]] && break
        sleep .1
    done
    if [[ -z $("${client[@]}" ss -Hlun "sport = :$gateway_port") ]]; then
        local state=running
        kill -0 "$gateway_pid" 2>/dev/null || state=exited
        printf 'Gateway freeze peer did not listen on the synthetic port %s (SIPp %s).\n' "$gateway_port" "$state" >&2
        grep -Eio 'invalid option|unknown option|unable to bind|address already in use|cannot assign requested address|permission denied|no such file or directory' \
            "$test_dir/peer-$gateway_port.log" | sort -u | sed 's/^/Gateway freeze SIPp diagnostic: /' >&2 || true
        return 1
    fi
}

start_call() {
    local site=$1 number=$2 caller_port=$3 media_port=$4 domain="ci-tenant-$1.pbx.test"
    local password=$CI_SIP_PASS_A
    local end_from_caller=${5:-false} scenario="$test_dir/caller-$3.xml"
    local call_id="nexvary-gateway-freeze-$run-$caller_port@fixture.test" candidates candidate observed='no matching caller'
    local -a media_options
    if [[ "$site" == b ]]; then password=$CI_SIP_PASS_B; fi
    sed -e "s|__TONE__|$test_dir/660.ulaw|" \
        -e "s|__ANSWERED__|$test_dir/answered-$caller_port|" \
        -e "s|__REJECTED__|$test_dir/rejected-$caller_port|" \
        -e 's/timeout="15000"/timeout="95000"/' \
        scripts/qa-ringing-pickup-uac.xml > "$scenario"
    if [[ "$end_from_caller" == true ]]; then
        python3 - "$scenario" <<'PY'
from pathlib import Path
import sys

scenario = Path(sys.argv[1])
template = scenario.read_text()
start = template.index('  <recv request="BYE"')
end = template.index('  <label id="rejected"', start)
bye = '''  <pause milliseconds="1200"/>
  <send retrans="500" start_txn="caller_bye"><![CDATA[
BYE [next_url] SIP/2.0
Via: SIP/2.0/UDP [local_ip]:[local_port];branch=[branch]
From: <sip:[caller]@[domain]>;tag=[pid]SIPpTag00[call_number]
To: [$dialog_to]
Call-ID: [call_id]
CSeq: 3 BYE
Max-Forwards: 70
[routes]
Content-Length: 0

  ]]></send>
  <recv response="200" response_txn="caller_bye" next="done"/>
'''
scenario.write_text(template[:start] + bye + template[end:])
PY
    fi
    media_arguments "$media_port"
    "${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$scenario" -i "$client_ip" -mi "$client_ip" -bind_local \
        -cid_str "$call_id" -key caller 1001 -key domain "$domain" -s "$number" -au 1001 -ap "$password" \
        -p "$caller_port" "${media_options[@]}" -m 1 -t u1 -timeout 100 -nostdin \
        -trace_err -error_file "$test_dir/caller-$caller_port.errors" \
        > "$test_dir/caller-$caller_port.log" 2>&1 &
    caller_pid=$!
    pids+=("$caller_pid")
    for _ in {1..65}; do
        [[ ! -f "$test_dir/rejected-$caller_port" ]] && kill -0 "$caller_pid" 2>/dev/null || break
        [[ -f "$test_dir/answered-$caller_port" ]] && break
        sleep .2
    done
    if [[ ! -f "$test_dir/answered-$caller_port" ]]; then
        local status
        status=$(grep -Eo 'SIP/2\.0 [3-6][0-9]{2}' "$test_dir/caller-$caller_port.errors" 2>/dev/null | sort -u | paste -sd, - || true)
        printf 'The authorized test call from tenant %s did not answer%s.\n' "$site" "${status:+ ($status)}" >&2
        return 1
    fi
    if [[ "$end_from_caller" == true ]]; then
        wait "$caller_pid"
        return
    fi
    # The same destination number can be active in both tenants at once.
    for _ in {1..30}; do
        candidates=$(fs 'show channels as json' | jq -r '.rows[]? | select(.direction == "inbound") | .uuid')
        while IFS= read -r candidate; do
            [[ "$candidate" =~ ^[a-f0-9-]{36}$ ]] || continue
            [[ $(fs "uuid_getvar $candidate sip_call_id") == "$call_id" ]] || continue
            [[ $(fs "uuid_getvar $candidate domain_name") == "$domain" ]]
            observed='caller matched, gateway leg absent'
            gateway=$(fs "uuid_getvar $candidate signal_bond")
            if [[ "$gateway" =~ ^[a-f0-9-]{36}$ ]]; then
                caller=$candidate
                channels+=("$caller" "$gateway")
                return
            fi
        done <<< "$candidates"
        sleep .1
    done
    if ! kill -0 "$caller_pid" 2>/dev/null; then observed="$observed, SIPp exited"; fi
    printf 'Gateway freeze check failed during channel correlation for tenant %s (%s).\n' "$site" "$observed" >&2
    return 1
}

finish_call() {
    [[ $(fs "uuid_kill $1 NORMAL_CLEARING") == +OK* ]]
    wait "$2"
}

start_gateway 5610 9712 2
selected_gateway_pid=$gateway_pid
start_gateway 5612 9724 1
alternate_gateway_pid=$gateway_pid
start_gateway 5614 9704 1
other_gateway_pid=$gateway_pid
fixture setup
echo 'Gateway freeze fixture prepared and verified initial routing.'
stage=baseline
start_call a 5841 5622 9708
verify_media "$caller" "$gateway" 'Selected gateway before the freeze'
finish_call "$caller" "$caller_pid"
start_call b 5841 5620 9700
other_caller=$caller other_gateway=$gateway other_caller_pid=$caller_pid
verify_media "$other_caller" "$other_gateway" 'Other tenant before the freeze'

stage=freeze
fixture freeze
sed 's/response="603"/response="503"/' scripts/qa-blacklist-uac.xml > "$test_dir/frozen.xml"
media_arguments 9716
"${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$test_dir/frozen.xml" -i "$client_ip" -mi "$client_ip" -bind_local \
    -key caller 1001 -key domain ci-tenant-a.pbx.test -s 5841 -au 1001 -ap "$CI_SIP_PASS_A" \
    -p 5624 "${media_options[@]}" -m 1 -t u1 -timeout 12 -nostdin > "$test_dir/frozen.log" 2>&1
echo 'The frozen destination received SIP 503.'
start_call a 5842 5626 9720 true
wait "$alternate_gateway_pid"
echo 'Alternate gateway during the freeze completed an answered SIP dialog.'
verify_media "$other_caller" "$other_gateway" 'Same other-tenant bridge during the freeze'

stage=lift
fixture lift
verify_media "$other_caller" "$other_gateway" 'Same other-tenant bridge after the authorized lift'
finish_call "$other_caller" "$other_caller_pid"
wait "$other_gateway_pid"
start_call a 5841 5628 9728
verify_media "$caller" "$gateway" 'Selected gateway after the authorized lift'
finish_call "$caller" "$caller_pid"
wait "$selected_gateway_pid"
echo 'Gateway freeze and MFA-authorized lift matched saved policy and loaded routing in both tenants.'

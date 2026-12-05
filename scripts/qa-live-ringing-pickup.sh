#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

group() {
    run_app_fixture scripts/qa-live-ring-group.php "$@"
}

mode=${1:-group}
case "$mode" in
    group) destination=5290; claim='*25290'; second_retriever=1002 ;;
    direct) destination=1002; claim='*31002'; second_retriever=5299 ;;
    *) printf '%s\n' 'Use the group or direct pickup scenario.' >&2; exit 2 ;;
esac
source_state=()
foreign_state=()

cleanup() {
    cleanup_calls
    if [[ "$mode" == group ]]; then
        group delete >/dev/null || true
    else
        if (( ${#source_state[@]} == 2 )); then
            group direct-restore ci-tenant-a "${source_state[@]}" >/dev/null || true
        fi
        if (( ${#foreign_state[@]} == 2 )); then
            group direct-restore ci-tenant-b "${foreign_state[@]}" >/dev/null || true
        fi
    fi
    group pickup-nonmember-delete >/dev/null || true
}
trap cleanup EXIT
trap 'echo "Ringing pickup lab failed at line $LINENO" >&2; grep -hE "aborting call|Aborting call" "$test_dir"/pick-*.errors >&2 || true' ERR

pickup() {
    local tenant=$1 number=$2 port=$3 media_port=$4 secret=$CI_SIP_PASS_A
    local -a media_options=(-mp "$media_port")
    if [[ "$tenant" == b ]]; then secret=$CI_SIP_PASS_B; fi
    secret=${5:-$secret}
    if [[ "$sipp_help" == *-min_rtp_port* ]]; then
        media_options=(-min_rtp_port "$media_port" -max_rtp_port "$((media_port+3))")
    fi
    local scenario="$test_dir/pick-$port.xml"
    sed -e "s|__TONE__|$test_dir/660.ulaw|" \
        -e "s|__ANSWERED__|$test_dir/answered-$port|" \
        -e "s|__REJECTED__|$test_dir/rejected-$port|" \
        scripts/qa-ringing-pickup-uac.xml > "$scenario"
    "${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$scenario" -i "$client_ip" -mi "$client_ip" -bind_local \
        -key caller "$number" -key domain "ci-tenant-$tenant.pbx.test" -s "$claim" \
        -au "$number" -ap "$secret" -p "$port" "${media_options[@]}" -m 1 -t u1 -timeout 17 -nostdin \
        -trace_err -error_file "$test_dir/pick-$port.errors" \
        >"$test_dir/pick-$port.log" 2>&1 &
    pids+=("$!")
}

reset_direct_contacts() {
    if [[ "$mode" == direct ]]; then
        fs 'sofia profile internal flush_inbound_reg 1001@ci-tenant-a.pbx.test' >/dev/null
        fs 'sofia profile internal flush_inbound_reg 1002@ci-tenant-a.pbx.test' >/dev/null
    fi
}

wait_for_ring() {
    local port=$1 ringing
    for _ in {1..30}; do
        ringing=$(fs 'show channels as json' | jq -r --arg host "$client_ip:$port" '
            .rows[]? | select(.callstate == "RINGING" and (.name | endswith($host))) | .uuid')
        if [[ "$ringing" =~ ^[0-9a-f-]{36}$ ]]; then
            printf '%s\n' "$ringing"
            return
        fi
        sleep .1
    done
    return 1
}

if [[ "$mode" == group ]]; then
    group pickup
else
    state=$(group direct-setup ci-tenant-a)
    read -r -a source_state <<< "$state"
    state=$(group direct-setup ci-tenant-b)
    read -r -a foreign_state <<< "$state"
    (( ${#source_state[@]} == 2 && ${#foreign_state[@]} == 2 ))
fi
nonmember_secret=$(openssl rand -hex 16)
group pickup-nonmember-create "$nonmember_secret"
reset_direct_contacts
endpoint a 1001 5230 6700 440
caller_pid=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5231 6704 550 scripts/qa-ring-cancel-endpoint.xml
callee_pid=${pids[-1]}
[[ "$(fs "uuid_transfer $caller $destination XML ci-tenant-a.pbx.test")" == +OK ]]
wait_var "$caller" current_application bridge
ringing=$(wait_for_ring 5231)
channels+=("$ringing")

pickup b 1001 5232 6708
foreign_pid=${pids[-1]}
wait "$foreign_pid"
[[ -f "$test_dir/rejected-5232" ]]

if [[ "$mode" == group ]]; then
    pickup a 5299 5236 6724 "$nonmember_secret"
    wait "${pids[-1]}"
    [[ -f "$test_dir/rejected-5236" ]]
fi

pickup a 1001 5233 6712
first_pid=${pids[-1]}
if [[ "$mode" == group ]]; then
    pickup a "$second_retriever" 5234 6716
else
    pickup a "$second_retriever" 5234 6716 "$nonmember_secret"
fi
second_pid=${pids[-1]}
for _ in {1..45}; do
    if [[ -f "$test_dir/answered-5233" && -f "$test_dir/rejected-5234" ||
          -f "$test_dir/answered-5234" && -f "$test_dir/rejected-5233" ]]; then break; fi
    sleep .1
done
if [[ -f "$test_dir/answered-5233" ]]; then
    [[ ! -f "$test_dir/answered-5234" && -f "$test_dir/rejected-5234" ]]
else
    [[ -f "$test_dir/answered-5234" && -f "$test_dir/rejected-5233" ]]
fi
wait "$callee_pid"
retriever=$(fs "uuid_getvar $caller signal_bond")
[[ "$retriever" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$retriever")
verify_media "$caller" "$retriever" 'Ringing pickup'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$first_pid"
wait "$second_pid"
wait "$caller_pid"

pickup a 1001 5235 6720
wait "${pids[-1]}"
[[ -f "$test_dir/rejected-5235" ]]
printf '%s\n' "Exactly one $mode pickup claimant won. SIPp confirmed cancellation, bidirectional media and rejection of foreign and stale requests."

reset_direct_contacts
endpoint a 1001 5237 6728 440
caller_pid=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5238 6732 550 scripts/qa-ring-cancel-endpoint.xml
callee_pid=${pids[-1]}
[[ "$(fs "uuid_transfer $caller $destination XML ci-tenant-a.pbx.test")" == +OK ]]
ringing=$(wait_for_ring 5238)
channels+=("$ringing")
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_pid"
wait "$callee_pid"
for _ in {1..30}; do
    if [[ "$(fs "uuid_exists $caller")" == false && "$(fs "uuid_exists $ringing")" == false ]]; then break; fi
    sleep .1
done
[[ "$(fs "uuid_exists $caller")" == false ]]
[[ "$(fs "uuid_exists $ringing")" == false ]]
pickup a 1001 5239 6736
wait "${pids[-1]}"
[[ -f "$test_dir/rejected-5239" ]]
echo 'Hanging up an unclaimed call cancelled the ringing SIP dialog, removed both observed legs, and rejected a subsequent claim.'

reset_direct_contacts
endpoint a 1001 5240 6740 440
caller_pid=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5241 6744 550 scripts/qa-ring-answer-endpoint.xml
callee_pid=${pids[-1]}
[[ "$(fs "uuid_transfer $caller $destination XML ci-tenant-a.pbx.test")" == +OK ]]
ringing=$(wait_for_ring 5241)
channels+=("$ringing")
wait_var "$ringing" endpoint_disposition ANSWER
wait_var "$caller" signal_bond "$ringing"
wait_var "$ringing" signal_bond "$caller"
pickup a 1001 5242 6748
wait "${pids[-1]}"
[[ -f "$test_dir/rejected-5242" ]]
wait_var "$caller" signal_bond "$ringing"
verify_media "$caller" "$ringing" 'Original member answered before pickup'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_pid"
wait "$callee_pid"

if [[ "$mode" == group ]]; then group pickup-single; fi
reset_direct_contacts
endpoint a 1001 5243 6752 440
caller_pid=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5244 6756 550 scripts/qa-ring-cancel-endpoint.xml
callee_pid=${pids[-1]}
[[ "$(fs "uuid_transfer $caller $destination XML ci-tenant-a.pbx.test")" == +OK ]]
ringing=$(wait_for_ring 5244)
channels+=("$ringing")
for _ in {1..142}; do
    [[ "$(fs "uuid_exists $caller")" == false ]] && break
    sleep .1
done
[[ "$(fs "uuid_exists $caller")" == false ]]
wait "$callee_pid"
wait "$caller_pid"
[[ "$(fs "uuid_exists $ringing")" == false ]]
pickup a 1002 5245 6760
wait "${pids[-1]}"
[[ -f "$test_dir/rejected-5245" ]]
echo 'A timed-out call cancelled the ringing SIP dialog, removed both observed legs, and rejected a subsequent claim.'

if [[ "$mode" == direct ]]; then
    reset_direct_contacts
    endpoint a 1001 5246 6764 440
    caller=$(originate a 1001); channels+=("$caller")
    endpoint a 1002 5247 6768 550 scripts/qa-ring-cancel-endpoint.xml
    [[ "$(fs "uuid_transfer $caller $destination XML ci-tenant-a.pbx.test")" == +OK ]]
    ringing=$(wait_for_ring 5247); channels+=("$ringing")
    if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
        docker restart "$QA_SIP_FS_CONTAINER" >/dev/null
    else
        "${compose[@]}" restart freeswitch >/dev/null
    fi
    recovered=false
    for _ in {1..50}; do
        if fs 'status' 2>/dev/null | grep -Eq 'ready|Running'; then recovered=true; break; fi
        sleep .2
    done
    "$recovered"
    [[ "$(fs "uuid_exists $caller")" == false && "$(fs "uuid_exists $ringing")" == false ]]
    pickup a 5299 5248 6772 "$nonmember_secret"
    wait "${pids[-1]}"
    [[ -f "$test_dir/rejected-5248" ]]
    echo 'FreeSWITCH restart removed the interrupted directed-pickup call and rejected the stale claim.'

    reset_direct_contacts
    endpoint a 1001 5249 6776 440
    caller_pid=${pids[-1]}
    caller=$(originate a 1001); channels+=("$caller")
    endpoint a 1002 5250 6780 550 scripts/qa-ring-cancel-endpoint.xml
    callee_pid=${pids[-1]}
    [[ "$(fs "uuid_transfer $caller $destination XML ci-tenant-a.pbx.test")" == +OK ]]
    ringing=$(wait_for_ring 5250); channels+=("$ringing")
    pickup a 5299 5251 6784 "$nonmember_secret"
    claim_pid=${pids[-1]}
    for _ in {1..40}; do
        if [[ -f "$test_dir/answered-5251" ]]; then break; fi
        sleep .1
    done
    [[ -f "$test_dir/answered-5251" && ! -f "$test_dir/rejected-5251" ]]
    wait "$callee_pid"
    retriever=$(fs "uuid_getvar $caller signal_bond")
    [[ "$retriever" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$retriever")
    verify_media "$caller" "$retriever" 'Directed pickup after restart'
    [[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
    wait "$claim_pid"
    wait "$caller_pid"
fi

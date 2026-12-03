#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

consult() { run_app_fixture scripts/qa-live-consultation.php "$@"; }

cleanup() {
    cleanup_calls
    consult cleanup a >/dev/null 2>&1 || true
    consult cleanup b >/dev/null 2>&1 || true
    consult cleanup agent >/dev/null 2>&1 || true
}
trap cleanup EXIT
phase=setup
trap 'printf "Consultation check failed during %s at line %s.\n" "$phase" "$LINENO" >&2' ERR

consult setup a "$CI_SIP_PASS_A"
consult setup b
consult setup agent

wait_state() {
    local id=$1 expected=$2 state
    for _ in {1..30}; do
        state=$(consult status a "$id")
        if [[ $state == "$expected" ]]; then return; fi
        sleep 1
    done
    printf 'Expected %s; last consultation state was %s.\n' "$expected" "$state" >&2
    return 1
}

port=5390
media=9300
for mode in complete cancel busy; do
    phase="$mode-bridge"
    scenario=scripts/qa-parking-endpoint.xml
    case "$mode" in
        cancel) scenario=scripts/qa-ring-cancel-endpoint.xml ;;
        busy) scenario=scripts/qa-ring-reject-endpoint.xml ;;
    esac
    first_pid=${#pids[@]}
    endpoint a 1001 "$port" "$media" 440
    endpoint a 1002 "$((port + 1))" "$((media + 4))" 550
    endpoint a 5295 "$((port + 2))" "$((media + 8))" 660 "$scenario"
    caller=$(originate a 1001); channels+=("$caller")
    operator=$(originate a 1002); channels+=("$operator")
    [[ $(fs "uuid_bridge $caller $operator") == +OK* ]]
    wait_var "$caller" signal_bond "$operator"
    wait_var "$operator" signal_bond "$caller"
    verify_media "$caller" "$operator" "$mode original bridge"

    if [[ "$mode" == complete ]]; then
        phase=authorization
        consult start agent "$operator" 403
        consult start a "$operator" 403 read
        consult start a "$operator" 403 wildcard
        wait_var "$caller" signal_bond "$operator"
        wait_var "$operator" signal_bond "$caller"
        verify_media "$caller" "$operator" 'Original bridge after denied consultation starts'
    fi

    phase="$mode-consultation"
    id=$(consult start a "$operator")
    [[ $id =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$id")
    case "$mode" in
        complete)
            wait_state "$id" consulting
            consult status b "$id" 404
            consult complete b "$id" 404
            consult complete agent "$id" 403
            consult complete a "$id" 403 read
            consult complete a "$id" 403 wildcard
            consult start a "$operator" 409
            verify_media "$operator" "$id" 'Operator and consultation destination'
            consult complete a "$id" >/dev/null
            wait_state "$id" completed
            consult complete a "$id" >/dev/null
            wait_var "$caller" signal_bond "$id"
            wait_var "$id" signal_bond "$caller"
            [[ $(fs "uuid_exists $operator") == false ]]
            verify_media "$caller" "$id" 'Caller and destination after operator completes'
            ;;
        cancel)
            wait_state "$id" ringing
            consult complete a "$id" 409
            consult cancel a "$id" >/dev/null
            wait_state "$id" restored
            consult cancel a "$id" >/dev/null
            ;;
        busy)
            wait "${pids[first_pid+2]}"
            wait_state "$id" restored
            ;;
    esac
    if [[ "$mode" != complete ]]; then
        wait_var "$caller" signal_bond "$operator"
        wait_var "$operator" signal_bond "$caller"
        [[ $(fs "uuid_exists $id") == false ]]
        verify_media "$caller" "$operator" "Original bridge after $mode"
    fi
    phase="$mode-teardown"
    [[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK ]]
    for leg in "$operator" "$id"; do
        if [[ $(fs "uuid_exists $leg") == true ]]; then
            [[ $(fs "uuid_kill $leg NORMAL_CLEARING") == +OK ]]
        fi
    done
    wait "${pids[@]:first_pid:3}"
    port=$((port + 3))
    media=$((media + 12))
done
echo 'Consultation API denied another tenant, an unprivileged tenant role and bearers without the explicit ability. Media continued after the denied requests.'
echo 'Consultation API completed the transfer, cancelled a ringing destination and restored the original media after SIP 486.'

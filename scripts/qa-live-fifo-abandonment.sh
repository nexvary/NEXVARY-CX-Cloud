#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

queue() {
    run_app_fixture scripts/qa-live-queue.php "$1" "ci-tenant-$2"
}

cleanup() {
    cleanup_calls
    queue delete a >/dev/null || true
    queue delete b >/dev/null || true
}
trap cleanup EXIT
trap 'echo "FIFO abandonment lab failed at line $LINENO" >&2' ERR

fifo_waiters() {
    local result
    result=$(fs "fifo count $1")
    if [[ "$result" == none ]]; then
        printf '0\n'
    else
        cut -d: -f3 <<<"$result"
    fi
}

wait_fifo() {
    for _ in {1..30}; do
        if [[ "$(fifo_waiters "$1")" == "$2" ]]; then return 0; fi
        sleep .15
    done
    return 1
}

queue_a=$(queue enable a)
queue_b=$(queue enable b)
endpoint a 1001 5182 6544 440 scripts/qa-fifo-abandon-endpoint.xml
abandon_endpoint=${pids[-1]}
endpoint b 1001 5185 6556 550
endpoint b 1002 5186 6560 660
caller_b=$(originate b 1001); channels+=("$caller_b")
agent_b=$(originate b 1002); channels+=("$agent_b")
[[ "$(fs "uuid_transfer $caller_b 3290 XML ci-tenant-b.pbx.test")" == +OK ]]
wait_fifo "$queue_b" 1
[[ "$(fs "uuid_transfer $agent_b 'fifo:$queue_b out nowait' inline")" == +OK ]]
wait_fifo "$queue_b" 0
wait_var "$caller_b" signal_bond "$agent_b"
abandoned=$(originate a 1001); channels+=("$abandoned")
[[ "$(fs "uuid_transfer $abandoned 3290 XML ci-tenant-a.pbx.test")" == +OK ]]
wait_fifo "$queue_a" 1
wait "$abandon_endpoint"
wait_fifo "$queue_a" 0
[[ "$(fs "uuid_exists $abandoned")" == false ]]
[[ "$(fs "uuid_getvar $caller_b signal_bond")" == "$agent_b" ]]
verify_media "$caller_b" "$agent_b" 'Second tenant bridge after caller abandonment'
echo 'A SIP BYE removed the waiting caller before timeout and preserved the other tenant bridge.'

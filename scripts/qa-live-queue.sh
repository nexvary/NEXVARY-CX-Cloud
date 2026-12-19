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
trap 'echo "Queue lab failed at line $LINENO" >&2' ERR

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
endpoint a 1001 5103 6200 440
endpoint b 1001 5104 6204 550
endpoint b 1002 5105 6208 660
caller_a=$(originate a 1001); channels+=("$caller_a")
caller_b=$(originate b 1001); channels+=("$caller_b")
agent_b=$(originate b 1002); channels+=("$agent_b")
[[ "$(fs "uuid_transfer $caller_a 3290 XML ci-tenant-a.pbx.test")" == +OK ]]
[[ "$(fs "uuid_transfer $caller_b 3290 XML ci-tenant-b.pbx.test")" == +OK ]]
wait_fifo "$queue_a" 1
wait_fifo "$queue_b" 1
echo 'Each tenant entered its own FIFO at the same destination.'

start=$SECONDS
[[ "$(fs "uuid_transfer $agent_b 'fifo:$queue_b out nowait' inline")" == +OK ]]
wait_fifo "$queue_b" 0
wait_var "$caller_b" signal_bond "$agent_b"
verify_media "$caller_b" "$agent_b" 'FIFO agent bridge'
[[ "$(fifo_waiters "$queue_a")" == 1 ]]
while [[ "$(fs "uuid_exists $caller_a")" == true && $((SECONDS-start)) -lt 38 ]]; do sleep 1; done
[[ $((SECONDS-start)) -ge 25 ]]
[[ "$(fs "uuid_exists $caller_a")" == false ]]
wait_fifo "$queue_a" 0
echo 'Unanswered queue call expired and left its FIFO while the other tenant remained bridged.'

queue disable a >/dev/null
endpoint a 1001 5106 6212 770
disabled=$(originate a 1001); channels+=("$disabled")
[[ "$(fs "uuid_transfer $disabled 3290 XML ci-tenant-a.pbx.test")" == +OK ]]
sleep 1
[[ "$(fifo_waiters "$queue_a")" == 0 ]]
[[ "$(fs "uuid_exists $disabled")" == false ]]
[[ "$(fs "uuid_getvar $caller_b signal_bond")" == "$agent_b" ]]
echo 'Disabled dialplan left the other tenant call connected.'

queue_a=$(queue overflow a)
endpoint a 1001 5150 6420 440
overflow_caller_endpoint=${pids[-1]}
endpoint a 1002 5151 6424 660
overflow_answer_endpoint=${pids[-1]}
caller_a=$(originate a 1001); channels+=("$caller_a")
start=$SECONDS
[[ "$(fs "uuid_transfer $caller_a 3290 XML ci-tenant-a.pbx.test")" == +OK ]]
wait_fifo "$queue_a" 1
peer=''
while [[ $((SECONDS-start)) -lt 38 ]]; do
    peer=$(fs "uuid_getvar $caller_a signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .3
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ $((SECONDS-start)) -ge 25 ]]
wait_fifo "$queue_a" 0
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1002 ]]
verify_media "$caller_a" "$peer" 'FIFO overflow to tenant extension'
[[ "$(fs "uuid_kill $caller_a NORMAL_CLEARING")" == +OK ]]
wait "$overflow_caller_endpoint"
wait "$overflow_answer_endpoint"
echo 'Timeout removed the waiter and connected the configured tenant extension.'

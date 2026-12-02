#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

fixture() {
    run_app_fixture scripts/qa-live-managed-queue.php "$@" >"$test_dir/managed-receipt" 2>"$test_dir/managed-app.log"
}

cleanup() {
    cleanup_calls
    run_app_fixture scripts/qa-live-managed-queue.php cleanup >/dev/null 2>&1 || true
}
trap cleanup EXIT
trap 'echo "Managed queue lab failed at line $LINENO" >&2' ERR

wait_members() {
    local count=$1
    for _ in {1..45}; do
        if [[ "$(fs "callcenter_config queue count members $queue")" == "$count" ]]; then return; fi
        sleep .1
    done
    return 1
}

call_queue() {
    endpoint a 1001 "$1" "$2" 440
    caller_pid=${pids[-1]}
    caller=$(originate a 1001)
    channels+=("$caller")
    [[ "$(fs "uuid_transfer $caller 3291 XML ci-tenant-a.pbx.test")" == +OK ]]
}

expect_agent() {
    local number=$1 peer
    for _ in {1..65}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        if [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]; then
            [[ "$(fs "uuid_getvar $peer dialed_user")" == "$number" ]]
            channels+=("$peer")
            verify_media "$caller" "$peer" 'Managed agent offer'
            return
        fi
        sleep .2
    done
    return 1
}

fixture setup "$CI_SIP_PASS_A"
queue=$(<"$test_dir/managed-receipt")
[[ "$queue" =~ ^nexvary-q-[0-9a-f-]{36}@ci-tenant-a[.]pbx[.]test$ ]]
endpoint a 1002 5270 6850 550
primary_pid=${pids[-1]}
endpoint a 5298 5271 6854 660
alternate_pid=${pids[-1]}

call_queue 5272 6858
wait_members 1
[[ ! "$(fs "uuid_getvar $caller signal_bond")" =~ ^[0-9a-f-]{36}$ ]]
fixture presence 1 login
expect_agent 5298
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_pid"
wait "$alternate_pid"
fixture presence 1 logout
fixture presence 0 login

call_queue 5273 6862
expect_agent 1002
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_pid"
wait "$primary_pid"
fixture presence 0 logout

call_queue 5274 6866
wait_members 1
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_pid"
wait_members 0
echo 'Two managed agents received calls only when signed in. An abandoned caller left the queue.'

fixture presence 0 login
if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
    docker restart "$QA_SIP_FS_CONTAINER" >/dev/null
else
    "${compose[@]}" restart freeswitch >/dev/null
fi
for _ in {1..60}; do
    if [[ "$(fs "callcenter_config queue count members $queue" 2>/dev/null || true)" == 0 ]]; then break; fi
    sleep .2
done
wait_members 0
endpoint a 1002 5275 6870 550
primary_pid=${pids[-1]}
call_queue 5276 6874
expect_agent 1002
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_pid"
wait "$primary_pid"
echo 'Managed queue configuration and agent availability came back after FreeSWITCH restart.'

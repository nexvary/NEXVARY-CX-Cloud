#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

transfer() {
    run_app_fixture scripts/qa-live-transfer.php "$@"
}

trap cleanup_calls EXIT
trap 'echo "Transfer lab failed at line $LINENO" >&2' ERR

endpoint a 1001 5131 6360 440
endpoint a 1002 5132 6364 550
endpoint b 1001 5133 6368 770
caller=$(originate a 1001); channels+=("$caller")
consult=$(originate a 1002); channels+=("$consult")
foreign=$(originate b 1001); channels+=("$foreign")
[[ "$(transfer attended "$caller" "$foreign")" == false ]]
[[ "$(fs "uuid_getvar $caller signal_bond")" == '_undef_' ]]
[[ "$(fs "uuid_exists $foreign")" == true ]]
transfer lock "$caller" "$consult" > "$test_dir/transfer-lock.log" &
lock_pid=$!
pids+=("$lock_pid")
for _ in {1..30}; do
    grep -qx ready "$test_dir/transfer-lock.log" && break
    sleep .1
done
grep -qx ready "$test_dir/transfer-lock.log"
[[ "$(transfer attended "$caller" "$consult")" == false ]]
[[ "$(transfer blind "$caller" 1002)" == false ]]
[[ "$(fs "uuid_getvar $caller signal_bond")" == '_undef_' ]]
[[ "$(fs "uuid_exists $consult")" == true ]]
wait "$lock_pid"
echo 'A separate worker held the same tenant lock. Both competing transfers were denied without altering the calls.'
[[ "$(transfer attended "$caller" "$consult")" == true ]]
wait_var "$caller" signal_bond "$consult"
verify_media "$caller" "$consult" 'Attended transfer'

endpoint a 1002 5136 6380 550 scripts/qa-ring-cancel-endpoint.xml
ringing=$(cat /proc/sys/kernel/random/uuid)
channels+=("$ringing")
domain=ci-tenant-a.pbx.test
[[ "$(fs "bgapi originate {origination_uuid=$ringing,originate_timeout=10,domain_name=$domain}user/1002@$domain &park()")" == +OK* ]]
call_state=
for _ in {1..30}; do
    call_state=$(fs "uuid_dump $ringing" | awk -F ': ' '$1 == "Channel-Call-State" { print $2 }')
    [[ "$call_state" == RINGING ]] && break
    sleep .1
done
[[ "$call_state" == RINGING ]]
[[ "$(transfer attended "$caller" "$ringing")" == false ]]
wait_var "$caller" signal_bond "$consult"
wait_var "$consult" signal_bond "$caller"
verify_media "$caller" "$consult" 'Original bridge after rejected ringing consultation'
[[ "$(fs "uuid_kill $ringing NORMAL_CLEARING")" == +OK ]]

[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
if [[ "$(fs "uuid_exists $consult")" == true ]]; then
    fs "uuid_kill $consult NORMAL_CLEARING" >/dev/null
fi

endpoint a 1001 5134 6372 440
endpoint a 1002 5135 6376 660
caller=$(originate a 1001); channels+=("$caller")
[[ "$(transfer blind "$caller" 1002)" == true ]]
peer=''
for _ in {1..35}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1002 ]]
verify_media "$caller" "$peer" 'Blind transfer'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
[[ "$(fs "uuid_kill $foreign NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Blind and attended transfer bridged the expected endpoints. Foreign attended transfer was denied.'

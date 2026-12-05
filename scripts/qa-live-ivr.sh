#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

menu() {
    run_app_fixture scripts/qa-live-ivr.php "$1"
}

cleanup() {
    cleanup_calls
    menu delete >/dev/null || true
}
trap cleanup EXIT
trap 'echo "IVR lab failed at line $LINENO" >&2' ERR

wait_unbridged_disconnect() {
    for _ in {1..55}; do
        if [[ "$(fs "uuid_exists $1")" == false ]]; then return 0; fi
        if [[ "$(fs "uuid_getvar $1 signal_bond")" =~ ^[0-9a-f-]{36}$ ]]; then return 1; fi
        sleep .2
    done
    return 1
}

menu_id=$(menu enable)
domain=ci-tenant-a.pbx.test
sed 's/__DIGIT__/1/' scripts/qa-ivr-endpoint.xml >"$test_dir/ivr-correct.xml"
sed 's/__DIGIT__/9/' scripts/qa-ivr-endpoint.xml >"$test_dir/ivr-invalid.xml"

endpoint a 1001 5113 6300 440 "$test_dir/ivr-correct.xml"
endpoint a 1002 5114 6304 550
caller=$(originate a 1001); channels+=("$caller")
[[ "$(fs "uuid_transfer $caller $menu_id XML $domain")" == +OK ]]
wait_var "$caller" current_application ivr
peer=''
for _ in {1..50}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1002 ]]
verify_media "$caller" "$peer" 'DTMF-routed IVR call'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
echo 'SIPp sent SIP INFO digit 1. The selected extension in the tenant answered.'

endpoint a 1001 5115 6308 440 "$test_dir/ivr-invalid.xml"
invalid=$(originate a 1001); channels+=("$invalid")
[[ "$(fs "uuid_transfer $invalid $menu_id XML $domain")" == +OK ]]
wait_var "$invalid" current_application ivr
wait_unbridged_disconnect "$invalid"
echo 'The unconfigured digit reached the IVR and did not bridge a call.'

endpoint a 1001 5116 6312 440
silent=$(originate a 1001); channels+=("$silent")
[[ "$(fs "uuid_transfer $silent $menu_id XML $domain")" == +OK ]]
wait_var "$silent" current_application ivr
wait_unbridged_disconnect "$silent"
echo 'The IVR disconnected after its prompt timeouts.'

endpoint b 1001 5117 6316 770
foreign=$(originate b 1001); channels+=("$foreign")
[[ "$(fs "uuid_transfer $foreign $menu_id XML $domain")" == +OK ]]
wait_unbridged_disconnect "$foreign"

menu disable >/dev/null
endpoint a 1001 5118 6320 440
disabled=$(originate a 1001); channels+=("$disabled")
[[ "$(fs "uuid_transfer $disabled $menu_id XML $domain")" == +OK ]]
wait_unbridged_disconnect "$disabled"
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Foreign tenant access and disabled menu entry were rejected. SIP dialogs closed cleanly.'

menu_id=$(menu nested)
endpoint a 1001 5144 6412 440 scripts/qa-ivr-nested-endpoint.xml
nested_caller_endpoint=${pids[-1]}
endpoint a 1002 5145 6416 550
nested_answer_endpoint=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
[[ "$(fs "uuid_transfer $caller $menu_id XML $domain")" == +OK ]]
wait_var "$caller" current_application ivr
for _ in {1..55}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1002 ]]
verify_media "$caller" "$peer" 'Two-menu IVR call'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$nested_caller_endpoint"
wait "$nested_answer_endpoint"
echo 'SIP INFO digit 1 opened the submenu, and digit 2 reached the selected extension.'

menu_id=$(menu enable)
python3 scripts/qa-rtp-telephone-event.py "$test_dir/rtp-1.pcap" 1
python3 scripts/qa-rtp-telephone-event.py "$test_dir/rtp-9.pcap" 9
sed "s|__CAPTURE__|$test_dir/rtp-1.pcap|" scripts/qa-ivr-rtp-endpoint.xml >"$test_dir/ivr-rtp-correct.xml"
sed "s|__CAPTURE__|$test_dir/rtp-9.pcap|" scripts/qa-ivr-rtp-endpoint.xml >"$test_dir/ivr-rtp-invalid.xml"
endpoint a 1001 5170 6500 440 "$test_dir/ivr-rtp-correct.xml"
rtp_caller_endpoint=${pids[-1]}
endpoint a 1002 5171 6504 550
rtp_answer_endpoint=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
wait_var "$caller" rtp_2833_recv_payload 101
[[ "$(fs "uuid_transfer $caller $menu_id XML $domain")" == +OK ]]
wait_var "$caller" current_application ivr
for _ in {1..50}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1002 ]]
verify_media "$caller" "$peer" 'RTP telephone event routed IVR call'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$rtp_caller_endpoint"
wait "$rtp_answer_endpoint"

endpoint a 1001 5172 6508 440 "$test_dir/ivr-rtp-invalid.xml"
rtp_invalid_endpoint=${pids[-1]}
invalid=$(originate a 1001); channels+=("$invalid")
wait_var "$invalid" rtp_2833_recv_payload 101
[[ "$(fs "uuid_transfer $invalid $menu_id XML $domain")" == +OK ]]
wait_var "$invalid" current_application ivr
wait_unbridged_disconnect "$invalid"
wait "$rtp_invalid_endpoint"
echo 'RTP telephone-event payload 101 routed digit 1. The digit 9 scenario disconnected without a bridge.'

mapfile -t contact_center < <(menu contact-center)
[[ "${#contact_center[@]}" == 2 ]]
menu_id=${contact_center[0]}
fifo=${contact_center[1]}
sed 's/__DIGIT__/2/' scripts/qa-ivr-endpoint.xml >"$test_dir/ivr-queue.xml"

endpoint a 1001 5270 6840 440 "$test_dir/ivr-correct.xml"
caller_endpoint=${pids[-1]}
endpoint a 1002 5271 6844 550
destination_endpoint=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
[[ "$(fs "uuid_transfer $caller $menu_id XML $domain")" == +OK ]]
peer=''
for _ in {1..50}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $caller ring_group_id")" =~ ^[0-9a-f-]{36}$ ]]
wait_var "$peer" dialed_user 1002
verify_media "$caller" "$peer" 'IVR digit 1 to ring group'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_endpoint"
wait "$destination_endpoint"

endpoint a 1001 5272 6848 440 "$test_dir/ivr-queue.xml"
caller_endpoint=${pids[-1]}
endpoint a 1002 5273 6852 660
destination_endpoint=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
agent=$(originate a 1002); channels+=("$agent")
[[ "$(fs "uuid_transfer $caller $menu_id XML $domain")" == +OK ]]
for _ in {1..50}; do
    waiters=$(fs "fifo count $fifo" | cut -d: -f3)
    [[ "$waiters" == 1 ]] && break
    sleep .15
done
[[ "$waiters" == 1 ]]
[[ "$(fs "uuid_transfer $agent 'fifo:$fifo out nowait' inline")" == +OK ]]
wait_var "$caller" signal_bond "$agent"
verify_media "$caller" "$agent" 'IVR digit 2 to FIFO and agent'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$caller_endpoint"
wait "$destination_endpoint"

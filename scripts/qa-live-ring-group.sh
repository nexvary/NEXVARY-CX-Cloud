#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

group() {
    run_app_fixture scripts/qa-live-ring-group.php "$1"
}

cleanup() {
    cleanup_calls
    group delete >/dev/null || true
}
trap cleanup EXIT
trap 'echo "Ring group lab failed at line $LINENO" >&2' ERR

group enable
endpoint a 1001 5123 6332 440
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5124 6336 550 scripts/qa-ring-reject-endpoint.xml
rejection_pid=${pids[-1]}
endpoint a 1001 5125 6340 660
before=$(date +%s%3N)
[[ "$(fs "uuid_transfer $caller 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
peer=''
for _ in {1..50}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    if [[ "$peer" =~ ^[0-9a-f-]{36}$ && "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]; then break; fi
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]
elapsed=$(( $(date +%s%3N) - before ))
((elapsed >= 1300))
wait "$rejection_pid"
printf 'The first priority answered busy before the next member connected (%d ms).\n' "$elapsed"
verify_media "$caller" "$peer" 'Ordered member bridge'

endpoint b 1001 5126 6344 770
foreign=$(originate b 1001); channels+=("$foreign")
[[ "$(fs "uuid_transfer $foreign 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
sleep 1
[[ "$(fs "uuid_exists $foreign")" == false ]]

group disable
endpoint a 1002 5127 6348 550
disabled=$(originate a 1002); channels+=("$disabled")
[[ "$(fs "uuid_transfer $disabled 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
sleep 1
[[ "$(fs "uuid_exists $disabled")" == false ]]
[[ "$(fs "uuid_getvar $caller signal_bond")" == "$peer" ]]
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Disabling the route preserved the connected call. Foreign tenant access was rejected.'

group simultaneous
endpoint a 1001 5141 6400 440
caller=$(originate a 1001); channels+=("$caller")
simultaneous_caller_endpoint=${pids[-1]}
endpoint a 1002 5142 6404 550 scripts/qa-ring-cancel-endpoint.xml
cancelled_endpoint=${pids[-1]}
# Delay the winner's 200 OK so the other branch enters ringing.
sed '/<recv request="INVITE"\/>/a\  <pause milliseconds="1200"/>' scripts/qa-parking-endpoint.xml >"$test_dir/delayed-winner.xml"
endpoint a 1001 5143 6408 660 "$test_dir/delayed-winner.xml"
winning_endpoint=${pids[-1]}
[[ "$(fs "uuid_transfer $caller 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
for _ in {1..35}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]
wait "$cancelled_endpoint"
verify_media "$caller" "$peer" 'Simultaneous winner bridge'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$winning_endpoint"
wait "$simultaneous_caller_endpoint"
echo 'SIPp observed CANCEL, 200, 487 and ACK on the losing ringing leg.'

for operation in enable extension-fallback; do
    group "$operation"
    if [[ "$operation" == enable ]]; then
        port=5175 media=6520
    else
        port=5178 media=6532
    fi
    endpoint a 1001 "$port" "$media" 440
    caller_endpoint=${pids[-1]}
    caller=$(originate a 1001); channels+=("$caller")
    endpoint a 1002 "$((port+1))" "$((media+4))" 550 scripts/qa-ring-cancel-endpoint.xml
    unanswered_endpoint=${pids[-1]}
    endpoint a 1001 "$((port+2))" "$((media+8))" 660
    answer_endpoint=${pids[-1]}
    before=$(date +%s%3N)
    [[ "$(fs "uuid_transfer $caller 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
    for _ in {1..100}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        if [[ "$peer" =~ ^[0-9a-f-]{36}$ && "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]; then break; fi
        sleep .15
    done
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$peer")
    [[ "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]
    elapsed=$(( $(date +%s%3N) - before ))
    ((elapsed >= 9000 && elapsed < 15000))
    wait "$unanswered_endpoint"
    if [[ "$operation" == enable ]]; then
        echo "The ordered group advanced after member timeout ($elapsed ms)."
    else
        echo "The extension fallback answered after member timeout ($elapsed ms)."
    fi
    verify_media "$caller" "$peer" 'No-answer progression bridge'
    [[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
    wait "$caller_endpoint"
    wait "$answer_endpoint"
done

group ivr-fallback
sed -e 's/__DIGIT__/1/' -e 's/milliseconds="1600"/milliseconds="13200"/' \
    scripts/qa-ivr-endpoint.xml > "$test_dir/ringing-fallback-ivr.xml"
endpoint a 1001 5197 6588 440 "$test_dir/ringing-fallback-ivr.xml"
ivr_caller_endpoint=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5198 6592 550 scripts/qa-ring-cancel-endpoint.xml
ivr_unanswered_endpoint=${pids[-1]}
endpoint a 1001 5199 6596 660
ivr_answer_endpoint=${pids[-1]}
[[ "$(fs "uuid_transfer $caller 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
for _ in {1..90}; do
    application=$(fs "uuid_getvar $caller current_application")
    [[ "$application" == ivr ]] && break
    sleep .15
done
[[ "$application" == ivr ]]
wait "$ivr_unanswered_endpoint"
for _ in {1..80}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    if [[ "$peer" =~ ^[0-9a-f-]{36}$ && "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]; then break; fi
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
[[ "$(fs "uuid_getvar $peer dialed_user")" == 1001 ]]
verify_media "$caller" "$peer" 'Ring group fallback via tenant IVR'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$ivr_caller_endpoint"
wait "$ivr_answer_endpoint"
echo 'The unanswered member was cancelled, and the fallback IVR forwarded digit 1 to its tenant extension.'

group voicemail-fallback
endpoint a 1001 5206 6620 440
voicemail_caller_endpoint=${pids[-1]}
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5207 6624 550 scripts/qa-ring-reject-endpoint.xml
voicemail_unanswered_endpoint=${pids[-1]}
sound_dir=$(fs "global_getvar sounds_dir")
[[ "$(fs "uuid_setvar $caller sound_prefix $sound_dir/en/us/callie")" == +OK* ]]
[[ "$(fs "uuid_setvar $caller sound_prefix_enforced true")" == +OK* ]]
[[ "$(fs "uuid_transfer $caller 5290 XML ci-tenant-a.pbx.test")" == +OK ]]
wait "$voicemail_unanswered_endpoint"
wait_var "$caller" current_application voicemail
wait_var "$caller" current_application_data 'default ci-tenant-a.pbx.test 1002'
packets_before=$(rtp "$caller")
sleep 5
packets_after=$(rtp "$caller")
read -r before_in before_out <<<"$packets_before"
read -r after_in after_out <<<"$packets_after"
((after_in > before_in && after_out > before_out))
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
wait "$voicemail_caller_endpoint"
echo 'The busy member led to the configured tenant mailbox with bidirectional RTP.'

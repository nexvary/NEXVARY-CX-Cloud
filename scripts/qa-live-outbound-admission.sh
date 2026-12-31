#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
source scripts/qa-live-outbound-admission.wait.sh
if [[ -z ${QA_SIP_FS_CONTAINER:-} ]]; then
    app=("${compose[@]}" exec -T -e APP_CONFIG_CACHE -e NEXVARY_OUTBOUND_ADMISSION_URL -e NEXVARY_OUTBOUND_ADMISSION_SECRET -e NEXVARY_CDR_SECRET app)
fi
run=$(openssl rand -hex 6)
fixture() { run_app_fixture scripts/qa-live-outbound-admission.php "$1" "$run" "${2:-}" "${3:-}"; }
gateways() { run_app_fixture scripts/qa-live-gateway-freeze.php "$1" "$run"; }
cleanup() {
    cleanup_calls
    fixture cleanup >/dev/null
    gateways cleanup >/dev/null
}
trap cleanup EXIT
stage=prepare
trap 'printf "Outbound admission failed during %s at line %s.\n" "$stage" "$LINENO" >&2' ERR

gateways setup
fixture "${1:-prepare}"
fixture approved

call() {
    local site=$1 number=$2 port=$3 media=$4 result=$5 domain="ci-tenant-$1.pbx.test" password=$CI_SIP_PASS_A
    local scenario="$test_dir/caller-$port.xml"
    [[ "$site" == a ]] || password=$CI_SIP_PASS_B
    if [[ "$result" == bridge ]]; then
        sed -e "s|__TONE__|$test_dir/660.ulaw|" -e "s|__ANSWERED__|$test_dir/answered-$port|" \
            -e "s|__REJECTED__|$test_dir/denied-$port|" -e 's/timeout="15000"/timeout="80000"/' \
            -e '/<recv response="404"/i\  <recv response="403" optional="true" response_txn="authenticated" next="rejected" />' \
            -e '/<recv response="\(404\|408\|480\)"/d' \
            scripts/qa-ringing-pickup-uac.xml > "$scenario"
    else
        sed -e "s/response=\"603\"/response=\"$result\"/" \
            -e '/<recv response="100" optional="true" response_txn="authenticated"/a\  <recv response="180" optional="true" response_txn="authenticated" />' \
            scripts/qa-blacklist-uac.xml > "$scenario"
    fi
    if [[ "$result" == failure ]]; then
        # Sofia maps several gateway replies to the same Q.850 cause.
        sed -i '/response="failure"/c\  <recv response="403" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="408" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="404" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="488" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="480" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="486" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="500" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="502" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="503" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="603" optional="true" response_txn="authenticated" next="failed"/>\n  <recv response="504" response_txn="authenticated"/>\n  <label id="failed"/>' "$scenario"
    fi
    if [[ ${6:-} == private ]]; then
        sed -i '/^Contact:/i Privacy: id\nX-Nexvary-Privacy: id' "$scenario"
    fi
    "${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$scenario" -i "$client_ip" -mi "$client_ip" -bind_local \
        -cid_str "nexvary-admission-$run-$port@fixture.test" -key caller 1001 -key domain "$domain" -s "$number" \
        -au 1001 -ap "$password" -p "$port" -min_rtp_port "$media" -max_rtp_port "$((media + 3))" \
        -m 1 -t u1 -timeout 90 -nostdin -trace_msg -message_file "$test_dir/caller-$port.messages" -trace_err -error_file "$test_dir/caller-$port.errors" >"$test_dir/caller-$port.log" 2>&1 &
    call_pid=$!
    pids+=("$call_pid")
    if [[ "$result" != bridge ]]; then
        if ! wait "$call_pid"; then
            echo "SIPp expected final response $result on local port $port; observed:" >&2
            awk '/^SIP\/2.0 [1-6][0-9][0-9] / {print $2, $3}' "$test_dir/caller-$port.messages" >&2 || true
            return 1
        fi
    fi
}

wait_for() {
    local attempt
    for attempt in {1..35}; do
        if "$@"; then return 0; fi
        sleep .2
    done
    return 1
}

find_caller() {
    local id channel
    local -a inbound_channels
    id="nexvary-admission-$run-$1@fixture.test"
    correlation='no matching inbound Call-ID'
    # Snapshot the UUIDs before calling Compose, which can consume stdin.
    mapfile -t inbound_channels < <(fs 'show channels as json' | jq -r '.rows[]? | select(.direction == "inbound") | .uuid')
    for channel in "${inbound_channels[@]}"; do
        [[ $(fs "uuid_getvar $channel sip_call_id") == "$id" ]] || continue
        correlation='inbound Call-ID matched, no active bridged leg'
        caller=$channel
        # bridge_uuid identifies the opposite leg of an established bridge.
        gateway=$(fs "uuid_getvar $caller bridge_uuid")
        [[ "$gateway" =~ ^[a-f0-9-]{36}$ ]] || return 1
        channels+=("$caller" "$gateway")
        return 0
    done
    return 1
}

race_decided() {
    [[ -f "$test_dir/answered-5670" && -f "$test_dir/denied-5672" ]] ||
    [[ -f "$test_dir/answered-5672" && -f "$test_dir/denied-5670" ]]
}

if [[ ${1:-} == prepare-bundle ]]; then
    stage=bundle
    peer 5610 9700 1 scripts/qa-live-outbound-admission.xml
    uas=${pids[-1]}
    call a 201000000000 5670 9716 bridge
    one=$call_pid
    call a 201000000000 5672 9720 bridge
    two=$call_pid
    wait_for race_decided
    winner=5670
    if [[ -f "$test_dir/answered-5672" ]]; then winner=5672; fi
    wait_for find_caller "$winner"
    fixture bundle-held "$caller"
    fixture spending-denials 1
    verify_media "$caller" "$gateway" 'Included minute and funded excess'
    wait "$one"
    wait "$two"
    finish_gateway_peer "$uas" 1
    wait_for fixture bundle-final 1 "$caller"
    exit
fi

if [[ ${1:-} == prepare-cutoff ]]; then
    stage=cutoff
    # Use a real 180 and delay the final answer by three seconds.
    awk '/<send retrans=/ && !sent {while ((getline x < "scripts/qa-ring-reject-endpoint.xml") > 0) {
        if (x ~ /<send>/) copying=1
        if (x ~ /<pause/) break
        if (copying) print x
    } print "  <pause milliseconds=\"3000\"/>"; sent=1} {print}' scripts/qa-live-outbound-admission.xml > "$test_dir/delayed.xml"
    peer 5610 9700 1 "$test_dir/delayed.xml"
    uas=${pids[-1]}
    sudo -n python3 scripts/qa-live-outbound-admission.clock.py >"$test_dir/clock" &
    clock=$!
    pids+=("$clock")
    wait_for test -s "$test_dir/clock"
    call a 201000000000 5670 9716 bridge
    one=$call_pid
    call a 201000000000 5672 9720 bridge
    two=$call_pid
    wait_for race_decided
    winner=5670
    if [[ -f "$test_dir/answered-5672" ]]; then winner=5672; fi
    wait_for find_caller "$winner"
    touch "$QA_CDR_CAPTURE_DIR/$caller.cdr.delay"
    fixture cutoff-held "$caller"
    fixture spending-denials 1
    verify_media "$caller" "$gateway" 'Cutoff race winner'
    wait "$one"
    wait "$two"
    wait "$clock"
    finish_gateway_peer "$uas" 1
    wait_for test -s "$QA_CDR_CAPTURE_DIR/$caller.cdr.xml"
    python3 scripts/qa-live-outbound-admission.clock.py "$test_dir/clock" "$QA_CDR_CAPTURE_DIR/$caller.cdr.xml"
    wait_for test -e "$QA_CDR_CAPTURE_DIR/$caller.cdr.delivered"
    wait_for fixture cutoff-final 1 "$caller"
    exit
fi

peer 5610 9700 2 scripts/qa-live-outbound-admission.xml
initial_peer=${pids[-1]}
peer 5612 9704 1 scripts/qa-ring-reject-endpoint.xml
peer 5614 9708 1 scripts/qa-parking-endpoint.xml
stage=destination
call a 5842 5668 9712 403
echo 'Outbound admission denied the blocked destination with SIP 403.'

stage=phone-preview
# Forward the ephemeral password by environment name only for login.
phone_fixture() {
    export CI_SIP_PASS_A
    if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
        app=(docker exec -i -e CI_SIP_PASS_A "$QA_SIP_APP_CONTAINER")
    else
        app=("${compose[@]}" exec -T -e APP_CONFIG_CACHE -e NEXVARY_OUTBOUND_ADMISSION_URL -e NEXVARY_OUTBOUND_ADMISSION_SECRET -e NEXVARY_CDR_SECRET -e CI_SIP_PASS_A app)
    fi
    fixture "$1"
}
review=$(phone_fixture preview)
[[ $review =~ ^([1-9][0-9]{6,14})[[:space:]]([a-f0-9-]{36})$ ]]
approved=${BASH_REMATCH[1]}
trunk=${BASH_REMATCH[2]}
verify_review() {
    [[ $(fs "uuid_getvar $1 nexvary_admitted_destination") == "$approved" ]]
    [[ $(fs "uuid_getvar $1 nexvary_gateway_id") == "$trunk" ]]
}
echo 'Two phone API previews matched the expected route, gateway and first-minute tariff.'

stage=simultaneous
call a "$approved" 5670 9716 bridge
first_pid=$call_pid
call a "$approved" 5672 9720 bridge
second_pid=$call_pid
wait_for race_decided
fixture budget
winner=5670
if [[ -f "$test_dir/answered-5672" ]]; then winner=5672; fi
wait_for find_caller "$winner"
selected=$caller selected_gateway=$gateway
verify_review "$selected"
verify_media "$selected" "$selected_gateway" 'Admitted caller after concurrent attempts'
fixture retry-same
echo 'A 0.60 GBP reservation blocked the concurrent second call at the 0.60 GBP cap; same-call retry preserved one hold.'
fixture spending-denials 1

stage=spending-and-isolation
call b 5841 5676 9728 bridge
other_pid=$call_pid
wait_for test -f "$test_dir/answered-5676"
if ! wait_for find_caller 5676; then
    printf '::error::Other tenant answered, but FreeSWITCH correlation failed (%s).\n' "$correlation"
    exit 1
fi
foreign=$caller foreign_gateway=$gateway
verify_media "$foreign" "$foreign_gateway" 'Other tenant while the first holds funds'
stage=cdr-interruption
if [[ -n ${QA_CDR_INTERRUPTION_DIR:-} ]]; then
    printf '%s' "$selected" >"$QA_CDR_INTERRUPTION_DIR/.uuid"
    mv "$QA_CDR_INTERRUPTION_DIR/.uuid" "$QA_CDR_INTERRUPTION_DIR/interrupted-uuid"
fi
[[ $(fs "uuid_kill $selected NORMAL_CLEARING") == +OK* ]]
wait "$first_pid" "$second_pid"
if [[ -n ${QA_CDR_INTERRUPTION_DIR:-} ]]; then
    wait_for test -f "$QA_CDR_INTERRUPTION_DIR/interruption-observed"
    wait_for test -f "$QA_CDR_INTERRUPTION_DIR/retry-and-replay-observed"
fi
wait_for fixture completed 1 "$selected"
fixture spend-limit
call a "$approved" 5674 9724 403
fixture spending-denials 2
fixture clear-spend-limit
[[ $(fs "uuid_getvar $foreign bridge_uuid") == "$foreign_gateway" ]]
verify_media "$foreign" "$foreign_gateway" 'Other tenant after admitted-call CDR recovery'
echo 'The settled CDR debit set the monthly cap; a new call was denied from posted spend while the other tenant remained connected.'

stage=unanswered-release
call a 5843 5678 9732 486
wait_for fixture failed
stage=privacy-denials
deny_port=5690
for policy in unsupported unauthorized conflict; do
    fixture "$policy"
    call a "$approved" "$deny_port" 9752 403 private
    deny_port=$((deny_port+2))
    echo "CLIR denied $policy with 403."
done
fixture approved
stage=provider-rejection
sed 's/486 Busy Here/403 Forbidden/' scripts/qa-ring-reject-endpoint.xml > "$test_dir/refusal.xml"
peer 5612 9704 1 "$test_dir/refusal.xml"
refused_peer=${pids[-1]}
call a 201000000001 5684 9744 403 private
wait "$refused_peer"
wait_for fixture rejected
grep -qi '^Privacy: id' "$test_dir/peer-5612.messages"
echo 'Provider refusal settled without a debit.'
# Keep the UAS bound across all failures. Sofia OPTIONS must not consume
# the one INVITE limit or make the next gateway temporarily unavailable.
peer 5612 9704 0 scripts/qa-live-outbound-admission.failures.xml
refusal=${pids[-1]}
count=1
for code in 404 488 480 486 500 502 503 504 408 603; do
    stage="failure-$code"
    echo "Checking lab failure SIP $code"
    call a "201000000$code" "$((5740+count))" 9760 failure
    wait_for grep -q "^SIP/2.0 $code " "$test_dir/peer-5612.messages"
    count=$((count+1))
    wait_for fixture failure-count "$count" "$code"
    echo "PASS gateway SIP $code hold released without usage debit"
done
stage=finish-matrix
# Let SIPp finish its last ACK/timewait. Soft-stop during that timer
# can leave the Ubuntu SIPp process waiting indefinitely.
test 10 -eq "$(grep -c '^ACK ' "$test_dir/peer-5612.messages")"
sleep .5
kill -USR1 "$refusal"
if ! timeout 12 tail --pid="$refusal" -f /dev/null; then
    kill -KILL "$refusal" 2>/dev/null || true
    echo "Failure UAS did not finish ten dialogs" >&2
    exit 1
fi
wait "$refusal"
echo "PASS gateway SIP failure matrix drained"
[[ $(grep -c '^INVITE ' "$test_dir/peer-5612.messages") == 10 ]]
stage=private-call
call a "$approved" 5686 9748 bridge private
private_pid=$call_pid
await_bridge 5686 "$private_pid" "$initial_peer"
wait_for find_caller 5686
verify_review "$caller"
verify_media "$caller" "$gateway" 'CLIR bidirectional media'
[[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
wait "$private_pid"
wait_for fixture completed 2 "$caller"
stage=verify-initial-peer
finish_gateway_peer "$initial_peer" 2
mv "$test_dir/peer-5610.messages" "$test_dir/initial.messages"
# Use a fresh SIPp media allocation on the same gateway for the third bridge.
# Do not restart the switch or change the admission policy between B and G.
peer 5610 9780 1 scripts/qa-live-outbound-admission.xml
final_peer=${pids[-1]}
stage=fresh-retry
call a "$approved" 5680 9736 bridge
retry_pid=$call_pid
await_bridge 5680 "$retry_pid" "$final_peer"
wait_for find_caller 5680
verify_review "$caller"
verify_media "$caller" "$gateway" 'Fresh call after an unanswered attempt'
[[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
wait "$retry_pid"
wait_for fixture completed 3 "$caller"
stage=phone-history
phone_fixture history
stage=wire-identity
finish_gateway_peer "$final_peer" 1
awk '
    /^INVITE / { active=1; n++; next }
    /^[[:space:]]*$/ { active=0 }
    active && /^Privacy: id/ { private[n]++ }
    active && /^P-Asserted-Identity: .*sip:[+]12025550100@/ { identity[n]++ }
    active && /^(Remote-Party-ID|P-Preferred-Identity|X-Nexvary-Privacy):/ { bad++ }
    END {
        printf "INVITEs=%d PAI=%d/%d/%d privacy=%d/%d/%d forbidden=%d\n",n,identity[1],identity[2],identity[3],private[1],private[2],private[3],bad
        exit !(n==3 && !bad && identity[1]==1 && identity[2]==1 && identity[3]==1 && !private[1] && private[2]==1 && !private[3]) }
' "$test_dir/initial.messages" "$test_dir/peer-5610.messages"
echo 'CLIR normal, private and reset identity verified on loopback.'
[[ $(fs "uuid_kill $foreign NORMAL_CLEARING") == +OK* ]]
wait "$other_pid"
echo 'The unanswered CDR released the hold without a debit; a fresh call carried RTP and settled once.'
echo 'The reviewed digits and gateway matched both calls. Each call UUID reconciled to its CDR, exact debit and final balance.'

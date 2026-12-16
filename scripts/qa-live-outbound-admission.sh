#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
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
fixture prepare
fixture approved

peer() {
    local port=$1 media=$2 count=$3 scenario="$test_dir/endpoint-$1.xml"
    local -a limit=(-m "$count")
    # SIPp 3.7 server mode counts a new OPTIONS Call-ID towards -m.
    # Keep this one UAS alive until all three INVITE dialogs complete.
    if [[ $port == 5610 ]]; then limit=(); fi
    local -a endpoint_command=("${client[@]}" sipp)
    if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
        endpoint_command=("${client[@]}" sh -c 'echo "$$" > "$1"; shift; exec "$@"' sh "$test_dir/endpoint-$port.pid" sipp)
    fi
    sed "s|__TONE__|$test_dir/550.ulaw|" "$4" > "$scenario"
    "${endpoint_command[@]}" -aa -sf "$scenario" -i 127.0.0.1 -mi 127.0.0.1 -bind_local \
        -p "$port" -min_rtp_port "$media" -max_rtp_port "$((media + 2*count + 1))" -trace_msg -message_file "$test_dir/peer-$port.messages" "${limit[@]}" -t u1 -timeout 130 -nostdin \
        >"$test_dir/peer-$port.log" 2>&1 &
    pids+=("$!")
    for _ in {1..30}; do
        [[ -z $("${client[@]}" ss -Hlun "sport = :$port") ]] || return 0
        sleep .1
    done
    return 1
}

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
    if [[ $port == 5686 ]]; then
        sed -i "/^Contact:/i X-Nexvary-Selection: $selection" "$scenario"
    fi
    if [[ ${6:-} == private ]]; then
        sed -i '/^Contact:/i Privacy: id\nX-Nexvary-Privacy: id' "$scenario"
    fi
    "${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$scenario" -i "$client_ip" -mi "$client_ip" -bind_local \
        -cid_str "nexvary-admission-$run-$port@fixture.test" -key caller 1001 -key domain "$domain" -s "$number" \
        -au 1001 -ap "$password" -p "$port" -min_rtp_port "$media" -max_rtp_port "$((media + 3))" \
        -m 1 -t u1 -timeout 90 -nostdin -trace_err -error_file "$test_dir/caller-$port.errors" >"$test_dir/caller-$port.log" 2>&1 &
    call_pid=$!
    pids+=("$call_pid")
    if [[ "$result" != bridge ]]; then
        wait "$call_pid"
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

peer 5610 9780 3 scripts/qa-live-outbound-admission.xml
final_peer=${pids[-1]}
# Exercise a real OPTIONS transaction even on fast runners where Sofia's
# periodic ping may arrive after the reset. Only the local synthetic UAS.
if [[ -z ${QA_SIP_FS_CONTAINER:-} ]]; then
    stage=health-probe
    python3 - <<'PROBE'
import socket
import uuid

with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as client:
    client.settimeout(3)
    client.connect(('127.0.0.1', 5610))
    port = client.getsockname()[1]
    ref = uuid.uuid4().hex
    headers = ['OPTIONS sip:lab@127.0.0.1:5610 SIP/2.0',
               f'Via: SIP/2.0/UDP 127.0.0.1:{port};branch=z9hG4bK{ref}',
               'From: <sip:health@localhost>;tag=lab', 'To: <sip:lab@localhost>',
               'Call-ID: '+ref, 'CSeq: 1 OPTIONS', 'Max-Forwards: 1', 'Content-Length: 0', '', '']
    client.send('\r\n'.join(headers).encode('ascii'))
    reply = client.recv(4096).split(b'\r\n')
    if not reply[0].startswith(b'SIP/2.0 200 ') or ('Call-ID: '+ref).encode('ascii') not in reply:
        raise SystemExit('Unexpected lab OPTIONS response')
    print('PASS isolated gateway answered OPTIONS before the three calls.')
PROBE
fi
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
winner=5670
if [[ -f "$test_dir/answered-5672" ]]; then winner=5672; fi
wait_for find_caller "$winner"
selected=$caller selected_gateway=$gateway
verify_review "$selected"
verify_media "$selected" "$selected_gateway" 'Admitted caller after concurrent attempts'
fixture retry-same
echo 'Concurrent attempts admitted one caller and rejected one; same-call retry preserved a single spending hold.'

stage=spending-and-isolation
fixture raise-limit
call a "$approved" 5674 9724 403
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
[[ $(fs "uuid_getvar $foreign bridge_uuid") == "$foreign_gateway" ]]
verify_media "$foreign" "$foreign_gateway" 'Other tenant after admitted-call CDR recovery'
echo 'Spending was denied with a free slot. The admitted call settled once after CDR delivery resumed.'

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
call a 201000000001 5684 9744 403 private
wait_for fixture rejected
grep -qi '^Privacy: id' "$test_dir/peer-5612.messages"
echo 'Provider refusal settled without a debit.'
stage=private-call
selection=$(phone_fixture selection)
[[ $selection =~ ^[a-f0-9]{32}$ ]]
call a "$approved" 5686 9748 bridge private
private_pid=$call_pid
wait_for test -f "$test_dir/answered-5686"
wait_for find_caller 5686
private_uuid=$caller
verify_review "$caller"
verify_media "$caller" "$gateway" 'CLIR bidirectional media'
[[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
wait "$private_pid"
wait_for fixture completed 2 "$caller"
# Retain the same listening peer, dialog log and isolated media range for
# all three calls. No port handover, new registration or policy reset.
kill -0 "$final_peer"
stage=fresh-retry
call a "$approved" 5782 9792 bridge
retry_pid=$call_pid
# Wait for the authenticated leg,
# but stop immediately on a denial instead of retrying the call.
for _ in {1..100}; do
    [[ ! -f "$test_dir/answered-5782" && ! -f "$test_dir/denied-5782" ]] || break
    kill -0 "$retry_pid" 2>/dev/null || break
    sleep .2
done
if [[ ! -f "$test_dir/answered-5782" ]]; then
    if [[ -f "$test_dir/denied-5782" ]]; then echo 'Reset call denied with SIP 403.'; fi
    awk '/^OPTIONS / {o++} /^ACK / {a++} /^BYE / {b++}
        END {printf "Reset diagnostic OPTIONS=%d ACK=%d BYE=%d\n",o,a,b}' "$test_dir/peer-5610.messages"
    printf 'Reset failed, gateway INVITEs observed: %s\n' "$(grep -c '^INVITE ' "$test_dir/peer-5610.messages" || true)"
    grep -hEo 'SIP/2[.]0 [0-9]{3}' "$test_dir/caller-5782."{errors,log} 2>/dev/null | tail -1 || true
    exit 1
fi
wait_for find_caller 5782
verify_review "$caller"
verify_media "$caller" "$gateway" 'Fresh call after an unanswered attempt'
[[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
wait "$retry_pid"
wait_for fixture completed 3 "$caller"
stage=phone-history
phone_fixture history
stage=wire-identity
# Graceful SIPp shutdown drains outstanding calls and returns its test result.
if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
    # shellcheck disable=SC2016
    "${client[@]}" sh -ec '
        pid=$(cat "$1.pid")
        test "$(cat "/proc/$pid/comm")" = sipp
        tr "\000" "\n" <"/proc/$pid/cmdline" | grep -Fxq "$1.xml"
        kill -USR1 "$pid"
    ' sh "$test_dir/endpoint-5610"
else
    kill -USR1 "$final_peer"
fi
wait "$final_peer"
awk '/^OPTIONS / {o++} /^ACK / {a++} /^BYE / {b++}
    END {printf "Gateway health OPTIONS=%d ACK=%d BYE=%d\n",o,a,b; exit !(a==3 && b==3)}' "$test_dir/peer-5610.messages"
awk '
    /^INVITE / { active=1; n++; next }
    /^[[:space:]]*$/ { active=0 }
    active && /^Privacy: id/ { private[n]++ }
    active && n != 2 && /^P-Asserted-Identity: .*sip:[+]12025550100@/ { identity[n]++ }
    active && n == 2 && /^P-Asserted-Identity: .*sip:[+]12025550123@/ { identity[n]++ }
    active && /^(Remote-Party-ID|P-Preferred-Identity|X-Nexvary-Privacy|X-Nexvary-Selection):/ { bad++ }
    END {
        printf "INVITEs=%d PAI=%d/%d/%d privacy=%d/%d/%d forbidden=%d\n",n,identity[1],identity[2],identity[3],private[1],private[2],private[3],bad
        exit !(n==3 && !bad && identity[1]==1 && identity[2]==1 && identity[3]==1 && !private[1] && private[2]==1 && !private[3]) }
' "$test_dir/peer-5610.messages"
# Publish only timestamp, endpoint direction, and observed start-line token.
# Never print the raw request URI, headers, SDP, Call-ID or authentication.
timeline=$(awk '
    /^-+ [0-9]/ { stamp=$2 " " $3; dir=""; token="" }
    /UDP message received/ { dir="FS>lab" }
    /UDP message sent/ { dir="lab>FS" }
    /^INVITE / { leg++ }
    dir && ($1 ~ /^(INVITE|ACK|BYE|CANCEL)$/ || ($1=="SIP/2.0" && $2 ~ /^[1-6][0-9][0-9]$/)) {
        token=($1=="SIP/2.0" ? $2 : $1)
    }
    leg==2 && token && tolower($1)=="call-id:" && NF==2 {
        if (token=="INVITE" && dir=="FS>lab") dialog=$2
        if (dialog && $2==dialog && count<24 && stamp ~ /^[0-9:. \/-]+$/ && length(stamp)<=36) {
            print "CID-LAB", stamp, dir, token; count++
        }
        token=""; dir=""
    }
' "$test_dir/peer-5610.messages")
if [[ $timeline == "CID-LAB "*" FS>lab INVITE"* ]]; then
    printf '%s\n' "$timeline"
    fixture ladder "$timeline" "$private_uuid"
else
    echo "SIPp chronology unavailable on this capture format."
    exit 1
fi
echo 'CLIR normal, private and reset identity verified on loopback.'
[[ $(fs "uuid_kill $foreign NORMAL_CLEARING") == +OK* ]]
wait "$other_pid"
echo 'The unanswered CDR released the hold without a debit; a fresh call carried RTP and settled once.'
echo 'The reviewed digits and gateway matched both calls. Each call UUID reconciled to its CDR, exact debit and final balance.'

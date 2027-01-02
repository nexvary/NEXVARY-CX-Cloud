#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

# Use the existing disposable tenant, SIPp client, FreeSWITCH, CDR webhook,
# PostgreSQL and outbound-admission test harness. No carrier endpoint is used.
source scripts/qa-sip-call-fixture.sh
source scripts/qa-live-outbound-admission.wait.sh
if [[ -z ${QA_SIP_FS_CONTAINER:-} ]]; then
    app=("${compose[@]}" exec -T -e APP_CONFIG_CACHE -e NEXVARY_OUTBOUND_ADMISSION_URL \
        -e NEXVARY_OUTBOUND_ADMISSION_SECRET -e NEXVARY_CDR_SECRET app)
fi
run=$(openssl rand -hex 6)
fixture() { run_app_fixture scripts/qa-live-two-gateway-transfer.php "$1" "$run" "${@:2}"; }
admission() { run_app_fixture scripts/qa-live-outbound-admission.php "$1" "$run" "${@:2}"; }
gateways() { run_app_fixture scripts/qa-live-gateway-freeze.php "$1" "$run"; }
wait_for() {
    local attempt
    for attempt in {1..35}; do
        if "$@"; then return 0; fi
        sleep .2
    done
    return 1
}
app_id=''
cdr_dir=''
copy_root=''
copy_a=''
copy_b=''
copy_consult=''
setup_started=false
cleanup() {
    cleanup_calls
    if [[ -n "$app_id" ]]; then
        [[ -z "$copy_root" ]] || docker exec "$app_id" sh -c 'test ! -f "$1" || unlink "$1"' sh "$copy_root" >/dev/null 2>&1 || true
        [[ -z "$copy_a" ]] || docker exec "$app_id" sh -c 'test ! -f "$1" || unlink "$1"' sh "$copy_a" >/dev/null 2>&1 || true
        [[ -z "$copy_consult" ]] || docker exec "$app_id" sh -c 'test ! -f "$1" || unlink "$1"' sh "$copy_consult" >/dev/null 2>&1 || true
        [[ -z "$copy_b" ]] || docker exec "$app_id" sh -c 'test ! -f "$1" || unlink "$1"' sh "$copy_b" >/dev/null 2>&1 || true
    fi
    if [[ "$setup_started" == true ]]; then
        fixture cleanup >/dev/null 2>&1 || true
        admission cleanup >/dev/null 2>&1 || true
        gateways cleanup >/dev/null 2>&1 || true
    fi
    if [[ -n "$cdr_dir" ]]; then "${freeswitch[@]}" rm -rf -- "$cdr_dir" >/dev/null 2>&1 || true; fi
}
trap cleanup EXIT
stage=prepare
trap 'printf "Two-gateway lab failed during %s at line %s.\n" "$stage" "$LINENO" >&2' ERR

gateways setup
setup_started=true
admission prepare
admission approved
read -r gateway_a gateway_b <<<"$(fixture setup)"
[[ "$gateway_a" =~ ^[a-f0-9-]{36}$ && "$gateway_b" =~ ^[a-f0-9-]{36}$ && "$gateway_a" != "$gateway_b" ]]
app_id=$("${compose[@]}" ps -q app)
[[ -n "$app_id" ]]

stage=gateways
peer 5610 9700 1 scripts/qa-live-two-gateway-gateway-a.xml
gateway_a_pid=${pids[-1]}
peer 5612 9704 1 scripts/qa-ring-cancel-endpoint.xml
consult_peer=${pids[-1]}

stage=call-a
port=5710
scenario="$test_dir/caller-$port.xml"
sed -e "s|__TONE__|$test_dir/660.ulaw|" -e "s|__ANSWERED__|$test_dir/answered-$port|" \
    -e "s|__REJECTED__|$test_dir/denied-$port|" -e 's/timeout="15000"/timeout="80000"/' \
    -e '/<recv response="404"/i\  <recv response="403" optional="true" response_txn="authenticated" next="rejected" />' \
    -e '/<recv response="\(404\|408\|480\)"/d' scripts/qa-ringing-pickup-uac.xml >"$scenario"
"${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$scenario" -i "$client_ip" -mi "$client_ip" -bind_local \
    -cid_str "nexvary-two-gateway-$run-$port@fixture.test" -key caller 1001 -key domain ci-tenant-a.pbx.test \
    -s 201000000000 -au 1001 -ap "$CI_SIP_PASS_A" -p "$port" -min_rtp_port 9716 -max_rtp_port 9719 \
    -m 1 -t u1 -timeout 100 -nostdin -trace_msg -message_file "$test_dir/caller-$port.messages" \
    -trace_err -error_file "$test_dir/caller-$port.errors" >"$test_dir/caller-$port.log" 2>&1 &
caller_pid=$!
pids+=("$caller_pid")

find_caller() {
    local channel
    local wanted="nexvary-two-gateway-$run-$port@fixture.test"
    local -a candidates
    mapfile -t candidates < <(fs 'show channels as json' | jq -r '.rows[]? | select(.direction == "inbound") | .uuid')
    for channel in "${candidates[@]}"; do
        if [[ $(fs "uuid_getvar $channel sip_call_id") == "$wanted" ]]; then
            caller=$channel
            gateway=$(fs "uuid_getvar $caller bridge_uuid")
            [[ "$gateway" =~ ^[a-f0-9-]{36}$ ]] || return 1
            return 0
        fi
    done
    return 1
}
wait_for test -f "$test_dir/answered-$port"
wait_for find_caller
gateway_a_uuid=$gateway
[[ $(fs "uuid_getvar $caller nexvary_gateway_id") == "$gateway_a" ]]
verify_media "$caller" "$gateway_a_uuid" 'gateway A two-way RTP'

if [[ $(fs 'module_exists mod_xml_cdr') == false ]]; then [[ $(fs 'load mod_xml_cdr') == +OK* ]]; fi
[[ $(fs 'module_exists mod_xml_cdr') == true ]]
if [[ -n ${QA_XML_CDR_DIR:-} ]]; then
    cdr_dir=$QA_XML_CDR_DIR
    [[ "$cdr_dir" =~ ^/tmp/nexvary-outbound-admission-[[:xdigit:]]{16}/xml_cdr$ ]]
    "${freeswitch[@]}" test -d "$cdr_dir"
    ! "${freeswitch[@]}" test -L "$cdr_dir"
else
    cdr_dir=$("${freeswitch[@]}" mktemp -d /tmp/nexvary-two-gateway-cdr.XXXXXXXX)
    [[ "$cdr_dir" =~ ^/tmp/nexvary-two-gateway-cdr\.[A-Za-z0-9]+$ ]]
    switch_uid=$("${freeswitch[@]}" stat -c '%u' /proc/1)
    "${freeswitch[@]}" chown -- "$switch_uid" "$cdr_dir"
fi
for channel in "$caller" "$gateway_a_uuid"; do
    [[ $(fs "uuid_setvar $channel force_process_cdr true") == +OK* ]]
    [[ $(fs "uuid_setvar $channel xml_cdr_base $cdr_dir") == +OK* ]]
done

stage=ringing-consultation
# B rings while A carries media. Ask the real transfer service to refuse the
# unconnected channel, then clear it and require a SIP CANCEL at gateway B.
sed '/response="603"/c\  <recv response="180" response_txn="authenticated"/>\n  <recv response="487" optional="true" response_txn="authenticated" next="ended"/>\n  <recv response="408" optional="true" response_txn="authenticated" next="ended"/>\n  <recv response="480" response_txn="authenticated"/>\n  <label id="ended"/>' scripts/qa-blacklist-uac.xml > "$test_dir/consult.xml"
consult_id="consult-$run@fixture.test"
"${client[@]}" sipp "$SIP_TEST_IP:5060" -sf "$test_dir/consult.xml" -i "$client_ip" -mi "$client_ip" -bind_local \
    -cid_str "$consult_id" -key caller 1001 -key domain ci-tenant-a.pbx.test -s 201000000001 \
    -au 1001 -ap "$CI_SIP_PASS_A" -p 5712 -min_rtp_port 9724 -max_rtp_port 9727 \
    -m 1 -t u1 -timeout 18 -nostdin >"$test_dir/consult.log" 2>&1 &
consult_pid=$!
pids+=("$consult_pid")
wait_for grep -q '^SIP/2.0 180' "$test_dir/peer-5612.messages"
consult=''
# The peer sees 180 on the wire before the switch channel listing necessarily
# exposes this inbound Call-ID. Retry only observation, never the INVITE.
wait_for identify_consultation "$consult_id" "$caller"
channels+=("$consult")
[[ $(run_app_fixture scripts/qa-live-transfer.php attended "$caller" "$consult") == false ]]
[[ $(fs "uuid_getvar $caller bridge_uuid") == "$gateway_a_uuid" ]]
sleep 2
[[ $(fs "uuid_kill $consult NO_ANSWER") == +OK* ]]
wait "$consult_pid"
wait "$consult_peer"
grep -q '^CANCEL ' "$test_dir/peer-5612.messages"
wait_for test -s "$QA_CDR_CAPTURE_DIR/$consult.cdr.xml"
copy_consult="/tmp/nexvary-two-gateway-$run-consult.cdr.xml"
docker cp "$QA_CDR_CAPTURE_DIR/$consult.cdr.xml" "$app_id:$copy_consult" >/dev/null
wait_for fixture consult-ended "$caller" "$consult"
mv "$test_dir/peer-5612.messages" "$test_dir/consult-peer.messages"
peer 5612 9704 2 scripts/qa-live-two-gateway-gateway-b.xml
gateway_b_pid=${pids[-1]}
sleep 2
stage=move-to-b
touch "$QA_CDR_CAPTURE_DIR/$gateway_a_uuid.cdr.defer"
fixture move-route-to-b
transfer_result=$(fs "uuid_transfer $caller 201000000000 XML ci-tenant-a.pbx.test")
[[ "$transfer_result" == +OK* ]]
gateway_b_uuid=''
for _ in {1..60}; do
    candidate=$(fs "uuid_getvar $caller bridge_uuid")
    if [[ "$candidate" =~ ^[a-f0-9-]{36}$ && "$candidate" != "$gateway_a_uuid" \
        && $(fs "uuid_getvar $caller nexvary_gateway_id") == "$gateway_b" ]]; then
        gateway_b_uuid=$candidate
        break
    fi
    sleep .2
done
if [[ ! "$gateway_b_uuid" =~ ^[a-f0-9-]{36}$ ]]; then
    printf 'Transfer did not establish gateway B: caller_exists=%s active_gateway=%s bridge_changed=%s cause=%s sip_cause=%s.\n' \
        "$(fs "uuid_exists $caller")" "$(fs "uuid_getvar $caller nexvary_gateway_id")" \
        "$([[ $(fs "uuid_getvar $caller bridge_uuid") != "$gateway_a_uuid" ]] && echo yes || echo no)" \
        "$(fs "uuid_getvar $caller last_bridge_hangup_cause")" \
        "$(fs "uuid_getvar $caller last_bridge_proto_specific_hangup_cause")" >&2
    exit 1
fi
[[ $(fs "uuid_exists $caller") == true ]]
[[ $(fs "uuid_getvar $caller nexvary_admitted_destination") == 201000000000 ]]
[[ $(fs "uuid_setvar $gateway_b_uuid force_process_cdr true") == +OK* ]]
[[ $(fs "uuid_setvar $gateway_b_uuid xml_cdr_base $cdr_dir") == +OK* ]]
verify_media "$caller" "$gateway_b_uuid" 'gateway B two-way RTP after transfer'
sleep 2

channel_gone() { [[ $(fs "uuid_exists $1") == false ]]; }
stage=hangup
touch "$QA_CDR_CAPTURE_DIR/$gateway_b_uuid.cdr.defer"
[[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
wait "$caller_pid"
finish_gateway_peer "$gateway_a_pid" 1
kill -USR1 "$gateway_b_pid" 2>/dev/null || true
wait "$gateway_b_pid"
for leg in "$caller" "$gateway_a_uuid" "$gateway_b_uuid" "$consult"; do wait_for channel_gone "$leg"; done
[[ $(grep -c '^INVITE ' "$test_dir/peer-5612.messages") == 1 ]]

# Check the wire request URI, independently of dialplan and CDR variables.
for trace in "$test_dir/peer-5610.messages" "$test_dir/peer-5612.messages"; do
    awk '/^INVITE / { if ($2 !~ /^sip:201000000000@/) exit 1; n++ } END { if (n != 1) exit 1 }' "$trace"
done
echo "PASS both gateway request URIs matched the approved destination"

capture_cdr() {
    local uuid=$1 output=$2
    for _ in {1..35}; do
        if [[ -n ${QA_CDR_CAPTURE_DIR:-} && -s "$QA_CDR_CAPTURE_DIR/$uuid.cdr.xml" ]]; then
            cp -- "$QA_CDR_CAPTURE_DIR/$uuid.cdr.xml" "$output"
            return 0
        fi
        if "${freeswitch[@]}" sh -ec '
            for name in "$1/a_$2.cdr.xml" "$1/$2.cdr.xml" \
                "$1/xml_cdr/a_$2.cdr.xml" "$1/xml_cdr/$2.cdr.xml"; do
                if [ -s "$name" ]; then cat "$name"; exit 0; fi
            done
            exit 1
        ' sh "$cdr_dir" "$uuid" >"$output"; then return 0; fi
        sleep .2
    done
    printf 'FreeSWITCH CDR file was not found for channel %s. Captured filenames: ' "$uuid" >&2
    "${freeswitch[@]}" find "$cdr_dir" -maxdepth 2 -type f -printf '%P ' >&2 || true
    printf '\n' >&2
    return 1
}
raw_a="$test_dir/gateway-a.cdr.xml"
raw_b="$test_dir/gateway-b.cdr.xml"
raw_root="$test_dir/original-call.cdr.xml"
capture_cdr "$caller" "$raw_root"
capture_cdr "$gateway_a_uuid" "$raw_a"
capture_cdr "$gateway_b_uuid" "$raw_b"
copy_root="/tmp/nexvary-two-gateway-$run-root.cdr.xml"
copy_a="/tmp/nexvary-two-gateway-$run-a.cdr.xml"
copy_b="/tmp/nexvary-two-gateway-$run-b.cdr.xml"
docker cp "$raw_root" "$app_id:$copy_root" >/dev/null
docker cp "$raw_a" "$app_id:$copy_a" >/dev/null
docker cp "$raw_b" "$app_id:$copy_b" >/dev/null

# The captured XML is the original mod_xml_cdr output for this live A→B call.
# Deliver each original leg through the authenticated production webhook route
# before checking settlement; every later delivery below is an idempotency replay.
stage=initial-cdr-ingest
fixture replay "$caller" "$copy_root"
fixture pending "$caller"
rm "$QA_CDR_CAPTURE_DIR/$gateway_a_uuid.cdr.defer" "$QA_CDR_CAPTURE_DIR/$gateway_b_uuid.cdr.defer"
fixture replay "$gateway_b_uuid" "$copy_b" &
initial_b=$!
fixture replay "$gateway_a_uuid" "$copy_a" &
initial_a=$!
wait "$initial_b"
wait "$initial_a"

stage=real-cdr-financials
if ! fixture verify "$caller" "$gateway_a_uuid" "$gateway_b_uuid" "$copy_root" "$copy_a" "$copy_b" "$consult" "$copy_consult" >"$test_dir/financial-verification.log" 2>&1; then
    echo 'A→B financial verification failed:' >&2
    tail -n 8 "$test_dir/financial-verification.log" >&2
    exit 1
fi
cat "$test_dir/financial-verification.log"
if ! before=$(fixture snapshot); then
    echo 'Could not capture the pre-replay financial snapshot.' >&2
    exit 1
fi
stage=replay-normal
fixture replay "$consult" "$copy_consult"
fixture replay "$caller" "$copy_root"
fixture replay "$gateway_a_uuid" "$copy_a"
fixture replay "$gateway_b_uuid" "$copy_b"
stage=replay-reverse
fixture replay "$gateway_b_uuid" "$copy_b"
fixture replay "$gateway_a_uuid" "$copy_a"
fixture replay "$caller" "$copy_root"
stage=replay-concurrent
replay_pids=()
replay_logs=()
for index in 1 2 3 4 5; do
    replay_log="$test_dir/replay-concurrent-$index.log"
    case $((index % 3)) in
        1) fixture replay "$gateway_a_uuid" "$copy_a" >"$replay_log" 2>&1 & ;;
        2) fixture replay "$gateway_b_uuid" "$copy_b" >"$replay_log" 2>&1 & ;;
        0) fixture replay "$caller" "$copy_root" >"$replay_log" 2>&1 & ;;
    esac
    replay_pids+=("$!")
    replay_logs+=("$replay_log")
done
replay_failed=false
for index in "${!replay_pids[@]}"; do
    if ! wait "${replay_pids[$index]}"; then
        replay_failed=true
        printf 'Concurrent authenticated CDR replay %s failed: ' "$((index+1))" >&2
        tail -n 1 "${replay_logs[$index]}" >&2
    fi
done
if [[ "$replay_failed" != false ]]; then exit 1; fi
if ! after=$(fixture snapshot); then
    echo 'Could not capture the post-replay financial snapshot.' >&2
    exit 1
fi
before_sorted=$(jq -S . <<<"$before") || { echo 'Initial financial snapshot was not valid JSON.' >&2; exit 1; }
after_sorted=$(jq -S . <<<"$after") || { echo 'Post-replay financial snapshot was not valid JSON.' >&2; exit 1; }
if [[ "$before_sorted" != "$after_sorted" ]]; then
    echo 'Financial snapshots changed after duplicate CDR replay.' >&2
    exit 1
fi
echo 'PASS actual XML CDR replay in normal, reverse and five-way concurrent order preserved wallet, ledger, invoice, audit and released holds.'

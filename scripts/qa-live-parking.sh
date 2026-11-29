#!/usr/bin/env bash
set -euo pipefail

: "${SIP_TEST_IP:?Missing Sofia IP}" "${CI_SIP_PASS_A:?Missing tenant A SIP secret}" "${CI_SIP_PASS_B:?Missing tenant B SIP secret}"
client_ip=${PARKING_CLIENT_IP:-$SIP_TEST_IP}
temp_root=${PARKING_TEMP_ROOT:-${TMPDIR:-/tmp}}
test_dir=$(mktemp -d "$temp_root/nexvary-parking.XXXXXX")
register_scenario=${PARKING_REGISTER_SCENARIO:-/tmp/register_ext.xml}
compose=(docker compose --env-file deploy/.env)
freeswitch=("${compose[@]}" exec -T freeswitch)
app=("${compose[@]}" exec -T app)
client=()
if [[ -n ${PARKING_FS_CONTAINER:-} ]]; then
    freeswitch=(docker exec "$PARKING_FS_CONTAINER")
    app=(docker exec -i "${PARKING_APP_CONTAINER:?Missing application container}")
    client=(docker exec "${PARKING_SIP_CONTAINER:?Missing SIPp container}")
    # The isolated SIPp container mounts the temporary root read-only.
    chmod 755 "$test_dir"
fi

fs() {
    # Expand the password only inside the FreeSWITCH container.
    # shellcheck disable=SC2016
    "${freeswitch[@]}" sh -c 'fs_cli -H 127.0.0.1 -p "$FREESWITCH_ESL_PASSWORD" -x "$1"' sh "$1" | tr -d '\r'
}

call() {
    "${app[@]}" php /dev/stdin "$1" "ci-tenant-$2" "${3:-}" "${4:-}" <scripts/qa-live-parking.php
}

pids=()
channels=()
cleanup() {
    for uuid in "${channels[@]}"; do
        fs "uuid_kill $uuid NORMAL_CLEARING" >/dev/null 2>&1 || true
    done
    for pid in "${pids[@]}"; do
        kill "$pid" 2>/dev/null || true
        wait "$pid" 2>/dev/null || true
    done
    rm -rf -- "$test_dir"
}
trap cleanup EXIT
trap 'echo "Parking lab failed at line $LINENO" >&2' ERR

# Generate a one-second G.711 PCMU tone for each synthetic endpoint.
python3 - "$test_dir" <<'PY'
import math
from pathlib import Path
import sys

for hz in (440, 550, 660, 770):
    pcmu = bytearray()
    for tick in range(8000):
        sample = int(6000 * math.sin(2 * math.pi * hz * tick / 8000))
        sign = 0x80 if sample < 0 else 0
        magnitude = min(abs(sample), 32635) + 0x84
        exponent = max(0, magnitude.bit_length() - 8)
        mantissa = (magnitude >> (exponent + 3)) & 15
        pcmu.append(~(sign | (exponent << 4) | mantissa) & 255)
    (Path(sys.argv[1]) / f'{hz}.ulaw').write_bytes(pcmu)
PY

sed 's/ci-tenant-a\.pbx\.test/ci-tenant-b.pbx.test/g' "$register_scenario" >"$test_dir/register-b.xml"
cp "$register_scenario" "$test_dir/register-a.xml"

endpoint() {
    local tenant=$1 number=$2 sip_port=$3 media_port=$4 frequency=$5 password=$CI_SIP_PASS_A
    if [[ "$tenant" == b ]]; then password=$CI_SIP_PASS_B; fi
    "${client[@]}" sipp "$SIP_TEST_IP:5060" -i "$client_ip" -bind_local -sf "$test_dir/register-$tenant.xml" \
        -s "$number" -ap "$password" -p "$sip_port" -m 1 -t u1 -timeout 10 -nostdin >"$test_dir/register-$sip_port.log" 2>&1 || {
        echo "SIP registration failed for lab tenant $tenant extension $number." >&2
        return 1
    }
    sed "s|__TONE__|$test_dir/$frequency.ulaw|" scripts/qa-parking-endpoint.xml >"$test_dir/endpoint-$sip_port.xml"
    "${client[@]}" sipp -i "$client_ip" -mi "$client_ip" -bind_local -sf "$test_dir/endpoint-$sip_port.xml" \
        -p "$sip_port" -mp "$media_port" -m 1 -t u1 -timeout 155 -nostdin >"$test_dir/endpoint-$sip_port.log" 2>&1 &
    pids+=("$!")
    for _ in {1..30}; do
        if [[ -n $("${client[@]}" ss -Hlun "sport = :$sip_port") ]]; then return 0; fi
        sleep .1
    done
    echo "SIPp could not start on the lab port $sip_port." >&2
    return 1
}

originate() {
    local tenant=$1 number=$2 domain output
    domain="ci-tenant-$tenant.pbx.test"
    output=$(fs "originate {originate_timeout=5,absolute_codec_string=PCMU,domain_name=$domain,park_timeout=145}user/$number@$domain &park()")
    [[ "$output" =~ ^\+OK[[:space:]]+([0-9a-f-]{36}) ]] || { echo "SIP call failed for lab tenant $tenant extension $number." >&2; return 1; }
    printf '%s\n' "${BASH_REMATCH[1]}"
}

wait_var() {
    for _ in {1..30}; do
        if [[ "$(fs "uuid_getvar $1 $2")" == "$3" ]]; then return 0; fi
        sleep .1
    done
    return 1
}

rtp() {
    local dump
    [[ "$(fs "uuid_set_media_stats $1")" == +OK* ]]
    dump=$(fs "uuid_dump $1")
    awk -F ': ' '
        /variable_rtp_audio_in_packet_count/ { incoming = $2 }
        /variable_rtp_audio_out_packet_count/ { outgoing = $2 }
        END { if (incoming == "" || outgoing == "") exit 1; print incoming, outgoing }
    ' <<<"$dump"
}

verify_media() {
    local before_in before_out after_in after_out peer_before_in peer_before_out peer_after_in peer_after_out counts
    counts=$(rtp "$1"); read -r before_in before_out <<<"$counts"
    counts=$(rtp "$2"); read -r peer_before_in peer_before_out <<<"$counts"
    sleep 1
    counts=$(rtp "$1"); read -r after_in after_out <<<"$counts"
    counts=$(rtp "$2"); read -r peer_after_in peer_after_out <<<"$counts"
    printf '%s RTP increase (incoming/outgoing): endpoint 1 %d/%d, endpoint 2 %d/%d\n' \
        "$3" "$((after_in-before_in))" "$((after_out-before_out))" "$((peer_after_in-peer_before_in))" "$((peer_after_out-peer_before_out))"
    ((after_in > before_in && after_out > before_out && peer_after_in > peer_before_in && peer_after_out > peer_before_out))
}

endpoint a 1001 5093 6100 440
endpoint a 1002 5094 6104 550
endpoint b 1001 5096 6112 770
parked=$(originate a 1001); channels+=("$parked")
original_peer=$(originate a 1002); channels+=("$original_peer")
foreign=$(originate b 1001); channels+=("$foreign")
echo 'SIPp registered and answered real calls for both synthetic tenants.'
[[ "$(fs "uuid_bridge $parked $original_peer")" == "+OK $original_peer" ]]
wait_var "$parked" signal_bond "$original_peer"
verify_media "$parked" "$original_peer" 'Before park'
[[ "$(call park a "$foreign")" == '""' ]]
[[ "$(call park a "$parked")" == '"700"' ]]
[[ "$(call park a "$parked")" == '"700"' ]]
start=$SECONDS
[[ "$(call park b "$foreign")" == '"700"' ]]
[[ "$(call list a)" == "[{\"slot\":\"700\",\"uuid\":\"$parked\"}]" ]]
[[ "$(call list b)" == "[{\"slot\":\"700\",\"uuid\":\"$foreign\"}]" ]]
[[ "$(call pickup a "$foreign" 700)" == false ]]
endpoint a 1002 5095 6108 660
retriever=$(originate a 1002); channels+=("$retriever")
[[ "$(call pickup a "$retriever" 700)" == true ]]
wait_var "$parked" signal_bond "$retriever"
wait_var "$retriever" signal_bond "$parked"
verify_media "$parked" "$retriever" 'After pickup'
[[ "$(call list a)" == '[]' ]]
[[ "$(call list b)" == "[{\"slot\":\"700\",\"uuid\":\"$foreign\"}]" ]]
[[ "$(call pickup a "$retriever" 700)" == false ]]
[[ "$(call hangup a "$parked")" == true ]]

# Reuse a cleared slot after the upstream module's five-second cleanup interval.
sleep 6
endpoint a 1001 5097 6116 440
reused=$(originate a 1001); channels+=("$reused")
[[ "$(call park a "$reused")" == '"700"' ]]
[[ "$(call list a)" == "[{\"slot\":\"700\",\"uuid\":\"$reused\"}]" ]]
[[ "$(call hangup a "$reused")" == true ]]
echo 'Same-slot tenant isolation, idempotent park, exact pickup and slot reuse passed.'

# Verify FreeSWITCH expires the other tenant's held call and removes its slot.
while [[ "$(fs "uuid_exists $foreign")" == true && $((SECONDS-start)) -lt 135 ]]; do sleep 2; done
[[ $((SECONDS-start)) -ge 110 ]]
[[ "$(fs "uuid_exists $foreign")" == false ]]
[[ "$(call list b)" == '[]' ]]
for uuid in "${channels[@]}"; do
    [[ "$(fs "uuid_exists $uuid")" == false ]]
done
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'Parking timeout, both tenant lots and clean SIP call teardown verified.'

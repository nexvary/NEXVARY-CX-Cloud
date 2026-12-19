#!/usr/bin/env bash
set -euo pipefail

: "${SIP_TEST_IP:?Missing Sofia IP}" "${CI_SIP_PASS_A:?Missing tenant A SIP secret}" "${CI_SIP_PASS_B:?Missing tenant B SIP secret}"
client_ip=${QA_SIP_CLIENT_IP:-$SIP_TEST_IP}
temp_root=${QA_SIP_TEMP_ROOT:-${TMPDIR:-/tmp}}
test_dir=$(mktemp -d "$temp_root/nexvary-parking.XXXXXX")
register_scenario=${QA_SIP_REGISTER_SCENARIO:-/tmp/register_ext.xml}
compose=(docker compose --env-file deploy/.env)
freeswitch=("${compose[@]}" exec -T freeswitch)
app=("${compose[@]}" exec -T app)
client=()
if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
    freeswitch=(docker exec "$QA_SIP_FS_CONTAINER")
    app=(docker exec -i "${QA_SIP_APP_CONTAINER:?Missing application container}")
    client=(docker exec "${QA_SIP_CLIENT_CONTAINER:?Missing SIPp container}")
    # The isolated SIPp container mounts the temporary root read-only.
    chmod 755 "$test_dir"
fi
sipp_help=$("${client[@]}" sipp -h 2>&1 || true)

fs() {
    # Expand the password only inside the FreeSWITCH container.
    # shellcheck disable=SC2016
    "${freeswitch[@]}" sh -c 'fs_cli -H 127.0.0.1 -p "$FREESWITCH_ESL_PASSWORD" -x "$1"' sh "$1" | tr -d '\r'
}

run_app_fixture() {
    local scenario=$1
    shift
    "${app[@]}" php /dev/stdin "$@" <"$scenario"
}

pids=()
channels=()
cleanup_calls() {
    for uuid in "${channels[@]}"; do
        fs "uuid_kill $uuid NORMAL_CLEARING" >/dev/null 2>&1 || true
    done
    # An interrupted docker exec can leave its SIPp child waiting in the container.
    local pid_file
    for pid_file in "$test_dir"/endpoint-*.pid; do
        if [[ -f "$pid_file" ]]; then
            # Expand the PID file and endpoint path inside the SIPp container.
            # shellcheck disable=SC2016
            "${client[@]}" sh -c '
                pid=$(cat "$1")
                if [ "$(cat "/proc/$pid/comm" 2>/dev/null)" = sipp ] &&
                    tr "\000" "\n" <"/proc/$pid/cmdline" | grep -Fxq "$2"; then
                    kill "$pid" 2>/dev/null || true
                fi
            ' sh "$pid_file" "${pid_file%.pid}.xml"
        fi
    done
    for pid in "${pids[@]}"; do
        kill "$pid" 2>/dev/null || true
        wait "$pid" 2>/dev/null || true
    done
    rm -rf -- "$test_dir"
}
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

register_domain_a=${QA_SIP_REGISTER_DOMAIN_A:-ci-tenant-a.pbx.test}
register_domain_b=${QA_SIP_REGISTER_DOMAIN_B:-ci-tenant-b.pbx.test}
sed "s/ci-tenant-a\.pbx\.test/$register_domain_a/g" "$register_scenario" >"$test_dir/register-a.xml"
sed "s/ci-tenant-a\.pbx\.test/$register_domain_b/g" "$register_scenario" >"$test_dir/register-b.xml"

endpoint() {
    local tenant=$1 number=$2 sip_port=$3 media_port=$4 frequency=$5 password=$CI_SIP_PASS_A
    local scenario=${6:-scripts/qa-parking-endpoint.xml}
    local -a media_options=(-mp "$media_port")
    local -a sipp_endpoint=("${client[@]}" sipp)
    if [[ -n ${QA_SIP_CLIENT_CONTAINER:-} ]]; then
        # Expand the child PID and arguments inside the SIPp container.
        # shellcheck disable=SC2016
        sipp_endpoint=("${client[@]}" sh -c 'echo "$$" > "$1"; shift; exec "$@"' sh "$test_dir/endpoint-$sip_port.pid" sipp)
    fi
    if [[ "$sipp_help" == *-min_rtp_port* ]]; then
        media_options=(-min_rtp_port "$media_port" -max_rtp_port "$((media_port + 3))")
    fi
    if [[ "$tenant" == b ]]; then password=$CI_SIP_PASS_B; fi
    "${client[@]}" sipp -aa "$SIP_TEST_IP:5060" -i "$client_ip" -bind_local -sf "$test_dir/register-$tenant.xml" \
        -s "$number" -ap "$password" -p "$sip_port" -m 1 -t u1 -timeout 10 -nostdin >"$test_dir/register-$sip_port.log" 2>&1 || {
        echo "SIP registration failed for lab tenant $tenant extension $number." >&2
        return 1
    }
    sed "s|__TONE__|$test_dir/$frequency.ulaw|" "$scenario" >"$test_dir/endpoint-$sip_port.xml"
    # Registered endpoints can receive Sofia's voicemail MWI NOTIFY before INVITE.
    "${sipp_endpoint[@]}" -aa -i "$client_ip" -mi "$client_ip" -bind_local -sf "$test_dir/endpoint-$sip_port.xml" \
        -p "$sip_port" "${media_options[@]}" -m 1 -t u1 -timeout 155 -nostdin >"$test_dir/endpoint-$sip_port.log" 2>&1 &
    pids+=("$!")
    for _ in {1..30}; do
        if [[ -n $("${client[@]}" ss -Hlun "sport = :$sip_port") ]]; then return 0; fi
        sleep .1
    done
    echo "SIPp could not start on the lab port $sip_port." >&2
    sed -n '1,6p' "$test_dir/endpoint-$sip_port.log" >&2
    return 1
}

endpoint_with_current_contact() {
    local tenant=$1 number=$2 port=$3 domain
    domain="ci-tenant-$tenant.pbx.test"
    [[ $(fs "sofia profile internal flush_inbound_reg $number@$domain") == +OK* ]]
    endpoint "$@"
    for _ in {1..20}; do
        if [[ $(fs "sofia_contact internal/$number@$domain") == sofia/*":$port"* ]]; then return 0; fi
        sleep .1
    done
    echo 'Sofia did not select the current synthetic endpoint.' >&2
    return 1
}

originate() {
    local tenant=$1 number=$2 domain output cause
    domain=${3:-ci-tenant-$tenant.pbx.test}
    output=$(fs "originate {originate_timeout=5,absolute_codec_string=PCMU,domain_name=$domain,park_timeout=145}user/$number@$domain &park()")
    if [[ ! "$output" =~ ^\+OK[[:space:]]+([0-9a-f-]{36}) ]]; then
        cause=$(awk '/^-ERR [A-Z0-9_]+$/ { print $2; exit }' <<<"$output")
        echo "SIP call failed for lab tenant $tenant extension $number (${cause:-unknown cause})." >&2
        return 1
    fi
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

verify_sip_route() {
    local tenant=$1 route=$2 caller_number=$3 destination=$4 port=$5 media_port=$6 label=$7
    local domain="ci-tenant-$tenant.pbx.test" caller peer caller_pid destination_pid
    endpoint_with_current_contact "$tenant" "$caller_number" "$port" "$media_port" 440
    caller_pid=${pids[-1]}
    caller=$(originate "$tenant" "$caller_number")
    channels+=("$caller")
    endpoint_with_current_contact "$tenant" "$destination" "$((port+1))" "$((media_port+4))" 550
    destination_pid=${pids[-1]}
    [[ "$(fs "uuid_transfer $caller $route XML $domain")" == +OK ]]
    for _ in {1..60}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
        sleep .2
    done
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
    channels+=("$peer")
    [[ "$(fs "uuid_getvar $peer dialed_user")" == "$destination" ]]
    [[ "$(fs "uuid_getvar $peer dialed_domain")" == "$domain" ]]
    verify_media "$caller" "$peer" "$label"
    [[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
    wait "$caller_pid"
    wait "$destination_pid"
}

#!/usr/bin/env bash
set -euo pipefail

# Run on the isolated SIPp fixture. The packet probe needs CAP_NET_RAW on
# the same network namespace as the SIPp endpoints.
# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

fs_input=("${freeswitch[@]}")
capture=(sudo -n python3)
if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
    fs_input=(docker exec -i "$QA_SIP_FS_CONTAINER")
    capture=("${client[@]}" python3)
fi

tone_dir=$("${freeswitch[@]}" mktemp -d /tmp/nexvary-moh.XXXXXX)
stream="nx-qa-${tone_dir##*.}"
conf="$(fs "global_getvar conf_dir")/autoload_configs/local_stream.conf.xml"
cleanup_moh() {
    cleanup_calls
    fs "local_stream stop $stream" >/dev/null || true
    "${freeswitch[@]}" sh -c '
        if [ -f "$1/local_stream.before" ]; then
            cp -p "$1/local_stream.before" "$2"
        fi
        rm -rf -- "$1"
    ' sh "$tone_dir" "$conf"
    fs reloadxml >/dev/null || true
}
trap cleanup_moh EXIT
trap 'echo "Live hold music lab failed at line $LINENO" >&2' ERR

python3 scripts/qa-pcmu-tone.py generate "$test_dir/hold.wav" 880
"${fs_input[@]}" sh -c '
    mkdir -m 755 "$1/audio"
    chmod 755 "$1"
    cat > "$1/audio/hold.wav"
    cp -p "$2" "$1/local_stream.before"
    sed "/^[[:space:]]*<\/configuration>/i\  <directory name=\"$3\" path=\"$1/audio\"><param name=\"rate\" value=\"8000\"/></directory>" \
        "$1/local_stream.before" > "$2"
' sh "$tone_dir" "$conf" "$stream" < "$test_dir/hold.wav"
[[ "$(fs reloadxml)" == +OK* ]]
[[ "$(fs "local_stream start $stream")" == "+OK stream: $stream" ]]

hold_control() {
    run_app_fixture scripts/qa-live-hold.php "$1" "$2" "$stream"
}

tone_at() {
    local port=$1
    shift
    "${capture[@]}" "$PWD/scripts/qa-pcmu-tone.py" verify "$port" 1.3 "$@"
}

hold_tone_at() {
    "${capture[@]}" "$PWD/scripts/qa-pcmu-tone.py" verify-hold "$1" 1.3 880
}

endpoint a 1001 5192 6572 440 scripts/qa-live-moh-endpoint.xml
endpoint a 1002 5193 6576 550
endpoint b 1001 5194 6580 660
endpoint b 1002 5195 6584 770
held=$(originate a 1001); channels+=("$held")
waiting=$(originate a 1002); channels+=("$waiting")
foreign_first=$(originate b 1001); channels+=("$foreign_first")
foreign_second=$(originate b 1002); channels+=("$foreign_second")
[[ "$(fs "uuid_bridge $held $waiting")" == +OK* ]]
[[ "$(fs "uuid_bridge $foreign_first $foreign_second")" == +OK* ]]
wait_var "$held" signal_bond "$waiting"
wait_var "$foreign_first" signal_bond "$foreign_second"

verify_media "$held" "$waiting" 'Before hold'
tone_at 6576 440
[[ "$(hold_control hold "$foreign_first")" == false ]]
[[ "$(hold_control resume "$foreign_first")" == false ]]

for _ in 1 2; do
    [[ "$(hold_control hold "$held")" == true ]]
    wait_var "$held" remote_audio_media_flow recvonly
    [[ "$(fs "uuid_getvar $held signal_bond")" == "$waiting" ]]
    hold_tone_at 6576
    tone_at 6584 660
    [[ "$(hold_control resume "$held")" == true ]]
    wait_var "$held" remote_audio_media_flow sendrecv
    tone_at 6576 440 880
    tone_at 6572 550 880
    verify_media "$held" "$waiting" 'After resume'
done

[[ "$(hold_control hold "$held")" == true ]]
wait_var "$held" remote_audio_media_flow recvonly
hold_tone_at 6576
[[ "$(fs "uuid_kill $held NORMAL_CLEARING")" == +OK ]]
for _ in {1..30}; do
    [[ "$(fs "uuid_exists $waiting")" == false ]] && break
    sleep .1
done
[[ "$(fs "uuid_exists $waiting")" == false ]]
[[ "$(hold_control resume "$held")" == false ]]
verify_media "$foreign_first" "$foreign_second" 'Second tenant after held call ended'
[[ "$(fs "uuid_kill $foreign_first NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'The waiting endpoint received the hold tone, resumed both directions twice and released its dialog on held-call hangup.'

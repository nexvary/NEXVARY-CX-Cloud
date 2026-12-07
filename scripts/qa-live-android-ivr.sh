#!/usr/bin/env bash
set -euo pipefail

export QA_SIP_REGISTER_DOMAIN_A=ci-android-ivr-a.pbx.test
export QA_SIP_REGISTER_DOMAIN_B=ci-android-ivr-b.pbx.test

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
capture=(sudo -n python3 -B)
fs_input=("${freeswitch[@]}")
if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
    fs_input=(docker exec -i "$QA_SIP_FS_CONTAINER")
    capture=("${client[@]}" python3 -B)
fi

prompt_files=()
cleanup() {
    cleanup_calls
    if (("${#prompt_files[@]}" > 0)); then
        "${freeswitch[@]}" rm -f -- "${prompt_files[@]}"
    fi
}
trap cleanup EXIT
phase=configuration
trap 'printf "Android IVR check failed during %s at line %s.\n" "$phase" "$LINENO" >&2' ERR

fixture=scripts/qa-live-android-ivr.php
run_app_fixture "$fixture" verify > "$test_dir/menus"
run_app_fixture "$fixture" deny-role
run_app_fixture "$fixture" deny-tenant
[[ $(wc -l < "$test_dir/menus") == 2 ]]
if [[ $(fs 'module_exists mod_xml_cdr') == false ]]; then
    [[ $(fs 'load mod_xml_cdr') == +OK* ]]
fi
[[ $(fs 'module_exists mod_xml_cdr') == true ]]
cdr_dir=$(fs 'global_getvar log_dir')
sounds_dir=$(fs 'global_getvar sounds_dir')
[[ $cdr_dir =~ ^/[a-zA-Z0-9/_-]+$ && $sounds_dir =~ ^/[a-zA-Z0-9/_-]+$ ]]

python3 -B scripts/qa-ivr-prompts.py generate "$test_dir"
for locale in ar en; do
    if [[ "$locale" == ar ]]; then
        prompt_dir="$sounds_dir/ar/sa/nexvary/ivr"
    else
        prompt_dir="$sounds_dir/en/us/callie/ivr"
    fi
    for prompt in greeting invalid exit; do
        path="$prompt_dir/nexvary-qa-$prompt.wav"
        # Expand the prompt destination inside the isolated switch container.
        # shellcheck disable=SC2016
        "${fs_input[@]}" sh -ec 'mkdir -p "${1%/*}"; umask 022; set -C; cat > "$1"' sh "$path" < "$test_dir/$locale-$prompt.wav"
        prompt_files+=("$path")
    done
done

verify_cdr() {
    local uuid=$1 domain=$2 status=$3
    for _ in {1..120}; do
        # Expand positional arguments in the switch container.
        # shellcheck disable=SC2016
        if "${freeswitch[@]}" sh -c '
            for name in "$1/xml_cdr/a_$2.cdr.xml" "$1/xml_cdr/$2.cdr.xml"; do
                if [ -s "$name" ]; then cat "$name"; exit; fi
            done
            exit 1
        ' sh "$cdr_dir" "$uuid" > "$test_dir/cdr" &&
            grep -Eq '</cdr>[[:space:]]*$' "$test_dir/cdr"; then break; fi
        sleep .25
    done
    python3 -B - "$test_dir/cdr" "$uuid" "$domain" "$status" <<'PY'
import sys
from urllib.parse import unquote
from xml.etree import ElementTree

try:
    cdr = ElementTree.parse(sys.argv[1]).getroot()
    values = cdr.find('variables')
    start, answer, end = (int(values.findtext(key)) for key in ('start_epoch', 'answer_epoch', 'end_epoch'))
    valid = (values.findtext('uuid') == sys.argv[2] and unquote(values.findtext('domain_name')) == sys.argv[3]
             and 0 < start <= answer <= end and values.findtext('hangup_cause') == 'NORMAL_CLEARING'
             and all(int(cdr.findtext(f'call-stats/audio/{direction}/media_packet_count')) > 0
                     for direction in ('inbound', 'outbound'))
             and (not sys.argv[4] or values.findtext('ivr_menu_status') == sys.argv[4]))
except (ValueError, TypeError, AttributeError, ElementTree.ParseError):
    valid = False
if not valid:
    raise SystemExit('The switch CDR did not match the IVR call, tenant or menu outcome.')
PY
}

for digit in 0 1 9; do
    sed "s/__DIGIT__/$digit/" scripts/qa-ivr-endpoint.xml > "$test_dir/digit-$digit.xml"
done

wait_contact() {
    local number=$1 domain=$2 port=$3
    for _ in {1..20}; do
        if [[ $(fs "sofia_contact $number@$domain") == sofia/*":$port"* ]]; then return; fi
        sleep .1
    done
    echo 'The isolated switch did not select the current IVR test contact.' >&2
    return 1
}

port=5450
media=9660
completed=0
while read -r site locale menu <&3; do
    [[ $site =~ ^[ab]$ && $locale =~ ^(ar|en)$ && $menu =~ ^[a-f0-9-]{36}$ ]]
    domain="ci-android-ivr-$site.pbx.test"
    for scenario in route invalid timeout exit; do
        phase="tenant $site $scenario"
        prompts=("$locale-greeting")
        status=''
        case "$scenario" in
            route) caller_xml="$test_dir/digit-1.xml" ;;
            invalid) caller_xml="$test_dir/digit-9.xml"; prompts+=("$locale-invalid" "$locale-exit"); status=failure ;;
            timeout) caller_xml=scripts/qa-parking-endpoint.xml; prompts+=("$locale-exit"); status=timeout ;;
            exit) caller_xml="$test_dir/digit-0.xml" ;;
        esac

        for extension in 7754 7755; do
            [[ $(fs "sofia profile internal flush_inbound_reg $extension@$domain") != -ERR* ]]
        done
        start_pids=${#pids[@]}
        endpoint "$site" 7754 "$port" "$media" 440 "$caller_xml"
        wait_contact 7754 "$domain" "$port"
        if [[ "$scenario" == route ]]; then
            endpoint "$site" 7755 "$((port+1))" "$((media+4))" 550
            wait_contact 7755 "$domain" "$((port+1))"
        fi

        "${capture[@]}" "$PWD/scripts/qa-ivr-prompts.py" verify "$media" "${prompts[@]}" > "$test_dir/audio" 2>&1 &
        audio_pid=$!
        pids+=("$audio_pid")
        for _ in {1..60}; do
            if grep -Fxq READY "$test_dir/audio"; then break; fi
            sleep .05
        done
        if ! grep -Fxq READY "$test_dir/audio"; then
            echo 'The caller RTP probe could not start.' >&2
            exit 1
        fi
        # SIPp schedules its INFO digit from the caller's ACK. Prepare the
        # destination contact and RTP capture before starting that timer.
        caller=$(originate "$site" 7754 "$domain"); channels+=("$caller")
        [[ $(fs "uuid_setvar $caller force_process_cdr true") == +OK* ]]
        [[ $(fs "uuid_transfer $caller $menu XML $domain") == +OK* ]]
        wait_var "$caller" current_application_data "nexvary-ivr-$menu"

        if [[ "$scenario" == route ]]; then
            for _ in {1..55}; do
                peer=$(fs "uuid_getvar $caller signal_bond")
                [[ $peer =~ ^[a-f0-9-]{36}$ ]] && break
                sleep .15
            done
            [[ $peer =~ ^[a-f0-9-]{36}$ ]]
            channels+=("$peer")
            [[ $(fs "uuid_getvar $peer dialed_user") == 7755 ]]
            verify_media "$caller" "$peer" "$phase"
            [[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
            wait "${pids[start_pids+1]}"
        else
            for _ in {1..50}; do
                [[ $(fs "uuid_exists $caller") == false ]] && break
                [[ ! $(fs "uuid_getvar $caller signal_bond") =~ ^[a-f0-9-]{36}$ ]]
                sleep .15
            done
            [[ $(fs "uuid_exists $caller") == false ]]
        fi

        wait "${pids[start_pids]}"
        if ! wait "$audio_pid"; then
            grep -E '^(Expected synthetic prompts|Decoded expected RTP prompts)' "$test_dir/audio" >&2 || true
            exit 1
        fi
        grep -F 'Decoded expected RTP prompts:' "$test_dir/audio"
        verify_cdr "$caller" "$domain" "$status"
        printf '%s matched the SIP result, prompt audio and CDR.\n' "$phase"
        completed=$((completed+1))
        port=$((port+2))
        media=$((media+8))
    done
done 3< "$test_dir/menus"
[[ $completed == 8 ]]
echo 'PASS: eight Android-published IVR calls covered routing, invalid input, timeout and exit across two tenants.'

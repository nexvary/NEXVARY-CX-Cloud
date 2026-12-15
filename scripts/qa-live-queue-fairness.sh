#!/usr/bin/env bash
set -euo pipefail

[[ ${QA_QUEUE_FAIRNESS_LAB:-} == isolated-ci ]] || exit 2
umask 077
# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

fixture() { run_app_fixture scripts/qa-queue-fairness-fixture.php "$@"; }
cleanup() {
    cleanup_calls
    fixture cleanup a >/dev/null 2>&1 || true
    fixture cleanup b >/dev/null 2>&1 || true
}
trap cleanup EXIT

phase=setup
trap 'printf "Queue fairness failed during %s at line %s.\n" "$phase" "$LINENO" >&2' ERR
fixture setup a "$CI_SIP_PASS_A" > "$test_dir/a"
fixture setup b "$CI_SIP_PASS_B" > "$test_dir/b"
declare -A queue ids
for tenant in a b; do
    while read -r label identity; do
        if [[ $label == QUEUE ]]; then
            [[ $identity =~ ^nexvary-q-[a-f0-9-]{36}@ci-tenant-$tenant[.]pbx[.]test$ ]]
            queue[$tenant]=$identity
        else
            [[ $label =~ ^[0-9]{4}$ && $identity =~ ^nx-q-[a-f0-9-]{73}$ ]]
            ids[$tenant:$label]=$identity
        fi
    done < "$test_dir/$tenant"
done

start_receipts() {
    local generations=$1
    run_app_fixture scripts/qa-queue-fairness-events.php "${queue[a]}" "${queue[b]}" >> "$test_dir/events" &
    pids+=("$!")
    for _ in {1..50}; do
        if [[ $(grep -c '^READY$' "$test_dir/events" || true) == "$generations" ]]; then break; fi
        sleep .2
    done
    [[ $(grep -c '^READY$' "$test_dir/events") == "$generations" ]]
    if [[ $(fs 'module_exists mod_xml_cdr') == false ]]; then
        [[ $(fs 'load mod_xml_cdr') == +OK* ]]
    fi
    [[ $(fs 'module_exists mod_xml_cdr') == true ]]
    cdr_dir=$(fs 'global_getvar log_dir')
    [[ $cdr_dir =~ ^/[a-zA-Z0-9/_-]+$ ]]
}

declare -A callers endpoints peers
# Keep the sequential SIP source ports away from UDP 5353, used by ADB mDNS.
sip_port=18540
media_port=9200
register() {
    local start=endpoint
    # A restarted switch can retain contacts for earlier, one-call SIPp processes.
    # Confirm Sofia selected the new socket before testing the recovered bridge.
    if [[ $phase == outage-and-recovery && $2 == 1002 ]]; then
        start=endpoint_with_current_contact
    fi
    "$start" "$1" "$2" "$sip_port" "$media_port" "$3" "${4:-scripts/qa-parking-endpoint.xml}"
    sip_port=$((sip_port + 1))
    media_port=$((media_port + 4))
}

enqueue() {
    local label=$1 tenant=$2 domain="ci-tenant-$2.pbx.test" output uuid
    register "$tenant" 1001 440
    endpoints[$label]=${pids[-1]}
    output=$(fs "originate {originate_timeout=5,absolute_codec_string=PCMU,domain_name=$domain,origination_caller_id_number=77$sip_port,force_process_cdr=true}user/1001@$domain &park()")
    [[ $output =~ ^\+OK[[:space:]]+([a-f0-9-]{36}) ]]
    uuid=${BASH_REMATCH[1]}
    callers[$label]=$uuid
    channels+=("$uuid")
    printf '%s\t%s\t%s\n' "$label" "$tenant" "$uuid" >> "$test_dir/cases"
    [[ $(fs "uuid_transfer $uuid 3292 XML $domain") == +OK ]]
    for _ in {1..50}; do
        if awk -F '\t' -v id="$uuid" '$1==id && $3=="member-queue-start" {seen=1} END {exit !seen}' "$test_dir/events"; then return; fi
        sleep .1
    done
    return 1
}

answered() {
    local label=$1 tenant=$2 match=$3 uuid peer number
    uuid=${callers[$label]}
    for _ in {1..65}; do
        peer=$(fs "uuid_getvar $uuid signal_bond")
        if [[ $peer =~ ^[a-f0-9-]{36}$ ]]; then
            number=$(fs "uuid_getvar $peer dialed_user")
            [[ $number =~ ^($match)$ && $(fs "uuid_getvar $peer cc_agent") == "${ids[$tenant:$number]}" ]] || {
                echo 'The bridged agent failed the number or domain check.' >&2
                return 1
            }
            channels+=("$peer")
            peers[$label]=$number
            printf '%s\t%s\n' "$label" "${ids[$tenant:$number]}" >> "$test_dir/bridges"
            verify_media "$uuid" "$peer" "$label"
            return
        fi
        sleep .2
    done
    printf 'No queue bridge appeared for %s before the answer deadline.\n' "$label" >&2
    return 1
}

end_call() {
    local label=$1
    [[ $(fs "uuid_kill ${callers[$label]} NORMAL_CLEARING") == +OK ]]
    wait "${endpoints[$label]}"
}

completed() {
    local label=$1 tenant=$2 uuid
    uuid=${callers[$label]}
    end_call "$label"
    for _ in {1..30}; do
        if "${freeswitch[@]}" sh -c '
            for name in "$1/xml_cdr/a_$2.cdr.xml" "$1/xml_cdr/$2.cdr.xml"; do
                if [ -s "$name" ]; then cat "$name"; exit; fi
            done
            exit 1
        ' sh "$cdr_dir" "$uuid" > "$test_dir/cdr"; then break; fi
        sleep .2
    done
    python3 - "$test_dir/cdr" "$uuid" "ci-tenant-$tenant.pbx.test" "${queue[$tenant]}" "${ids[$tenant:${peers[$label]}]}" <<'PY'
import sys
from urllib.parse import unquote
from xml.etree import ElementTree

try:
    values = ElementTree.parse(sys.argv[1]).getroot().find('variables')
    start, answer, end = (int(values.findtext(key)) for key in ('start_epoch', 'answer_epoch', 'end_epoch'))
    valid = (values.findtext('uuid') == sys.argv[2] and unquote(values.findtext('domain_name')) == sys.argv[3]
             and 0 < start <= answer <= end and int(values.findtext('billsec')) > 0
             and values.findtext('hangup_cause') == 'NORMAL_CLEARING'
             and unquote(values.findtext('cc_agent')) == sys.argv[5]
             and unquote(values.findtext('cc_queue')) == sys.argv[4])
except (ValueError, TypeError, AttributeError, ElementTree.ParseError):
    valid = False
if not valid:
    sys.exit('FreeSWITCH did not emit a matching completed queue CDR.')
PY
    printf '%s CDR matched the completed SIP and RTP call.\n' "$label"
}

agent_endpoints() {
    register a 1002 550
    register a 5296 660
    register a 5297 770
}

start_receipts 1
phase=equal-eligibility
for round in 1 2; do
    for turn in 1 2 3; do
        label="fair-$round-$turn"
        if ((round == 1)); then
            # Others stay registered until their first call. Start them only once per batch.
            if ((turn == 1)); then agent_endpoints; fi
            case "$turn" in
                1) expect=1002 ;;
                2) expect='5296|5297' ;;
                3) expect=5297; if [[ ${peers[fair-1-2]} == 5297 ]]; then expect=5296; fi ;;
            esac
        else
            if ((turn == 1)); then agent_endpoints; fi
            expect=${peers[fair-1-$turn]}
        fi
        enqueue "$label" a
        answered "$label" a "$expect"
        completed "$label" a
        if ((round == 2 && turn < 3)); then sleep 6; fi
    done
    sleep 6
done

phase=busy-rejection
fixture presence a 5297 logout
register a 1002 550 scripts/qa-ring-reject-endpoint.xml
reject_pid=${pids[-1]}
register a 5296 660
enqueue rejected a
answered rejected a 5296
completed rejected a
wait "$reject_pid"

phase=concurrent-and-foreign
fixture status a 5296 unavailable
register a 1002 550
register b 1002 770
enqueue held a
answered held a 1002
enqueue waiting a
enqueue abandoned a
enqueue foreign b
answered foreign b 1002
completed foreign b
fixture presence a 1002 logout
completed held a
end_call abandoned
register a 5297 770
fixture presence a 5297 login
answered waiting a 5297
completed waiting a

phase=outage-and-recovery
fixture presence a 5297 logout
enqueue interrupted a
[[ $(fs "uuid_exists ${callers[interrupted]}") == true ]]
if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
    docker restart "$QA_SIP_FS_CONTAINER" >/dev/null
else
    "${compose[@]}" restart freeswitch >/dev/null
fi
for _ in {1..75}; do
    if [[ $(fs "callcenter_config queue count tiers ${queue[a]}" 2>/dev/null || true) == 3 ]]; then break; fi
    sleep .2
done
[[ $(fs "callcenter_config queue count tiers ${queue[a]}") == 3 ]]
[[ $(fs "uuid_exists ${callers[interrupted]}") == false ]]
start_receipts 2
fixture presence a 1002 login
register a 1002 550
register b 1002 770
enqueue recovered a
answered recovered a 1002
completed recovered a
enqueue recovered-other b
answered recovered-other b 1002
completed recovered-other b

phase=two-simultaneous-answers
fixture status a 5296 available
register a 1002 550
register a 5296 660
sleep 6
enqueue parallel-first a
answered parallel-first a '1002|5296'
other=5296
if [[ ${peers[parallel-first]} == 5296 ]]; then other=1002; fi
enqueue parallel-second a
answered parallel-second a "$other"
[[ $(fs "uuid_exists ${callers[parallel-first]}") == true ]]
completed parallel-second a
completed parallel-first a

phase=evidence
python3 scripts/qa-queue-fairness-report.py "$test_dir"

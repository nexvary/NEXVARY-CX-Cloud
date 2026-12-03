#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
trap cleanup_calls EXIT
phase=configuration
trap 'printf "Android ring-group check failed during %s at line %s.\n" "$phase" "$LINENO" >&2' ERR

fixture=scripts/qa-live-android-ring-groups.php
run_app_fixture "$fixture" verify > "$test_dir/groups"
run_app_fixture "$fixture" deny-role
run_app_fixture "$fixture" deny-tenant
[[ $(wc -l < "$test_dir/groups") == 6 ]]
if [[ $(fs 'module_exists mod_xml_cdr') == false ]]; then
    [[ $(fs 'load mod_xml_cdr') == +OK* ]]
fi
[[ $(fs 'module_exists mod_xml_cdr') == true ]]
cdr_dir=$(fs 'global_getvar log_dir')
[[ $cdr_dir =~ ^/[a-zA-Z0-9/_-]+$ ]]

ring_endpoint() {
    local password=$CI_SIP_PASS_A
    if [[ "$1/$2" == a/1001 ]]; then
        password=${QA_RING_SIP_PASS_A_1001:-$password}
    fi
    CI_SIP_PASS_A="$password" endpoint "$@"
}

verify_cdr() {
    local uuid=$1 domain=$2 group=$3
    # XML CDR can arrive after the SIP endpoints exit and the channel releases.
    for _ in {1..120}; do
        # Expand the positional arguments inside the switch container.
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
    python3 - "$test_dir/cdr" "$uuid" "$domain" "$group" <<'PY'
import sys
from urllib.parse import unquote
from xml.etree import ElementTree

try:
    values = ElementTree.parse(sys.argv[1]).getroot().find('variables')
    start, answer, end = (int(values.findtext(key)) for key in ('start_epoch', 'answer_epoch', 'end_epoch'))
    checks = {
        'call UUID': values.findtext('uuid') == sys.argv[2],
        'tenant domain': unquote(values.findtext('domain_name')) == sys.argv[3],
        'ring-group ID': values.findtext('ring_group_id') == sys.argv[4],
        'call timing': 0 < start <= answer <= end and int(values.findtext('billsec')) > 0,
        'hangup cause': values.findtext('hangup_cause') == 'NORMAL_CLEARING',
    }
except (ValueError, TypeError, AttributeError, ElementTree.ParseError):
    sys.exit('The switch did not yield a complete Android ring-group CDR.')
failed = [field for field, matches in checks.items() if not matches]
if failed:
    sys.exit('The switch CDR did not match the live call fields: ' + ', '.join(failed))
PY
}

# Give the losing branch time to ring before accepting the simultaneous call.
sed '/<recv request="INVITE"\/>/a\  <pause milliseconds="1200"/>' scripts/qa-parking-endpoint.xml > "$test_dir/delayed-winner.xml"
port=5410
media=9480
completed=0
while read -r site number group <&3; do
    [[ $site =~ ^[ab]$ && $number =~ ^569[0-2]$ && $group =~ ^[a-f0-9-]{36}$ ]]
    phase="tenant $site group $number"
    domain="ci-tenant-$site.pbx.test"
    first=1002
    second=1001
    if [[ "$site" == b ]]; then first=1001; second=1002; fi
    answer=scripts/qa-parking-endpoint.xml
    if [[ "$number" == 5690 ]]; then answer="$test_dir/delayed-winner.xml"; fi

    # Each call uses fresh SIPp contacts on these two synthetic extensions.
    for extension in 1001 1002; do
        [[ $(fs "sofia profile internal flush_inbound_reg $extension@$domain") != -ERR* ]]
    done
    start_pids=${#pids[@]}
    ring_endpoint "$site" 1001 "$port" "$media" 440
    caller=$(originate "$site" 1001); channels+=("$caller")
    [[ $(fs "uuid_setvar $caller force_process_cdr true") == +OK* ]]
    [[ $(fs "sofia profile internal flush_inbound_reg 1001@$domain") != -ERR* ]]
    ring_endpoint "$site" "$first" "$((port+1))" "$((media+4))" 550 scripts/qa-ring-cancel-endpoint.xml
    ring_endpoint "$site" "$second" "$((port+2))" "$((media+8))" 660 "$answer"
    started=$(date +%s%3N)
    [[ $(fs "uuid_transfer $caller $number XML $domain") == +OK* ]]
    for _ in {1..110}; do
        peer=$(fs "uuid_getvar $caller signal_bond")
        if [[ $peer =~ ^[a-f0-9-]{36}$ && $(fs "uuid_getvar $peer dialed_user") == "$second" ]]; then break; fi
        sleep .15
    done
    [[ $peer =~ ^[a-f0-9-]{36}$ ]]
    channels+=("$peer")
    [[ $(fs "uuid_getvar $peer dialed_user") == "$second" ]]
    [[ $(fs "uuid_getvar $caller ring_group_id") == "$group" ]]
    elapsed=$(( $(date +%s%3N) - started ))
    if [[ "$number" == 5690 ]]; then
        ((elapsed < 9000))
    else
        ((elapsed >= 9000 && elapsed < 18000))
    fi
    wait "${pids[start_pids+1]}"
    verify_media "$caller" "$peer" "$phase bridge"
    [[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
    wait "${pids[@]:start_pids:3}"
    verify_cdr "$caller" "$domain" "$group"
    completed=$((completed+1))
    printf '%s reached extension %s in %d ms with matching tenant CDR.\n' "$phase" "$second" "$elapsed"
    port=$((port+3))
    media=$((media+12))
done 3< "$test_dir/groups"
[[ $completed == 6 ]]
echo 'PASS: both tenants used the Android-published simultaneous, sequential and no-answer fallback dialplans.'

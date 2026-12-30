#!/usr/bin/env bash
set -euo pipefail
umask 077

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
journey() { run_app_fixture scripts/qa-live-inbound-journey.php "$@"; }
consult() { run_app_fixture scripts/qa-live-consultation.php "$@"; }

phase=setup
printf "Inbound journey phase %s.\n" "$phase"
cdr_app_file=''
cdr_dir=''
cdr_loaded_by_fixture=false
cdr_config=/etc/freeswitch/autoload_configs/xml_cdr.conf.xml
restore_cdr=false
cleanup() {
    cleanup_calls
    if [[ -n "$cdr_app_file" ]]; then "${app[@]}" rm -f -- "$cdr_app_file" >/dev/null || true; fi
    if [[ "$restore_cdr" == true ]]; then
        "${freeswitch[@]}" cp -p "$cdr_dir/original.conf" "$cdr_config"
        fs 'reloadxml' >/dev/null
        fs 'reload mod_xml_cdr' >/dev/null
    fi
    if [[ -n "$cdr_dir" ]]; then
        "${freeswitch[@]}" rm -rf -- "$cdr_dir" >/dev/null || true
    fi
    if [[ "$cdr_loaded_by_fixture" == true ]]; then
        fs 'unload mod_xml_cdr' >/dev/null || true
    fi
    journey cleanup a >/dev/null 2>&1 || true
    journey cleanup b >/dev/null 2>&1 || true
    consult cleanup a >/dev/null 2>&1 || true
    consult cleanup b >/dev/null 2>&1 || true
    consult cleanup agent >/dev/null 2>&1 || true
}
trap cleanup EXIT
trap 'printf "Inbound journey failed during %s at line %s.\n" "$phase" "$LINENO" >&2' ERR

consult setup a "$CI_SIP_PASS_A"
consult setup b
consult setup agent
read -r did_a menu_a queue_a <<<"$(journey setup a)"
read -r did_b menu_b _ <<<"$(journey setup b)"
[[ "$did_a" =~ ^[0-9]{10}$ && "$did_b" =~ ^[0-9]{10}$ && "$did_a" != "$did_b" ]]
[[ "$menu_a" =~ ^[a-f0-9-]{36}$ && "$menu_b" =~ ^[a-f0-9-]{36}$ && "$queue_a" =~ ^[a-f0-9-]{36}$ ]]
external=$(fs 'sofia status profile external')
external_ip=$(awk '$1 == "SIP-IP" { print $2; exit }' <<< "$external")
[[ "$external_ip" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]
if [[ $(fs 'module_exists mod_xml_cdr') == false ]]; then
    [[ $(fs 'load mod_xml_cdr') == +OK* ]]
    cdr_loaded_by_fixture=true
fi
[[ $(fs 'module_exists mod_xml_cdr') == true ]]
capture_dir=$("${freeswitch[@]}" mktemp -d /tmp/nexvary-inbound-cdr.XXXXXXXX)
[[ "$capture_dir" =~ ^/tmp/nexvary-inbound-cdr[.][a-zA-Z0-9]+$ ]]
cdr_dir=$capture_dir
# Give the switch process exclusive access to its temporary CDR directory.
switch_uid=$("${freeswitch[@]}" stat -c '%u' /proc/1)
[[ "$switch_uid" =~ ^[0-9]+$ ]]
"${freeswitch[@]}" chown -- "$switch_uid" "$cdr_dir"

# In the disposable CI stack the preceding HTTPS lab can leave an HTTP
# destination cached in FreeSWITCH. Explicitly select local CDR capture
# for this lab, which authenticates the original XML in verify-cdr below.
if [[ ${GITHUB_ACTIONS:-} == true && -z ${QA_SIP_FS_CONTAINER:-} ]]; then
    "${freeswitch[@]}" cp -p "$cdr_config" "$cdr_dir/original.conf"
    restore_cdr=true
    "${freeswitch[@]}" sh -ec 'cat > "$1"' sh "$cdr_config" <<EOF
<configuration name="xml_cdr.conf"><settings>
<param name="log-dir" value="$cdr_dir"/>
<param name="log-b-leg" value="false"/>
<param name="rotate" value="false"/>
</settings></configuration>
EOF
    fs 'reloadxml' >/dev/null
    fs 'reload mod_xml_cdr' >/dev/null
    [[ $(fs 'module_exists mod_xml_cdr') == true ]]
fi

capture_inbound_channel() {
    local uuid=$1
    # Capture these two synthetic channels even if the transfer changes their leg classification.
    [[ $(fs "uuid_setvar $uuid force_process_cdr true") == +OK* ]]
    [[ $(fs "uuid_setvar $uuid xml_cdr_base $cdr_dir") == +OK* ]]
}

incoming() {
    local site=$1 did=$2 digit=$3 port=$4 media=$5 menu=$6
    local name="nexvary-inbound-journey-$site-$port@fixture.test"
    local scenario="$test_dir/endpoint-$port.xml"
    local -a rtp_options=(-mp "$media") command=("${client[@]}" sipp)
    if [[ "$sipp_help" == *-min_rtp_port* ]]; then
        rtp_options=(-min_rtp_port "$media" -max_rtp_port "$((media+3))")
    fi
    if [[ -n ${QA_SIP_CLIENT_CONTAINER:-} ]]; then
        # shellcheck disable=SC2016
        command=("${client[@]}" sh -c 'echo "$$" > "$1"; shift; exec "$@"' sh "$test_dir/endpoint-$port.pid" sipp)
    fi
    sed -e "s|__TONE__|$test_dir/440.ulaw|" -e "s/__DIGIT__/$digit/" \
        scripts/qa-live-inbound-journey-uac.xml > "$scenario"
    "${command[@]}" "$external_ip:5080" -i "$client_ip" -mi "$client_ip" -bind_local \
        -s "$did" -sf "$scenario" -cid_str "$name" -p "$port" "${rtp_options[@]}" \
        -m 1 -t u1 -timeout 135 -nostdin > "$test_dir/caller-$site.log" 2>&1 &
    incoming_pid=$!
    pids+=("$incoming_pid")
    incoming_uuid=''
    local uuid
    local -a active
    for _ in {1..55}; do
        mapfile -t active < <(fs 'show channels as json' | jq -r '.rows[]? | select(.direction == "inbound") | .uuid')
        for uuid in "${active[@]}"; do
            [[ "$uuid" =~ ^[a-f0-9-]{36}$ ]] || continue
            if [[ $(fs "uuid_getvar $uuid sip_call_id") == "$name" ]]; then
                incoming_uuid=$uuid
                channels+=("$uuid")
                capture_inbound_channel "$uuid"
                wait_var "$uuid" nexvary_inbound_did "$did" &&
                    wait_var "$uuid" domain_name "ci-tenant-$site.pbx.test" &&
                    wait_var "$uuid" current_application_data "nexvary-ivr-$menu" || {
                    printf 'Inbound journey failed during routing-observation tenant %s.\n' "$site" >&2
                    return 1
                }
                return
            fi
        done
        sleep .2
    done
    printf 'Inbound journey failed during caller-discovery tenant %s.\n' "$site" >&2
    return 1
}

bridged_extension() {
    local uuid=$1 site=$2 number=$3
    peer=''
    for _ in {1..55}; do
        peer=$(fs "uuid_getvar $uuid signal_bond")
        [[ "$peer" =~ ^[a-f0-9-]{36}$ ]] && break
        sleep .2
    done
    [[ "$peer" =~ ^[a-f0-9-]{36}$ ]]
    channels+=("$peer")
    wait_var "$peer" dialed_user "$number"
    wait_var "$peer" domain_name "ci-tenant-$site.pbx.test"
    wait_var "$peer" signal_bond "$uuid"
}

wait_consultation() {
    local id=$1 state=$2
    for _ in {1..25}; do
        [[ $(consult status a "$id") == "$state" ]] && return
        sleep .4
    done
    return 1
}

verify_cdr() {
    local uuid=$1 site=$2 queue=${3:-} captured=false
    for _ in {1..45}; do
        # shellcheck disable=SC2016
        if "${freeswitch[@]}" sh -ec '
            for name in "$1/a_$2.cdr.xml" "$1/$2.cdr.xml"; do
                if [ -s "$name" ]; then cat "$name"; exit; fi
            done
            exit 1
        ' sh "$cdr_dir" "$uuid" > "$test_dir/cdr.xml" &&
            grep -Eq '</cdr>[[:space:]]*$' "$test_dir/cdr.xml"; then
            captured=true
            break
        fi
        sleep .2
    done
    if [[ "$captured" != true ]]; then
        printf 'Inbound journey failed during cdr-capture tenant %s.\n' "$site" >&2
        return 1
    fi
    cdr_app_file=$("${app[@]}" mktemp /tmp/nexvary-journey.XXXXXXXX)
    [[ "$cdr_app_file" =~ ^/tmp/nexvary-journey\.[a-zA-Z0-9]+$ ]]
    # shellcheck disable=SC2016
    "${app[@]}" sh -ec 'cat > "$1"' sh "$cdr_app_file" < "$test_dir/cdr.xml"
    journey verify-cdr "$site" "$uuid" "$cdr_app_file" "$queue"
    cdr_app_file=''
}

phase=register
printf "Inbound journey phase %s.\n" "$phase"
endpoint_with_current_contact a 1002 5530 9860 550
agent_a_pid=${pids[-1]}
endpoint_with_current_contact a 5295 5531 9864 660
destination_pid=${pids[-1]}
endpoint_with_current_contact b 1002 5532 9868 770
agent_b_pid=${pids[-1]}

phase=inbound-to-managed-queue
printf "Inbound journey phase %s.\n" "$phase"
incoming a "$did_a" 2 5533 9872 "$menu_a"
caller_a=$incoming_uuid
caller_a_pid=$incoming_pid
bridged_extension "$caller_a" a 1002
agent_a=$peer
wait_var "$caller_a" cc_queue "nexvary-q-$queue_a@ci-tenant-a.pbx.test"
verify_media "$caller_a" "$agent_a" 'Tenant a DID, IVR and queue delivery'

phase=alternate-inbound
printf "Inbound journey phase %s.\n" "$phase"
incoming b "$did_b" 1 5534 9876 "$menu_b"
caller_b=$incoming_uuid
caller_b_pid=$incoming_pid
bridged_extension "$caller_b" b 1002
agent_b=$peer
verify_media "$caller_b" "$agent_b" 'Tenant b DID and IVR alternate'

# Bounded functional load profile. Two bridged calls, one per tenant,
# must overlap for 60 seconds. Every sample requires RTP in both directions.
# The first interval includes a denied request and an authorized transfer.
load_start=$SECONDS
phase=denial-and-transfer
printf "Inbound journey phase %s.\n" "$phase"
consult start agent "$agent_a" 403
consult start a "$agent_a" 403 read
wait_var "$caller_a" signal_bond "$agent_a"
id=$(consult start a "$agent_a")
[[ "$id" =~ ^[a-f0-9-]{36}$ ]]
channels+=("$id")
wait_consultation "$id" consulting
consult complete b "$id" 404
verify_media "$agent_a" "$id" 'Tenant a consultation after foreign denial'
verify_media "$caller_b" "$agent_b" 'Tenant b continuity during the foreign denial'
consult complete a "$id" >/dev/null
wait_consultation "$id" completed
wait_var "$caller_a" signal_bond "$id"
wait_var "$id" signal_bond "$caller_a"
verify_media "$caller_a" "$id" 'Tenant a caller and destination after transfer'
wait_var "$caller_b" signal_bond "$agent_b"

phase=sustained-operator-samples
printf "Inbound journey phase %s.\n" "$phase"
for sample in 15 30 45 60; do
    remaining=$((load_start + sample - SECONDS))
    if ((remaining > 0)); then sleep "$remaining"; fi
    [[ $(fs "uuid_getvar $caller_a signal_bond") == "$id" ]]
    [[ $(fs "uuid_getvar $id signal_bond") == "$caller_a" ]]
    [[ $(fs "uuid_getvar $caller_b signal_bond") == "$agent_b" ]]
    [[ $(fs "uuid_getvar $agent_b signal_bond") == "$caller_b" ]]
    verify_media "$caller_a" "$id" "Load sample $sample s tenant a"
    verify_media "$caller_b" "$agent_b" "Load sample $sample s tenant b"
done
((SECONDS - load_start >= 60))
echo 'Observed two concurrent calls across two tenants for at least 60 seconds with four bidirectional RTP samples.'

phase=dashboard-active
printf "Inbound journey phase %s.\n" "$phase"
# The two known call pairs passed reciprocal-bridge and bidirectional RTP checks above.
# Use those observations as the independent expected count instead of a second dashboard query.
journey dashboard a 1
journey dashboard b 1

phase=hangup
printf "Inbound journey phase %s.\n" "$phase"
[[ $(fs "uuid_kill $caller_a NORMAL_CLEARING") == +OK* ]]
[[ $(fs "uuid_kill $caller_b NORMAL_CLEARING") == +OK* ]]
phase=cdr
printf "Inbound journey phase %s.\n" "$phase"
verify_cdr "$caller_a" a "nexvary-q-$queue_a@ci-tenant-a.pbx.test"
verify_cdr "$caller_b" b
phase=sip-teardown
printf "Inbound journey phase %s.\n" "$phase"
for pid in "$caller_a_pid" "$caller_b_pid" "$agent_a_pid" "$agent_b_pid" "$destination_pid"; do
    wait "$pid"
done
phase=dashboard-idle
printf "Inbound journey phase %s.\n" "$phase"
journey dashboard a 0
journey dashboard b 0
echo 'Two-tenant inbound journey passed the published DID, IVR, queue and alternate, scoped transfer, bidirectional RTP and CDR correlation.'

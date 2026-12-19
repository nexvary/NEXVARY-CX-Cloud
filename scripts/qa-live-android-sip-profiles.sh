#!/usr/bin/env bash
set -Eeuo pipefail

QA_SIP_REGISTER_DOMAIN_A=ci-sip-profile-a.pbx
QA_SIP_REGISTER_DOMAIN_B=ci-sip-profile-b.pbx

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
scheduler_paused=0
cleanup_profile_test() {
    local status=$?
    cleanup_calls
    if (( scheduler_paused )); then
        "${compose[@]}" start scheduler >/dev/null || status=1
    fi
    return "$status"
}
trap cleanup_profile_test EXIT
phase=profiles
trap 'printf "Android SIP profile check failed during %s at line %s.\n" "$phase" "$LINENO" >&2' ERR

fixture=scripts/qa-live-android-sip-profiles.php
checkpoint() { run_app_fixture "$fixture" verify "$@"; }

a=$(checkpoint a 15673)
b=$(checkpoint b 15682)
read -r profile_a digest_a <<< "$a"
read -r profile_b digest_b <<< "$b"
for name in "$profile_a" "$profile_b"; do
    [[ $name =~ ^nexvary-internal-[a-f0-9-]{36}$ ]]
done
for digest in "$digest_a" "$digest_b"; do
    [[ $digest =~ ^[a-f0-9]{64}$ ]]
done
run_app_fixture "$fixture" deny-tenant
[[ $(checkpoint a 15673 "$digest_a") == "$a" ]]
[[ $(checkpoint b 15682 "$digest_b") == "$b" ]]

sip_port=5520
media_port=10300

verify_echo_media() {
    local call=$1 label=$2 counts before_in before_out after_in after_out
    counts=$(rtp "$call")
    read -r before_in before_out <<< "$counts"
    sleep 1
    counts=$(rtp "$call")
    read -r after_in after_out <<< "$counts"
    printf '%s RTP increase (received/sent): %d/%d\n' \
        "$label" "$((after_in-before_in))" "$((after_out-before_out))"
    (( after_in > before_in && after_out > before_out ))
}

open_call() {
    local site=$1 profile=$2 listener=$3 password=$CI_SIP_PASS_A domain=$QA_SIP_REGISTER_DOMAIN_A
    local spec="$test_dir/profile-uac-$sip_port.xml" errors="$test_dir/profile-uac-$sip_port-errors.log" deadline
    local -a media_args=(-mp "$media_port")
    if [[ "$site" == b ]]; then
        password=$CI_SIP_PASS_B
        domain=$QA_SIP_REGISTER_DOMAIN_B
    fi
    if [[ "$sipp_help" == *-min_rtp_port* ]]; then
        media_args=(-min_rtp_port "$media_port" -max_rtp_port "$((media_port+3))")
    fi
    [[ $(fs "sofia profile $profile flush_inbound_reg 7871@$domain") != -ERR* ]]
    if ! "${client[@]}" sipp -aa "$SIP_TEST_IP:$listener" -i "$client_ip" -bind_local \
        -sf "$test_dir/register-$site.xml" -s 7871 -ap "$password" \
        -p "$sip_port" -m 1 -t u1 -timeout 10 -nostdin > "$test_dir/profile-registration.log" 2>&1; then
        printf 'Caller registration failed on the managed profile for tenant %s.\n' "$site" >&2
        return 1
    fi
    [[ $(fs "sofia_contact $profile/7871@$domain") == "sofia/$profile/"*":$sip_port"* ]]

    sed -e "s|__TONE__|$test_dir/660.ulaw|" \
        -e "s|__ANSWERED__|$test_dir/answered-$sip_port|" \
        -e "s|__REJECTED__|$test_dir/rejected-$sip_port|" \
        -e 's/timeout="15000"/timeout="70000"/' \
        scripts/qa-ringing-pickup-uac.xml > "$spec"
    # The caller can receive a Sofia voicemail notification after registration.
    "${client[@]}" sipp -aa "$SIP_TEST_IP:$listener" -sf "$spec" -i "$client_ip" -mi "$client_ip" -bind_local \
        -key caller 7871 -key domain "$domain" -s 7872 -au 7871 -ap "$password" \
        -p "$sip_port" "${media_args[@]}" -m 1 -t u1 -timeout 75 -nostdin \
        -trace_err -error_file "$errors" > "$test_dir/profile-invite.log" 2>&1 &
    uac_pid=$!
    pids+=("$uac_pid")
    caller=''
    deadline=$((SECONDS+22))
    while (( SECONDS < deadline )); do
        if [[ -f "$test_dir/rejected-$sip_port" ]] || ! kill -0 "$uac_pid" 2>/dev/null; then break; fi
        if [[ -f "$test_dir/answered-$sip_port" ]]; then
            caller=$(fs 'show channels as json' | jq -r --arg prefix "sofia/$profile/" '
                .rows[]? | select(.direction == "inbound" and (.name | startswith($prefix))) | .uuid
            ')
            if [[ $caller =~ ^[a-f0-9-]{36}$ ]] && [[ $(fs "uuid_getvar $caller current_application") == echo ]]; then
                break
            fi
        fi
        sleep .15
    done
    if [[ ! $caller =~ ^[a-f0-9-]{36}$ ]] || [[ $(fs "uuid_getvar $caller current_application") != echo ]]; then
        local reported_status
        reported_status=$(grep -Eo 'SIP/2\.0 [3-6][0-9]{2}' "$errors" 2>/dev/null | head -1 || true)
        printf 'The authenticated SIP call for tenant %s did not reach its echo route%s.\n' \
            "$site" "${reported_status:+ ($reported_status)}" >&2
        return 1
    fi
    channels+=("$caller")
    [[ $(fs "uuid_getvar $caller domain_name") == "$domain" ]]
    verify_echo_media "$caller" "$phase"
    sip_port=$((sip_port+1))
    media_port=$((media_port+4))
}

close_call() {
    [[ $(fs "uuid_kill $caller NORMAL_CLEARING") == +OK* ]]
    wait "$uac_pid"
}

wait_for_idle_listener() {
    local deadline=$((SECONDS+35))
    while (( SECONDS < deadline )); do
        if fs 'sofia xmlstatus' | python3 -c '
import re
import sys
from xml.etree import ElementTree

profiles = ElementTree.parse(sys.stdin).getroot().findall("profile")
states = [profile.findtext("state", "") for profile in profiles if profile.findtext("name") == sys.argv[1]]
sys.exit(not states or any(not re.fullmatch(r"RUNNING \(0\)(?: \([A-Z]+\))?", state) for state in states))
' "$1"; then
            return 0
        fi
        sleep .25
    done
    echo 'Sofia did not release the previous synthetic call from the selected listener.' >&2
    return 1
}

phase='A call after Android edit'
open_call a "$profile_a" 15673
close_call
# SIPp can finish before Sofia releases all references to the previous call.
phase='A listener teardown before interruption'
wait_for_idle_listener "$profile_a"

phase='B call before interruption'
open_call b "$profile_b" 15682
b_caller=$caller b_uac=$uac_pid

phase='A worker interruption with active B call'
# Keep the scheduled recovery from racing the observation of the durable journal.
if [[ -z ${QA_SIP_FS_CONTAINER:-} && -n $("${compose[@]}" ps --status running -q scheduler) ]]; then
    scheduler_paused=1
    "${compose[@]}" stop scheduler >/dev/null
fi
exit_code=0
run_app_fixture "$fixture" interrupt > "$test_dir/interrupt" 2>&1 || exit_code=$?
if [[ "$exit_code" != 137 ]] || ! grep -Fxq 'Candidate listener observed before worker interruption.' "$test_dir/interrupt"; then
    grep -E '^(Candidate listener observed|Android SIP profile fixture failed|The isolated worker returned)' "$test_dir/interrupt" >&2 || true
    echo "Expected a controlled worker interruption. Observed exit $exit_code." >&2
    exit 1
fi
run_app_fixture "$fixture" pending "$digest_a"
run_app_fixture "$fixture" blocked
[[ $(checkpoint b 15682 "$digest_b") == "$b" ]]
[[ $(fs "uuid_getvar $b_caller current_application") == echo ]]
verify_echo_media "$b_caller" 'Same B call while A has a pending operation'

phase='A recovery with active B call'
# Give the replacement Sofia listener time to become eligible for restart.
sleep 11
"${app[@]}" php artisan nexvary:pbx:recover-sip-profile --no-ansi
"${app[@]}" php artisan nexvary:pbx:recover-sip-profile --no-ansi
if (( scheduler_paused )); then
    "${compose[@]}" start scheduler >/dev/null
    scheduler_paused=0
fi
[[ $(checkpoint a 15673 "$digest_a") == "$a" ]]
[[ $(checkpoint b 15682 "$digest_b") == "$b" ]]
[[ $(fs "uuid_getvar $b_caller current_application") == echo ]]
verify_echo_media "$b_caller" 'Same B call after A recovery'
caller=$b_caller uac_pid=$b_uac
close_call

phase='A call on the recovered listener'
open_call a "$profile_a" 15673
close_call
wait_for_idle_listener "$profile_a"
sleep 11

phase='A retry and call on the requested listener'
run_app_fixture "$fixture" retry
[[ $(checkpoint a 15674) == "$profile_a "* ]]
open_call a "$profile_a" 15674
close_call
[[ $(checkpoint b 15682 "$digest_b") == "$b" ]]
echo 'PASS: Android SIP edits, isolated registration and calls, interrupted worker recovery and retry.'

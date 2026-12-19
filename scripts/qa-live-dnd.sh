#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

dnd() {
    run_app_fixture scripts/qa-live-dnd.php "$1"
}

cleanup() {
    cleanup_calls
    dnd off >/dev/null || true
}
trap cleanup EXIT
trap 'echo "Live DND lab failed at line $LINENO" >&2' ERR

dnd off
endpoint a 1001 5200 6600 440
endpoint a 1002 5201 6604 550
endpoint b 1002 5202 6608 660
original=$(originate a 1001); channels+=("$original")
existing=$(originate a 1002); channels+=("$existing")
[[ "$(fs "uuid_bridge $original $existing")" == +OK* ]]
wait_var "$original" signal_bond "$existing"
verify_media "$original" "$existing" 'Active call before DND'

dnd on
domain=ci-tenant-a.pbx.test
blocked=$(fs "originate {originate_timeout=5,domain_name=$domain}user/1002@$domain &park()")
[[ "$blocked" == '-ERR USER_BUSY' ]]
foreign=$(originate b 1002); channels+=("$foreign")
verify_media "$original" "$existing" 'Active call after DND'
[[ "$(fs "uuid_kill $original NORMAL_CLEARING")" == +OK ]]
[[ "$(fs "uuid_kill $foreign NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done

dnd off
endpoint a 1001 5204 6612 440
caller=$(originate a 1001); channels+=("$caller")
endpoint a 1002 5205 6616 550
[[ "$(fs "uuid_transfer $caller 1002 XML $domain")" == +OK ]]
for _ in {1..35}; do
    peer=$(fs "uuid_getvar $caller signal_bond")
    [[ "$peer" =~ ^[0-9a-f-]{36}$ ]] && break
    sleep .15
done
[[ "$peer" =~ ^[0-9a-f-]{36}$ ]]
channels+=("$peer")
wait_var "$peer" dialed_user 1002
verify_media "$caller" "$peer" 'Dialplan call after clearing DND'
[[ "$(fs "uuid_kill $caller NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done
echo 'DND rejected new calls with USER_BUSY, kept the connected call and second tenant available, and restored normal routing when cleared.'

#!/bin/bash
# Disposable localhost only. No host ports, customer credentials or carrier.
set -Eeuo pipefail
trap 'echo "Lab failed at line $LINENO" >&2' ERR
cd "$(git rev-parse --show-toplevel)"
test -f vendor/bin/pest
lab=docs/engineering/update17/lab
revision=$(git rev-parse --verify "${1:-HEAD}^{commit}")
cycles=${2:-0}
[[ $cycles =~ ^([0-9]|[1-9][0-9]|100)$ ]] || exit 2
echo "Synthetic outbound lab on $revision"
image=$({ cat scripts/managed-web-lab/Dockerfile; echo 'RUN apt-get update && apt-get install -y --no-install-recommends sip-tester lua5.4'; } | docker build -q -)
switch_image=ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8
volume=$(docker volume create)
web=
sw=
cleanup() {
    if [[ -n $sw ]]; then docker rm -f "$sw" >/dev/null || true; fi
    if [[ -n $web ]]; then docker rm -f "$web" >/dev/null || true; fi
    docker volume rm "$volume" >/dev/null
}
trap cleanup EXIT
web=$(docker run -d --network none -w /work -v "$volume":/tmp/fs -e FREESWITCH_RECORDINGS_DIR=/tmp/fs/recordings -e APP_ENV=testing -e DB_CONNECTION=pgsql \
    -e DB_HOST=/tmp -e DB_PORT=55791 -e DB_DATABASE=queue_lab -e DB_USERNAME=postgres -e CACHE_STORE=array \
    -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -e FREESWITCH_MANAGE_TENANT_XML=true -e FREESWITCH_CONF_DIR=/tmp/fs "$image" sleep 7200)
git archive "$revision" | docker exec -i "$web" tar xf -
docker cp vendor "$web":/work/vendor
docker cp "$lab" "$web":/lab
docker exec "$web" bash /lab/prepare.sh
docker exec -d "$web" sh -c 'php -S 127.0.0.1:8844 -t public public/index.php >/tmp/server.log 2>&1'
sw=$(docker run -d --network "container:$web" -v "$volume":/tmp/fs -e CX_MANAGED_WEB_LAB=ephemeral \
    --entrypoint sh "$switch_image" -c 'while ! test -f /tmp/start; do sleep 1; done; exec sh /tmp/switch.sh')
# Reuse the existing two-profile synthetic switch with a single loopback gateway.
{ sed '/^exec freeswitch/d; /load module="mod_lua"/a <load module="mod_curl"/>' scripts/queue-lab/switch.sh
  cat "$lab/gateway.sh"; } | docker exec -i "$sw" sh -c 'cat >/tmp/switch.sh'
docker exec "$web" cat /tmp/esl | docker exec -i "$sw" sh -c 'umask 077; cat > /tmp/esl; touch /tmp/start'
fs(){ docker exec "$sw" sh -c 'fs_cli -p "$(cat /tmp/esl)" -x "$1"' sh "$1" | tr -d '\r'; }
sql(){ docker exec "$web" psql -h /tmp -p 55791 -U postgres -d queue_lab -Atc "$1"; }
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
for i in {1..50}; do
    if fs 'sofia status' 2>/dev/null | grep -q NOREG; then break; fi
    sleep 1
done
fs 'sofia status' | grep -q NOREG
g=$(docker exec "$web" cat /tmp/fs/gateway)
r=$(docker exec "$web" cat /tmp/fs/route)
peer() {
    docker exec -d "$web" sh -c '
        count=1
        if [ "$1" = 5610 ] && [ "$4" != 0 ]; then
            sed "s|__TONE__|/tmp/$3.ulaw|" scripts/qa-live-outbound-admission.xml >"/tmp/$1.xml"
            count=2
        elif [ "$3" != 550 ] && [ "$3" != 660 ]; then
            sed "s/486 Busy Here/$3/" scripts/qa-ring-reject-endpoint.xml >"/tmp/$1.xml"
        else
            sed "s|__TONE__|/tmp/$3.ulaw|" scripts/qa-parking-endpoint.xml >"/tmp/$1.xml"
        fi
        echo "$$" >"/tmp/$1.pid"
        auto=
        if [ "$count" = 1 ]; then auto=-aa; fi
        exec sipp -sf "/tmp/$1.xml" -i 127.0.0.1 -mi 127.0.0.1 -bind_local -p "$1" \
          -min_rtp_port "$2" -max_rtp_port "$(($2+3))" -trace_msg -message_file "/tmp/$1.msg" \
          -m "$count" -t u1 -timeout 30 -nostdin $auto >"/tmp/$1.log" 2>&1' sh "$@" "$cycles"
}
if [[ ${CX_LAB_CAPTURE:-0} == 1 ]]; then
    ((cycles == 0)) || exit 2
    source "$lab/recording.sh"
    exit 0
fi
total=6
if ((cycles)); then
    total=$((cycles * 3))
    sql "update billing_accounts set balance=400" >/dev/null
fi
for ((i=1; i<=total; i++)); do
    slot=$i
    if ((cycles)); then slot=$((1+(i-1)%3)); fi
    mode=550
    case "$slot" in
        4) mode="403 Forbidden" ;;
        5) mode="486 Busy Here" ;;
        6) mode="408 Request Timeout" ;;
    esac
    private=$((1 - slot%2))
    arg=test_call=yes
    if (( private )); then arg=sip_h_X-Nexvary-Privacy=id; fi
    echo "Reviewing attempt $i"
    docker exec "$web" php /lab/phone.php "$private"
    docker exec "$web" sh -ec 'for port in 5610 5614; do
        if [ -s "/tmp/$port.pid" ] && kill -0 "$(cat "/tmp/$port.pid")" 2>/dev/null; then exit 1; fi
        : >"/tmp/$port.msg"
    done'
    peer 5610 9710 "$mode"
    peer 5614 9720 660
    sleep 1
    if ((cycles)); then docker exec "$web" python3 /lab/probe.py; fi
    uuid=$(cat /proc/sys/kernel/random/uuid)
    started=$(date +%s%3N)
    fs "bgapi originate {origination_uuid=$uuid,domain_name=lab.pbx,sip_auth_realm=lab.pbx,sip_auth_username=109,nexvary_route_id=$r,nexvary_outbound_destination=201000000000,nexvary_outbound_target=sofia/gateway/nexvary-$g/201000000000,$arg}sofia/external/109@127.0.0.1:5614 &lua(/tmp/fs/bridge.lua)" >/dev/null
    if (( slot >= 4 )); then sleep 3; fi
    if (( slot < 4 )); then
        for poll in {1..35}; do
            if docker exec "$web" grep -q '^ACK ' /tmp/5610.msg; then break; fi
            sleep .15
        done
        docker exec "$web" grep -q '^ACK ' /tmp/5610.msg
        elapsed=$(($(date +%s%3N) - started))
        printf 'ack attempt=%d uuid=%s private=%d ms=%d\n' "$i" "$uuid" "$private" "$elapsed"
        mapfile -t legs < <(fs 'show channels as csv' | grep -E '^[0-9a-f-]{36},' | cut -d, -f1)
        [[ ${#legs[@]} == 2 ]]
        verify_media "${legs[0]}" "${legs[1]}" "privacy=$private"
        fs 'hupall NORMAL_CLEARING' >/dev/null
    fi
    for j in {1..20}; do
        if [[ $(sql 'select count(hold_released_at) from outbound_call_reservations') == "$i" ]]; then break; fi
        sleep .5
    done
    [[ $(sql 'select count(hold_released_at) from outbound_call_reservations') == "$i" ]]
    fs 'show channels count' | grep -q '^0 total'
    details=$(sql "select c.hangup_cause,c.billable_seconds,coalesce(d.amount,0) from call_records c
        join outbound_call_reservations r on r.call_uuid::text=c.uuid and r.tenant_id=c.tenant_id
        left join call_charges d on d.call_record_id=c.id
        where c.uuid='$uuid' and c.phone_private=$private::int::boolean and r.hold_released_at is not null
        and ((c.billable_seconds>0 and c.answered_at is not null and d.amount=c.billable_seconds*0.01)
        or (c.billable_seconds=0 and c.answered_at is null and d.id is null))")
    echo "Disposition, billable seconds, debit: $details"
    case "$slot" in
        1|2|3) [[ $details == NORMAL_CLEARING\|* && $details != *'|0|0' ]] ;;
        4) [[ $details == 'CALL_REJECTED|0|0' ]] ;;
        5) [[ $details == 'USER_BUSY|0|0' ]] ;;
        6) [[ $details == 'RECOVERY_ON_TIMER_EXPIRE|0|0' ]] ;;
    esac
    echo "Verifying lab headers for attempt $i"
    docker exec "$web" sh -ec '
        echo "INVITE=$(grep -c '^INVITE' /tmp/5610.msg) PAI=$(grep -ic '^P-Asserted-Identity:' /tmp/5610.msg) Privacy=$(grep -ic '^Privacy:' /tmp/5610.msg)"
        test "$(grep -c "^INVITE sip:201000000000@" /tmp/5610.msg)" = 1
        test "$(grep -ic "^P-Asserted-Identity: <sip:+12025550100@lab.pbx>" /tmp/5610.msg)" = 1
        test "$(grep -ic "^Privacy: id" /tmp/5610.msg)" = "$1"
        ! grep -qiE "^(Remote-Party-ID|P-Preferred-Identity|X-Nexvary-Privacy):" /tmp/5610.msg' sh "$private"
    sleep 1
    if ((cycles)); then
        [[ $(sql 'select count(distinct call_record_id) from call_charges') == "$i" ]]
        [[ $(sql 'select count(*) from call_charges') == "$i" ]]
        [[ $(sql 'select count(*) from outbound_call_reservations') == "$i" ]]
        echo "PASS attempt=$i channels=0 holds=0 duplicate=0 privacy_mismatch=0"
    fi
done
if ((cycles)); then
    [[ $(sql 'select balance=400-(select sum(amount) from call_charges) from billing_accounts') == t ]]
    echo "PASS cycles=$cycles"
    exit 0
fi
[[ $(sql "select count(*) from call_records where hangup_cause='CALL_REJECTED' and phone_private and answered_at is null and billable_seconds=0") == 1 ]]
[[ $(sql 'select count(*) from outbound_call_reservations') == 6 ]]
[[ $(sql 'select count(*) from call_charges') == 3 ]]
docker exec "$web" php /lab/check.php
docker exec "$web" php /lab/phone.php history

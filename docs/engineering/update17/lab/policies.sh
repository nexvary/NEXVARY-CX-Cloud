#!/bin/bash
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
lab=docs/engineering/update17/lab
source <(sed '/^if .*CX_LAB_CAPTURE/,$d' "$lab/run.sh") 0717ac55152df18f09052137c556361c4172a480
configure() {
    docker exec -i -e CHANGE="${1:-0}" "$web" php <"$lab/policies.php" | grep '^west applied'
}
trial() {
    local realm=$1 number=$2 vote=$3 port=$4 uuid remote id count
    id=$(sql "select id from tenants where slug='$realm'")
    uuid=$(cat /proc/sys/kernel/random/uuid)
    peer "$port" "$((port+4000))" 660
    peer "$((port+4))" "$((port+4004))" 550
    sleep 1
    fs "bgapi originate {origination_uuid=$uuid,domain_name=$realm.pbx,peer_port=$((port+4)),nexvary_inbound_did=12025550123,absolute_codec_string=PCMU}sofia/external/109@127.0.0.1:$port $number XML $realm.pbx" >/dev/null
    sleep 2
    echo "$realm $number $vote asked=$(fs "uuid_getvar $uuid nexvary_recording_asked")"
    if [[ $vote != none ]]; then
        [[ $(fs "uuid_getvar $uuid nexvary_recording_asked") == true ]]
        fs "uuid_recv_dtmf $uuid 1" >/dev/null
        sleep 2
    else
        [[ $(fs "uuid_getvar $uuid nexvary_recording_asked") == _undef_ ]]
    fi
    remote=$(fs 'show channels as csv' | grep -E '^[0-9a-f-]{36},' | cut -d, -f1 |grep -v "$uuid")
    [[ $remote =~ ^[a-f0-9-]{36}$ ]]
    if [[ $vote != none ]]; then
        fs "uuid_recv_dtmf $remote $vote" >/dev/null
        sleep 1
    fi
    echo "caller=$(fs "uuid_getvar $uuid nexvary_recording_caller") peer=$(fs "uuid_getvar $remote nexvary_recording_peer") started=$(fs "uuid_getvar $uuid nexvary_recording_started")"
    verify_media "$uuid" "$remote" "$realm/$number"
    fs 'hupall NORMAL_CLEARING' >/dev/null
    sleep 1
    count=$(docker exec "$web" find /tmp/fs/recordings -name "$uuid.wav" |wc -l)
    echo "files=$count"
    if [[ $vote == 1 ]]; then
        [[ $count == 1 ]]
        docker exec "$web" python3 -c 'import wave,sys,struct
w=wave.open(sys.argv[1]); assert w.getnchannels()==2
n=w.getnframes(); assert n>4000
s=struct.unpack("<%dh"%(2*n),w.readframes(n)); assert all(max(s[i::2])>500 for i in [0,1])' "/tmp/fs/recordings/$id/$uuid.wav"
    else
        [[ $count == 0 ]]
    fi
}
configure
trial east 4101 1 5630
trial west 4101 none 5640
trial west 4102 1 5650
trial east 4102 none 5660
configure 1
trial east 4101 none 5670
trial east 4102 1 5684
trial east 4102 2 5694

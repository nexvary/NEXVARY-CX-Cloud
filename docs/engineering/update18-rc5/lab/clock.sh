#!/bin/bash
set -eu
[[ $(docker inspect -f '{{.HostConfig.NetworkMode}}' rc5-switch) == none ]]
[[ -z $(docker inspect -f '{{range .Mounts}}{{if eq .Type "bind"}}bind{{end}}{{end}}' rc5-switch) ]]
n=9200
while read -r d t zone start end prior tone; do
 n=$((n+1))
 [[ $n -ge ${1:-9201} ]] || continue
 docker exec -d -e FAKETIME="@$d $t" -e FAKETIME_DONT_FAKE_MONOTONIC=1 -e LD_PRELOAD=/tmp/lab/clock.so rc5-switch sh -c 'cd /tmp/lab; exec freeswitch -nonat -nf -nc -conf /tmp/lab/conf -log /tmp/lab/log -db /tmp/lab/db >clocklog 2>&1'
 docker exec rc5-switch sh -ec 'cd /tmp/lab
 n=$1
 for attempt in $(seq 1 40); do if fs_cli -x "sofia status" 2>/dev/null|grep -q RUNNING; then break; fi; sleep .2; done
 fs_cli -x "eval \${strftime(%Y-%m-%d_%H:%M)}" |head -1
 ./sipp 127.0.0.1:5090 -i 127.0.0.1 -p "$((n-2000))" -s "$n" -sf incoming.xml -rtp_echo -mi 127.0.0.1 -mp "$((n*2))" -m 1 -timeout 5 -nostdin >"c$n" 2>&1
 fs_cli -x "fsctl shutdown" >/dev/null
 for a in $(seq 1 60); do if ! test -f log/freeswitch.pid; then break; fi; sleep .1; done' sh "$n" </dev/null
 docker cp rc5-switch:/tmp/lab/$n.wav /tmp/tones5/
 echo "$n $zone $tone"
done </tmp/times5

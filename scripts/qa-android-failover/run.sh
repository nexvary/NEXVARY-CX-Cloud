#!/bin/sh
set -eu
cd /tmp
test "$(ls /sys/class/net)" = lo
export LD_LIBRARY_PATH=/lab/usr/lib/x86_64-linux-gnu:/lab/lib/x86_64-linux-gnu
export PATH="/lab/usr/bin:$PATH"
umask 077
sed 's/__TENANT__/synthetic/g;s/__CREDENTIAL__/fixture/g;s|__ENDPOINT__|http://127.0.0.1:8123|g' outbound-admission.lua > admit.lua
./mock >mock.log 2>&1 &
mock=$!
freeswitch -nonat -nf -conf /tmp -log /tmp -db /tmp -run /tmp >switch.log 2>&1 &
pid=$!
trap 'kill "$pid" "$mock" 2>/dev/null || true' EXIT
sleep 20
sipp -sf reject.xml -i 127.0.0.1 -p 5090 -m 1 -timeout 30 -nostdin >primary 2>&1 &
first=$!
sipp -sn uas -i 127.0.0.1 -p 5092 -mi 127.0.0.1 -mp 9100 -m 1 -timeout 30 -nostdin >backup 2>&1 &
second=$!
sleep 1
sipp 127.0.0.1:5080 -sn uac -s +201000000000 -i 127.0.0.1 -p 5062 -mi 127.0.0.1 -mp 8100 -m 1 -d 3000 -timeout 20 -nostdin >client 2>&1
wait "$first"
wait "$second"
sleep 2
for leg in primary backup client; do
    grep -Eq 'Successful call.*[|] +1 *$' "$leg"
done
test "$(grep -c '^admitted$' mock.log)" = 2
test "$(wc -l < /tmp/cdr-csv/Master.csv)" = 1
grep -Ex '[a-f0-9-]{36},22222222-2222-4222-8222-222222222222,[1-9][0-9]*,NORMAL_CLEARING' /tmp/cdr-csv/Master.csv

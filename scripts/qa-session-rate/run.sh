#!/bin/sh
# Execute only in a disposable container with no network and an empty /tmp.
set -eu
cd /tmp
test "$(ls /sys/class/net)" = lo
export LD_LIBRARY_PATH=/lab/usr/lib/x86_64-linux-gnu:/lab/lib/x86_64-linux-gnu
export PATH="/lab/usr/bin:$PATH"
sipp -sd uac > client.xml 2>&1 || test "$?" = 99
sipp -sd uas > server.xml 2>&1 || test "$?" = 99
sed '/CSeq: 1 INVITE/a\      Privacy: id\n      X-Nexvary-Privacy: id
s/\[media_port\]/8000/g' client.xml > uac.xml
sed 's/\[media_port\]/9000/g' server.xml > uas.xml
sed 's/__TENANT__/synthetic/g;s/__CREDENTIAL__/fixture/g;s|__ENDPOINT__|http://127.0.0.1:8123|g' outbound-admission.lua > admit.lua
umask 077
test -n "${FREESWITCH_ESL_PASSWORD:?}"
sed -i '/<section name="configuration">/a <configuration name="event_socket.conf"><settings><param name="listen-ip" value="127.0.0.1"/><param name="listen-port" value="8021"/><param name="password" value="'"$FREESWITCH_ESL_PASSWORD"'"/></settings></configuration>
/<configuration name="modules.conf"><modules>/a <load module="mod_event_socket"/>
' freeswitch.xml
./mock >mock.log 2>&1 &
mock=$!
freeswitch -nonat -nf -conf /tmp -log /tmp -db /tmp -run /tmp >switch.log 2>&1 &
fs=$!
trap 'kill "$fs" "$mock" 2>/dev/null || true' EXIT
sleep 35
check_esl() {
    fs_cli -H 127.0.0.1 -P 8021 -p "$FREESWITCH_ESL_PASSWORD" -x status | grep -q '^UP '
}
check_esl
if [ "${1:-matrix}" = pilot ]; then
    . ./pilot.sh
    exit 0
fi
if [ "${1:-matrix}" = soak ]; then
    . ./soak.sh
    exit 0
fi
result=0
for n in 10 25 50 100; do
    kill -0 "$fs" "$mock"
    mkdir "$n"
    cd "$n"
    sipp -sf /tmp/uas.xml -i 127.0.0.1 -p 5090 -mi 127.0.0.1 -mp 9100 -m 250 -timeout 65 -trace_err -nostdin >uas 2>&1 &
    server=$!
    sleep 1
    sipp 127.0.0.1:5080 -sf /tmp/uac.xml -s +201000000000 -i 127.0.0.1 -p 5062 -mi 127.0.0.1 -mp 8100 -m 250 -r 15 -l "$n" -d $((n*80)) -timeout 60 -trace_err -nostdin >uac 2>&1 || result=1
    wait "$server" || result=1
    echo "target=$n"
    grep -E 'Successful call|Failed call|Peak was' uac uas || result=1
    grep -q "Peak was $n calls," uac || result=1
    for f in uac uas; do
        grep -Eq 'Successful call.*[|] +250 *$' "$f" || result=1
        grep -Eq 'Failed call.*[|] +0 *$' "$f" || result=1
    done
    cd ..
done
test "$(grep -c '^admitted$' mock.log)" = 1000 || result=1
if grep -E 'Throttle Error|Over Session Rate' switch.log; then result=1; fi
exit "$result"

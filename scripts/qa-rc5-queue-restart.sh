#!/usr/bin/env bash
# Run from repository root with a trusted installed x86-64 SIPp, Docker and Python.
# No host networking or mounts, no live telephone interfaces or contact data.
set -euo pipefail
umask 077
isolated=$(mktemp -d)
image=ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8
c=$(docker run --pull=never --network none --detach --entrypoint sleep "$image" 240)
trap 'docker rm -fv "$c" >/dev/null; rm -rf -- "$isolated"' EXIT
[[ $(docker inspect -f '{{.HostConfig.NetworkMode}}' "$c") == none ]]
bin=$(command -v sipp)
cp -L "$bin" "$isolated/peer"
ldd "$bin" | awk '/=> \// {print $3}' | while read -r lib; do cp -L "$lib" "$isolated/"; done
cp -L /lib64/ld-linux-x86-64.so.2 "$isolated/"
cat >"$isolated/sipp" <<'PEER'
#!/bin/sh
exec /tmp/lab/ld-linux-x86-64.so.2 --library-path /tmp/lab /tmp/lab/peer "$@"
PEER
chmod 700 "$isolated/sipp"
cp resources/pbx/queue-entry.lua "$isolated/"
cat >"$isolated/setup" <<'SETUP'
set -eu
cd /tmp/lab
cp -r /usr/share/nexvary/freeswitch-defaults conf
cd conf
printf '<configuration name="modules.conf"><modules>\n' >autoload_configs/modules.conf.xml
for name in console commands dptools dialplan_xml sofia lua sndfile tone_stream callcenter event_socket voicemail spandsp;do echo "<load module=\"mod_$name\"/>" >>autoload_configs/modules.conf.xml;done
echo '</modules></configuration>' >>autoload_configs/modules.conf.xml
sed -i 's/stun:stun.freeswitch.org/127.0.0.1/g' vars.xml
cat >autoload_configs/sofia.conf.xml <<'EOF'
<configuration name="sofia.conf"><global_settings/><profiles><profile name="lab"><settings>
<param name="sip-ip" value="127.0.0.1"/><param name="rtp-ip" value="127.0.0.1"/><param name="sip-port" value="5090"/>
<param name="context" value="lab"/><param name="dialplan" value="XML"/><param name="auth-calls" value="false"/>
<param name="inbound-codec-prefs" value="PCMU,PCMA"/><param name="outbound-codec-prefs" value="PCMU,PCMA"/>
</settings></profile></profiles></configuration>
EOF
cat >autoload_configs/callcenter.conf.xml <<'EOF'
<configuration name="callcenter.conf"><settings/><queues><queue name="nexvary-q-aaaa@lab.invalid">
<param name="strategy" value="longest-idle-agent"/><param name="moh-sound" value="tone_stream://%(800,200,440)"/>
<param name="max-wait-time" value="45"/></queue></queues>
<agents><agent name="qa" type="callback" contact="sofia/lab/202@127.0.0.1:5092" status="Available"/></agents>
<tiers><tier agent="qa" queue="nexvary-q-aaaa@lab.invalid" level="1" position="1"/></tiers></configuration>
EOF
mkdir -p saved
mv dialplan/*.xml saved/
cat > dialplan/lab.xml <<'EOF'
<include>
<context name="lab"><extension name="offer"><condition field="destination_number" expression="^9000$">
<action application="answer"/>
<action application="lua" data="/tmp/lab/queue-entry.lua nexvary-q-aaaa@lab.invalid 1 - _continue_ lab.invalid"/>
<action application="callcenter" data="nexvary-q-aaaa@lab.invalid"/>
<action application="hangup"/>
</condition></extension></context>
</include>
EOF
SETUP
cat >"$isolated/call" <<'CALL'
#!/bin/sh
cd /tmp/lab
./sipp 127.0.0.1:5090 -i 127.0.0.1 -p 5091 -s 9000 -sn uac -m 1 -d 25000 -timeout 32 -nostdin >caller4 2>&1
CALL
docker cp "$isolated" "$c:/tmp/lab"
docker exec "$c" sh -ec 'cd /tmp/lab; sh setup; ./sipp -sd uas >uas.xml || test "$?" = 99; grep -q "recv request=" uas.xml'
docker exec -d "$c" sh -ec 'cd /tmp/lab; exec freeswitch -nonat -nf -nc -conf /tmp/lab/conf -log /tmp/lab/log -db /tmp/lab/db >fslog 2>&1'
x(){ docker exec "$c" sh -ec "cd /tmp/lab; $1"; }
bg(){ docker exec -d "$c" sh -ec "cd /tmp/lab; $1"; }
s(){ x "fs_cli -x '$1'"; }
q='nexvary-q-aaaa@lab.invalid'
waitfor(){
 for n in {1..45}; do if s "$1" 2>/dev/null|grep -q "$2"; then return; fi; sleep .25; done
 echo "FAILED $1"; return 1
}
waitfor 'show channels count' '0 total'
x 'sed "/<send retrans=/i\  <pause milliseconds=\"10000\"/>" uas.xml >ring.xml'
bg './sipp -i 127.0.0.1 -p 5092 -sf ring.xml -m 1 -timeout 17 -nostdin >peer1 2>&1'
s 'callcenter_config agent set status qa Available'
sleep 1; bg 'sh call'
waitfor "callcenter_config queue list members $q" 'Trying'
echo "PASS SIPp caller offered"
bg 'sed "s/5091/5093/;s/caller4/caller5/" call |sh'
sleep 1
waitfor 'show channels count' '2 total'
x 'kill -9 "$(cat log/freeswitch.pid)"'
echo "Killed isolated switch while agent rang"
sleep 2
bg 'exec freeswitch -nonat -nf -nc -conf /tmp/lab/conf -log /tmp/lab/log -db /tmp/lab/db >fslog2 2>&1'
waitfor 'show channels count' '0 total'
s 'callcenter_config agent set status qa Available'
bg './sipp -i 127.0.0.1 -p 5094 -sn uas -m 1 -timeout 25 -nostdin >peer2 2>&1'
s 'callcenter_config agent set contact qa sofia/lab/202@127.0.0.1:5094'
sleep 1
bg 'sed "s/5091/5095/;s/25000/5000/;s/caller4/caller6/" call |sh'
waitfor "callcenter_config queue list members $q" 'Answered'
echo "PASS fresh caller answered"
waitfor 'show channels count' '0 total'
echo "PASS zero live channels"
x 'grep -Eq "Successful call.*\|[[:space:]]*1[[:space:]]*$" caller6'
docker cp "$c:/tmp/lab/db/nexvary_queue_slots.db" "$isolated/observed.db"
python3 - "$isolated/observed.db" <<'PY'
import sqlite3, sys
db = sqlite3.connect(sys.argv[1])
assert db.execute('select count(*) from slots').fetchone() == (0,)
assert dict(db.execute('select state,count(*) from attempts group by state')) == {'completed':1,'unconfirmed':1}
assert db.execute("select count(*) from offer_history where phase='OFFERED'").fetchone()==(1,)
print("PASS 1 interrupted offer retained, 1 new completed, 0 stale slots. No failover claim.")
PY

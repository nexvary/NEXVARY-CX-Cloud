#!/bin/sh
set -eu
test -f /.dockerenv && test "${CX_MANAGED_WEB_LAB:-}" = ephemeral && test -s /tmp/esl || exit 1
cp -r /usr/share/nexvary/freeswitch-defaults /tmp/fs
cd /tmp/fs
sed -i 's/local_ip_v4=auto/local_ip_v4=127.0.0.1/g; s/host:.*freeswitch.org/127.0.0.1/g; s/stun:.*freeswitch.org/127.0.0.1/g' vars.xml
cat >autoload_configs/modules.conf.xml <<'XML'
<configuration name="modules.conf"><modules>
<load module="mod_console"/>
<load module="mod_event_socket"/>
<load module="mod_sofia"/>
<load module="mod_commands"/>
<load module="mod_dialplan_xml"/>
<load module="mod_xml_cdr"/>
<load module="mod_lua"/>
</modules></configuration>
XML
cat >autoload_configs/event_socket.conf.xml <<'XML'
<configuration name="event_socket.conf"><settings>
<param name="listen-ip" value="127.0.0.1"/>
<param name="listen-port" value="8021"/>
<param name="password" value="__LAB_ESL__"/>
</settings></configuration>
XML
cat >autoload_configs/sofia.conf.xml <<'XML'
<configuration name="sofia.conf"><profiles><profile name="external">
<gateways>
<X-PRE-PROCESS cmd="exec" data="/usr/bin/curl -fsS http://127.0.0.1:8851/"/>
</gateways>
<settings>
<param name="sip-ip" value="127.0.0.1"/>
<param name="rtp-ip" value="127.0.0.1"/>
<param name="sip-port" value="5080"/>
<param name="context" value="public"/>
</settings></profile></profiles></configuration>
XML
sed -i "s/__LAB_ESL__/$(cat /tmp/esl)/" autoload_configs/event_socket.conf.xml
exec freeswitch -nf -nonat -conf /tmp/fs -log /tmp/fslog -db /tmp/db -run /tmp/run

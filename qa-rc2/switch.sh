#!/bin/sh
set -eu
test -f /.dockerenv && test "${CX_MANAGED_WEB_LAB:-}" = ephemeral && test -s /tmp/esl || exit 1
cp -r /usr/share/nexvary/freeswitch-defaults/. /tmp/fs/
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
<load module="mod_dptools"/>
<load module="mod_loopback"/>
<load module="mod_tone_stream"/>
<load module="mod_sndfile"/>
<load module="mod_local_stream"/>
<load module="mod_callcenter"/>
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
</gateways>
<settings>
<param name="sip-ip" value="127.0.0.1"/>
<param name="rtp-ip" value="127.0.0.1"/>
<param name="sip-port" value="5080"/>
<param name="context" value="public"/>
<param name="outbound-codec-prefs" value="PCMU"/>
</settings></profile>
<profile name="agents"><settings>
<param name="sip-ip" value="127.0.0.1"/>
<param name="rtp-ip" value="127.0.0.1"/>
<param name="sip-port" value="5081"/>
<param name="context" value="probe"/>
<param name="auth-calls" value="false"/>
<param name="inbound-codec-prefs" value="PCMU"/>
</settings></profile></profiles></configuration>
XML
sed -i "s/__LAB_ESL__/$(cat /tmp/esl)/" autoload_configs/event_socket.conf.xml
cat >dialplan/probe.xml <<'XML'
<include>
<context name="probe"><extension name="delayed">
<condition field="destination_number" expression="^8999$">
<action application="ring_ready"/>
<action application="sleep" data="10000"/>
<action application="hangup" data="NO_ANSWER"/>
</condition></extension><extension name="synthetic">
<condition field="destination_number" expression="^8[0-9]+$">
<action application="set" data="loopback_bowout=false"/>
<action application="sleep" data="500"/>
<action application="answer"/>
<action application="sleep" data="30000"/>
</condition></extension></context>
</include>
XML
exec freeswitch -nf -nonat -conf /tmp/fs -log /tmp/fslog -db /tmp/db -run /tmp/run

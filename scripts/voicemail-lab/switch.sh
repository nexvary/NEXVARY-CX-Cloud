#!/bin/sh
set -eu
test -f /.dockerenv && test "${CX_VM_LAB:-}" = ephemeral && test -s /tmp/esl || exit 1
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
<load module="mod_dptools"/>
<load module="mod_sndfile"/>
<load module="mod_tone_stream"/>
<load module="mod_say_en"/>
<load module="mod_voicemail"/>
</modules></configuration>
XML
cat >autoload_configs/event_socket.conf.xml <<'XML'
<configuration name="event_socket.conf"><settings>
<param name="listen-ip" value="127.0.0.1"/>
<param name="listen-port" value="8021"/>
<param name="password" value="__LAB_ESL__"/>
</settings></configuration>
XML
sed -i "s/__LAB_ESL__/$(cat /tmp/esl)/" autoload_configs/event_socket.conf.xml
cat >autoload_configs/sofia.conf.xml <<'XML'
<configuration name="sofia.conf"><profiles>
<profile name="caller"><settings>
<param name="sip-ip" value="127.0.0.1"/>
<param name="rtp-ip" value="127.0.0.1"/>
<param name="sip-port" value="5080"/>
<param name="context" value="invalid"/>
<param name="outbound-codec-prefs" value="PCMU"/>
</settings></profile>
<profile name="recipient"><settings>
<param name="sip-ip" value="127.0.0.1"/>
<param name="rtp-ip" value="127.0.0.1"/>
<param name="sip-port" value="5082"/>
<param name="context" value="vm-lab.pbx"/>
<param name="inbound-codec-prefs" value="PCMU"/>
</settings></profile>
</profiles></configuration>
XML
cat >directory/voicemail.xml <<'XML'
<include>
<domain name="vm-lab.pbx"><groups><group name="default"><users>
<user id="4101"><params><param name="vm-password" value="__PIN__"/></params></user>
</users></group></groups></domain>
</include>
XML
sed -i "s/__PIN__/$(od -An -N4 -tu4 /dev/urandom | tr -d ' ')/" directory/voicemail.xml
cat >dialplan/voicemail.xml <<'XML'
<include>
<context name="vm-lab.pbx"><extension name="synthetic">
<condition field="destination_number" expression="^4101$">
<action application="answer"/>
<action application="set" data="sound_prefix=$${sounds_dir}/en/us/callie"/>
<action application="set" data="sound_prefix_enforced=true"/>
<action application="voicemail" data="default vm-lab.pbx 4101"/>
</condition></extension></context>
</include>
XML
exec freeswitch -nf -nonat -conf /tmp/fs -log /tmp/fslog -db /tmp/db -run /tmp/run

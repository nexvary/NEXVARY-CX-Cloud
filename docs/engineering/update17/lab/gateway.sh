test -f /.dockerenv && test "$PWD" = /tmp/fs && test "${CX_MANAGED_WEB_LAB:-}" = ephemeral || exit 1
sed -i "/<gateways>/a <gateway name=\"nexvary-$(cat gateway)\"><param name=\"proxy\" value=\"127.0.0.1:5610\"/><param name=\"register\" value=\"false\"/><param name=\"caller-id-in-from\" value=\"true\"/></gateway>" autoload_configs/sofia.conf.xml
cat >autoload_configs/xml_cdr.conf.xml <<XML
<configuration name="xml_cdr.conf"><settings>
<param name="url" value="http://127.0.0.1:8844/webhooks/freeswitch/cdr"/>
<param name="cred" value="nexvary:$(cat cdr)"/>
<param name="encode" value="true"/><param name="log-b-leg" value="false"/>
</settings></configuration>
XML
exec freeswitch -nf -nonat -conf /tmp/fs -log /tmp/fslog -db /tmp/db -run /tmp/run

#!/bin/bash
set -euo pipefail
lab=$(realpath "${1:?SIPp root}")
test -x "$lab/usr/bin/sipp"
cd "$(dirname "$0")"
tmp=$(mktemp -d)
trap 'rm -f "$tmp/mock" "$tmp/freeswitch.xml"; rmdir "$tmp"' EXIT
# Explicitly authorize ordinary calls only in this isolated fixture.
sed 's/\&privacy=1/\&privacy=0/' ../qa-session-rate/mock.c | cc -Wall -Wextra -O2 -x c -o "$tmp/mock" -
python3 - "$tmp/freeswitch.xml" <<'PY'
from pathlib import Path
import sys
import xml.etree.ElementTree as ET
tree = ET.parse('../qa-session-rate/freeswitch.xml')
config = tree.find('./section')
ET.SubElement(config.find('.//modules'), 'load', module='mod_cdr_csv')
csv = ET.SubElement(config, 'configuration', name='cdr_csv.conf')
settings = ET.SubElement(csv, 'settings')
for key, value in [('log-base', '/tmp'), ('legs', 'a'), ('default-template', 'lab')]:
    ET.SubElement(settings, 'param', name=key, value=value)
ET.SubElement(ET.SubElement(csv, 'templates'), 'template', name='lab').text = '${uuid},${nexvary_gateway_id},${billsec},${hangup_cause}'
backup = '22222222-2222-4222-8222-222222222222'
gateway = ET.SubElement(config.find('.//gateways'), 'gateway', name='nexvary-'+backup)
for key, value in [('proxy', '127.0.0.1:5092'), ('register', 'false'), ('username', 'fixture')]:
    ET.SubElement(gateway, 'param', name=key, value=value)
dial = tree.find('.//condition')
dial.insert(0, ET.Element('action', application='set', data='continue_on_fail=true'))
dial.insert(1, ET.Element('action', application='set', data='hangup_after_bridge=true'))
ET.SubElement(dial, 'action', application='set', data='nexvary_outbound_target=sofia/gateway/nexvary-'+backup+'/+201000000000')
ET.SubElement(dial, 'action', application='lua', data='/tmp/admit.lua')
tree.write(sys.argv[1])
PY
id=$(docker create --network none --cpus 1 --memory 1g --entrypoint /bin/sh ghcr.io/nexvary/nexvary-cx-freeswitch:1.10.11 /tmp/run.sh)
echo "Lab container $id"
docker cp "$lab" "$id:/lab"
for file in "$tmp/mock" "$tmp/freeswitch.xml" run.sh reject.xml ../../resources/pbx/outbound-admission.lua; do
    docker cp "$file" "$id:/tmp/"
done
docker start -a "$id"

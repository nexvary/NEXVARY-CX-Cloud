#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
docker build -t endpoint - <<'EOF'
FROM debian:bookworm-slim
RUN apt-get update -qq && apt-get install --no-install-recommends -y python3 sip-tester
EOF
cc -o mock ../../../scripts/qa-session-rate/mock.c
sed 's/__TENANT__/synthetic/g;s/__CREDENTIAL__/fixture/g;s|__ENDPOINT__|http://127.0.0.1:8123|g' ../../../resources/pbx/outbound-admission.lua >admit.lua
id=$(docker create --network none --entrypoint /bin/sh ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8 -ec 'cd /tmp; ./mock & exec freeswitch -nf -nonat -conf /tmp -log /tmp -run /tmp -db /tmp')
trap 'docker rm -f "$id" >/dev/null' EXIT
for file in mock admit.lua freeswitch.xml; do docker cp "$file" "$id:/tmp/"; done
docker start "$id"
sleep 35
for mode in internal outbound; do
  for codec in 0 8; do
    docker run --rm --network "container:$id" -v "$PWD:/fixture:ro" endpoint python3 /fixture/endpoints.py "$mode" "$codec"
    sleep 2
    docker cp "$id:/tmp/$mode.wav" result.wav
    docker run --rm --network none -v "$PWD:/fixture:ro" endpoint python3 /fixture/endpoints.py verify /fixture/result.wav
    docker exec "$id" rm "/tmp/$mode.wav"
  done
done

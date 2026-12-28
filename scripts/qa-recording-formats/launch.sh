#!/bin/sh
set -eu
lab=$(realpath "${1:?SIPp root}")
output=$(realpath "${2:?empty output directory}")
test -d "$output"
test -z "$(ls -A "$output")"
cd "$(dirname "$0")"
id=$(docker create --network none --cpus 1 --memory 1g --entrypoint /bin/sh ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8 /tmp/capture.sh)
trap 'docker rm -f "$id" >/dev/null' EXIT
echo "Container $id"
docker cp "$lab" "$id:/lab"
docker cp freeswitch.xml "$id:/tmp/"
docker cp capture.sh "$id:/tmp/"
docker start -a "$id"
docker cp "$id:/tmp/capture.wav" "$output/pcm.wav"
docker cp "$id:/tmp/capture.ul" "$output/source.ul"
ffmpeg -loglevel error -f mulaw -ar 8000 -ac 1 -i "$output/source.ul" -c:a copy "$output/mulaw.wav"

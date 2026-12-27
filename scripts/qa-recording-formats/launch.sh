#!/bin/sh
set -eu
lab=$(realpath "${1:?SIPp root}")
output=$(realpath "${2:?empty output directory}")
test -d "$output"
test -z "$(ls -A "$output")"
cd "$(dirname "$0")"
id=$(docker create --network none --cpus 1 --memory 1g --entrypoint /bin/sh ghcr.io/nexvary/nexvary-cx-freeswitch:1.10.11 /tmp/capture.sh)
echo "Container $id"
docker cp "$lab" "$id:/lab"
docker cp freeswitch.xml "$id:/tmp/"
docker cp capture.sh "$id:/tmp/"
docker start -a "$id"
docker cp "$id:/tmp/capture.wav" "$output/pcm.wav"
docker cp "$id:/tmp/capture.ul" "$output/source.ul"
ffmpeg -loglevel error -f mulaw -ar 8000 -ac 1 -i "$output/source.ul" -c:a copy "$output/mulaw.wav"

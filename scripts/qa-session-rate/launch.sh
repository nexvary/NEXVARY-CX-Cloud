#!/bin/sh
# Supply a directory containing an unpacked Debian SIPp and its runtime libraries.
set -eu
lab=$(realpath "${1:?supply SIPp root}")
cd "$(dirname "$0")"
test -x "$lab/usr/bin/sipp"
tmp=$(mktemp -d)
trap 'rm -f "$tmp/mock"; rmdir "$tmp"' EXIT
cc -Wall -Wextra -O2 -o "$tmp/mock" mock.c
id=$(docker create --network none --memory 1g --cpus 2 --entrypoint /bin/sh ghcr.io/nexvary/nexvary-cx-freeswitch:1.10.11 /tmp/run.sh)
echo "Lab container $id"
docker cp "$lab" "$id:/lab"
for file in "$tmp/mock" freeswitch.xml run.sh ../../resources/pbx/outbound-admission.lua; do
    docker cp "$file" "$id:/tmp/"
done
docker start -a "$id"

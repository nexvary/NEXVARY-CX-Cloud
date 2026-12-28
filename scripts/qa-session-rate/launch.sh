#!/bin/sh
# Supply a directory containing an unpacked Debian SIPp and its runtime libraries.
set -eu
lab=$(realpath "${1:?supply SIPp root}")
cd "$(dirname "$0")"
test -x "$lab/usr/bin/sipp"
tmp=$(mktemp -d)
trap 'rm -f "$tmp/mock"; rmdir "$tmp"' EXIT
cc -Wall -Wextra -O2 -o "$tmp/mock" mock.c
mode=${2:-matrix}
case "$mode" in matrix|soak|pilot) ;; *) exit 2 ;; esac
FREESWITCH_ESL_PASSWORD=$(openssl rand -hex 24)
export FREESWITCH_ESL_PASSWORD
id=$(docker create -e FREESWITCH_ESL_PASSWORD --network none --memory 1g --cpus 2 --entrypoint /bin/sh ghcr.io/nexvary/nexvary-cx-freeswitch:1.10.11 /tmp/run.sh "$mode")
echo "Lab container $id"
docker cp "$lab" "$id:/lab"
for file in "$tmp/mock" freeswitch.xml run.sh soak.sh pilot.sh ../../resources/pbx/outbound-admission.lua; do
    docker cp "$file" "$id:/tmp/"
done
if [ "$mode" = soak ]; then
    docker start "$id"
else
    if [ "$mode" = pilot ]; then
        docker inspect --format 'Image={{.Image}} network={{.HostConfig.NetworkMode}}' "$id"
        docker start -a "$id"
        test "$(docker inspect --format '{{.State.ExitCode}}' "$id")" = 0
        docker rm "$id" >/dev/null
    else
        docker start -a "$id"
    fi
fi

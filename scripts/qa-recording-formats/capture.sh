#!/bin/sh
set -eu
cd /tmp
test "$(ls /sys/class/net)" = lo
export PATH="/lab/usr/bin:$PATH"
export LD_LIBRARY_PATH=/lab/usr/lib/x86_64-linux-gnu:/lab/lib/x86_64-linux-gnu
umask 077
# Only an internal synthetic tone is recorded. No gateway or carrier exists in this fixture.
freeswitch -nonat -nf -conf /tmp -log /tmp -db /tmp -run /tmp >switch.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 15
sipp 127.0.0.1:5080 -sn uac -s 1010 -i 127.0.0.1 -p 5062 -mi 127.0.0.1 -mp 8100 -rtp_echo -m 1 -d 4500 -timeout 15 -nostdin >uac 2>&1
grep -E 'Successful call|Failed call' uac
test -s capture.wav
test -s capture.ul

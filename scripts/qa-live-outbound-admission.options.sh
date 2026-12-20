#!/usr/bin/env bash
# Local SIPp regression, network-disabled container only. One health probe
# must not consume the invitation budget of the next ordinary call.
set -euo pipefail
[[ $(ls /sys/class/net) == lo ]] || { echo 'Requires loopback only'; exit 1; }
source scripts/qa-live-outbound-admission.wait.sh
test_dir=$(mktemp -d)
client=()
pids=()
cleanup() {
    for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; done
    rm -rf "$test_dir"
}
trap cleanup EXIT
# Minimal lab images do not include iproute2.
if ! command -v ss >/dev/null; then
    ss() { awk '$2 == "0100007F:15EA" {print $2}' /proc/net/udp; }
fi
head -c 8000 /dev/zero > "$test_dir/550.ulaw"
for count in 2 1; do
    peer 5610 9700 "$count" scripts/qa-live-outbound-admission.xml
    python3 - "$count" <<'PY'
import socket
import sys
import time

with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as sock:
    sock.bind(('127.0.0.1', 0))
    sock.settimeout(2)
    local = f'127.0.0.1:{sock.getsockname()[1]}'

    def send(method, key, tag='', seq=1):
        sdp = ('v=0\r\no=test 1 1 IN IP4 127.0.0.1\r\ns=test\r\nc=IN IP4 127.0.0.1\r\n'
               't=0 0\r\nm=audio 9998 RTP/AVP 0\r\n') if method == 'INVITE' else ''
        msg = (f'{method} sip:lab@127.0.0.1 SIP/2.0\r\n'
               f'Via: SIP/2.0/UDP {local};branch=z9hG4bK-{method}-{key}\r\n'
               f'From: <sip:test@lab.invalid>;tag={key}\r\nTo: <sip:lab@lab.invalid>{tag}\r\n'
               f'Contact: <sip:test@{local}>\r\nCall-ID: {key}@lab.invalid\r\n'
               f'CSeq: {seq} {method}\r\nContent-Type: application/sdp\r\nContent-Length: {len(sdp)}\r\n\r\n{sdp}')
        sock.sendto(msg.encode(), ('127.0.0.1', 5610))
        if method == 'ACK':
            return
        reply = sock.recv(4096).decode()
        if not reply.startswith('SIP/2.0 200') or f'Call-ID: {key}@lab.invalid' not in reply:
            raise RuntimeError('Missing matching response')
        if method == 'INVITE':
            return ';tag=' + reply.split('To: ')[1].split('\r')[0].split(';tag=')[1]

    for i in range(int(sys.argv[1])):
        send('OPTIONS', f'probe{i}')
        tag = send('INVITE', f'call{i}')
        send('ACK', f'call{i}', tag)
        time.sleep(.1)
        send('BYE', f'call{i}', tag, 2)
PY
    finish_gateway_peer "${pids[-1]}" "$count"
    mv "$test_dir/peer-5610.messages" "$test_dir/$count.messages"
done
echo 'PASS OPTIONS before two calls and before a fresh single call, exact INVITE/ACK/BYE counts'

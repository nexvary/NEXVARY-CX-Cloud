"""Synthetic, isolated two-leg Sofia bridge. No carrier or registration required."""
import math
import os
from pathlib import Path
import re
import select
import socket
import struct
import subprocess
import tempfile
import time
import uuid


def ulaw(value):
    biased = min(32635, abs(value)) + 132
    exponent = biased.bit_length() - 8
    return ~(128 * (value < 0) | (exponent << 4) | ((biased >> (exponent + 3)) & 15)) & 255


def tone(hz):
    return bytes(ulaw(round(8000 * math.sin(2 * math.pi * hz * i / 8000))) for i in range(160))


def udp(ip):
    sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    sock.bind((ip, 0))
    return sock


class Endpoint:
    def __init__(self, ip, number, freq, other):
        self.ip, self.number = ip, number
        self.sip, self.rtp = udp(ip), udp(ip)
        self.uri = f'{number}@{ip}:{self.sip.getsockname()[1]}'
        self.payload = tone(freq)
        expected = tone(other)
        self.samples = expected + expected
        self.destination = None
        self.received = set()
        self.sequence = 0
        self.acked = False

    def reply(self):
        raw, sender = self.sip.recvfrom(65535)
        msg = raw.decode('ascii', 'replace')
        method = msg.split(' ')[0]
        if method == 'ACK':
            self.acked = True
            return
        if method not in ['INVITE', 'BYE', 'OPTIONS']:
            return
        headers = []
        for label in ['Via', 'From', 'To', 'Call-ID', 'CSeq']:
            field = re.search('(?im)^' + label + r':[^\r\n]+', msg)[0]
            if label == 'To' and ';tag=' not in field:
                field += f';tag=lab{self.number}'
            headers.append(field)
        body = ''
        if method == 'INVITE':
            # Only ever return media to this guest.
            port = int(re.search(r'm=audio (\d+) RTP/AVP[ ]', msg)[1])
            self.destination = (self.ip, port)
            body = (f'v=0\r\no=lab 1 1 IN IP4 {self.ip}\r\ns=lab\r\nc=IN IP4 {self.ip}\r\nt=0 0\r\n'
                    f'm=audio {self.rtp.getsockname()[1]} RTP/AVP 0\r\na=rtpmap:0 PCMU/8000\r\na=ptime:20\r\na=sendrecv\r\n')
        response = '\r\n'.join(['SIP/2.0 200 OK', *headers, f'Contact: <sip:{self.uri}>',
                                'Content-Type: application/sdp', f'Content-Length: {len(body)}', '', body])
        self.sip.sendto(response.encode(), sender)

    def transmit(self):
        if self.destination:
            self.sequence += 1
            header = struct.pack('!BBHII', 128, 0, self.sequence, 160 * self.sequence, self.number)
            self.rtp.sendto(header + self.payload, self.destination)

    def receive(self):
        packet = self.rtp.recv(4096)
        if len(packet) >= 172 and packet[1] & 127 == 0 and packet[-160:] in self.samples:
            self.received.add(packet[2:4])


def exercise():
    assert socket.gethostname() == 'cx-isolated' and os.geteuid() == 0
    panel = Path('/root/lab/panel')
    expected = next(panel / name for name in ('brand', 'final', 'next', 'target') if (panel / name).is_file())
    revision = expected.read_text().strip()
    assert re.fullmatch('[0-9a-f]{40}', revision)
    assert revision == Path('/etc/nexvary/installed_revision').read_text().strip()
    print('PASS post-boot media source revision', revision)
    with tempfile.TemporaryDirectory() as tmp:
        conf = Path('/etc/nexvary/freeswitch.conf').read_text()
        password = re.search(r'(?m)^FREESWITCH_ESL_PASSWORD=([0-9a-f]{48})$', conf)[1]
        (Path(tmp) / '.fs_cli_conf').write_text('[default]\nhost => 127.0.0.1\nport => 8021\npassword => ' + password + '\n')

        def cli(command):
            return subprocess.check_output(['fs_cli', '-x', command], env={**os.environ, 'HOME': tmp},
                                           stderr=subprocess.DEVNULL, timeout=8, text=True).strip()

        ip = cli('global_getvar local_ip_v4')
        assert ip.startswith('10.0.2.') and socket.inet_ntoa(socket.inet_aton(ip)) == ip
        left = Endpoint(ip, 109, 400, 800)
        right = Endpoint(ip, 110, 800, 400)
        legs = [left, right]
        call_id = str(uuid.uuid4())
        flags = '{origination_uuid=' + call_id + ',originate_timeout=8,absolute_codec_string=PCMU}'
        job = cli(f'bgapi originate {flags}sofia/internal/{left.uri} &bridge(sofia/internal/{right.uri})')
        assert '+OK' in job
        try:
            deadline = time.monotonic() + 12
            tick = time.monotonic()
            while time.monotonic() < deadline:
                if time.monotonic() >= tick:
                    for endpoint in legs:
                        endpoint.transmit()
                    tick += 0.02
                active, _, _ = select.select([s for e in legs for s in (e.sip, e.rtp)], [], [], 0.01)
                for endpoint in legs:
                    if endpoint.sip in active:
                        endpoint.reply()
                    if endpoint.rtp in active:
                        endpoint.receive()
                if all(e.acked and len(e.received) >= 50 for e in legs):
                    print('PASS isolated FreeSWITCH 109/110 SIP bridge, distinct PCMU tones both directions',
                          [len(e.received) for e in legs])
                    return
            raise RuntimeError('Missing tone or ACK: ' + str([(e.acked, len(e.received)) for e in legs]))
        finally:
            cli('uuid_kill ' + call_id)
            for e in legs:
                e.sip.close()
                e.rtp.close()


if __name__ == '__main__':
    exercise()

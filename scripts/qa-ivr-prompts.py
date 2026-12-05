"""Identify each synthetic locale-specific IVR prompt in the caller's received RTP."""

import math
from pathlib import Path
import runpy
import socket
import struct
import sys
import time
import wave

pcmu = runpy.run_path(str(Path(__file__).with_name('qa-pcmu-tone.py')))
PROMPTS = {
    'ar-greeting': 600, 'ar-invalid': 700, 'ar-exit': 800,
    'en-greeting': 900, 'en-invalid': 1000, 'en-exit': 1100,
}


def generate(directory):
    for label, frequency in PROMPTS.items():
        samples = [round(6000 * math.sin(math.tau * frequency * tick / 8000)) for tick in range(5600)]
        with wave.open(str(directory / f'{label}.wav'), 'wb') as audio:
            audio.setparams((1, 2, 8000, 0, 'NONE', 'not compressed'))
            audio.writeframes(struct.pack(f'<{len(samples)}h', *samples))


def verify(port, expected):
    segments = []
    last_match = 0
    with socket.socket(socket.AF_PACKET, socket.SOCK_DGRAM, socket.htons(0x0800)) as capture:
        print('READY', flush=True)
        deadline = time.monotonic() + 7
        while (remaining := deadline - time.monotonic()) > 0:
            capture.settimeout(remaining)
            try:
                packet, address = capture.recvfrom(65535)
            except TimeoutError:
                break
            if address[2] == socket.PACKET_OUTGOING:
                continue
            payload = pcmu['rtp_payload'](packet, port)
            if len(payload) != 160:
                continue
            samples = [pcmu['ulaw'](byte) for byte in payload]
            energy = sum(sample * sample for sample in samples)
            if energy < 160 * 500 ** 2:
                continue
            label = next((name for name, frequency in PROMPTS.items()
                          if pcmu['matches_tone'](samples, energy, frequency)), None)
            if label is None:
                continue
            now = time.monotonic()
            if segments and segments[-1][0] == label and now - last_match < .3:
                segments[-1][1] += 1
            else:
                segments.append([label, 1])
            last_match = now
    heard = [label for label, count in segments if count >= 10]
    if heard != expected:
        raise SystemExit(f'Expected synthetic prompts {expected}. Decoded {heard}.')
    print('Decoded expected RTP prompts: ' + ', '.join(heard))


if sys.argv[1] == 'generate':
    generate(Path(sys.argv[2]))
elif sys.argv[1] == 'verify':
    verify(int(sys.argv[2]), sys.argv[3:])
else:
    raise SystemExit('Expected generate or verify.')

"""Generate 8 kHz fixture audio and verify its frequency in received RTP."""

import math
import socket
import struct
import sys
import time
import wave


def generate(path, frequency):
    samples = [round(6000 * math.sin(math.tau * frequency * tick / 8000)) for tick in range(60 * 8000)]
    with wave.open(path, 'wb') as audio:
        audio.setparams((1, 2, 8000, 0, 'NONE', 'not compressed'))
        audio.writeframes(struct.pack(f'<{len(samples)}h', *samples))


def ulaw(byte):
    byte = ~byte & 0xff
    magnitude = (((byte & 15) * 8 + 132) << ((byte >> 4) & 7)) - 132
    return -magnitude if byte & 128 else magnitude


def rtp_payload(packet, port):
    if len(packet) < 40 or packet[0] >> 4 != 4 or packet[9] != 17:
        return b''
    ip_size = (packet[0] & 15) * 4
    if len(packet) < ip_size + 20 or struct.unpack_from('!H', packet, ip_size + 2)[0] != port:
        return b''
    udp_size = struct.unpack_from('!H', packet, ip_size + 4)[0]
    rtp = packet[ip_size + 8:ip_size + udp_size]
    if len(rtp) < 12 or rtp[0] >> 6 != 2 or rtp[1] & 127 != 0:
        return b''
    offset = 12 + (rtp[0] & 15) * 4
    if rtp[0] & 16:
        if len(rtp) < offset + 4:
            return b''
        offset += 4 + 4 * struct.unpack_from('!H', rtp, offset + 2)[0]
    end = len(rtp) - (rtp[-1] if rtp[0] & 32 else 0)
    return rtp[offset:end]


def matches_tone(samples, energy, frequency):
    angle = math.tau * frequency / 8000
    cosine = sum(sample * math.cos(angle * i) for i, sample in enumerate(samples))
    sine = sum(sample * math.sin(angle * i) for i, sample in enumerate(samples))
    return 2 * (cosine ** 2 + sine ** 2) / (160 * energy) > 0.80


def verify(port, seconds, frequency, forbidden_frequency=None, onset_limit=0):
    # SOCK_DGRAM on AF_PACKET omits the link-layer header. Ignore the outgoing
    # copy on loopback so each received RTP frame is counted once.
    with socket.socket(socket.AF_PACKET, socket.SOCK_DGRAM, socket.htons(0x0800)) as capture:
        started = time.monotonic()
        awaiting_onset = onset_limit > 0
        deadline = started + (onset_limit if awaiting_onset else seconds)
        frames = matches = forbidden = 0
        while (remaining := deadline - time.monotonic()) > 0:
            capture.settimeout(remaining)
            try:
                packet, address = capture.recvfrom(65535)
            except TimeoutError:
                break
            if address[2] == socket.PACKET_OUTGOING:
                continue
            payload = rtp_payload(packet, port)
            if len(payload) != 160:
                continue
            samples = [ulaw(byte) for byte in payload]
            energy = sum(sample * sample for sample in samples)
            audible = energy >= 160 * 500 ** 2
            matches_expected = audible and matches_tone(samples, energy, frequency)
            if awaiting_onset:
                if not matches_expected:
                    continue
                now = time.monotonic()
                elapsed = now - started
                if elapsed > onset_limit:
                    break
                print(f'RTP port {port}: {frequency} Hz started after {elapsed:.3f} s (limit {onset_limit:.3f} s).')
                awaiting_onset = False
                deadline = now + seconds
            frames += 1
            matches += matches_expected
            if audible and forbidden_frequency and matches_tone(samples, energy, forbidden_frequency):
                forbidden += 1
    if awaiting_onset:
        raise SystemExit(f'RTP port {port}: tone did not start within {onset_limit:.3f} s.')
    print(f'RTP port {port}: {matches}/{frames} PCMU frames matched the {frequency} Hz tone.')
    if forbidden_frequency:
        print(f'RTP port {port}: {forbidden} frames matched the forbidden {forbidden_frequency} Hz tone.')
    if frames < 20 or matches < 0.80 * frames or forbidden:
        raise SystemExit(1)


if __name__ == '__main__':
    mode = sys.argv[1]
    if mode == 'generate':
        generate(sys.argv[2], int(sys.argv[3]))
    elif mode == 'verify-hold':
        verify(int(sys.argv[2]), float(sys.argv[3]), int(sys.argv[4]), onset_limit=0.5)
    elif mode == 'verify':
        verify(int(sys.argv[2]), float(sys.argv[3]), int(sys.argv[4]), int(sys.argv[5]) if len(sys.argv) > 5 else None)
    else:
        raise SystemExit('Expected generate, verify, or verify-hold.')

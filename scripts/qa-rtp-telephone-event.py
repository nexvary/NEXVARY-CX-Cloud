"""Write a synthetic RTP telephone event capture for SIPp's media sender."""

import socket
import struct
import sys


def checksum(data):
    words = struct.unpack(f'!{len(data) // 2}H', data)
    total = sum(words)
    while total >> 16:
        total = (total & 0xffff) + (total >> 16)
    return ~total & 0xffff


path, digit = sys.argv[1:]
event = int(digit)
if not 0 <= event <= 9:
    raise ValueError('The IVR fixture requires a digit from 0 to 9.')

ethernet = bytes.fromhex('0200000000020200000000010800')
src = socket.inet_aton('192.0.2.1')
dst = socket.inet_aton('192.0.2.2')

with open(path, 'wb') as capture:
    capture.write(struct.pack('<IHHIIII', 0xa1b2c3d4, 2, 4, 0, 0, 65535, 1))
    for sequence, duration in enumerate((160, 320, 480, 640, 800, 960, 1120, 1280, 1280, 1280)):
        marker = 0x80 if sequence == 0 else 0
        end_flag = 0x80 if sequence >= 7 else 0
        rtp = struct.pack('!BBHIIBBH', 0x80, marker | 101, sequence, 8000, 0x4e455856, event, end_flag | 10, duration)
        udp_length = 8 + len(rtp)
        udp = struct.pack('!HHHH', 6000, 6000, udp_length, 0)
        ip_header = struct.pack('!BBHHHBBH4s4s', 0x45, 0, 20 + udp_length, sequence, 0, 64, 17, 0, src, dst)
        ip_header = ip_header[:10] + struct.pack('!H', checksum(ip_header)) + ip_header[12:]
        packet = ethernet + ip_header + udp + rtp
        capture.write(struct.pack('<IIII', 1, sequence * 20000, len(packet), len(packet)))
        capture.write(packet)

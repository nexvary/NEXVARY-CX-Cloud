"""Isolated runner only. Retain timestamps, never media, SIP headers or credentials."""
import json
import math
import socket
import struct
import sys
import time
import xml.etree.ElementTree as ET
from pathlib import Path


def sample(byte, codec):
    value = byte ^ (255 if codec == 0 else 85)
    exponent = (value >> 4) & 7
    mantissa = (value & 15) * 16
    if codec == 0:
        magnitude = (((mantissa >> 1) + 132) << exponent) - 132
        return -magnitude if value & 128 else magnitude
    magnitude = (mantissa + (264 if exponent else 8)) << max(0, exponent - 1)
    return magnitude if value & 128 else -magnitude


def tone(frame, codec, hz):
    # Goertzel power normalized by energy, independent of phase and amplitude.
    coefficient = 2 * math.cos(math.tau * hz / 8000)
    a = b = energy = 0
    for byte in frame:
        x = sample(byte, codec)
        energy += x * x
        a, b = x + coefficient * a - b, a
    return energy > len(frame) * 10000 and 2 * (a*a + b*b - coefficient*a*b) > 0.6 * len(frame) * energy


def measure(stats, packet, now, hz):
    codec = packet[1] & 127
    seq, stamp, ssrc = struct.unpack_from("!HII", packet, 2)
    if stats and ssrc == stats["ssrc"]:
        delta = (seq - stats["seq"]) & 65535
        if delta == 0 or delta >= 32768:
            stats["late"] += 1
            return
        stats["gaps"] += delta - 1
        deviation = abs(now - stats["time"] - 125 * ((stamp - stats["stamp"]) & 0xffffffff))
        stats["jitter_us"] += (deviation - stats["jitter_us"]) / 16
    else:
        stats.update(ssrc=ssrc, gaps=0, late=0, jitter_us=0, matched=0, frames=0)
    stats.update(seq=seq, stamp=stamp, time=now)
    stats["frames"] += 1
    stats["matched"] += int(tone(packet[12:], codec, hz))


def observe():
    ticks = {"audio": {"up": {}, "down": {}}}
    with socket.socket(socket.AF_PACKET, socket.SOCK_RAW, socket.htons(0x0800)) as sock:
        sock.bind(("lo", 0))
        sock.settimeout(20)
        deadline = time.monotonic() + 30
        print("ready", flush=True)
        while time.monotonic() < deadline:
            data = sock.recv(2048)
            now = time.time_ns() // 1000
            if len(data) < 54 or data[23] != 17:
                continue
            offset = 14 + (data[14] & 15) * 4
            src, dst = struct.unpack_from("!HH", data, offset)
            payload = data[offset + 8:]
            if src == 5610 and payload.startswith(b"SIP/2.0 180"):
                ticks.setdefault("ring", now)
            if src == 5610 and payload.startswith(b"SIP/2.0 200") and "ring" in ticks:
                ticks.setdefault("answer", now)
            if dst == 5610 and payload.startswith(b"BYE ") and "answer" in ticks:
                ticks["bye"] = now
                print(json.dumps(ticks))
                return
            if len(payload) >= 92 and payload[0] == 128 and payload[1] & 127 in (0, 8):
                for direction, port in (("up", src), ("down", dst)):
                    if 9700 <= port <= 9703:
                        measure(ticks["audio"][direction], payload, now, 550 if direction == "up" else 660)
                        ticks.setdefault(direction, now)
                        ticks[direction + "_last"] = now
    raise RuntimeError("No gateway BYE")


if __name__ != "__main__":
    pass
elif len(sys.argv) == 1:
    observe()
else:
    t = json.loads(Path(sys.argv[1]).read_text().splitlines()[-1])
    raw = Path(sys.argv[2])
    v = ET.parse(raw).find("variables")
    bill = int(v.findtext("billsec"))
    bridge = int(v.findtext("bridge_epoch"))
    end = int(v.findtext("end_epoch"))
    media = {d: t[d + "_last"] - t[d] + 20_000 for d in ("up", "down")}
    print("Cutoff clock us", t, "bridge_epoch", bridge, "end_epoch", end,
          "cdr_us", raw.stat().st_mtime_ns // 1000, "media_us", media, "billsec", bill)
    assert t["answer"] - t["ring"] >= 3_000_000
    assert abs(t["answer"] - bridge * 1_000_000) <= 1_000_000
    assert abs(t["bye"] - end * 1_000_000) <= 1_000_000
    assert abs(t["bye"] - t["answer"] - 12_000_000) <= 1_000_000
    assert abs(media["up"] - media["down"]) < 200_000
    for stream in t["audio"].values():
        assert stream["matched"] >= 10 and stream["matched"] * 2 > stream["frames"]
    for duration in media.values():
        assert abs(duration - bill * 1_000_000) <= 1_000_000

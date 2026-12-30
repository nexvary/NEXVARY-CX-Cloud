"""Isolated runner only. Retain timestamps, never media, SIP headers or credentials."""
import json
import socket
import struct
import sys
import time
import xml.etree.ElementTree as ET
from pathlib import Path


def observe():
    ticks = {}
    with socket.socket(socket.AF_PACKET, socket.SOCK_RAW, socket.htons(0x0800)) as sock:
        sock.bind(("lo", 0))
        sock.settimeout(20)
        deadline = time.monotonic() + 30
        print("ready", flush=True)
        while time.monotonic() < deadline:
            data = sock.recv(96)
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
            if payload[:1] == b"\x80" and payload[1] & 127 == 0:
                for direction, port in (("up", src), ("down", dst)):
                    if 9700 <= port <= 9703:
                        ticks.setdefault(direction, now)
                        ticks[direction + "_last"] = now
    raise RuntimeError("No gateway BYE")


if len(sys.argv) == 1:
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
    for duration in media.values():
        assert abs(duration - bill * 1_000_000) <= 1_000_000

"""Verify a complete SIPp soak log without adding together interrupted attempts."""
import argparse
from datetime import datetime, timezone
import json
import re
import sys


def stamp(value):
    return datetime.strptime(value, "%a %b %d %H:%M:%S UTC %Y").replace(tzinfo=timezone.utc)


def check(lines, now):
    phases = []
    for line in lines:
        line = line.strip()
        if not line:
            continue
        if match := re.fullmatch(r"begin (8|24) hours (.+)", line):
            hours, start = int(match[1]), stamp(match[2])
            if hours == 8:
                if phases:
                    raise ValueError("Multiple starts: supply only one uninterrupted run")
            elif len(phases) != 1 or phases[0]["status"] != "PASS":
                raise ValueError("Missing successful 8h phase")
            elif not 0 <= (start - finish).total_seconds() <= 60:
                raise ValueError("Gap between phases")
            current = dict(hours=hours, started=start.isoformat(), status="PENDING", cycles=0,
                           elapsed=0, max_gap=0, peak_rss_kb=0)
            phases.append(current)
        elif not phases or current["status"] != "PENDING":
            raise ValueError("Unexpected log outside a phase")
        elif match := re.fullmatch(r"elapsed=(\d+) completed=(\d+) rss_kb=(\d+)", line):
            elapsed, cycles, rss = map(int, match.groups())
            gap = elapsed - current["elapsed"]
            if not 0 < gap <= 60 or cycles != current["cycles"] + 1 or rss == 0:
                raise ValueError("Missing, repeated or invalid cycle")
            current.update(elapsed=elapsed, cycles=cycles, max_gap=max(current["max_gap"], gap),
                           peak_rss_kb=max(current["peak_rss_kb"], rss))
        elif match := re.fullmatch(r"PASS (8|24) hours (\d+) cycles (.+)", line):
            finish = stamp(match[3])
            duration = (finish - start).total_seconds()
            if (int(match[1]) != hours or int(match[2]) != current["cycles"]
                    or duration < hours * 3600 or not 0 <= duration - current["elapsed"] <= 60
                    or finish > now):
                raise ValueError("Unsubstantiated duration or missing final cycles")
            current.update(status="PASS", finished=finish.isoformat())
        else:
            raise ValueError("Unrecognized output: inspect the original log")
    if not phases:
        raise ValueError("Missing soak evidence")
    if current["status"] == "PENDING" and not -2 <= (now - start).total_seconds() - current["elapsed"] <= 60:
        raise ValueError("Stale or inconsistent progress")
    return phases


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--hours", type=int, choices=[8, 24], default=24)
    args = parser.parse_args()
    try:
        result = check(sys.stdin, datetime.now(timezone.utc))
    except ValueError as error:
        sys.exit(str(error))
    print(json.dumps(result, indent=2))
    sys.exit(0 if any(p["hours"] == args.hours and p["status"] == "PASS" for p in result) else 2)

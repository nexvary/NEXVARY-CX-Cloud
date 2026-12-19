"""Validate a serial run and export a redacted call-level CSV and nearest-rank latency summary."""
import csv
from decimal import Decimal
from math import ceil
from pathlib import Path
import re
import sys


def parse(log, cycles=100):
    lines = iter(log.splitlines())

    def take(pattern):
        match = re.fullmatch(pattern, next(lines, ''))
        if match is None:
            raise ValueError(f"Missing or invalid {pattern}")
        return match.groups()

    revision, = take(r'Synthetic outbound lab on ([a-f0-9]{40})')
    for line in lines:
        if line.startswith('Reviewing attempt'):
            if line != 'Reviewing attempt 1':
                raise ValueError('Missing first call')
            break
    seen = set()
    rows = []
    for i in range(1, cycles * 3 + 1):
        private = int(i % 3 == 2)
        if i > 1:
            take(f'Reviewing attempt {i}')
        uuid, ms = take(fr'ack attempt={i} uuid=([a-f0-9-]{{36}}) private={private} ms=([0-9]+)')
        if uuid in seen:
            raise ValueError('Repeated UUID')
        seen.add(uuid)
        media = take(fr'privacy={private} RTP increase \(incoming/outgoing\): endpoint 1 (\d+)/(\d+), endpoint 2 (\d+)/(\d+)')
        seconds, debit = take(r'Disposition, billable seconds, debit: NORMAL_CLEARING\|(\d+)\|(\d+\.\d{6})')
        if min(map(int, media)) <= 0 or int(seconds) < 1 or Decimal(debit) != Decimal(seconds) / 100:
            raise ValueError(f'Invalid media or debit at {i}')
        take(f'Verifying lab headers for attempt {i}')
        take(f'INVITE=1 PAI=1 Privacy={private}')
        take(f'PASS attempt={i} channels=0 holds=0 duplicate=0 privacy_mismatch=0')
        rows.append([revision, (i + 2) // 3, i, uuid, private, int(ms), *media, seconds, debit])
    take(f'PASS cycles={cycles}')
    if any(line.strip() for line in lines):
        raise ValueError('Unexpected trailing results')
    return rows


def summarize(rows):
    times = sorted(row[5] for row in rows)
    p50, p95 = [times[ceil(len(times) * q / 100) - 1] for q in [50, 95]]
    total = sum(Decimal(row[-1]) for row in rows)
    return f'calls={len(rows)} ack_ms p50={p50} p95={p95} max={times[-1]} total_usd={total}'


if __name__ == '__main__':
    results = parse(Path(sys.argv[1]).read_text())
    writer = csv.writer(sys.stdout, lineterminator='\n')
    writer.writerow('revision cycle attempt uuid private ack_ms a_in a_out b_in b_out billsec debit_usd'.split())
    writer.writerows(results)
    print(summarize(results), file=sys.stderr)

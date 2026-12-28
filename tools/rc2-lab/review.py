"""Validate RC2 SIP-only receipts or a complete RC1-compatible telemetry stream."""
import datetime as dt
import json
import math
from pathlib import Path
import re
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'docs/engineering/update18-rc1'))
import rc1_heartbeat as hb


def require(ok, message):
    if not ok:
        raise ValueError(message)


def pilot(text):
    samples = []
    levels = (1, 5, 10, 20, 30, 60)
    total = 1
    parts = text.split('Smoke complete. Starting SIP-only pilot.')
    require(len(parts) == 2, 'missing smoke boundary')
    times = []
    done = None
    for line in parts[1].splitlines():
        if line.startswith('utc='):
            require(done is None, 'trailing samples')
            row = dict(field.split('=', 1) for field in line.split())
            stamp = dt.datetime.fromisoformat(row['utc'].replace('Z', '+00:00')).timestamp()
            elapsed, n, count, rss = (int(row[k]) for k in ['elapsed', 'calls', 'total', 'fs_rss_kib'])
            require(n == levels[len(samples) % len(levels)] and count == total + n and rss > 0, 'workload mismatch')
            delta = elapsed - (samples[-1][0] if samples else 0)
            require(7 <= delta <= 35, 'sample gap')
            if times:
                require(abs(stamp - times[-1] - delta) <= 2, 'clock mismatch')
            samples.append((elapsed, rss))
            times.append(stamp)
            total = count
        if line.startswith('SIP_ONLY '):
            require(done is None, 'duplicate receipt')
            done = dict(field.split('=', 1) for field in line.split()[1:])
    require(samples and not len(samples) % 6 and done, 'incomplete pilot')
    require(900 <= samples[-1][0] <= int(done['elapsed']) <= samples[-1][0] + 5, 'duration')
    require(int(done['completed']) == total - 1, 'count')
    return dict(scope='SIP_ONLY', seconds=int(done['elapsed']), calls=total - 1,
                peak_fs_rss_kib=max(x[1] for x in samples), batches=len(samples), stability='NOT STARTED')


def full(folder):
    config = json.loads((folder/'run.json').read_text())
    require(config['isolation'] == 'dedicated-offline-lab' and re.fullmatch('[a-f0-9]{40}', config['sha']), 'identity')
    require(config['build'] and config['images'] and config['environment'], 'build')
    limits = config['limits']
    require(set(limits) == set(hb.LIMITS) and all(type(v) in (float,int) and math.isfinite(v) and v > 0
                                              for v in limits.values()), 'limits')
    rows = [json.loads(x) for x in (folder/'heartbeat.jsonl').read_text().splitlines()]
    require(len(rows) == 1441, 'missing samples')
    start = dt.datetime.fromisoformat(config['started'])
    for i, row in enumerate(rows):
        t = row['seconds']
        require(row['index'] == i and 60*i <= t <= 60*i+5 and row['phase'] == hb.phase(t), 'cadence')
        wall = (dt.datetime.fromisoformat(row['utc']) - start).total_seconds()
        require(-1 <= wall-t <= 46, 'UTC drift')
        hb.validate(row['values'], limits)
        if i and i % 60 == 0:
            saved = json.loads((folder/f'hour-{i//60:02d}.json').read_text())
            require(saved == hb.summary(rows[i-59:i+1]), 'hourly evidence mismatch')
    for _, stage in hb.PHASES[:-1]:
        require(any(r['values']['attempts'] > 0 for r in rows if r['phase'] == stage), 'idle phase')
    require(not any(rows[-1]['values'][k] for k in ('active_calls','channels','holds','queue_depth')), 'drain')
    require(json.loads((folder/'review.json').read_text())['metrics'] == hb.summary(rows), 'summary')
    return dict(scope='telemetry only', decision='REVIEW_REQUIRED', sha=config['sha'], samples=len(rows))


if __name__ == '__main__':
    path = Path(sys.argv[1])
    result = full(path) if path.is_dir() else pilot(path.read_text())
    print(json.dumps(result, indent=2))

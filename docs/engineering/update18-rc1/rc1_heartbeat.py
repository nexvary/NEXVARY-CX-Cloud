"""RC1 telemetry recorder for a dedicated lab. A lab probe must emit numeric JSON only.
This utility does not originate traffic and cannot issue release approval.
"""
import argparse
import datetime as dt
import json
import math
import os
import pathlib
import re
import subprocess
import time

DURATION = 86400
PHASES = [(2, 'baseline'), (6, 'outbound'), (10, 'concurrency'), (14, 'network'),
          (18, 'recording'), (22, 'mixed'), (24, 'drain')]
ZERO = ('crashes', 'unexpected_restarts', 'financial_errors', 'duplicate_debits',
        'duplicate_settlements', 'stale_holds', 'tenant_leaks', 'wrong_recordings',
        'fax_lost', 'cdr_lost', 'failed_jobs', 'unexpected_errors')
METRICS = ZERO + ('cpu_pct', 'rss_bytes', 'disk_used_bytes', 'db_connections', 'sip_sessions',
                  'active_calls', 'channels', 'queue_depth', 'holds', 'api_ms', 'db_ms',
                  'setup_ms', 'registration_ms', 'packet_loss_pct', 'expected_rejections',
                  'attempts', 'completed', 'service_restarts')
LIMITS = ('cpu_pct', 'rss_bytes', 'disk_used_bytes', 'db_connections', 'queue_depth',
          'api_ms', 'db_ms', 'setup_ms', 'registration_ms', 'packet_loss_pct')


def utc():
    return dt.datetime.now(dt.timezone.utc).isoformat()


def phase(elapsed):
    return next(name for end, name in PHASES if elapsed < end * 3600 or end == 24)


def validate(sample, limits):
    if set(sample) != set(METRICS):
        raise ValueError('incomplete or unexpected probe fields')
    for key, value in sample.items():
        if type(value) not in (int, float) or not math.isfinite(value) or value < 0:
            raise ValueError(key)
        if key in ZERO and value != 0 or key in limits and value > limits[key]:
            raise ValueError(key)


def summary(data):
    result = {}
    for key in METRICS:
        values = sorted(row['values'][key] for row in data)
        result[key] = {str(p): values[math.ceil(len(values)*p/100)-1] for p in (50, 95, 99, 100)}
    return result


def run(config, target, probe):
    if config.get('isolation') != 'dedicated-offline-lab' or not re.fullmatch('[0-9a-f]{40}', config['sha']):
        raise ValueError('RC1 lab identity required')
    if not config['images'] or not config['build'] or not config['environment']:
        raise ValueError('missing environment')
    limits = config['limits']
    if set(limits) != set(LIMITS) or not all(type(x) in (int, float) and math.isfinite(x) and x > 0 for x in limits.values()):
        raise ValueError('predeclare all limits')
    target.mkdir(mode=0o700, exist_ok=False)
    (target/'run.json').write_text(json.dumps(dict(config, started=utc()), indent=2))
    start = time.monotonic()
    rows = []
    with (target/'heartbeat.jsonl').open('x') as stream:
        for index in range(1441):
            time.sleep(max(0, start + 60*index - time.monotonic()))
            elapsed = time.monotonic() - start
            if elapsed > 60*index + 5:
                raise RuntimeError('sampling deadline missed')
            stage = phase(elapsed)
            raw = subprocess.run([str(probe.resolve()), stage], check=True, capture_output=True,
                                 timeout=45, text=True)
            sample = json.loads(raw.stdout)
            if sample.get('sha') != config['sha'] or sample.get('build') != config['build']:
                raise RuntimeError('source/build changed')
            values = sample['values']
            if set(values) != set(METRICS) or any(type(v) not in (int, float) or not math.isfinite(v) for v in values.values()):
                raise RuntimeError('unsafe telemetry rejected')
            row = dict(utc=utc(), seconds=elapsed, phase=stage, index=index, values=values)
            stream.write(json.dumps(row)+'\n')
            stream.flush()
            os.fsync(stream.fileno())
            validate(values, limits)
            rows.append(row)
            if index and index % 60 == 0:
                (target/f'hour-{index//60:02d}.json').write_text(json.dumps(summary(rows[-60:]), indent=2))
    if rows[-1]['seconds'] < DURATION or any(values[k] for k in ('active_calls','channels','holds','queue_depth')):
        raise RuntimeError('incomplete run or failed drain')
    for _, stage in PHASES[:-1]:
        if not any(r['values']['attempts'] for r in rows if r['phase'] == stage):
            raise RuntimeError('missing workload in '+stage)
    (target/'review.json').write_text(json.dumps(dict(ended=utc(), samples=len(rows),
        seconds=rows[-1]['seconds'], metrics=summary(rows), decision='REVIEW_REQUIRED'), indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    for key in ('config','new_directory','probe'):
        parser.add_argument(key, type=pathlib.Path)
    args = parser.parse_args()
    run(json.loads(args.config.read_text()), args.new_directory, args.probe)

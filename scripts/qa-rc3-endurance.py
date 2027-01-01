"""Read-only sampler for one isolated RC3 lab. Never starts traffic or contacts a provider."""
import argparse
import fcntl
import hashlib
import math
import shutil
import json
import os
from datetime import datetime, timezone
from pathlib import Path
import subprocess
import time
import uuid

SQL = """
SELECT json_build_object(
 'connections',(SELECT count(*) FROM pg_stat_activity WHERE datname=current_database()),
 'open_holds',(SELECT count(*) FROM outbound_call_reservations WHERE hold_released_at IS NULL),
 'expired_holds',(SELECT count(*) FROM outbound_call_reservations WHERE hold_released_at IS NULL AND expires_at<now()),
 'duplicate_charges',(SELECT count(*)-count(DISTINCT call_record_id) FROM call_charges),
 'duplicate_debits',(SELECT count(call_charge_id)-count(DISTINCT call_charge_id) FROM billing_ledger_entries),
 'duplicate_invoice_lines',(SELECT count(*)-count(DISTINCT billing_ledger_entry_id) FROM billing_invoice_entries),
 'ledger_discrepancies',(SELECT count(*) FROM billing_accounts a JOIN
 (SELECT billing_account_id, sum(amount) AS total FROM billing_ledger_entries GROUP BY 1) e
 ON e.billing_account_id=a.id WHERE a.balance<>e.total),
 'answered',(SELECT count(*) FROM call_records WHERE answered_at IS NOT NULL),
 'failed',(SELECT count(*) FROM call_records WHERE ended_at IS NOT NULL AND answered_at IS NULL),
 'charges',(SELECT count(*) FROM call_charges),
 'invoiced',(SELECT count(*) FROM billing_invoice_entries),
 'sealed',(SELECT count(*) FROM call_records WHERE recording_sealed_at IS NOT NULL))
"""
FAULTS = ('duplicate_charges','duplicate_debits','duplicate_invoice_lines','ledger_discrepancies','expired_holds')
PROBES = ('channels','rtp_loss','jitter_ms','dropped_events','recording_errors','transfer','concurrent',
          'replay','mail','storage','voicemail','queue','fax','recovery','registration','notifications')
ERRORS = ('unexpected_exceptions','queue_errors','notification_duplicates','leaks')
GAUGES = ('rtp_sessions', 'service_rss_kb', 'service_fds')
RESOURCES = ('pg_rss_kb','pg_fds','used_bytes','cpu_percent','connections')


def docker(*args):
    return subprocess.check_output(['docker', *args], timeout=12, text=True).strip()


def sample(pg, database):
    # Dedicated disposable local cluster only. No DSN, credentials or raw CDR fields in output.
    if os.environ.get('DOCKER_HOST') or docker('context','show') != 'default':
        raise ValueError('local Docker only')
    meta = json.loads(docker('inspect', '--format', '{{json .HostConfig.NetworkMode}}', pg))
    if meta != 'none' or not database.endswith('_test') or not pg.startswith('rc3-'):
        raise ValueError('isolated rc3-* test cluster required')
    result = json.loads(docker('exec',pg,'psql','-XAtq','-v','ON_ERROR_STOP=1','-U','postgres','-d',database,'-c',SQL))
    stats = json.loads(docker('stats','--no-stream','--format','{{json .}}',pg))
    result.update(cpu=stats['CPUPerc'], memory=stats['MemUsage'], block_io=stats['BlockIO'],
                  instance=docker('inspect','--format','{{.Id}}/{{.State.StartedAt}}/{{.RestartCount}}',pg))
    values = docker('exec', '-u', 'postgres', pg, 'sh', '-ec', '''
        awk '/^usage_usec / {print $2}' /sys/fs/cgroup/cpu.stat
        getconf _NPROCESSORS_ONLN
        awk '/^VmRSS:/ {sum+=$2} END {print sum}' /proc/[0-9]*/status
        ls -1 /proc/[0-9]*/fd/* 2>/dev/null | wc -l
    ''')
    usage, cpus, rss, fds = map(int, values.split())
    result.update(cpu_usec=usage, cpus=cpus, pg_rss_kb=rss, pg_fds=fds,
                  used_bytes=shutil.disk_usage('.').used, cpu_tick=time.monotonic())
    return result


def cpu(row, last):
    if row is last:
        return 0
    seconds = row['cpu_tick'] - last['cpu_tick']
    delta = row['cpu_usec'] - last['cpu_usec']
    if seconds <= 0 or delta < 0 or row['cpus'] != last['cpus']:
        raise ValueError('invalid CPU interval')
    return delta / (10000 * seconds * row['cpus'])


def verify(rows, final):
    if not rows:
        raise ValueError('no observations')
    first = last = rows[0]
    for i, row in enumerate(rows):
        if any(row[k] != first[k] for k in ('commit','config','cpus')) or row['cpu_percent'] != cpu(row,last):
            raise ValueError('changed configuration or invalid CPU sample')
        dt = row['mono'] - last['mono']
        wall = (datetime.fromisoformat(row['utc'])-datetime.fromisoformat(last['utc'])).total_seconds()
        if (row['seq'] != i or row['id'] != first['id'] or row['instance'] != first['instance']
                or (i and not 0 < dt <= 75) or abs(dt-wall) > 5 or any(row[k] for k in FAULTS)):
            raise ValueError(f'gap, restart or financial exception at sample {i}')
        if final:
            if any(type(row.get(k)) is not int or row[k] < 0 for k in ERRORS + GAUGES) or any(row[k] for k in ERRORS):
                raise ValueError('workload error or missing counters')
            if row['probe_epoch'] < last['probe_epoch'] or (i and row['probe_epoch'] == last['probe_epoch']):
                raise ValueError('replayed heartbeat')
            if any(type(row.get(k)) not in (int,float) or not math.isfinite(row[k]) or row[k]<0 for k in PROBES):
                raise ValueError('invalid probe counters')
            if any(row[k] < last[k] for k in PROBES[5:]):
                raise ValueError('workload counter reset')
            if row['dropped_events'] or row['recording_errors']:
                raise ValueError('integrity exception')
        last = row
    elapsed = last['mono'] - first['mono']
    if final and (elapsed < 86400 or last['open_holds'] or last['channels'] or last['rtp_sessions']
                  or any(last[k] <= first[k] for k in (*PROBES[5:],'answered','failed','charges','invoiced','sealed'))):
        raise ValueError('incomplete 24h coverage or unfinished calls')
    peaks = {k:max(r[k] for r in rows) for k in RESOURCES + (GAUGES if final else ())}
    return dict(run=first['id'], commit=first['commit'], config=first['config'], start=first['utc'],
                peaks=peaks, samples=len(rows), seconds=int(elapsed), utc=last['utc'], open_holds=last['open_holds'],
                result='coverage complete' if final else 'progress only')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('action',choices=['pilot','record','progress','verify'])
    parser.add_argument('log',type=Path)
    parser.add_argument('--probes',type=Path,help='atomic aggregate JSON from the isolated media/workload observer')
    parser.add_argument('--config', type=Path, help='immutable isolated workload configuration')
    args = parser.parse_args()
    if args.action in ('pilot','record'):
        full = args.action == 'record'
        if full and not args.probes:
            parser.error('record requires live probe telemetry')
        guard = Path.home() / '.cx-qualification.lock'
        lock = guard.open('a')
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        run = str(uuid.uuid4())
        source = Path(__file__).resolve()
        commit = os.environ.get('CX_LAB_SHA') or subprocess.check_output(['git','rev-parse','HEAD'], text=True).strip()
        config = hashlib.sha256(source.read_bytes())
        if full:
            if not args.config or len(commit) != 40:
                parser.error('supply --config and the candidate SHA')
            config.update(args.config.read_bytes())
        previous = None
        os.umask(0o077)
        with args.log.open('x') as out:
            i = 0
            start = time.monotonic()
            while True:
                row = sample('rc3-final-pg','rc3_final_test')
                stamp = time.monotonic()
                if args.probes:
                    data = json.loads(args.probes.read_text())
                    if not 0 <= time.time() - data['epoch'] <= 65:
                        raise ValueError('stale telemetry')
                    if full and (data['commit'] != commit or data['config'] != hashlib.sha256(source.read_bytes()+args.config.read_bytes()).hexdigest()
                                 or data['config'] != config.hexdigest()):
                        raise ValueError('wrong candidate or configuration')
                    row.update({k:data[k] for k in PROBES + ERRORS + GAUGES})
                    row['probe_epoch'] = data['epoch']
                row.update(commit=commit, config=config.hexdigest(), cpu_percent=cpu(row, previous or row))
                previous = row
                row.update(id=run,seq=i,mono=stamp,utc=datetime.now(timezone.utc).isoformat())
                print(json.dumps(row,allow_nan=False),file=out,flush=True)
                os.fsync(out.fileno())
                if not i:
                    start = stamp
                if stamp-start >= (86400 if full else 5):
                    break
                i += 1
                time.sleep(55 if full else 2)
    print(json.dumps(verify([json.loads(x) for x in args.log.read_text().splitlines()], args.action in ('verify','record'))))


if __name__ == '__main__':
    main()

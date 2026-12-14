"""Run only in the disposable Debian guest after verified reboot.
Synthetic Sofia endpoints on the guest's own NIC. Never route to a trunk.
"""
import concurrent.futures
from collections import Counter
import json
import math
import os
from pathlib import Path
import re
import selectors
import socket
import struct
import subprocess
import tempfile
import time
import uuid
import wave

from media import Endpoint


def require(condition):
    if not condition:
        raise RuntimeError("Isolated Debian load test precondition failed")


def cpu():
    values = list(map(int, Path('/proc/stat').read_text().splitlines()[0].split()[1:9]))
    return sum(values), sum(values[3:5])


def memory():
    mem = Path('/proc/meminfo').read_text()
    return int(re.search(r'MemAvailable:\s+(\d+)', mem)[1]) // 1024


def p95(values):
    return round(sorted(values)[math.ceil(.95 * len(values)) - 1], 2) if values else None


class Peer(Endpoint):
    def __init__(self, *args):
        super().__init__(*args)
        self.seq = set()
        self.first = None
        self.jitter = 0
        self.peak = 0
        self.prev = None
        self.last = 0

    def receive(self):
        packet, sender = self.rtp.recvfrom(4096)
        if sender[0] != self.ip or len(packet) < 172 or packet[1] & 127:
            return
        now = time.monotonic()
        seq, stamp = struct.unpack_from('!HI', packet, 2)
        if self.prev:
            gap = (stamp - self.prev[1]) & 0xffffffff
            if gap < 80000:
                deviation = abs(now - self.prev[0] - gap / 8000)
                self.jitter += (deviation - self.jitter) / 16
                self.peak = max(self.peak, self.jitter)
        self.prev = now, stamp
        if self.first is None:
            self.first = seq
        self.seq.add((seq - self.first) & 65535)
        if packet[-160:] in self.samples:
            self.received.add(seq)
            self.last = now


def quote_check(size):
    # This input is run by the unprivileged app account. No ledger writes or real numbers.
    php = r"""<?php
    use App\Models\RateTable;
    use App\Models\BillingAccount;
    use App\Services\Billing\RatingEngine;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Str;
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (gethostname() !== 'cx-isolated' || rtrim(config('app.url'), '/') !== 'https://pbx.nexvary.test') exit(2);
    $size = (int) $argv[1];
    if (!in_array($size, [10,25,50,100,250], true)) exit(2);
    DB::beginTransaction();
    try {
        $table = RateTable::create(['name' => 'Lab '.Str::uuid(), 'currency' => 'GBP', 'enabled' => true]);
        $account = new BillingAccount(['currency' => 'GBP']);
        $account->setRelation('rateTable', $table);
        foreach (['1' => '0.600000', '1202' => '0.060000'] as $prefix => $price) {
            DB::table('rates')->insert(['id' => (string) Str::uuid(), 'rate_table_id' => $table->id,
                'prefix' => $prefix, 'rate_per_minute' => $price, 'connection_fee' => '0.000001',
                'billing_increment' => 6, 'minimum_duration' => 30, 'enabled' => true]);
        }
        $engine = app(RatingEngine::class);
        $matched = 0;
        for ($i = 0; $i < $size; $i++) {
            $duration = 1 + ($i * 17) % 157;
            $units = max(30, intdiv($duration + 5, 6) * 6);
            $expected = '0.'.str_pad((string) ($units * 1000 + 1), 6, '0', STR_PAD_LEFT);
            $quote = $engine->quote($account, '+12025550123', $duration);
            if ($quote['amount'] === $expected && $quote['billable_seconds'] === $units) $matched++;
        }
    } finally {
        DB::rollBack();
    }
    echo $matched;
    """
    value = subprocess.check_output(['runuser', '-u', 'nexvary', '--', 'php8.3', '--', str(size)],
                                    input=php, cwd='/var/www/nexvary-cx', text=True, timeout=12)
    return int(value.strip())


def fifo_probe(cli, ip):
    # One separate synthetic waiter under load. No registered extension, XML route or gateway.
    name = 'lab-' + uuid.uuid4().hex
    caller = Peer(ip, 28000, 400, 800)
    agent = Peer(ip, 28001, 800, 400)
    calls = []
    try:
        with selectors.DefaultSelector() as mux:
            for peer in (caller, agent):
                mux.register(peer.sip, selectors.EVENT_READ, peer.reply)
                mux.register(peer.rtp, selectors.EVENT_READ, peer.receive)

            def dial(peer):
                ref = str(uuid.uuid4())
                calls.append(ref)
                flags = '{origination_uuid=' + ref + ',originate_timeout=5,absolute_codec_string=PCMU}'
                cli(f'bgapi originate {flags}sofia/internal/{peer.uri} &park()')

            dial(caller)
            dial(agent)
            tick = time.monotonic()
            deadline = tick + 7
            entered = None
            offered = False
            while time.monotonic() < deadline:
                now = time.monotonic()
                if caller.acked and agent.acked and entered is None:
                    result = cli(f"uuid_transfer {calls[0]} 'fifo:{name} in undef silence_stream://-1' inline")
                    if not result.startswith('+OK'):
                        print('FIFO failed to enter', flush=True)
                        return None
                    entered = time.monotonic()
                if entered and now - entered >= 1 and not offered:
                    count = cli(f'fifo count {name}').split(':')
                    if len(count) < 3 or count[2] != '1':
                        print('FIFO missing confirmed waiter', flush=True)
                        return None
                    offered = True
                    if not cli(f"uuid_transfer {calls[1]} 'fifo:{name} out nowait' inline").startswith('+OK'):
                        print('FIFO failed to offer', flush=True)
                        return None
                if now >= tick:
                    caller.transmit()
                    agent.transmit()
                    tick = now + .02
                for key, _ in mux.select(.004):
                    key.data()
                if offered and caller.received and agent.received:
                    return round(1000 * (time.monotonic() - entered), 2)
            print('FIFO timeout', caller.acked, agent.acked, offered, len(caller.received), len(agent.received), flush=True)
            return None
    finally:
        for ref in calls:
            cli('uuid_kill ' + ref)
        for peer in (caller, agent):
            peer.sip.close()
            peer.rtp.close()


def level(cli, ip, size, cps=8):
    before = cpu()
    initial = low = memory()
    if low < 320 + size:
        print("CAPACITY skipped due to VM memory", size, low, flush=True)
        return False
    calls, setups, probes = [], [], []
    fifo = billing = None
    start = time.monotonic()
    tick = start
    next_call = start
    last_sample = start
    peak = 0
    count = 0
    recorded = None
    record_id = None
    with selectors.DefaultSelector() as selector, concurrent.futures.ThreadPoolExecutor(4) as pool:
        try:
            while True:
                now = time.monotonic()
                if len(calls) < size and now >= next_call:
                    call = str(uuid.uuid4())
                    a = Peer(ip, 20000+len(calls)*2, 400, 800)
                    b = Peer(ip, a.number+1, 800, 400)
                    for peer in (a, b):
                        selector.register(peer.sip, selectors.EVENT_READ, peer.reply)
                        selector.register(peer.rtp, selectors.EVENT_READ, peer.receive)
                    flags = '{origination_uuid=' + call + ',originate_timeout=8,absolute_codec_string=PCMU}'
                    job = pool.submit(cli, f'bgapi originate {flags}sofia/internal/{a.uri} &bridge(sofia/internal/{b.uri})')
                    calls.append((call, a, b, now, job))
                    next_call = now + 1 / cps
                if now >= tick:
                    count = 0
                    for call, a, b, launched, job in calls:
                        a.transmit()
                        b.transmit()
                        if a.acked and b.acked and min(a.last, b.last) > now - .35:
                            count += 1
                            if not hasattr(a, 'connected'):
                                a.connected = True
                                setups.append(1000 * (now-launched))
                    peak = max(peak, count)
                    tick = max(tick + .02, now + .005)
                if now - last_sample > .8:
                    low = min(memory(), low)
                    if low < 220:
                        break
                    last_sample = now
                if len(calls) == size:
                    age = now - calls[-1][3]
                    if age > .5 and fifo is None:
                        fifo = pool.submit(fifo_probe, cli, ip)
                        billing = pool.submit(quote_check, size)
                    if age > 2 and not probes:
                        def latency():
                            at = time.monotonic()
                            subprocess.run(['runuser', '-u', 'postgres', '--', 'psql', '-XAtqc', 'SELECT 1'],
                                           check=True, stdout=subprocess.DEVNULL, timeout=5)
                            return 1000 * (time.monotonic() - at)
                        probes.append(pool.submit(latency))
                    if age > 1 and not record_id:
                        record_id = calls[0][0]
                        recorded = '/tmp/cx-lab-' + record_id + '.wav'
                        pool.submit(cli, 'uuid_record ' + record_id + ' start ' + recorded)
                    if age > 8:
                        break
                for key, _ in selector.select(.004):
                    key.data()
            after = cpu()
            success = sum(a.acked and b.acked and min(len(a.received), len(b.received)) >= 50
                          and min(a.last, b.last) > now - .35 for _, a, b, _, _ in calls)
            def outcome(a, b, job):
                if not job.done():
                    return 'control_pending'
                if job.exception() or job.result().startswith('-ERR'):
                    return 'control_error'
                if not a.destination:
                    return 'no_invite_a'
                if not b.destination:
                    return 'no_invite_b'
                if not (a.acked and b.acked):
                    return 'missing_ack'
                if min(len(a.received), len(b.received)) < 50:
                    return 'insufficient_matching_audio'
                if min(a.last, b.last) <= now - .35:
                    return 'stale_audio'
                return 'pass'
            outcomes = Counter(outcome(a, b, job) for _, a, b, _, job in calls)
            peers = [peer for _, a, b, _, _ in calls for peer in (a, b)]
            expected = sum(max(p.seq)+1 for p in peers if p.seq)
            lost = expected - sum(len(p.seq) for p in peers)
            wav = False
            if record_id:
                cli('uuid_record ' + record_id + ' stop ' + recorded)
                time.sleep(.25)
                path = Path(recorded)
                if path.is_file() and not path.is_symlink():
                    try:
                        with wave.open(recorded) as recording:
                            frames = recording.readframes(16000)
                            wav = len(frames) >= 16000 and len(set(frames)) > 2
                    finally:
                        path.unlink()
            print("CAPACITY", json.dumps(dict(target=size, target_cps=cps, outcomes=outcomes,
                  quotes_matched=billing.result() if billing else None, fifo_ms=fifo.result() if fifo else None, launched=len(calls), peak=peak, success=success,
                  setup_p95_ms=p95(setups), rtp_gaps=lost, rtp_span=expected, jitter_peak_p95_ms=p95([1000*p.peak for p in peers]),
                  guest_cpu_pct=round(100*(1-(after[1]-before[1])/max(1,after[0]-before[0])), 2),
                  available_low_mib=low, consumed_delta_mib=initial-low, recording=wav,
                  psql_connect_query_ms=p95([job.result() for job in probes]))), flush=True)
        finally:
            stops = [pool.submit(cli, 'uuid_kill ' + call) for call, _, _, _, _ in calls]
            for _, a, b, _, _ in calls:
                for peer in (a, b):
                    peer.sip.close()
                    peer.rtp.close()
            for stop in stops:
                stop.result()
    time.sleep(2)
    if billing is not None:
        require(billing.result() == size)
    return low >= 220 and peak >= size * .8


def main():
    require(socket.gethostname() == 'cx-isolated' and os.geteuid() == 0)
    require(Path('/root/lab/panel/target').read_bytes() == Path('/etc/nexvary/installed_revision').read_bytes())
    require(Path('/root/lab/panel/previous-sequence').read_text().startswith('11 '))
    with tempfile.TemporaryDirectory() as tmp:
        conf = Path('/etc/nexvary/freeswitch.conf').read_text()
        password = re.search(r'(?m)^FREESWITCH_ESL_PASSWORD=([0-9a-f]{48})$', conf)[1]
        (Path(tmp) / '.fs_cli_conf').write_text('[default]\nhost => 127.0.0.1\nport => 8021\npassword => ' + password + '\n')

        def cli(command):
            return subprocess.check_output(['fs_cli', '-x', command], env={**os.environ, 'HOME': tmp},
                                           stderr=subprocess.DEVNULL, timeout=8, text=True).strip()

        ip = cli('global_getvar local_ip_v4')
        require(ip.startswith('10.0.2.') and socket.inet_ntoa(socket.inet_aton(ip)) == ip)
        print('FIFO module present', cli('module_exists mod_fifo') == 'true', flush=True)
        # Independent run, same resource and media constraints. Start with the slower ramp.
        for size in [10, 25, 50, 100, 250]:
            if not level(cli, ip, size, cps=4):
                print('CAPACITY stopped at resource or concurrency limit', size)
                break
        else:
            # Same target, faster arrival rate. Do not replace or average the first observation.
            level(cli, ip, 250, cps=8)


if __name__ == '__main__':
    main()

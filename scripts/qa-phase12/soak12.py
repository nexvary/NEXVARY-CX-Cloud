"""Real-time T.30 media soak, independent of the application. Run beside fax12.py."""
import argparse
import contextlib
import io
import json
import multiprocessing as mp
from pathlib import Path
import resource
import tempfile
import time

import fax12


def worker(spec):
    number, duration, streams = spec
    start = time.monotonic()
    frames = 0
    original = fax12.tx
    late = 0
    worst = 0.0

    def paced(*args):
        nonlocal frames, late, worst
        if frames % 2 == 0:
            delay = start + (frames // 2) * .02 - time.monotonic()
            if delay > 0:
                time.sleep(delay)
            else:
                worst = max(worst, -delay)
                late += int(delay < -.02)
        frames += 1
        return original(*args)

    fax12.tx = paced
    sessions = 0
    errors = 0
    try:
        while time.monotonic() - start < duration:
            with tempfile.TemporaryDirectory() as tmp, contextlib.redirect_stdout(io.StringIO()):
                try:
                    fax12.run(Path(tmp), (number + sessions) % 2)
                except RuntimeError:
                    errors += 1
            sessions += 1
            if errors >= 3:
                break
    finally:
        fax12.tx = original
    usage = resource.getrusage(resource.RUSAGE_SELF)
    return dict(sessions=sessions, failed=errors, seconds=time.monotonic()-start,
                cpu=usage.ru_utime+usage.ru_stime, peak_kib=usage.ru_maxrss,
                late_ticks=late, worst_lag_ms=round(1000*worst, 2), ticks=frames//2)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--seconds", type=int, default=3600)
    parser.add_argument("--streams", type=int, default=10)
    args = parser.parse_args()
    if not 1 <= args.streams <= 250 or not 1 <= args.seconds <= 86400:
        parser.error("invalid duration or concurrency")
    with mp.Pool(args.streams) as pool:
        results = pool.map(worker, [(i, args.seconds, args.streams) for i in range(args.streams)])
    print(json.dumps(results))
    if any(r["failed"] or r["seconds"] < args.seconds for r in results):
        raise SystemExit(1)

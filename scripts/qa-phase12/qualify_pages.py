"""Local PCM and IFP terminal checks. No network, carrier or document retention."""
from pathlib import Path
from tempfile import TemporaryDirectory

import fax12
import t38test


def qualify():
    for count in (1, 2, 5, 10, 20):
        expected = list(map(fax12.fingerprint, fax12.pages(count)))
        if len(set(expected)) != count:
            raise ValueError("Indistinguishable pages")
        for side in (0, 1):
            with TemporaryDirectory() as directory:
                fax12.run(Path(directory), side, page_count=count)
                t38test.run(Path(directory), side, page_count=count)
        print(f"PASS count={count} bidirectional page order and decoded pixel digests", flush=True)
    for side in (0, 1):
        with TemporaryDirectory() as directory:
            t38test.run(Path(directory), side, disconnected=True)


if __name__ == "__main__":
    qualify()

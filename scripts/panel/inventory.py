#!/usr/bin/env python3
"""Read-only. Report only public release metadata and runner status, never load .env."""
import hashlib
import json
import re
import stat
import subprocess
from pathlib import Path


def safe(path, limit):
    try:
        info = path.lstat()
        if stat.S_ISREG(info.st_mode) and info.st_uid == 0 and not info.st_mode & 0o022 and info.st_size <= limit:
            return path.read_bytes()
    except OSError:
        pass
    return b''


def inventory(root=Path('/')):
    policy = root / 'etc/nexvary'
    layouts = {'managed': root / 'srv/nexvary-cx-managed/.git/HEAD', 'native': policy / 'installed_revision'}
    present = [k for k, path in layouts.items() if path.exists() or path.is_symlink()]
    profile = present[0] if len(present) == 1 else None
    revision = safe(layouts[profile], 80).strip() if profile else b''
    sequence = policy / 'update-sequence'
    record = re.fullmatch(rb'([1-9][0-9]{0,8}) [0-9a-f]{40} [0-9a-f]{64}', safe(sequence, 180).strip())
    key = subprocess.run(['openssl', 'pkey', '-pubin', '-outform', 'DER'],
                         input=safe(policy / 'update-publisher.pem', 16384),
                         capture_output=True, timeout=5)
    folder = root / 'usr/local/lib' / ('nexvary-panel' if profile == 'native' else 'nexvary')
    helpers = ['managed-operations.py', 'UPDATE-NEXVARY.sh']
    if profile == 'managed':
        helpers.append('managed-update.py')
    socket = root / 'run/nexvary-cx-operations/control.sock'
    return {
        'profile': profile,
        'revision': revision.decode() if re.fullmatch(rb'[0-9a-f]{40}', revision) else None,
        'sequence': int(record[1]) if record else ('absent' if not sequence.exists() and not sequence.is_symlink() else None),
        'publisher_der_sha256': hashlib.sha256(key.stdout).hexdigest() if key.returncode == 0 and key.stdout else None,
        'runner_sha256': {name: hashlib.sha256(data).hexdigest() if (data := safe(folder / name, 1048576)) else None
                          for name in helpers} if profile else None,
        'socket_active': socket.is_socket() and not socket.is_symlink() and subprocess.run(
            ['systemctl', 'is-active', '--quiet', 'nexvary-cx-operations.socket'], timeout=6).returncode == 0,
        'channel': 'confirm selector in Diagnostics and updates',
    }


if __name__ == '__main__':
    import os
    if os.geteuid():
        raise SystemExit('Use a privileged read-only session.')
    print(json.dumps(inventory(), indent=2))

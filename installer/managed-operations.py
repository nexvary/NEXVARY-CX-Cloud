#!/usr/bin/env python3
"""Socket-activated, bounded owner operations for the dedicated CX host."""
import fcntl
import json
import os
from pathlib import Path
import pwd
import runpy
import secrets
import socket
import struct
import subprocess
import tempfile
from datetime import datetime, timezone

STATE = Path('/var/lib/nexvary-cx-operations')
POLICY = Path('/etc/nexvary')
RUNNER = Path(__file__).resolve().parent
APP_UNIT = 'nexvary-cx-managed.service'
USER = 'nexvary-cx-managed'
COMMANDS = ('reload-nginx', 'restart-cx', 'renew-certificate', 'backup', 'restore-backup', 'update', 'rollback', 'recover')
UNITS = ('nginx.service', APP_UNIT, 'freeswitch.service', 'postgresql.service')
RESULT = STATE / 'result.json'


def execute(*args, timeout=60, stdin=None, stdout=subprocess.DEVNULL, env=None):
    subprocess.run(args, stdin=stdin, stdout=stdout, stderr=subprocess.DEVNULL, check=True, timeout=timeout, env=env)


def root_entry(path, directory=False, private=False):
    status = path.lstat()
    if (status.st_uid != 0 or status.st_mode & (0o077 if private else 0o022)
            or path.is_symlink() or not (path.is_dir() if directory else path.is_file())):
        raise RuntimeError('Unsafe operations input.')
    return str(path)


def current_result():
    try:
        return json.loads(RESULT.read_text())
    except FileNotFoundError:
        return None


def save_result(action, state, artifact=None):
    result = {'action': action, 'state': state, 'at': datetime.now(timezone.utc).isoformat()}
    if artifact:
        result['artifact'] = artifact
    with tempfile.NamedTemporaryFile(dir=STATE, delete=False) as temporary:
        temporary.write(json.dumps(result).encode())
        temporary.flush()
        os.fsync(temporary.fileno())
    os.replace(temporary.name, RESULT)


def update_state():
    return runpy.run_path(str(RUNNER / 'managed-update.py'))


def update_lock():
    fd = os.open('/run/lock/nexvary-cx-managed.lock', os.O_CREAT | os.O_WRONLY | os.O_NOFOLLOW, 0o600)
    lock = os.fdopen(fd, 'w')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        lock.close()
        raise
    return lock


def rollback_snapshot(managed):
    revision = managed['installed']()
    for snapshot in sorted(managed['APP'].parent.glob('.nexvary-cx-update-*'), reverse=True):
        try:
            managed['protected_snapshot'](snapshot)
            marker = Path(root_entry(snapshot / 'release.json'))
            if ((snapshot / 'previous').is_dir() and not (snapshot / managed['SWITCH_RECORD']).exists()
                    and json.loads(marker.read_text())['target'] == revision):
                return snapshot
        except (OSError, RuntimeError, KeyError, ValueError):
            continue
    raise RuntimeError('No snapshot matches the running release.')


def pending_snapshot(managed):
    pending = []
    for snapshot in managed['APP'].parent.glob('.nexvary-cx-update-*'):
        try:
            managed['protected_snapshot'](snapshot)
            root_entry(snapshot / managed['SWITCH_RECORD'])
        except (OSError, RuntimeError):
            continue
        pending.append(snapshot)
    if len(pending) != 1:
        raise RuntimeError('Owner recovery requires one protected interrupted switch.')
    return pending[0]


def backup(managed, database):
    managed['verify_backup_recipient'](managed['BACKUP_RECIPIENT'])
    snapshot = Path(tempfile.mkdtemp(prefix='backup-', dir=STATE))
    managed['dump_database'](database, snapshot)
    return snapshot.name


def restore_snapshot(managed, database):
    # Recovery custody can place the ciphertext and a short-lived key here on a recovery host.
    recovery = POLICY / 'owner-restore'
    root_entry(recovery, directory=True, private=True)
    encrypted = root_entry(recovery / 'database.dump.p7m', private=True)
    key = root_entry(recovery / 'recovery.key', private=True)
    certificate = root_entry(managed['BACKUP_RECIPIENT'])
    pg_restore = managed['pg_program']('pg_restore', database)
    with os.fdopen(os.memfd_create('nexvary-verified-restore', os.MFD_CLOEXEC), 'w+b') as verified:
        execute('openssl', 'cms', '-decrypt', '-binary', '-inform', 'DER', '-in', encrypted,
                '-recip', certificate, '-inkey', key, stdout=verified, timeout=1200)
        verified.seek(0)
        execute(pg_restore, '--list', stdin=verified)
        verified.seek(0)
        restored = 'nexvary_cx_restore_' + secrets.token_hex(8)
        password = secrets.token_hex(32)
        admin = ('runuser', '-u', 'postgres', '--', 'psql', '-Xq', '-v', 'ON_ERROR_STOP=1', '--dbname', 'postgres')

        def sql(statement):
            with os.fdopen(os.memfd_create('nexvary-restore-policy', os.MFD_CLOEXEC), 'w+b') as policy:
                policy.write(statement.encode())
                policy.seek(0)
                execute(*admin, stdin=policy)

        sql(f"CREATE ROLE {restored} LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD '{password}';")
        try:
            sql(f'CREATE DATABASE {restored} OWNER {restored} TEMPLATE template0;')
            sql(f'REVOKE CONNECT ON DATABASE {restored} FROM PUBLIC;')
            execute(pg_restore, '--single-transaction', '--exit-on-error', '--no-privileges', '--no-owner',
                    '--host=127.0.0.1', '--port=5432', '--username', restored, '--dbname', restored, stdin=verified, timeout=1200,
                    env={**os.environ, 'PGPASSWORD': password})
        finally:
            sql(f'ALTER ROLE {restored} NOLOGIN PASSWORD NULL;')
    return restored


def operate(action):
    managed = update_state()
    if action == 'update':
        incoming = POLICY / 'owner-update'
        root_entry(incoming, directory=True, private=True)
        execute('bash', str(RUNNER / 'UPDATE-NEXVARY.sh'), '--managed-fusionpbx',
                '--bundle=' + root_entry(incoming / 'release.tar.gz', private=True),
                '--manifest=' + root_entry(incoming / 'release.manifest', private=True),
                '--signature=' + root_entry(incoming / 'release.sig', private=True),
                '--upgrade-from=' + managed['installed'](), timeout=3000)
        return None
    if action in {'rollback', 'recover'}:
        snapshot = rollback_snapshot(managed) if action == 'rollback' else pending_snapshot(managed)
        execute('python3', '-I', str(RUNNER / 'managed-update.py'), action,
                '--snapshot=' + str(snapshot), timeout=1200)
        return None

    with update_lock():
        domain, database, php = managed['deployment']()
        if action == 'backup':
            return backup(managed, database)
        if action == 'restore-backup':
            return restore_snapshot(managed, database)
        if action == 'restart-cx':
            execute('systemctl', 'restart', APP_UNIT, timeout=90)
        if action == 'renew-certificate':
            execute('certbot', 'renew', '--cert-name', domain, '--non-interactive',
                    '--no-random-sleep-on-renew', timeout=600)
        if action in {'reload-nginx', 'renew-certificate'}:
            execute('nginx', '-t')
            execute('systemctl', 'reload', 'nginx.service')
        managed['verify'](domain, php, STATE)
    return None


def status():
    units = {}
    for unit in UNITS:
        result = subprocess.run(['systemctl', 'is-active', '--quiet', unit], timeout=2)
        units[unit] = result.returncode == 0
    operation = current_result()
    if operation and operation['state'] == 'running':
        with (STATE / 'operation.lock').open('a') as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                return {'services': units, 'operation': operation}
            operation = current_result()
            if operation and operation['state'] == 'running':
                save_result(operation['action'], 'interrupted')
                operation = current_result()
    return {'services': units, 'operation': operation}


def send(connection, message):
    connection.sendall(json.dumps(message).encode() + b'\n')


def serve(connection):
    credentials = connection.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize('3i'))
    _, uid, _ = struct.unpack('3i', credentials)
    if uid != pwd.getpwnam(USER).pw_uid:
        return
    connection.settimeout(2)
    request = connection.makefile('rb').readline(80)
    if request == b'status\n':
        send(connection, status())
        return
    if not request.endswith(b'\n') or request[:-1] not in [name.encode() for name in COMMANDS]:
        send(connection, {'accepted': False})
        return
    action = request[:-1].decode('ascii')
    with (STATE / 'operation.lock').open('a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            send(connection, {'accepted': False})
            return
        save_result(action, 'running')
        try:
            send(connection, {'accepted': True})
        except OSError:
            pass
        try:
            artifact = operate(action)
        except (OSError, RuntimeError, ValueError, subprocess.SubprocessError):
            save_result(action, 'failed')
        else:
            save_result(action, 'completed', artifact)


if __name__ == '__main__':
    os.umask(0o077)
    os.environ.update(PATH='/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', LC_ALL='C')
    with socket.fromfd(0, socket.AF_UNIX, socket.SOCK_STREAM) as client:
        serve(client)

#!/usr/bin/env python3
"""Socket-activated, bounded owner operations for the dedicated CX host."""
import fcntl
import re
import shutil
import time
from urllib import request as http
from urllib.parse import urlsplit
import json
import os
from pathlib import Path
import pwd
import runpy
import secrets
import socket
import struct
import subprocess
import sys
import tempfile
from datetime import datetime, timezone

NATIVE = False
STATE = Path('/var/lib/nexvary-cx-operations')
POLICY = Path('/etc/nexvary')
RUNNER = Path(__file__).resolve().parent
APP_UNIT = 'nexvary-cx-managed.service'
USER = 'nexvary-cx-managed'
COMMANDS = ('reload-nginx', 'restart-cx', 'renew-certificate', 'backup', 'restore-backup', 'update', 'rollback', 'recover')
UNITS = ('nginx.service', APP_UNIT, 'freeswitch.service', 'postgresql.service')
RESULT = STATE / 'result.json'
REPOSITORY = 'nexvary/NEXVARY-CX-Cloud'
TAG = re.compile(r'[A-Za-z0-9][A-Za-z0-9._-]{0,96}', re.ASCII)
ASSETS = {'release.manifest': 4096, 'release.sig': 16384, 'release.tar.gz': 256 * 1024 * 1024}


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


def save_result(action, state, artifact=None, phase=None):
    result = {'action': action, 'state': state, 'at': datetime.now(timezone.utc).isoformat()}
    if artifact:
        result['artifact'] = artifact
    if phase:
        result['phase'] = phase
    atomic_json(RESULT, result)


def atomic_json(path, result):
    with tempfile.NamedTemporaryFile(dir=STATE, delete=False) as temporary:
        temporary.write(json.dumps(result).encode())
        temporary.flush()
        os.fsync(temporary.fileno())
    os.replace(temporary.name, path)
    directory = os.open(path.parent, os.O_DIRECTORY)
    try:
        os.fsync(directory)
    finally:
        os.close(directory)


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
            # Verification-only copy. Never point PHP at the temporary restore owner.
            sql(f'ALTER ROLE {restored} NOLOGIN PASSWORD NULL;')
            sql(f'ALTER DATABASE {restored} ALLOW_CONNECTIONS false;')
    return restored


class ReleaseRedirects(http.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        url = urlsplit(newurl)
        if (url.scheme != 'https' or url.netloc not in
                {'release-assets.githubusercontent.com', 'objects.githubusercontent.com'}):
            raise RuntimeError('Unexpected release asset redirect.')
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def download_release_asset(tag, name, path):
    opener = http.build_opener(http.ProxyHandler({}), ReleaseRedirects())
    url = f'https://github.com/{REPOSITORY}/releases/download/{tag}/{name}'
    deadline = time.monotonic() + 180
    with opener.open(http.Request(url, headers={'User-Agent': 'NEXVARY-Managed-Updater'}), timeout=10) as source:
        with path.open('xb') as output:
            remaining = ASSETS[name]
            while chunk := source.read(min(65536, remaining + 1)):
                remaining -= len(chunk)
                if remaining < 0 or time.monotonic() > deadline:
                    raise RuntimeError('Release asset exceeds its admission limits.')
                output.write(chunk)
            output.flush()
            os.fsync(output.fileno())


def native_revision():
    root_entry(POLICY, directory=True)
    marker = POLICY / 'installed_revision'
    root_entry(marker)
    revision = marker.read_text().strip()
    if not re.fullmatch(r'[0-9a-f]{40}', revision):
        raise RuntimeError('Invalid native revision.')
    return revision


def update_arguments(directory, installed):
    root_entry(directory, directory=True, private=True)
    return ('bash', str(RUNNER / 'UPDATE-NEXVARY.sh'), '--native-panel' if NATIVE else '--managed-fusionpbx',
            '--bundle=' + root_entry(directory / 'release.tar.gz', private=True),
            '--manifest=' + root_entry(directory / 'release.manifest', private=True),
            '--signature=' + root_entry(directory / 'release.sig', private=True),
            '--upgrade-from=' + installed)


def prepared_release():
    pointer = STATE / 'prepared.json'
    if not pointer.exists():
        return None
    root_entry(pointer, private=True)
    release = json.loads(pointer.read_text())
    if (not re.fullmatch(r'release-[a-z0-9_]{8}', release['directory'])
            or not TAG.fullmatch(release['tag'])
            or not re.fullmatch(r'[0-9a-f]{40}', release['from_revision'])):
        raise RuntimeError('Invalid prepared release record.')
    root_entry(STATE / release['directory'], directory=True, private=True)
    return release


def prepare_update(tag, managed):
    if not TAG.fullmatch(tag):
        raise RuntimeError('Invalid release tag.')
    previous = prepared_release()
    for obsolete in STATE.glob('release-*'):
        if re.fullmatch(r'release-[a-z0-9_]{8}', obsolete.name) and (not previous or obsolete.name != previous['directory']):
            root_entry(obsolete, directory=True, private=True)
            shutil.rmtree(obsolete)
    incoming = Path(tempfile.mkdtemp(prefix='release-', dir=STATE))
    installed = managed['installed']()
    try:
        save_result('prepare-update', 'running', tag, 'downloading')
        # Authenticate the publisher metadata before fetching the large archive.
        for name in ('release.manifest', 'release.sig'):
            download_release_asset(tag, name, incoming / name)
        execute('openssl', 'dgst', '-sha256', '-verify', root_entry(POLICY / 'update-publisher.pem'),
                '-signature', str(incoming / 'release.sig'), str(incoming / 'release.manifest'))
        download_release_asset(tag, 'release.tar.gz', incoming / 'release.tar.gz')
        save_result('prepare-update', 'running', tag, 'verifying')
        execute(*update_arguments(incoming, installed), '--check-only', timeout=300)
        atomic_json(STATE / 'prepared.json', {'directory': incoming.name, 'tag': tag, 'from_revision': installed})
    except BaseException:
        shutil.rmtree(incoming)
        raise
    if previous:
        shutil.rmtree(STATE / previous['directory'], ignore_errors=True)
    return tag


def operate(action, tag=None):
    if NATIVE and action not in ('prepare-update', 'update'):
        raise RuntimeError('Unsupported native operation.')
    managed = {'installed': native_revision} if NATIVE else update_state()
    if action == 'prepare-update':
        return prepare_update(tag, managed)
    if action == 'update':
        installed = managed['installed']()
        release = prepared_release()
        if NATIVE and (not release or (tag and tag != release['tag'])):
            raise RuntimeError('No matching prepared native release.')
        if release and release['from_revision'] != installed:
            raise RuntimeError('The prepared release targets another installed revision.')
        incoming = STATE / release['directory'] if release else POLICY / 'owner-update'
        save_result(action, 'running', release['tag'] if release else None, 'installing')
        execute(*update_arguments(incoming, installed), timeout=3000)
        if NATIVE:
            target = (incoming / 'release.manifest').read_text().splitlines()[4]
            if target != 'target_revision=' + native_revision() or native_revision() == installed:
                raise RuntimeError('Native update not activated.')
        if release:
            (STATE / 'prepared.json').unlink(missing_ok=True)
            shutil.rmtree(incoming, ignore_errors=True)
        return release['tag'] if release else None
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
                return status_response(units, operation)
            operation = current_result()
            if operation and operation['state'] == 'running':
                save_result(operation['action'], 'interrupted')
                operation = current_result()
    return status_response(units, operation)


def status_response(units, operation):
    release = prepared_release()
    return {'services': units, 'operation': operation, 'prepared': release['tag'] if release else None}


def send(connection, message):
    connection.sendall(json.dumps(message).encode() + b'\n')


def serve(connection):
    credentials = connection.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize('3i'))
    _, uid, _ = struct.unpack('3i', credentials)
    if uid != pwd.getpwnam(USER).pw_uid:
        return
    connection.settimeout(2)
    request = connection.makefile('rb').readline(132)
    if request == b'status\n':
        send(connection, status())
        return
    line = request[:-1].decode('ascii', errors='replace') if request.endswith(b'\n') else ''
    action, separator, tag = line.partition(' ')
    if NATIVE and action == 'update' and separator and TAG.fullmatch(tag):
        pass
    elif not ((action in COMMANDS and not separator) or (action == 'prepare-update' and TAG.fullmatch(tag))):
        send(connection, {'accepted': False})
        return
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
            artifact = operate(action, tag)
        except (OSError, RuntimeError, ValueError, subprocess.SubprocessError):
            save_result(action, 'failed')
        else:
            save_result(action, 'completed', artifact)


if __name__ == '__main__':
    if sys.argv[1:] == ['--native']:
        NATIVE = True
        USER = 'nexvary'
        COMMANDS = ('update',)
        UNITS = ('nginx.service', 'php8.3-fpm.service', 'nexvary-queue.service',
                 'nexvary-scheduler.timer', 'freeswitch.service', 'postgresql.service', 'redis-server.service')
    elif sys.argv[1:]:
        sys.exit(64)
    os.umask(0o077)
    os.environ.update(PATH='/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', LC_ALL='C')
    with socket.fromfd(0, socket.AF_UNIX, socket.SOCK_STREAM) as client:
        serve(client)

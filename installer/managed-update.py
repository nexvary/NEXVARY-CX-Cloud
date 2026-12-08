#!/usr/bin/env python3
"""In-place package updates for the dedicated managed FusionPBX web application."""

import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import runpy
import shutil
import stat
import subprocess
import sys
import tempfile

APP = Path('/srv/nexvary-cx-managed')
UNIT = 'nexvary-cx-managed.service'
UNIT_FILE = Path('/etc/systemd/system') / UNIT
USER = 'nexvary-cx-managed'
REPOSITORY = 'https://github.com/nexvary/NEXVARY-CX-Cloud.git'
PHP = re.compile(r'/usr/sbin/php-fpm(8\.[34])')
REVISION = re.compile(r'[0-9a-f]{40}')
SNAPSHOT = re.compile(r'\.nexvary-cx-update-[a-z0-9_]{8}')


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def root_file(path):
    status = path.lstat()
    return status.st_uid == 0 and not status.st_mode & 0o022 and stat.S_ISREG(status.st_mode)


def run(*args, timeout=90, archive=None):
    result = subprocess.run(args, text=True, capture_output=True, timeout=timeout)
    if result.returncode:
        if archive:
            with (archive / 'error.log').open('a') as log:
                log.write(result.stdout[-3000:] + result.stderr[-9000:])
        raise RuntimeError(f'{Path(args[0]).name} failed (exit {result.returncode}).')
    return result.stdout


def installed(path=APP):
    head = path / '.git/HEAD'
    require(root_file(head), 'Installed release marker is unsafe.')
    revision = head.read_text().strip()
    require(REVISION.fullmatch(revision), 'The managed application must be pinned to a detached release.')
    return revision


def deployment():
    require(APP.is_dir() and not APP.is_symlink() and APP.stat().st_uid == 0
            and not APP.stat().st_mode & 0o022 and not APP.is_mount(),
            'Expected a dedicated managed application under /srv.')
    require(root_file(UNIT_FILE) and root_file(APP / 'cx-fpm.conf') and root_file(APP / '.env'),
            'The managed service or application configuration is unsafe.')
    values = {}
    for line in (APP / '.env').read_text().splitlines():
        key, _, value = line.partition('=')
        if key in {'APP_URL', 'DB_DATABASE', 'DB_CONNECTION', 'DB_HOST', 'QUEUE_CONNECTION',
                   'FREESWITCH_FUSIONPBX', 'FREESWITCH_MANAGE_TENANT_XML'}:
            require(key not in values, 'Duplicate managed configuration key.')
            values[key] = value.strip().strip('"\'')
    domain = re.fullmatch(r'https://([a-z0-9]+(?:[.-][a-z0-9]+)+)/?', values.get('APP_URL', ''))
    db = values.get('DB_DATABASE', '')
    require(domain and re.fullmatch(r'nexvary_cx_clean_[a-z0-9_]{1,30}', db)
            and values.get('DB_CONNECTION') == 'pgsql' and values.get('DB_HOST') == '127.0.0.1'
            and values.get('QUEUE_CONNECTION') == 'sync'
            and values.get('FREESWITCH_FUSIONPBX') == 'true'
            and values.get('FREESWITCH_MANAGE_TENANT_XML') == 'false',
            'This update targets the dedicated managed application and its local PostgreSQL database.')
    service = UNIT_FILE.read_text()
    version = PHP.search(service)
    require(version and f'--fpm-config {APP}/cx-fpm.conf' in service, 'The dedicated PHP-FPM service could not be identified.')
    run('systemctl', 'is-active', '--quiet', UNIT)
    return domain[1], db, version[1]


def tree_hashes(path):
    migration_root = path / 'database/migrations'
    require(migration_root.is_dir(), 'Missing application migrations.')
    return {entry.relative_to(migration_root): hashlib.sha256(entry.read_bytes()).hexdigest()
            for entry in migration_root.rglob('*.php')}


def migrate_status(php, archive):
    run('runuser', '-u', USER, '--', f'php{php}', str(APP / 'artisan'),
        'migrate:status', '--no-interaction', timeout=60, archive=archive)


def verify(domain, php, archive):
    run('systemctl', 'is-active', '--quiet', UNIT)
    run('curl', '--disable', '--noproxy', '*', '--retry', '4', '--retry-connrefused',
        '--retry-max-time', '15', '--max-time', '6', '--fail', '--silent', '--show-error',
        '--resolve', f'{domain}:443:127.0.0.1', f'https://{domain}/api/health',
        timeout=22, archive=archive)
    migrate_status(php, archive)


def transfer_runtime(source, destination):
    account = pwd.getpwnam(USER)
    for name in ('.env', 'cx-fpm.conf'):
        shutil.copy2(source / name, destination / name, follow_symlinks=False)
        os.chown(destination / name, 0, account.pw_gid)
    for directory in (source / 'storage', destination / 'storage', destination / 'bootstrap/cache'):
        require(directory.is_dir() and not directory.is_symlink() and not directory.is_mount(),
                'The application runtime directories must be local and dedicated.')
    with tempfile.TemporaryDirectory(prefix='.runtime-', dir=destination) as temp:
        copied = Path(temp) / 'storage'
        shutil.copytree(source / 'storage', copied, symlinks=True)
        for directory in (copied / 'framework/views', copied / 'framework/cache/data'):
            if directory.is_dir() and not directory.is_symlink():
                shutil.rmtree(directory)
                directory.mkdir(mode=0o750)
        (destination / 'storage').rename(Path(temp) / 'prior')
        copied.rename(destination / 'storage')
    for name in ('storage', 'bootstrap/cache'):
        run('chown', '-R', f'{USER}:{USER}', str(destination / name))


def dump_database(database, archive):
    path = archive / 'database.dump'
    with path.open('xb') as stream:
        subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', database],
                       stdout=stream, stderr=subprocess.DEVNULL, check=True, timeout=3600)
    run('pg_restore', '--list', str(path), timeout=60)


def switch(candidate, previous, domain, php, archive, database=None):
    label = 'runtime switch'
    moved = active = False
    run('systemctl', 'stop', UNIT, archive=archive)
    try:
        transfer_runtime(APP, candidate)
        if database:
            label = 'database snapshot'
            dump_database(database, archive)
        label = 'application activation'
        APP.rename(previous)
        moved = True
        candidate.rename(APP)
        active = True
        run('systemctl', 'start', UNIT, archive=archive)
        verify(domain, php, archive)
    except BaseException:
        print(f'Failure during {label}. Recovery directory: {archive}', file=sys.stderr)
        if active:
            run('systemctl', 'stop', UNIT, archive=archive)
            APP.rename(candidate)
        if moved:
            previous.rename(APP)
        run('systemctl', 'start', UNIT, archive=archive)
        verify(domain, php, archive)
        raise


def upgrade(source, target):
    domain, database, php = deployment()
    require(installed() == source and source != target and REVISION.fullmatch(target), 'Release mismatch.')
    packaged_tool = runpy.run_path(str(Path(__file__).with_name('legacy-clean.py')))['packaged_tool']
    composer, npm = (packaged_tool(tool, php) for tool in ('composer', 'npm'))
    require(composer and npm, 'Root-managed Composer 2 and npm executables are required.')
    account = pwd.getpwnam(USER)
    archive = Path(tempfile.mkdtemp(prefix='.nexvary-cx-update-', dir='/srv'))
    stage = Path(tempfile.mkdtemp(prefix='.nexvary-cx-stage-', dir='/srv'))
    os.chown(stage, account.pw_uid, account.pw_gid)
    print(f'Protected update snapshot: {archive}', flush=True)
    try:
        def build(*command, timeout=90):
            return run('runuser', '-u', USER, '--', 'env', f'HOME={account.pw_dir}', *command,
                       timeout=timeout, archive=archive)
        build('git', '-C', str(stage), 'init', '--quiet')
        build('git', '-C', str(stage), 'fetch', '--depth=1', REPOSITORY, target, timeout=300)
        build('git', '-C', str(stage), 'checkout', '--detach', '--quiet', 'FETCH_HEAD')
        require(build('git', '-C', str(stage), 'rev-parse', 'HEAD').strip() == target, 'Fetched source did not match the signed target.')
        require(tree_hashes(APP) == tree_hashes(stage), 'This managed update requires the same PostgreSQL schema migrations.')
        build('mkdir', '-p', str(stage / 'bootstrap/cache'), str(stage / 'storage'))
        build(f'php{php}', composer, 'install', '--working-dir=' + str(stage),
              '--no-dev', '--no-interaction', '--prefer-dist', '--optimize-autoloader', timeout=900)
        build(npm, '--prefix', str(stage), 'ci', '--no-audit', '--no-fund', timeout=900)
        build(npm, '--prefix', str(stage), 'run', 'build', timeout=600)
        require((stage / 'public/build/manifest.json').is_file(), 'The frontend build is missing.')
        run('chown', '-R', f'root:{USER}', str(stage), archive=archive)
        run('chmod', '-R', 'g+rX,g-w,o-rwx', str(stage), archive=archive)
        stage.chmod(0o755)
        (stage / 'public').chmod(0o755)
        run('chmod', '-R', 'o+rX', str(stage / 'public'), archive=archive)
        require(installed() == source, 'The application revision changed during the build.')
        (archive / 'release.json').write_text(json.dumps({'source': source, 'target': target, 'domain': domain}))
        switch(stage, archive / 'previous', domain, php, archive, database)
        print(f'Installed {target}. Rollback snapshot: {archive}')
    finally:
        if stage.exists():
            shutil.rmtree(stage)


def rollback(archive):
    domain, _, php = deployment()
    require(archive.parent == APP.parent and SNAPSHOT.fullmatch(archive.name)
            and archive.is_dir() and not archive.is_symlink() and archive.stat().st_uid == 0
            and stat.S_IMODE(archive.stat().st_mode) == 0o700,
            'Use a protected snapshot from this installation.')
    marker = archive / 'release.json'
    require(root_file(marker), 'Snapshot release metadata is unsafe.')
    record = json.loads(marker.read_text())
    previous = archive / 'previous'
    require(previous.is_dir() and not previous.is_symlink() and previous.stat().st_uid == 0
            and not (archive / 'rolled-back').exists()
            and installed() == record['target'] and installed(previous) == record['source']
            and record['domain'] == domain, 'Snapshot no longer matches this application.')
    require(tree_hashes(APP) == tree_hashes(previous), 'Rollback requires compatible PostgreSQL migrations.')
    switch(previous, archive / 'rolled-back', domain, php, archive)
    print('Restored application code; the current PostgreSQL database was preserved.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_subparsers(required=True, dest='mode')
    update = modes.add_parser('upgrade')
    update.add_argument('--source', required=True)
    update.add_argument('--target', required=True)
    restore = modes.add_parser('rollback')
    restore.add_argument('--snapshot', type=Path, required=True)
    args = parser.parse_args()
    os.umask(0o077)
    os.environ.update(PATH='/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', LC_ALL='C')
    require(os.geteuid() == 0, 'Run the authorized updater using sudo.')
    with os.fdopen(os.open('/run/lock/nexvary-cx-managed.lock', os.O_CREAT | os.O_WRONLY | os.O_NOFOLLOW, 0o600), 'w') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as error:
            raise RuntimeError('Another managed application operation is running.') from error
        if args.mode == 'upgrade':
            upgrade(args.source, args.target)
        else:
            rollback(args.snapshot)


if __name__ == '__main__':
    try:
        main()
    except (OSError, RuntimeError, ValueError, subprocess.SubprocessError) as error:
        print(f'[ERROR] {error if isinstance(error, RuntimeError) else "Managed update failed; inspect the protected snapshot and service status."}',
              file=sys.stderr)
        sys.exit(1)

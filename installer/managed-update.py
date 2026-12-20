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
import signal
import stat
import subprocess
import sys
import tempfile

APP = Path('/srv/nexvary-cx-managed')
UNIT = 'nexvary-cx-managed.service'
UNIT_FILE = Path('/etc/systemd/system') / UNIT
USER = 'nexvary-cx-managed'
BUNDLE = Path(__file__).resolve().parents[1]
PHP = re.compile(r'/usr/sbin/php-fpm(8\.[34])')
REVISION = re.compile(r'[0-9a-f]{40}')
SNAPSHOT = re.compile(r'\.nexvary-cx-update-[a-z0-9_]{8}')
STAGE = re.compile(r'\.nexvary-cx-stage-[a-z0-9_]{8}')
SWITCH_RECORD = 'pending-switch.json'
BACKUP_RECIPIENT = Path('/etc/nexvary/backup-recipient.pem')
LOCK_DIRECTORY = Path('/run/nexvary')
LOCK_PATH = LOCK_DIRECTORY / 'telephony.lock'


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


def installed(path=None):
    head = (path or APP) / '.git/HEAD'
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
        if key in {'APP_URL', 'DB_DATABASE', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'QUEUE_CONNECTION',
                   'FREESWITCH_FUSIONPBX', 'FREESWITCH_MANAGE_TENANT_XML'}:
            require(key not in values, 'Duplicate managed configuration key.')
            values[key] = value.strip().strip('"\'')
    domain = re.fullmatch(r'https://([a-z0-9]+(?:[.-][a-z0-9]+)+)/?', values.get('APP_URL', ''))
    db = values.get('DB_DATABASE', '')
    require(domain and re.fullmatch(r'nexvary_cx_clean_[a-z0-9_]{1,30}', db)
            and values.get('DB_CONNECTION') == 'pgsql' and values.get('DB_HOST') == '127.0.0.1'
            and values.get('DB_PORT', '5432') == '5432'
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


# Only reviewed, backward-readable additions. Keep the schema on code rollback.
ADDITIONS = {
    Path('2026_12_20_000001_create_provider_reconciliations.php'): '95723bea7af16f4be45abf09e36873a4ce38e19bf7694c64e39acaf9eb319351',
    Path('2026_12_20_000002_guard_billing_ledger.php'): '469c0e2ba395a36240b80fa87335cbb56116116ac73db4e9f5006230386bed93',
    Path('2026_12_20_000003_record_billing_hold_history.php'): '16a2fcb636ad3d417cef6b193a885cf1a96b77fda6a47be4c3712d868eeb2a80',
    Path('2026_12_19_000003_create_voicemail_folders.php'): 'd00dfff7fd456d3d9f2e192ae0dbf9c0663789085c7f822911899ae79beed2c0',
    Path('2026_12_19_000001_add_monthly_billing_limit.php'): '61b8b9c19d54ca7c8e9a9aaf4e2b3f5abfd8310f1365b59eb15e1ffa98d7df43',
    Path('2026_12_19_000002_link_billing_reversals.php'): '0b66fee75163cd03190b6d293f44559dd36b762d6258410ebc546079f3cf9b02',
    Path('2026_12_18_220000_bind_outbound_reservation_retries.php'): '74cdb31cf7c3a21ab87ac94d4d2ad3d085287e07a6528fa6560920242ace385d',
    Path('2026_12_18_050000_seal_recordings.php'): '43fa56979fc0dbce9da791551c0b4156a20b5610c0f7f6af3668568a9bcab16d',
    Path('2026_12_18_000002_media_controls.php'): 'd691f061adf53e4fadc87ff8201d500eba3b7044bccbb3cbc4a72a34c69ac417',
    Path('2026_12_18_000001_contact_center.php'): '737f68c295a7d1abffecb2bbd40acdb523247575a50ecceff6b37fbd0d0fc4c7',
    Path('2026_12_15_000001_queue_wrap_up.php'): '17ec15ee23ac56785d44d57113333c7b859332970800a775b3b469cbee68ba0e',
    Path('2026_12_14_160000_create_recording_controls.php'): '79d31fe06421af6728c4bbbde972c4874f1a3032c58ea523ae2fde779e99cf67',
    Path('2026_12_13_060000_create_phone_messages.php'): 'e4e69fe89c6cce18b66754a9bce5635a4993dc8a2e79b1faae771ee848e4c013',
    Path('2026_12_13_070000_bind_phone_message_participants.php'): 'aa014634d3acec228a69391b6fe528889011e87c2b898fae1513735328e33cda',
    Path('2026_12_12_230000_add_sms_sender_id.php'): 'b3c3210b570fcafaa66e8137f146af876aece40e5e14235798dccc8268bcab44',
    Path('2026_12_10_000001_add_native_owner_login.php'): 'c82bec29d8a7f25eb6356ff44f09d3ee852fa12616378acf662875fa7a6268ab',
    Path('2026_12_12_180000_create_mfa_devices.php'): '88c1b879032843a232c84977bca5961014f2642992fd590f0ee0763e4f4792ce',
    Path('2026_12_12_210000_add_fax_destination.php'): '0fa5b11c7f2930ffc9f568261fe3d910077459fe26e32ce9944194a29962f6e1',
    Path('2026_12_12_220000_add_fax_mail_options.php'): 'dc4bee70dfeadb037f3895222ecc339019c98e10709d0dba468b44c9418ec704',
}


def migration_plan(previous, candidate):
    before, after = tree_hashes(previous), tree_hashes(candidate)
    require(before and all(after.get(path) == digest for path, digest in before.items()),
            'Existing migrations changed or disappeared.')
    added = after.keys() - before.keys()
    require(all(ADDITIONS.get(path) == after[path] for path in added),
            'Unreviewed managed migration.')
    return sorted(added)


def stage_prebuilt(bundle, stage, target):
    payload = bundle / 'app'
    require((bundle / 'installer/MANAGED-APP').read_text().strip() == 'v1'
            and (bundle / 'installer/RELEASE').read_text().strip() == target
            and (payload / '.nexvary-version').read_text().strip() == target,
            'Missing or mismatched managed build.')
    require(not payload.is_symlink() and all(not file.is_symlink() and (file.is_file() or file.is_dir())
            for file in payload.rglob('*')), 'Unexpected entry in the managed build.')
    for name in ('.env', '.git', 'storage', 'cx-fpm.conf', 'vendor/auth.json'):
        require(not (payload / name).exists(), 'Unexpected runtime data in the managed build.')
    for name in ('vendor/autoload.php', 'public/build/manifest.json', 'artisan'):
        require((payload / name).is_file() and (payload / name).stat().st_size, 'Incomplete managed build.')
    shutil.copytree(payload, stage, dirs_exist_ok=True)
    (stage / 'bootstrap/cache').mkdir(parents=True, exist_ok=True)
    (stage / '.git').mkdir()
    (stage / '.git/HEAD').write_text(target + '\n')


def migrate_status(php, archive):
    run('runuser', '-u', USER, '--', f'php{php}', str(APP / 'artisan'),
        'migrate:status', '--pending=1', '--no-interaction', timeout=60, archive=archive)


def wait_fpm_socket():
    wait = runpy.run_path(str(Path(__file__).with_name('legacy-clean.py')))['wait_fpm_socket']
    wait()


def verify(domain, php, archive):
    run('systemctl', 'is-active', '--quiet', UNIT)
    wait_fpm_socket()
    body = run('curl', '--disable', '--noproxy', '*', '--retry', '4', '--retry-connrefused',
               '--retry-max-time', '15', '--max-time', '6', '--fail', '--silent', '--show-error',
               '--resolve', f'{domain}:443:127.0.0.1', f'https://{domain}/api/health',
               timeout=22, archive=archive)
    try:
        health = json.loads(body)
    except ValueError:
        raise RuntimeError('The managed HTTPS endpoint did not return a health report.') from None
    require(isinstance(health, dict) and health.get('status') == 'ok',
            'The managed HTTPS endpoint did not report healthy operation.')
    migrate_status(php, archive)


def transfer_runtime(source, destination):
    account = pwd.getpwnam(USER)
    for name in ('.env', 'cx-fpm.conf'):
        shutil.copy2(source / name, destination / name, follow_symlinks=False)
        os.chown(destination / name, 0, account.pw_gid)
    destination_storage = destination / 'storage'
    runtime_directories = [source / 'storage', destination / 'bootstrap/cache']
    if os.path.lexists(destination_storage):
        runtime_directories.append(destination_storage)
    for directory in runtime_directories:
        require(directory.is_dir() and not directory.is_symlink() and not directory.is_mount(),
                'The application runtime directories must be local and dedicated.')
    with tempfile.TemporaryDirectory(prefix='.runtime-', dir=destination) as temp:
        copied = Path(temp) / 'storage'
        shutil.copytree(source / 'storage', copied, symlinks=True)
        for directory in (copied / 'framework/views', copied / 'framework/cache/data'):
            if directory.is_dir() and not directory.is_symlink():
                shutil.rmtree(directory)
                directory.mkdir(mode=0o750)
        if destination_storage.exists():
            move_tree(destination_storage, Path(temp) / 'prior')
        move_tree(copied, destination_storage)
    for name in ('storage', 'bootstrap/cache'):
        run('chown', '-R', f'{USER}:{USER}', str(destination / name))


def encrypt_backup_command(recipient):
    return ('openssl', 'cms', '-encrypt', '-binary', '-stream', '-aes-256-gcm',
            '-outform', 'DER', str(recipient))


def verify_backup_recipient(recipient):
    require(recipient.is_file() and root_file(recipient) and recipient.stat().st_size <= 65536,
            'The managed updater requires the approved public backup certificate.')
    require(b'PRIVATE KEY' not in recipient.read_bytes(), 'The backup certificate file must only contain public material.')
    run('openssl', 'x509', '-in', str(recipient), '-checkend', '0', '-noout', timeout=10)
    try:
        subprocess.run(encrypt_backup_command(recipient), input=b'CX backup probe\n',
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True, timeout=10)
    except (subprocess.CalledProcessError, subprocess.TimeoutExpired):
        raise RuntimeError('The backup certificate cannot encrypt a managed snapshot.') from None


def pg_program(name, database):
    version = run('runuser', '-u', 'postgres', '--', 'psql', '-XAt', '--port=5432',
                  '--dbname', database, '--command=SHOW server_version_num', timeout=10).strip()
    require(re.fullmatch(r'[1-9][0-9][0-9]{4}', version), 'The local PostgreSQL server version could not be determined.')
    binary = Path('/usr/lib/postgresql') / str(int(version) // 10000) / 'bin' / name
    require(binary.is_file() and root_file(binary) and os.access(binary, os.X_OK),
            'The matching PostgreSQL client binary is unavailable.')
    return str(binary)


def dump_database(database, archive):
    pending = archive / 'database.dump.p7m.partial'
    exporter = subprocess.Popen(
        ['runuser', '-u', 'postgres', '--', pg_program('pg_dump', database), '--port=5432', '-Fc', database],
        stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
    )
    try:
        with pending.open('xb') as encrypted:
            subprocess.run(encrypt_backup_command(BACKUP_RECIPIENT), stdin=exporter.stdout,
                           stdout=encrypted, stderr=subprocess.DEVNULL, check=True, timeout=3600)
            require(exporter.wait(timeout=30) == 0, 'PostgreSQL could not export the recovery snapshot.')
            encrypted.flush()
            os.fsync(encrypted.fileno())
        run('openssl', 'cms', '-cmsout', '-inform', 'DER', '-in', str(pending), '-out', os.devnull, timeout=60)
        move_tree(pending, archive / 'database.dump.p7m')
    finally:
        exporter.stdout.close()
        if exporter.poll() is None:
            exporter.kill()
            exporter.wait()


def sync_directory(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def move_tree(source, destination):
    source.rename(destination)
    for parent in {source.parent, destination.parent}:
        sync_directory(parent)


def protected_snapshot(archive):
    require(archive.parent == APP.parent and SNAPSHOT.fullmatch(archive.name)
            and archive.is_dir() and not archive.is_symlink() and archive.stat().st_uid == 0
            and stat.S_IMODE(archive.stat().st_mode) == 0o700,
            'Use a protected snapshot from this installation.')


def begin_switch(archive, candidate, previous, domain, php):
    record = {
        'candidate': candidate.name,
        'parked': previous.name,
        'original': installed(),
        'target': installed(candidate),
        'domain': domain,
        'php': php,
    }
    with tempfile.NamedTemporaryFile(mode='w', dir=archive, delete=False) as temporary:
        json.dump(record, temporary)
        temporary.flush()
        os.fsync(temporary.fileno())
    move_tree(Path(temporary.name), archive / SWITCH_RECORD)


def finish_switch(archive):
    (archive / SWITCH_RECORD).unlink()
    sync_directory(archive)


def recover(archive):
    protected_snapshot(archive)
    marker = archive / SWITCH_RECORD
    require(marker.exists() and root_file(marker), 'No protected interrupted switch was found.')
    record = json.loads(marker.read_text())
    candidate_name = record['candidate']
    parked_name = record['parked']
    require(isinstance(candidate_name, str) and len(candidate_name) < 80
            and REVISION.fullmatch(record['original']) and REVISION.fullmatch(record['target'])
            and record['original'] != record['target']
            and re.fullmatch(r'[a-z0-9]+(?:[.-][a-z0-9]+)+', record['domain'])
            and record['php'] in {'8.3', '8.4'}, 'Invalid interrupted switch metadata.')
    if parked_name == 'previous' and STAGE.fullmatch(candidate_name):
        candidate = APP.parent / candidate_name
    else:
        require(parked_name == 'rolled-back' and candidate_name == 'previous',
                'Invalid interrupted switch paths.')
        candidate = archive / 'previous'
    parked = archive / parked_name
    original, target = record['original'], record['target']

    def revision(tree):
        if not os.path.lexists(tree):
            return None
        require(tree.is_dir() and not tree.is_symlink() and tree.stat().st_uid == 0
                and not tree.stat().st_mode & 0o022, 'An interrupted switch tree is unsafe.')
        return installed(tree)

    layout = (revision(APP), revision(candidate), revision(parked))
    if layout == (target, None, original):
        run('systemctl', 'stop', UNIT, archive=archive)
        transfer_runtime(APP, parked)
        move_tree(APP, candidate)
        move_tree(parked, APP)
    elif layout == (None, target, original):
        move_tree(parked, APP)
    else:
        require(layout == (original, target, None), 'The interrupted switch layout requires manual review.')

    run('bash', str(APP / 'installer/database/native.sh'), 'php' + record['php'], 'runtime', archive=archive)
    run('systemctl', 'start', UNIT, archive=archive)
    verify(record['domain'], record['php'], archive)
    finish_switch(archive)


def record_recent_service_log(archive):
    try:
        output = run('journalctl', '--unit', UNIT, '--lines', '30', '--no-pager',
                     '--output', 'short-iso', timeout=5)
        with (archive / 'service-journal.log').open('a') as log:
            log.write(output[-12000:])
    except (OSError, RuntimeError, subprocess.SubprocessError):
        # Preserve the original activation error when the journal is unavailable.
        pass


def switch(candidate, previous, domain, php, archive, database=None, additions=()):
    label = 'runtime switch'
    begin_switch(archive, candidate, previous, domain, php)
    try:
        run('systemctl', 'stop', UNIT, archive=archive)
        transfer_runtime(APP, candidate)
        if database:
            label = 'database snapshot'
            dump_database(database, archive)
        label = 'application activation'
        move_tree(APP, previous)
        move_tree(candidate, APP)
        if database:
            label = 'reviewed database additions'
            run('bash', str(APP / 'installer/database/native.sh'), f'php{php}',
                'migrate' if additions else 'status',
                *('--path=database/migrations/' + str(name) for name in additions),
                timeout=300, archive=archive)
            migrate_status(php, archive)
            label = 'application activation'
        run('bash', str(APP / 'installer/database/native.sh'), f'php{php}', 'runtime', archive=archive)
        run('systemctl', 'start', UNIT, archive=archive)
        verify(domain, php, archive)
    except BaseException:
        print(f'Failure during {label}. Recovery directory: {archive}', file=sys.stderr)
        record_recent_service_log(archive)
        previous_handler = signal.signal(signal.SIGTERM, signal.SIG_IGN)
        try:
            recover(archive)
        finally:
            signal.signal(signal.SIGTERM, previous_handler)
        raise
    finish_switch(archive)


def upgrade(source, target):
    domain, database, php = deployment()
    require(installed() == source and source != target and REVISION.fullmatch(target), 'Release mismatch.')
    verify_backup_recipient(BACKUP_RECIPIENT)
    require(not any(APP.parent.glob('.nexvary-cx-update-*/pending-switch.json')),
            'Recover the interrupted managed update first.')
    archive = Path(tempfile.mkdtemp(prefix='.nexvary-cx-update-', dir='/srv'))
    stage = Path(tempfile.mkdtemp(prefix='.nexvary-cx-stage-', dir='/srv'))
    print(f'Protected update snapshot: {archive}', flush=True)
    try:
        stage_prebuilt(BUNDLE, stage, target)
        additions = migration_plan(APP, stage)
        migrate_status(php, archive)
        run('chown', '-R', f'root:{USER}', str(stage), archive=archive)
        run('chmod', '-R', 'g+rX,g-w,o-rwx', str(stage), archive=archive)
        stage.chmod(0o755)
        (stage / 'public').chmod(0o755)
        run('chmod', '-R', 'o+rX', str(stage / 'public'), archive=archive)
        require(installed() == source, 'The application revision changed during the build.')
        (archive / 'release.json').write_text(json.dumps({'source': source, 'target': target, 'domain': domain}))
        switch(stage, archive / 'previous', domain, php, archive, database, additions)
        print(f'Installed {target}. Rollback snapshot: {archive}')
    finally:
        if stage.exists() and not (archive / SWITCH_RECORD).exists():
            shutil.rmtree(stage)


def rollback(archive):
    domain, _, php = deployment()
    protected_snapshot(archive)
    marker = archive / 'release.json'
    require(root_file(marker), 'Snapshot release metadata is unsafe.')
    record = json.loads(marker.read_text())
    previous = archive / 'previous'
    require(previous.is_dir() and not previous.is_symlink() and previous.stat().st_uid == 0
            and not (archive / 'rolled-back').exists()
            and installed() == record['target'] and installed(previous) == record['source']
            and record['domain'] == domain, 'Snapshot no longer matches this application.')
    migration_plan(previous, APP)
    switch(previous, archive / 'rolled-back', domain, php, archive)
    print('Restored application code; the current PostgreSQL database was preserved.')


def interrupt(*_):
    raise RuntimeError('Managed update was interrupted.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_subparsers(required=True, dest='mode')
    update = modes.add_parser('upgrade')
    update.add_argument('--source', required=True)
    update.add_argument('--target', required=True)
    restore = modes.add_parser('rollback')
    restore.add_argument('--snapshot', type=Path, required=True)
    recover_parser = modes.add_parser('recover')
    recover_parser.add_argument('--snapshot', type=Path, required=True)
    args = parser.parse_args()
    os.umask(0o077)
    os.environ.update(PATH='/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', LC_ALL='C')
    require(os.geteuid() == 0, 'Run the authorized updater using sudo.')
    # Serialize application swaps with FusionPBX runtime provisioning so the
    # broker never loads an application tree while it is being replaced.
    try:
        LOCK_DIRECTORY.mkdir(mode=0o750)
    except FileExistsError:
        pass
    lock_directory_status = LOCK_DIRECTORY.lstat()
    require(stat.S_ISDIR(lock_directory_status.st_mode) and lock_directory_status.st_uid == 0
            and not lock_directory_status.st_mode & 0o022,
            'The managed update lock directory is unsafe.')
    lock_fd = os.open(LOCK_PATH, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    with os.fdopen(lock_fd, 'r+b') as lock:
        lock_status = os.fstat(lock.fileno())
        lock_path_status = LOCK_PATH.lstat()
        require(stat.S_ISREG(lock_status.st_mode) and lock_status.st_uid == 0
                and not lock_status.st_mode & 0o077
                and not stat.S_ISLNK(lock_path_status.st_mode)
                and (lock_status.st_dev, lock_status.st_ino) == (lock_path_status.st_dev, lock_path_status.st_ino),
                'The managed update lock file is unsafe.')
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as error:
            raise RuntimeError('Another managed application operation is running.') from error
        if args.mode == 'recover':
            recover(args.snapshot)
            print('Recovered the pre-switch application; PostgreSQL data was preserved.')
            return
        require(not any((path / SWITCH_RECORD).exists() for path in APP.parent.glob('.nexvary-cx-update-*')
                        if path.is_dir() and not path.is_symlink() and SNAPSHOT.fullmatch(path.name)
                        and path.stat().st_uid == 0 and stat.S_IMODE(path.stat().st_mode) == 0o700),
                'An interrupted switch requires recovery before another update or rollback.')
        signal.signal(signal.SIGTERM, interrupt)
        if args.mode == 'upgrade':
            upgrade(args.source, args.target)
        else:
            rollback(args.snapshot)


if __name__ == '__main__':
    try:
        main()
    except (OSError, RuntimeError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        print(f'[ERROR] {error if isinstance(error, RuntimeError) else "Managed update failed; inspect the protected snapshot and service status."}',
              file=sys.stderr)
        sys.exit(1)

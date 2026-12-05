#!/usr/bin/env python3
"""Run the pinned native acceptance cycle on two explicitly approved Debian lab hosts."""
import argparse
import hashlib
import json
import re
import shlex
import subprocess
import sys
import tarfile
import time
from pathlib import Path, PurePosixPath


STAGES = (
    'probe', 'snapshot-clean', 'install-source', 'setup', 'calls-initial',
    'restart-switch', 'calls-switch-restarted',
    'reboot-source', 'calls-rebooted', 'backup', 'scheduled-backup',
    'prepare-restore', 'verify-restore-files', 'full-restore', 'calls-restored', 'reboot-restore',
    'calls-restore-rebooted', 'snapshot-before-upgrade', 'inject-upgrade-failure',
    'failed-upgrade', 'verify-upgrade-failure', 'rollback', 'calls-rolled-back',
)


def require(condition, message):
    if not condition:
        raise ValueError(message)


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def check_bundle(bundle, root):
    revision = bundle['revision']
    checksum = bundle['sha256']
    require(re.fullmatch('[0-9a-f]{40}', revision), 'Bundle revision must be a full Git SHA.')
    require(re.fullmatch('[0-9a-f]{64}', checksum), 'Provide the trusted archive SHA-256.')
    archive = (root / bundle['archive']).resolve(strict=True)
    require(digest(archive) == checksum, 'The archive does not match the trusted digest.')
    with tarfile.open(archive) as source:
        entries = {}
        for member in source:
            path = PurePosixPath(member.name)
            require(path.parts and not path.is_absolute() and '..' not in path.parts
                    and (member.isdir() or member.isfile()) and path not in entries,
                    'The archive contains an unsafe or duplicate entry.')
            entries[path] = member
        roots = {path.parts[0] for path in entries}
        require(len(roots) == 1, 'The bundle must contain one top-level directory.')
        package = PurePosixPath(roots.pop())
        manifest = source.extractfile(entries[package / 'SHA256SUMS']).read().decode()
        checked = set()
        for line in manifest.splitlines():
            checksum, relative = line.split('  ', 1)
            path = package / relative
            require(relative.startswith('./') and path not in checked and path in entries
                    and entries[path].isfile(), 'The bundle manifest contains an invalid entry.')
            with source.extractfile(entries[path]) as stream:
                require(hashlib.file_digest(stream, 'sha256').hexdigest() == checksum,
                        'A bundle file failed checksum verification.')
            checked.add(path)
        require(checked == {p for p, m in entries.items() if m.isfile()} - {package / 'SHA256SUMS'}
                and {package / name for name in ('INSTALL-NEXVARY.sh', 'UPDATE-NEXVARY.sh', 'installer/RELEASE')} <= checked,
                'The bundle manifest is incomplete.')
        pin = source.extractfile(entries[package / 'installer/RELEASE']).read().decode().strip()
        require(pin == revision, 'installer/RELEASE does not match the selected revision.')
    return archive, revision, bundle['sha256']


def run(command, *, timeout, allowed=(0,)):
    # Shell output can contain setup data. Its contents are consumed only by the caller.
    result = subprocess.run(command, text=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=timeout)
    if result.returncode not in allowed:
        raise RuntimeError(f'Command failed with status {result.returncode}.')
    return result


SSH = ('-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes', '-o', 'ConnectTimeout=8')


def remote(host, *command, timeout=60, allowed=(0,)):
    return run(['ssh', *SSH, host, shlex.join(command)], timeout=timeout, allowed=allowed)


def probe(host, role):
    result = remote(host, 'sudo', '-n', 'bash', '-euc', '''
        . /etc/os-release
        [[ "$ID" == debian && "$VERSION_ID" == 12 && "$(cat /proc/1/comm)" == systemd ]]
        [[ -f /etc/nexvary-qualification-role && ! -L /etc/nexvary-qualification-role ]]
        [[ "$(stat -c '%u:%a' /etc/nexvary-qualification-role)" == '0:644' ]]
        [[ "$(< /etc/nexvary-qualification-role)" == "$1" ]]
        [[ ! -e /etc/nexvary/installed_revision && ! -e /var/www/nexvary-cx ]]
        for command in bash sha256sum tar systemctl busctl journalctl; do command -v "$command" >/dev/null; done
        printf '%s %s %s %s %s\\n' "$(< /etc/machine-id)" "$(nproc)" \
            "$(awk '/MemTotal:/ { print $2 }' /proc/meminfo)" \
            "$(df -Pk /var | awk 'END {print $4}')" "$(df -Pi /var | awk 'END {print $4}')"
        ''', 'probe', role)
    machine, cpu, memory, storage, inodes = result.stdout.split()
    require(int(cpu) >= 2 and int(memory) >= 3_800_000 and int(storage) >= 16 * 1024**2
            and int(inodes) >= 200_000, f'{role} requires 2 CPUs, 4 GB RAM, 16 GiB free and 200,000 free inodes.')
    return machine



def probe_backup(host, recipient, directory):
    remote(host, 'sudo', '-n', 'bash', '-euc', """
        [[ -f "$1" && ! -L "$1" && -r "$1" ]]
        [[ -d "$2" && ! -L "$2" && "$(realpath -e "$2")" == "$2" ]]
        [[ "$(stat -c '%u:%a' "$2")" == '0:700' ]]
        """, 'backup-preflight', recipient, directory)


def check_encrypted_archive(host, root, name):
    require(re.fullmatch(r'nexvary-backup-[0-9]{8}T[0-9]{6}Z[.][A-Za-z0-9]+', name),
            'The expected encrypted backup identifier was not returned.')
    remote(host, 'sudo', '-n', 'bash', '-euc', """
        cd -- "$1/$2"
        [[ "$(realpath -e .)" == "$1/$2" && "$(stat -c '%u:%a' .)" == '0:700' ]]
        [[ -f SHA256SUMS && ! -L SHA256SUMS && -f recovery.tar.gpg && ! -L recovery.tar.gpg ]]
        [[ "$(stat -c '%u:%a' recovery.tar.gpg)" == '0:600' ]]
        grep -qxE '[0-9a-f]{64}  recovery[.]tar[.]gpg' SHA256SUMS
        [[ "$(wc -l < SHA256SUMS)" == 1 ]]
        sha256sum -c --strict --quiet SHA256SUMS
        """, 'encrypted-backup', root, name)


def stage_bundle(host, bundle, name):
    archive, _, checksum = bundle
    scratch = remote(host, 'mktemp', '-d', '/var/tmp/nexvary-qualification.XXXXXXXX').stdout.strip()
    require(re.fullmatch(r'/var/tmp/nexvary-qualification\.[A-Za-z0-9]+', scratch),
            'The remote staging directory was not confirmed.')
    run(['scp', '-q', *SSH, str(archive), f'{host}:{scratch}/{name}.tar.gz'], timeout=300)
    remote(host, 'bash', '-euc', '''
        cd "$1"
        printf '%s  %s.tar.gz\\n' "$3" "$2" | sha256sum -c --strict --quiet
        mkdir -- "$2"
        tar --strip-components=1 -xzf "$2.tar.gz" -C "$2"
        cd "$2"
        sha256sum -c --strict --quiet SHA256SUMS
        ''', 'bundle', scratch, name, checksum)
    return f'{scratch}/{name}'


def installed(host, revision):
    actual = remote(host, 'sudo', '-n', 'cat', '/etc/nexvary/installed_revision').stdout.strip()
    require(actual == revision, 'The installed revision differs from the candidate.')
    units = ('postgresql', 'redis-server', 'php8.3-fpm', 'nginx', 'freeswitch',
             'nexvary-queue', 'nexvary-scheduler.timer')
    result = remote(host, 'sudo', '-n', 'systemctl', 'is-active', *units)
    require(result.stdout.splitlines() == ['active'] * len(units),
            'One or more required services are not active.')


def reboot(host):
    before = remote(host, 'cat', '/proc/sys/kernel/random/boot_id').stdout.strip()
    remote(host, 'sudo', '-n', 'systemctl', '--no-block', 'reboot')
    for _ in range(36):
        try:
            after = remote(host, 'cat', '/proc/sys/kernel/random/boot_id', timeout=12).stdout.strip()
            if after and after != before:
                return
        except (RuntimeError, subprocess.TimeoutExpired):
            pass
        time.sleep(5)
    raise RuntimeError('SSH did not return with a new boot ID.')


def restart_switch(host):
    def invocation():
        return remote(host, 'sudo', '-n', 'systemctl', 'show', '--property=InvocationID',
                      '--value', 'freeswitch.service').stdout.strip()

    before = invocation()
    require(re.fullmatch(r'[0-9a-f]{32}', before) and int(before, 16),
            'FreeSWITCH has no systemd invocation ID before restart.')
    remote(host, 'sudo', '-n', 'systemctl', 'restart', 'freeswitch.service', timeout=180)
    after = invocation()
    require(re.fullmatch(r'[0-9a-f]{32}', after) and int(after, 16) and after != before,
            'FreeSWITCH did not report a new systemd invocation after restart.')


def check_calls(receipt):
    require(all(receipt[key] is True for key in ('https', 'isolated', 'esl_allowed', 'esl_denied')),
            'HTTPS, tenant scope and both ESL probes are required.')
    tenants = receipt['tenants']
    require(set(tenants) == {'LAB-TENANT-A', 'LAB-TENANT-B'}, 'Both synthetic tenant receipts are required.')
    for tenant in tenants.values():
        require(type(tenant['calls']) is int and tenant['calls'] >= 2
                and all(tenant[key] is True for key in ('registered', 'rtp_both_directions', 'cdr_correlated')),
                'Each tenant must complete two calls with registration, bidirectional RTP and matching CDRs.')


def check_restore_files(host, folder, revision):
    require(re.fullmatch(r'/var/tmp/nexvary-qualification\.[A-Za-z0-9]+/restore', folder),
            'Use the private recovery staging directory supplied to the hook.')
    remote(host, 'sudo', '-n', 'bash', '-euc', '''
        cd "$1"
        [[ "$(stat -c '%u:%a' .)" == '0:700' ]]
        for item in SHA256SUMS RECOVERY database.dump host-config.tar.gz; do
            [[ -f "$item" && ! -L "$item" ]]
        done
        awk 'BEGIN {ok=1} !(/^[0-9a-f]+  (RECOVERY|database[.]dump|host-config[.]tar[.]gz)$/ && length($1)==64) {ok=0}
            {seen[$2]++} END {exit !(ok && NR==3 && seen["RECOVERY"]==1 && seen["database.dump"]==1 && seen["host-config.tar.gz"]==1)}' SHA256SUMS
        sha256sum -c --strict --quiet SHA256SUMS
        grep -qxF 'format=1' RECOVERY
        grep -qxF "source_commit=$2" RECOVERY
        pg_restore --list database.dump >/dev/null
        tar -tzf host-config.tar.gz >/dev/null
        ''', 'recovery', folder, revision)


def cycle(config, candidate, upgrade, hook_path, mode):
    hosts = {role: config[role] for role in ('source', 'restore')}
    for host in hosts.values():
        require(re.fullmatch(r'(?:[A-Za-z_][A-Za-z0-9_-]*@)?[A-Za-z0-9][A-Za-z0-9_.-]*', host),
                'Use an explicitly approved SSH alias or user@alias.')
    require(hosts['source'] != hosts['restore'], 'Independent source and restore SSH aliases are required.')
    require(candidate[1] != upgrade[1], 'The upgrade must use a different pinned bundle.')
    require(re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9.-]*\.test', config['lab_domain']),
            'Use an isolated HTTPS hostname under .test.')
    for key in ('backup_recipient', 'backup_dir'):
        require(re.fullmatch(r'(?:/[A-Za-z0-9_.-]+)+', config[key]) and '..' not in PurePosixPath(config[key]).parts,
                'Backup paths must be absolute paths in the approved source lab.')
    if mode == 'plan':
        print('DRY RUN. Bundle digests and revisions verified locally.')
        print('\n'.join(STAGES))
        return
    machine_ids = [probe(host, role) for role, host in hosts.items()]
    require(len(set(machine_ids)) == 2, 'Both SSH aliases point to the same system identity.')
    probe_backup(hosts['source'], config['backup_recipient'], config['backup_dir'])
    print('PASS probe', flush=True)
    if mode == 'probe':
        return

    source, target = hosts['source'], hosts['restore']
    revision = candidate[1]
    packages = {}

    def hook(stage, receipt=False, **context):
        environment = dict(context, phase=stage, source=source, restore=target, revision=revision,
                           lab_domain=config['lab_domain'], **packages)
        # A private hook owns site-specific actions and assertions. It returns only controlled JSON.
        result = subprocess.run([str(hook_path), stage], input=json.dumps(environment), text=True,
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=93600 if stage == 'scheduled-backup' else 7200)
        require(result.returncode == 0, f'{stage} hook failed; inspect the restricted lab record.')
        return json.loads(result.stdout) if receipt else None

    def passed(stage):
        print(f'PASS {stage}', flush=True)

    def calls(stage, host):
        installed(host, revision)
        check_calls(hook(stage, True, host=host))
        passed(stage)

    hook('snapshot-clean')
    passed('snapshot-clean')
    packages['source_bundle'] = stage_bundle(source, candidate, 'candidate')
    packages['restore_bundle'] = stage_bundle(target, candidate, 'candidate')
    packages['upgrade_bundle'] = stage_bundle(source, upgrade, 'upgrade')
    remote(source, 'sudo', '-n', 'bash', packages['source_bundle'] + '/INSTALL-NEXVARY.sh',
           '--domain=' + config['lab_domain'], '--https=self', '--yes', timeout=7200)
    installed(source, revision)
    passed('install-source')
    hook('setup')
    passed('setup')
    calls('calls-initial', source)
    restart_switch(source)
    passed('restart-switch')
    calls('calls-switch-restarted', source)
    reboot(source)
    passed('reboot-source')
    calls('calls-rebooted', source)

    common = (config['backup_recipient'], config['backup_dir'])
    remote(source, 'sudo', '-n', 'nexvary', 'backup', '--schedule', '--dry-run', *common)
    manual = remote(source, 'sudo', '-n', 'nexvary', 'backup', *common, timeout=1800).stdout.splitlines()
    prefix = 'Encrypted recovery export written to ' + config['backup_dir'] + '/'
    receipts = [line.removeprefix(prefix) for line in manual if line.startswith(prefix)]
    require(len(receipts) == 1, 'No unambiguous manual backup receipt.')
    check_encrypted_archive(source, config['backup_dir'], receipts[0])
    passed('backup')
    remote(source, 'sudo', '-n', 'nexvary', 'backup', '--schedule', '--apply', *common)
    def last_trigger():
        result = remote(source, 'busctl', 'get-property', 'org.freedesktop.systemd1',
                        '/org/freedesktop/systemd1/unit/nexvary_2dbackup_2etimer',
                        'org.freedesktop.systemd1.Timer', 'LastTriggerUSecMonotonic').stdout.split()
        require(len(result) == 2 and result[0] == 't', 'Could not read the systemd timer trigger.')
        return int(result[1])
    remote(source, 'systemctl', 'is-active', 'nexvary-backup.timer')
    before = last_trigger()
    staging = packages['restore_bundle'].rsplit('/', 1)[0] + '/restore'
    receipt = hook('scheduled-backup', True, backup_dir=config['backup_dir'])
    trigger = last_trigger()
    require(trigger > before, 'A new timer firing is required.')
    archive = receipt['archive']
    require(archive != receipts[0], 'The scheduled run must produce a different backup from the manual run.')
    service = remote(source, 'sudo', '-n', 'systemctl', 'show', '-p', 'Result', '-p', 'ExecMainStatus',
                     'nexvary-backup.service').stdout.splitlines()
    require(set(service) == {'Result=success', 'ExecMainStatus=0'}, 'The scheduled backup service did not succeed.')
    journal = remote(source, 'sudo', '-n', 'journalctl', '-b', '-u', 'nexvary-backup.service', '--no-pager',
                     '-o', 'json', '-n', '10', '--grep', '^Encrypted recovery export written to ').stdout.splitlines()
    entries = (json.loads(line) for line in journal)
    require(any(entry.get('MESSAGE') == prefix + archive
                and int(entry['__MONOTONIC_TIMESTAMP']) >= trigger for entry in entries),
            'The scheduled service journal did not confirm the returned archive.')
    check_encrypted_archive(source, config['backup_dir'], archive)
    passed('scheduled-backup')
    transfer = hook('prepare-restore', True, recovery_staging=staging, backup_dir=config['backup_dir'], archive=archive)
    require(transfer['outer_manifest_verified'] is True, 'Verify the received encrypted archive before decryption.')
    passed('prepare-restore')
    check_restore_files(target, staging, revision)
    passed('verify-restore-files')
    restore = hook('full-restore', True, recovery_staging=staging)
    require(all(restore[key] is True for key in ('database', 'configuration', 'media', 'encrypted_credentials')),
            'Full restore evidence must include database, switch configuration, media and encrypted credentials.')
    passed('full-restore')
    calls('calls-restored', target)
    reboot(target)
    passed('reboot-restore')
    calls('calls-restore-rebooted', target)

    hook('snapshot-before-upgrade')
    passed('snapshot-before-upgrade')
    hook('inject-upgrade-failure', upgrade_revision=upgrade[1])
    passed('inject-upgrade-failure')
    result = remote(source, 'sudo', '-n', 'bash', packages['upgrade_bundle'] + '/UPDATE-NEXVARY.sh',
                    '--bundle=' + packages['upgrade_bundle'] + '.tar.gz', '--sha256=' + upgrade[2],
                    '--upgrade-from=' + revision, '--domain=' + config['lab_domain'], '--reuse-cert', '--yes',
                    timeout=7200, allowed=range(256))
    require(result.returncode not in (0, 255), 'The pinned upgrade did not fail in the installer.')
    passed('failed-upgrade')
    failure = hook('verify-upgrade-failure', True, exit_status=result.returncode, upgrade_revision=upgrade[1])
    require(failure['expected_fault'] is True, 'The planned installer failure was not identified.')
    passed('verify-upgrade-failure')
    rollback = hook('rollback', True)
    require(rollback['method'] in ('automatic', 'operator-assisted', 'snapshot')
            and rollback['data_preserved'] is True, 'Rollback method and data preservation are required.')
    passed('rollback')
    calls('calls-rolled-back', source)
    print('Native lab cycle completed. Independent release gates remain separate.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('config', type=Path)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument('--dry-run', action='store_true', help='Validate local bundles and print the plan (default).')
    modes.add_argument('--probe', action='store_true', help='Run only non-mutating SSH host checks.')
    modes.add_argument('--apply', action='store_true', help='Run the full cycle on the two approved lab hosts.')
    args = parser.parse_args()
    try:
        config = json.loads(args.config.read_text())
        root = args.config.resolve().parent
        candidate = check_bundle(config['candidate'], root)
        upgrade = check_bundle(config['upgrade'], root)
        hook = (root / config['hook']).resolve(strict=True) if args.apply else None
        cycle(config, candidate, upgrade, hook, 'apply' if args.apply else 'probe' if args.probe else 'plan')
    except (KeyError, OSError, ValueError, TypeError, RuntimeError, subprocess.TimeoutExpired, tarfile.TarError) as error:
        # Host commands do not print captured stdout or stderr, even on failure.
        print(f'Native lab check stopped. {error}', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())

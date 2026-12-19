import contextlib
import importlib.util
import io
import json
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch


spec = importlib.util.spec_from_file_location('native_lab', Path(__file__).parents[1] / 'qa-native-debian.py')
lab = importlib.util.module_from_spec(spec)
spec.loader.exec_module(lab)


class NativeHarnessTest(unittest.TestCase):
    config = {
        'source': 'approved-source', 'restore': 'approved-restore', 'lab_domain': 'pbx.example.test',
        'backup_recipient': '/var/tmp/lab/recovery-public.asc', 'backup_dir': '/var/tmp/lab/backup',
    }
    candidate = (Path('source.tar.gz'), 'a' * 40, '1' * 64)
    upgrade = (Path('upgrade.tar.gz'), 'b' * 40, '2' * 64)

    def test_dry_run_never_touches_a_host(self):
        output = io.StringIO()
        with patch.object(lab, 'remote') as remote, patch.object(lab.subprocess, 'run') as runner:
            with contextlib.redirect_stdout(output):
                lab.cycle(self.config, self.candidate, self.upgrade, None, 'plan')
        remote.assert_not_called()
        runner.assert_not_called()
        self.assertEqual(output.getvalue().splitlines()[1:], list(lab.STAGES))

    def test_probe_refuses_a_shared_machine(self):
        with patch.object(lab, 'probe', return_value='same-machine'), patch.object(lab, 'stage_bundle') as stage:
            with self.assertRaisesRegex(ValueError, 'same system identity'):
                lab.cycle(self.config, self.candidate, self.upgrade, None, 'probe')
        stage.assert_not_called()

    def test_bundle_rejects_wrong_pin_and_extra_unlisted_file(self):
        import tarfile

        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            package = root / 'package'
            (package / 'installer').mkdir(parents=True)
            for relative, contents in {'INSTALL-NEXVARY.sh': '# fixture', 'UPDATE-NEXVARY.sh': '# fixture',
                                       'installer/RELEASE': self.candidate[1]}.items():
                (package / relative).write_text(contents)
            required = [p for p in package.rglob('*') if p.is_file()]
            (package / 'SHA256SUMS').write_text(''.join(
                f'{lab.digest(file)}  ./{file.relative_to(package)}\n' for file in required
            ))
            archive = root / 'fixture.tar.gz'

            def bundle():
                with tarfile.open(archive, 'w:gz') as tar:
                    tar.add(package, arcname='package')
                return {'archive': archive.name, 'revision': self.candidate[1], 'sha256': lab.digest(archive)}

            self.assertEqual(lab.check_bundle(bundle(), root)[1], self.candidate[1])
            with self.assertRaisesRegex(ValueError, 'RELEASE'):
                lab.check_bundle(dict(bundle(), revision=self.upgrade[1]), root)
            (package / 'unlisted').write_text('fixture')
            with self.assertRaisesRegex(ValueError, 'incomplete'):
                lab.check_bundle(bundle(), root)

    def execute_fixture(self, triggers, upgrade_status, manifest_verified=True, service_ok=True, journal_time=6):
        call = {'calls': 2, 'registered': True, 'rtp_both_directions': True, 'cdr_correlated': True}
        call_receipt = dict(https=True, isolated=True, esl_allowed=True, esl_denied=True,
                            tenants={'LAB-TENANT-A': call, 'LAB-TENANT-B': call})
        responses = {
            'scheduled-backup': {'archive': 'nexvary-backup-20261203T010000Z.fixture2'},
            'prepare-restore': {'outer_manifest_verified': manifest_verified},
            'full-restore': dict(database=True, configuration=True, media=True, encrypted_credentials=True),
            'verify-upgrade-failure': {'expected_fault': True},
            'rollback': dict(method='snapshot', data_preserved=True),
        }
        events = []

        def remote(host, *command, **kwargs):
            if command[0] == 'busctl':
                reply = f't {next(triggers)}'
            else:
                reply = ''
            if command == ('sudo', '-n', 'nexvary', 'backup', self.config['backup_recipient'], self.config['backup_dir']):
                reply = 'Encrypted recovery export written to /var/tmp/lab/backup/nexvary-backup-20261203T005000Z.fixture1'
            if command == ('sudo', '-n', 'systemctl', 'restart', 'freeswitch.service'):
                events.append('restart-switch')
            if command == ('sudo', '-n', 'systemctl', 'show', '--property=InvocationID', '--value', 'freeswitch.service'):
                reply = ('2' if 'restart-switch' in events else '1') * 32
            if command[:4] == ('sudo', '-n', 'systemctl', 'show') and command[-1] == 'nexvary-backup.service':
                reply = 'Result=success\nExecMainStatus=0\n' if service_ok else 'Result=exit-code\nExecMainStatus=1\n'
            if command[:3] == ('sudo', '-n', 'journalctl'):
                reply = json.dumps({'MESSAGE': 'Encrypted recovery export written to /var/tmp/lab/backup/'
                                    + responses['scheduled-backup']['archive'], '__MONOTONIC_TIMESTAMP': str(journal_time)})
            if any(arg.endswith('/UPDATE-NEXVARY.sh') for arg in command):
                events.append('upgrade-attempt')
                return subprocess.CompletedProcess(command, upgrade_status, reply)
            return subprocess.CompletedProcess(command, 0, reply)

        def hook(command, input, **kwargs):
            name = command[1]
            payload = json.loads(input)
            self.assertEqual(payload['revision'], self.candidate[1])
            events.append(name)
            data = call_receipt if name.startswith('calls-') else responses.get(name, {})
            return subprocess.CompletedProcess(command, 0, json.dumps(data))

        output = io.StringIO()
        with patch.object(lab, 'probe', side_effect=('machine-a', 'machine-b')), \
                patch.object(lab, 'remote', side_effect=remote), patch.object(lab.subprocess, 'run', side_effect=hook), \
                patch.object(lab, 'stage_bundle', return_value='/var/tmp/nexvary-qualification.fixture/bundle'), \
                patch.object(lab, 'installed'), patch.object(lab, 'reboot') as reboot, \
                patch.object(lab, 'check_encrypted_archive') as encrypted, \
                patch.object(lab, 'check_restore_files') as restore, contextlib.redirect_stdout(output):
            try:
                lab.cycle(self.config, self.candidate, self.upgrade, Path('unused-hook'), 'apply')
            except ValueError as error:
                return str(error), events
        self.assertEqual(reboot.call_count, 2)
        self.assertEqual(encrypted.call_count, 2)
        restore.assert_called_once()
        self.assertEqual([line[5:] for line in output.getvalue().splitlines() if line.startswith('PASS ')],
                         list(lab.STAGES))
        return None, events

    def test_cycle_requires_real_timer_progress_and_expected_failure(self):
        error, events = self.execute_fixture(iter((0, 5)), 1)
        self.assertIsNone(error)
        self.assertLess(events.index('calls-initial'), events.index('restart-switch'))
        self.assertLess(events.index('restart-switch'), events.index('calls-switch-restarted'))
        self.assertLess(events.index('calls-switch-restarted'), events.index('calls-rebooted'))
        self.assertLess(events.index('scheduled-backup'), events.index('prepare-restore'))
        self.assertLess(events.index('prepare-restore'), events.index('full-restore'))
        self.assertLess(events.index('upgrade-attempt'), events.index('rollback'))
        error, events = self.execute_fixture(iter((5, 5)), 1)
        self.assertIn('timer firing', error)
        self.assertNotIn('full-restore', events)
        error, events = self.execute_fixture(iter((0, 5)), 0)
        self.assertIn('did not fail', error)
        self.assertNotIn('rollback', events)
        error, events = self.execute_fixture(iter((0, 5)), 1, manifest_verified=False)
        self.assertIn('received encrypted archive', error)
        self.assertNotIn('full-restore', events)

    def test_timer_requires_successful_service_and_archive_from_current_firing(self):
        error, events = self.execute_fixture(iter((0, 5)), 1, service_ok=False)
        self.assertIn('service did not succeed', error)
        self.assertNotIn('prepare-restore', events)
        error, events = self.execute_fixture(iter((0, 5)), 1, journal_time=4)
        self.assertIn('journal did not confirm', error)
        self.assertNotIn('prepare-restore', events)

    def test_encrypted_archive_identifier_cannot_escape_the_backup_directory(self):
        with patch.object(lab, 'remote') as remote:
            with self.assertRaisesRegex(ValueError, 'backup identifier'):
                lab.check_encrypted_archive('lab-source', '/private/backups', '../foreign.tar.gpg')
        remote.assert_not_called()

    def test_one_active_service_cannot_mask_a_failed_service(self):
        revision = self.candidate[1]
        with patch.object(lab, 'remote', side_effect=[
            subprocess.CompletedProcess([], 0, revision + '\n'),
            subprocess.CompletedProcess([], 0, 'active\ninactive\nactive\nactive\nactive\nactive\nactive\n'),
        ]):
            with self.assertRaisesRegex(ValueError, 'required services'):
                lab.installed('approved-source', revision)

    def test_switch_restart_requires_a_new_invocation(self):
        invocation = subprocess.CompletedProcess([], 0, 'a' * 32 + '\n')
        with patch.object(lab, 'remote', side_effect=[invocation, subprocess.CompletedProcess([], 0, ''), invocation]) as remote:
            with self.assertRaisesRegex(ValueError, 'new systemd invocation'):
                lab.restart_switch('approved-source')
            remote.assert_any_call('approved-source', 'sudo', '-n', 'systemctl', 'restart',
                                   'freeswitch.service', timeout=180)

    def test_telephony_requires_both_directions_and_two_tenants(self):
        sample = dict(https=True, isolated=True, esl_allowed=True, esl_denied=True, tenants={})
        with self.assertRaisesRegex(ValueError, 'Both synthetic tenant'):
            lab.check_calls(sample)


if __name__ == '__main__':
    unittest.main()

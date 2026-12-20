"""Exercise managed update recovery using disposable trees and a service fixture."""

import importlib.util
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch


spec = importlib.util.spec_from_file_location(
    'managed_update', Path(__file__).resolve().parents[1] / 'managed-update.py',
)
updater = importlib.util.module_from_spec(spec)
spec.loader.exec_module(updater)

OLD = '1' * 40
NEW = '2' * 40
DOMAIN = 'pbx.example.test'


class ManagedUpdateRecovery(unittest.TestCase):
    def setUp(self):
        temporary = self.enterContext(tempfile.TemporaryDirectory())
        self.root = Path(temporary)
        self.app = self.root / 'nexvary-cx-managed'
        self.stage = self.root / '.nexvary-cx-stage-fixture1'
        self.archive = self.root / '.nexvary-cx-update-fixture1'
        self.archive.mkdir(mode=0o700)
        self.previous = self.archive / 'previous'
        self.enterContext(patch.object(updater, 'APP', self.app))
        self.enterContext(patch.object(updater, 'root_file', lambda path: path.is_file() and not path.is_symlink()))

        original_stat = Path.stat

        def fixture_stat(path, *args, **kwargs):
            result = original_stat(path, *args, **kwargs)
            if path in {self.app, self.stage, self.archive, self.previous, self.archive / 'rolled-back'}:
                fields = list(result)
                fields[4] = 0
                return type(result)(fields)
            return result

        self.enterContext(patch.object(Path, 'stat', fixture_stat))
        self.service = self.enterContext(patch.object(updater, 'run'))
        self.health = self.enterContext(patch.object(updater, 'verify'))
        self.enterContext(patch.object(updater, 'record_recent_service_log'))
        self.transfer_runtime = updater.transfer_runtime
        self.transfer = self.enterContext(patch.object(updater, 'transfer_runtime'))

    def tree(self, path, revision):
        (path / '.git').mkdir(parents=True)
        (path / '.git/HEAD').write_text(revision + '\n')

    def start_upgrade(self):
        self.tree(self.app, OLD)
        self.tree(self.stage, NEW)
        updater.begin_switch(self.archive, self.stage, self.previous, DOMAIN, '8.3')

    def assert_recovered(self, revision=OLD):
        self.assertEqual(updater.installed(), revision)
        self.assertFalse((self.archive / updater.SWITCH_RECORD).exists())
        self.health.assert_called_with(DOMAIN, '8.3', self.archive)

    def test_restarts_original_when_interrupted_before_first_rename(self):
        self.start_upgrade()
        updater.recover(self.archive)
        self.assert_recovered()
        self.transfer.assert_not_called()

    def test_restores_original_when_interrupted_between_renames(self):
        self.start_upgrade()
        self.app.rename(self.previous)
        updater.recover(self.archive)
        self.assert_recovered()
        self.assertEqual(updater.installed(self.stage), NEW)
        self.transfer.assert_not_called()

    def test_retains_current_runtime_when_reversing_unfinished_activation(self):
        self.start_upgrade()
        self.app.rename(self.previous)
        self.stage.rename(self.app)
        updater.recover(self.archive)
        self.assert_recovered()
        self.transfer.assert_called_once_with(self.app, self.previous)
        self.assertEqual(updater.installed(self.stage), NEW)

    def test_restores_pre_rollback_tree_when_rollback_was_interrupted(self):
        self.tree(self.app, NEW)
        self.tree(self.previous, OLD)
        parked = self.archive / 'rolled-back'
        updater.begin_switch(self.archive, self.previous, parked, DOMAIN, '8.3')
        self.app.rename(parked)
        self.previous.rename(self.app)
        updater.recover(self.archive)
        self.assert_recovered(NEW)
        self.transfer.assert_called_once_with(self.app, parked)
        self.assertEqual(updater.installed(self.previous), OLD)

    def test_refuses_an_unrecognized_revision_without_changing_services(self):
        self.start_upgrade()
        (self.stage / '.git/HEAD').write_text('3' * 40)
        with self.assertRaisesRegex(RuntimeError, 'manual review'):
            updater.recover(self.archive)
        self.assertEqual(updater.installed(), OLD)
        self.assertTrue((self.archive / updater.SWITCH_RECORD).exists())
        self.service.assert_not_called()

    def test_leaves_record_if_recovery_cannot_confirm_service_health(self):
        self.start_upgrade()
        self.app.rename(self.previous)
        self.stage.rename(self.app)
        self.health.side_effect = RuntimeError('service unavailable')
        with self.assertRaisesRegex(RuntimeError, 'service unavailable'):
            updater.recover(self.archive)
        self.assertEqual(updater.installed(), OLD)
        self.assertTrue((self.archive / updater.SWITCH_RECORD).exists())
        self.health.side_effect = None
        updater.recover(self.archive)
        self.assert_recovered()

    def test_recopies_runtime_after_interrupted_storage_replacement(self):
        self.tree(self.app, NEW)
        self.tree(self.previous, OLD)
        (self.app / 'storage/app').mkdir(parents=True)
        (self.app / 'storage/app/after-switch.txt').write_text('data written after activation')
        (self.previous / 'bootstrap/cache').mkdir(parents=True)
        for name in ('.env', 'cx-fpm.conf'):
            (self.app / name).write_text('synthetic runtime')
        with patch.object(updater.pwd, 'getpwnam'), patch.object(updater.os, 'chown'):
            self.transfer_runtime(self.app, self.previous)
        self.assertEqual((self.previous / 'storage/app/after-switch.txt').read_text(), 'data written after activation')

    def test_only_exact_reviewed_additions_can_cross_the_switch(self):
        source = Path(__file__).resolve().parents[2] / 'database/migrations'
        for tree in (self.app, self.stage):
            (tree / 'database/migrations').mkdir(parents=True)
            (tree / 'database/migrations/base.php').write_text('original')
        new = self.stage / 'database/migrations'
        for name in updater.ADDITIONS:
            (new / name).write_bytes((source / name).read_bytes())
        self.assertEqual(updater.migration_plan(self.app, self.stage), sorted(updater.ADDITIONS))
        for name in ['unexpected.php', 'base.php', *updater.ADDITIONS]:
            file = new / name
            original = file.read_bytes() if file.exists() else None
            file.write_bytes(b'changed')
            with self.assertRaises(RuntimeError):
                updater.migration_plan(self.app, self.stage)
            file.unlink() if original is None else file.write_bytes(original)

    def test_migration_failure_recovers_without_touching_switch_or_sip_profiles(self):
        self.tree(self.app, OLD)
        self.tree(self.stage, NEW)
        commands = []

        def run(*args, **kwargs):
            commands.append(args)
            if 'migrate' in args:
                raise RuntimeError('synthetic migration failure')

        self.service.side_effect = run
        with patch.object(updater, 'dump_database') as dump, self.assertRaisesRegex(RuntimeError, 'synthetic'):
            updater.switch(self.stage, self.previous, DOMAIN, '8.3', self.archive,
                           'test_database', sorted(updater.ADDITIONS))
        dump.assert_called_once_with('test_database', self.archive)
        self.assert_recovered()
        self.assertEqual([cmd[0] for cmd in commands], ['systemctl', 'bash', 'systemctl', 'bash', 'systemctl'])
        self.assertEqual(commands[0], ('systemctl', 'stop', updater.UNIT))
        self.assertEqual(commands[2], commands[0])
        self.assertEqual(commands[-1], ('systemctl', 'start', updater.UNIT))
        self.assertEqual(commands[1][1:4], (str(self.app / 'installer/database/native.sh'), 'php8.3', 'migrate'))
        self.assertEqual(commands[3][-1], 'runtime')
        self.assertEqual(sum(arg.startswith('--path=') for arg in commands[1]), len(updater.ADDITIONS))

    def test_regular_activation_failure_recovers_before_raising(self):
        self.tree(self.app, OLD)
        self.tree(self.stage, NEW)
        self.health.side_effect = [RuntimeError('activation check failed'), None]
        with self.assertRaisesRegex(RuntimeError, 'activation check failed'):
            updater.switch(self.stage, self.previous, DOMAIN, '8.3', self.archive)
        self.assert_recovered()
        self.assertEqual(updater.installed(self.stage), NEW)



class ManagedActivationHealth(unittest.TestCase):
    def test_requires_cx_health_and_rejects_pending_migrations(self):
        archive = Path('/unused-fixture')
        with (patch.object(updater, 'wait_fpm_socket') as ready,
              patch.object(updater, 'run', side_effect=['', '{"status":"ok"}', 'No pending migrations']) as run):
            updater.verify(DOMAIN, '8.4', archive)
            self.assertIn('--pending=1', run.call_args.args)
            self.assertIn('migrate:status', run.call_args.args)
            ready.assert_called_once_with()

    def test_stops_before_https_if_the_dedicated_socket_does_not_accept_connections(self):
        archive = Path('/unused-fixture')
        with (patch.object(updater, 'wait_fpm_socket', side_effect=RuntimeError('socket unavailable')),
              patch.object(updater, 'run') as run):
            with self.assertRaisesRegex(RuntimeError, 'socket unavailable'):
                updater.verify(DOMAIN, '8.4', archive)
            run.assert_called_once_with('systemctl', 'is-active', '--quiet', updater.UNIT)

    def test_rejects_wrong_site_even_if_https_responds(self):
        archive = Path('/unused-fixture')
        for body in ('<html>Another site</html>', '{"status":"unavailable"}', '[]'):
            with (self.subTest(body=body), patch.object(updater, 'wait_fpm_socket'),
                  patch.object(updater, 'run', side_effect=['', body]) as run):
                with self.assertRaisesRegex(RuntimeError, 'managed HTTPS endpoint'):
                    updater.verify(DOMAIN, '8.4', archive)
                self.assertEqual(run.call_count, 2)


class ManagedUpdateBackup(unittest.TestCase):
    def test_uses_the_same_postgresql_major_when_multiple_clients_are_installed(self):
        with (patch.object(updater, 'run', return_value='160016\n') as run,
              patch.object(updater.Path, 'is_file', return_value=True),
              patch.object(updater, 'root_file', return_value=True),
              patch.object(updater.os, 'access', return_value=True)):
            self.assertEqual(updater.pg_program('pg_dump', 'synthetic_cx'), '/usr/lib/postgresql/16/bin/pg_dump')
        self.assertIn('--port=5432', run.call_args.args)

    def test_finalizes_only_a_successful_encrypted_export(self):
        with tempfile.TemporaryDirectory() as temporary:
            lab = Path(temporary)
            cert, key = lab / 'lab-public.pem', lab / 'lab-private.pem'
            subprocess.run([
                'openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
                '-subj', '/CN=NEXVARY Backup Fixture', '-keyout', str(key), '-out', str(cert),
            ], check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            raw = b'PGDMP synthetic managed snapshot'
            popen = subprocess.Popen
            exit_code = 1

            def exporter(command, **kwargs):
                if command[:5] == ['runuser', '-u', 'postgres', '--', 'pg_dump']:
                    command = [sys.executable, '-c',
                               f'import sys; sys.stdout.buffer.write({raw!r}); sys.exit({exit_code})']
                return popen(command, **kwargs)

            for exit_code in (1, 0):
                archive = lab / str(exit_code)
                archive.mkdir()
                with (patch.object(updater.subprocess, 'Popen', side_effect=exporter),
                      patch.object(updater, 'pg_program', return_value='pg_dump'),
                      patch.object(updater, 'BACKUP_RECIPIENT', cert),
                      patch.object(updater, 'root_file', return_value=True)):
                    updater.verify_backup_recipient(cert)
                    if exit_code:
                        with self.assertRaisesRegex(RuntimeError, 'PostgreSQL could not export'):
                            updater.dump_database('synthetic_cx', archive)
                        self.assertFalse((archive / 'database.dump.p7m').exists())
                        continue
                    updater.dump_database('synthetic_cx', archive)
                encrypted = archive / 'database.dump.p7m'
                self.assertNotIn(raw, encrypted.read_bytes())
                self.assertFalse((archive / 'database.dump.p7m.partial').exists())
                restored = subprocess.run([
                    'openssl', 'cms', '-decrypt', '-binary', '-inform', 'DER',
                    '-in', str(encrypted), '-recip', str(cert), '-inkey', str(key),
                ], check=True, capture_output=True).stdout
                self.assertEqual(restored, raw)

if __name__ == '__main__':
    unittest.main()

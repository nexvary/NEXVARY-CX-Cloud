"""Verify operator interruption status and resolution of protected recovery records."""
import importlib.util
from pathlib import Path
import fcntl
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import patch


spec = importlib.util.spec_from_file_location(
    'operations', Path(__file__).resolve().parents[1] / 'managed-operations.py',
)
operations = importlib.util.module_from_spec(spec)
spec.loader.exec_module(operations)


class ManagedOperations(unittest.TestCase):
    def setUp(self):
        self.root = Path(self.enterContext(tempfile.TemporaryDirectory()))
        self.enterContext(patch.object(operations, 'STATE', self.root))
        self.enterContext(patch.object(operations, 'RESULT', self.root / 'result.json'))
        self.enterContext(patch.object(operations.subprocess, 'run', return_value=SimpleNamespace(returncode=0)))

    def test_status_distinguishes_a_running_operation_from_an_interrupted_one(self):
        operations.save_result('update', 'running')
        with (self.root / 'operation.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            self.assertEqual(operations.status()['operation']['state'], 'running')
        self.assertEqual(operations.status()['operation']['state'], 'interrupted')
        self.assertEqual(operations.current_result()['action'], 'update')

    def test_signed_release_preparation_keeps_only_the_admitted_generation(self):
        installed = 'a' * 40
        events = []
        def asset(tag, name, path):
            events.append(name)
            path.write_text(tag)

        def execute(*args, **kwargs):
            events.append('publisher' if args[0] == 'openssl' else args[-1])

        with (patch.object(operations, 'download_release_asset', side_effect=asset),
              patch.object(operations, 'execute', side_effect=execute),
              patch.object(operations, 'root_entry', side_effect=lambda path, **kwargs: str(path))):
            self.assertEqual(operations.prepare_update('v1.2.3', {'installed': lambda: installed}), 'v1.2.3')
            self.assertEqual(events, ['release.manifest', 'release.sig', 'publisher', 'release.tar.gz', '--check-only'])
            previous = operations.prepared_release()
            self.assertEqual(previous['from_revision'], installed)
            operations.prepare_update('v1.2.4', {'installed': lambda: installed})
            self.assertEqual(operations.status()['prepared'], 'v1.2.4')
            self.assertFalse((self.root / previous['directory']).exists())

    def test_invalid_signature_never_downloads_the_archive(self):
        with (patch.object(operations, 'download_release_asset') as download,
              patch.object(operations, 'execute', side_effect=RuntimeError('Invalid signature')),
              patch.object(operations, 'root_entry', side_effect=lambda path, **kwargs: str(path))):
            with self.assertRaisesRegex(RuntimeError, 'Invalid signature'):
                operations.prepare_update('v1.2.3', {'installed': lambda: 'a' * 40})
            self.assertEqual([call.args[1] for call in download.call_args_list], ['release.manifest', 'release.sig'])
            self.assertIsNone(operations.prepared_release())
            self.assertEqual(list(self.root.glob('release-*')), [])

    def test_native_only_uses_an_admitted_archive_for_the_current_revision(self):
        self.enterContext(patch.object(operations, 'NATIVE', True))
        self.enterContext(patch.object(operations, 'POLICY', self.root))
        self.enterContext(patch.object(operations, 'root_entry', side_effect=lambda path, **kw: str(path)))
        marker = self.root / 'installed_revision'
        marker.write_text('a' * 40)
        for action in ('update', 'rollback', 'restart-cx', 'restore-backup'):
            with self.assertRaises(RuntimeError):
                operations.operate(action)
        directory = self.root / 'release-12345678'
        directory.mkdir()
        (directory / 'release.manifest').write_text('\n' * 4 + 'target_revision=' + 'b' * 40)
        operations.atomic_json(self.root / 'prepared.json', {
            'directory': directory.name, 'tag': 'v2', 'from_revision': 'a' * 40,
        })
        with patch.object(operations, 'execute') as invoke:
            with self.assertRaises(RuntimeError):
                operations.operate('update', 'wrong')
            marker.write_text('c' * 40)
            with self.assertRaises(RuntimeError):
                operations.operate('update', 'v2')
            invoke.assert_not_called()
            marker.write_text('a' * 40)
            with self.assertRaisesRegex(RuntimeError, 'not activated'):
                operations.operate('update', 'v2')
            self.assertIn('--native-panel', invoke.call_args.args)
            self.assertNotIn('--managed-fusionpbx', invoke.call_args.args)
            invoke.side_effect = lambda *args, **kwargs: marker.write_text('b' * 40)
            self.assertEqual(operations.operate('update', 'v2'), 'v2')
            self.assertIsNone(operations.prepared_release())

    def test_recovery_only_resolves_one_protected_pending_snapshot(self):
        first = self.root / '.nexvary-cx-update-fixture1'
        second = self.root / '.nexvary-cx-update-fixture2'
        first.mkdir()
        second.mkdir()
        marker = 'pending-switch.json'
        (first / marker).touch()

        def trusted(path):
            if not path.is_file():
                raise FileNotFoundError(path)
            return str(path)

        managed = {'APP': self.root / 'app', 'SWITCH_RECORD': marker, 'protected_snapshot': lambda path: None}
        with patch.object(operations, 'root_entry', side_effect=trusted):
            self.assertEqual(operations.pending_snapshot(managed), first)
            (second / marker).touch()
            with self.assertRaisesRegex(RuntimeError, 'one protected interrupted switch'):
                operations.pending_snapshot(managed)
            (first / marker).unlink()
            (second / marker).unlink()
            with self.assertRaisesRegex(RuntimeError, 'one protected interrupted switch'):
                operations.pending_snapshot(managed)


if __name__ == '__main__':
    unittest.main()

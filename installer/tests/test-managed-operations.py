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

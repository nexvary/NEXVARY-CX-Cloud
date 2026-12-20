"""Run the signed app switch section on disposable trees with simulated services."""
from pathlib import Path
import signal
import subprocess
import tempfile
import unittest


APPLY = Path(__file__).resolve().parents[1] / 'native-panel-apply.sh'
PRELUDE = r'''
set -euo pipefail
fixture=$PWD
app=$PWD/live
stage=$PWD/stage
next=$stage/next
switch_pid=123
fax_request=$PWD/unused-fax
moves=0
systemctl() {
  case "$1" in
    show) echo 123 ;;
    is-active) return 3 ;;
    start|stop|reload) return 0 ;;
    *) exit 65 ;;
  esac
}
bash() {
  if [[ $1 == "$app/installer/database/native.sh" && $2 == php8.3 && $3 == runtime ]]; then
    [[ $fault != unsafe ]] || return 1
    return 0
  fi
  local -a expected=(installer/database/native.sh php8.3 migrate)
  [[ $PWD == "$app" && $phase == migrate && $(<revision) == new ]] || return 64
  [[ $# == ${#expected[@]} ]] || return 64
  local arg
  for arg in "${expected[@]}"; do
    [[ $1 == "$arg" ]] || return 64
    shift
  done
  if [[ $fault == migration ]]; then
    echo failed > "$fixture/migration-result"
    return 1
  fi
  echo applied > "$fixture/migration-result"
}
artisan() {
  if [[ "$1" == down ]]; then touch "$app/storage/down"; fi
  if [[ "$1" == up ]]; then rm -f "$app/storage/down"; fi
}
nx_op_verify() { test -f "$app/storage/item"; }
nx_record_installed_sha() { printf '%s' "$NX_DEPLOYED_COMMIT" > installed; }
mv() {
  command mv "$@"
  moves=$((moves + 1))
  if [[ $fault == "$moves" ]]; then kill -KILL "$BASHPID"; fi
}
'''


class NativeSwitch(unittest.TestCase):
    def setUp(self):
        work = tempfile.TemporaryDirectory()
        self.addCleanup(work.cleanup)
        self.root = Path(work.name)
        self.live = self.root / 'live'
        self.stage = self.root / 'stage'
        self.old = self.stage / 'previous'
        self.new = self.stage / 'next'
        for path, version in [(self.live, 'old'), (self.new, 'new')]:
            path.mkdir(parents=True)
            (path / 'revision').write_text(version)
        self.storage = self.live / 'storage'
        self.storage.mkdir()
        (self.storage / 'item').write_text('synthetic')
        self.inode = self.storage.stat().st_ino
        (self.root / 'installed').write_text('old')

    def run_switch(self, fault):
        source = APPLY.read_text()
        guard = next(line for line in source.splitlines() if line.startswith('[[ ! -e /etc/nexvary/panel-pending'))
        switch = source[source.index('restore() {'):]
        body = (guard + '\n' + switch).replace('/etc/nexvary/panel-pending', '"$PWD/pending"')
        self.assertNotIn('/etc/', body)
        self.assertNotIn('/var/', body)
        return subprocess.run(['bash', '-c', PRELUDE + '\nfault=$1\n' + body,
                               'fixture', fault, 'new'], cwd=self.root, env={'PATH': '/usr/bin:/bin'}).returncode

    def assert_live(self, version):
        self.assertEqual((self.live / 'revision').read_text(), version)
        self.assertEqual((self.root / 'installed').read_text(), version)
        self.assertEqual(self.storage.stat().st_ino, self.inode)
        self.assertEqual((self.storage / 'item').read_text(), 'synthetic')
        self.assertFalse((self.storage / 'down').exists())
        self.assertFalse((self.root / 'pending').exists())

    def interrupted(self, boundary):
        self.assertEqual(self.run_switch(str(boundary)), -signal.SIGKILL)
        marker = self.root / 'pending'
        self.assertEqual(marker.read_text().strip(), str(self.stage))
        self.assertEqual(self.run_switch('none'), 1)
        self.assertEqual((self.root / 'installed').read_text(), 'old')
        locations = [p / 'storage' for p in (self.live, self.old, self.new) if (p / 'storage').exists()]
        self.assertEqual(len(locations), 1)
        self.assertEqual(locations[0].stat().st_ino, self.inode)
        # Manual fixture recovery only. No automated rollback after a power loss.
        if locations[0].parent != self.old:
            locations[0].rename(self.old / 'storage')
        if self.live.exists():
            self.live.rename(self.stage / 'failed')
        self.old.rename(self.live)
        (self.storage / 'down').unlink()
        marker.unlink()
        self.assert_live('old')

    def test_after_old_code_move(self):
        self.interrupted(1)

    def test_after_storage_move(self):
        self.interrupted(2)

    def test_after_activation_move(self):
        self.interrupted(3)

    def test_migration_error(self):
        self.assertEqual(self.run_switch('migration'), 1)
        self.assertEqual((self.root / 'migration-result').read_text().strip(), 'failed')
        self.assert_live('old')

    def test_failed_role_check_keeps_maintenance_and_recovery_marker(self):
        self.assertEqual(self.run_switch('unsafe'), 1)
        self.assertTrue((self.root / 'pending').exists())
        self.assertTrue((self.storage / 'down').exists())

    def test_success(self):
        self.assertEqual(self.run_switch('none'), 0)
        self.assertEqual((self.root / 'migration-result').read_text().strip(), 'applied')
        self.assert_live('new')
        self.assertFalse(self.stage.exists())


if __name__ == '__main__':
    unittest.main()

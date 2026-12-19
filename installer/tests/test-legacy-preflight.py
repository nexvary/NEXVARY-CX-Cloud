#!/usr/bin/env python3
"""Synthetic secret-redaction and read-only tests for the legacy inventory."""

import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


SCRIPT = Path(__file__).resolve().parents[1] / "legacy-preflight.py"


class LegacyPreflightTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.root = Path(self.tmp.name) / "custom-app"
        self.root.mkdir()
        (self.root / "artisan").write_text("#!/usr/bin/env php\n", encoding="utf-8")
        (self.root / "composer.json").write_text("{}\n", encoding="utf-8")
        (self.root / "composer.lock").write_text(
            json.dumps({"packages": [{"name": "laravel/framework", "version": "v12.73.0"}]}),
            encoding="utf-8",
        )
        (self.root / ".env").write_text(
            "APP_URL=https://cx.example.test\nAPP_ENV=production\n"
            "DB_CONNECTION=pgsql\nDB_DATABASE=cx_app\nDB_HOST=127.0.0.1\n"
            "DB_PASSWORD=do-not-print-this\nAPP_KEY=base64:also-secret\n"
            "FREESWITCH_FUSIONPBX=true\nFREESWITCH_HOST=127.0.0.1\n",
            encoding="utf-8",
        )
        migrations = self.root / "database" / "migrations"
        migrations.mkdir(parents=True)
        (migrations / "2026_01_01_000000_test.php").write_text("<?php\n", encoding="utf-8")

    def tearDown(self):
        self.tmp.cleanup()

    def test_inventory_is_secret_safe_and_read_only(self):
        before = {p.relative_to(self.root): p.read_bytes() for p in self.root.rglob("*") if p.is_file()}
        proc = subprocess.run(
            [sys.executable, str(SCRIPT), "--app-dir", str(self.root)],
            check=True,
            capture_output=True,
            text=True,
            env={**os.environ, "PYTHONDONTWRITEBYTECODE": "1"},
        )
        inventory = json.loads(proc.stdout)
        after = {p.relative_to(self.root): p.read_bytes() for p in self.root.rglob("*") if p.is_file()}
        self.assertEqual(before, after)
        self.assertEqual(inventory["app_url_host"], "cx.example.test")
        self.assertEqual(inventory["laravel_framework"], "v12.73.0")
        self.assertEqual(inventory["migration_files_on_disk"], 1)
        self.assertEqual(inventory["pbx_mode"], "fusionpbx-managed")
        self.assertFalse(inventory["mutations_performed"])
        self.assertNotIn("do-not-print-this", proc.stdout)
        self.assertNotIn("base64:also-secret", proc.stdout)

    def test_rejects_symlink_app_directory(self):
        alias = Path(self.tmp.name) / "alias"
        alias.symlink_to(self.root, target_is_directory=True)
        proc = subprocess.run(
            [sys.executable, str(SCRIPT), "--app-dir", str(alias)],
            capture_output=True,
            text=True,
        )
        self.assertNotEqual(proc.returncode, 0)
        self.assertIn("non-symlink", proc.stderr)


if __name__ == "__main__":
    unittest.main()

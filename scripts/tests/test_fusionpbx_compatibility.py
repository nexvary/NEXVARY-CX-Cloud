#!/usr/bin/env python3
import importlib.util
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).parents[2]
SPEC = importlib.util.spec_from_file_location(
    "fusionpbx_runtime", ROOT / "installer/fusionpbx/provision-runtime.py"
)
runtime = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(runtime)


class FusionPbxCompatibilityTest(unittest.TestCase):
    def test_regenerated_template_keeps_only_the_protected_include(self):
        source = (
            b'<configuration name="xml_cdr.conf"><settings>'
            b'<param name="log-dir" value=""/>'
            b'<param name="encode" value="true"/>'
            b'</settings></configuration>'
        )
        rendered = runtime.cdr_template(source)
        self.assertIn(runtime.CDR_MARKER.encode(), rendered)
        self.assertNotIn(b"fixture-secret", rendered)
        self.assertEqual(runtime.cdr_template(rendered), rendered)

    def test_sensitive_parameters_live_in_private_sidecar(self):
        secret = "fixture-secret-value"
        fragment = runtime.cdr_fragment("https://pbx.example.test", secret)
        self.assertIn(secret.encode(), fragment)
        self.assertIn(b"nexvary-managed-cdr:", fragment)
        template = runtime.cdr_template(
            b'<configuration name="xml_cdr.conf"><settings></settings></configuration>'
        )
        self.assertNotIn(secret.encode(), template)
        self.assertIn(b"/etc/nexvary/fusionpbx-cdr.xml", template)

    def test_module_prerequisite_is_idempotent_and_leaves_native_modules_untouched(self):
        initial = runtime.preload_config(None)
        repeated = runtime.preload_config(initial)
        self.assertEqual(initial, repeated)
        self.assertEqual(initial.count(b'module="mod_xml_cdr"'), 1)
        self.assertIn(b'pre_load_modules.conf', initial)

    def test_rollback_restores_content_owner_mode_and_access_acl(self):
        with tempfile.TemporaryDirectory() as temporary:
            path = Path(temporary) / "fixture.xml"
            path.write_bytes(b"original")
            os.chmod(path, 0o640)
            subprocess.run(["setfacl", "-m", "u:www-data:r--", str(path)], check=True)
            original_acl = subprocess.check_output(["getfacl", "--omit-header", str(path)], text=True)
            original = runtime.capture(path)
            runtime.write(path, b"candidate", 0o600, os.getgid())
            subprocess.run(["setfacl", "-b", str(path)], check=True)
            runtime.restore(path, original)
            self.assertEqual(path.read_bytes(), b"original")
            self.assertEqual(path.stat().st_uid, original["uid"])
            self.assertEqual(path.stat().st_gid, original["gid"])
            self.assertEqual(path.stat().st_mode & 0o777, 0o640)
            restored_acl = subprocess.check_output(["getfacl", "--omit-header", str(path)], text=True)
            self.assertEqual(restored_acl, original_acl)


if __name__ == "__main__":
    unittest.main()

import copy
import hashlib
import importlib.util
import io
import json
from contextlib import redirect_stdout
from pathlib import Path
import unittest
from unittest.mock import patch


spec = importlib.util.spec_from_file_location(
    "check_trufflehog_results", Path(__file__).resolve().parents[1] / "check-trufflehog-results.py"
)
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class TruffleHogResultsTest(unittest.TestCase):
    def setUp(self):
        self.value = "synthetic finding"
        self.location = ("a" * 40, "tests/security/fixture.txt", 12)
        commit, path, line = self.location
        self.fixture = {
            "Verified": False,
            "VerificationError": "synthetic verifier failure",
            "DetectorName": "URI",
            "SourceMetadata": {"Data": {"Git": {"commit": commit, "file": path, "line": line}}},
            "Raw": self.value,
        }
        allowlist = patch.object(
            gate, "HISTORICAL_FIXTURES", {self.location: hashlib.sha256(self.value.encode()).hexdigest()}
        )
        allowlist.start()
        self.addCleanup(allowlist.stop)

    def check_result(self, expected, *records):
        with redirect_stdout(io.StringIO()) as output:
            self.assertEqual(gate.main(records), expected)
        self.assertNotIn(self.value, output.getvalue())
        self.assertNotIn(self.fixture["VerificationError"], output.getvalue())

    def test_empty_scan_and_exact_fixture_pass(self):
        self.check_result(0)
        self.check_result(0, json.dumps(self.fixture))

    def test_verified_findings_and_other_detectors_block(self):
        self.check_result(1, json.dumps({**self.fixture, "Verified": True}))
        self.check_result(1, json.dumps({**self.fixture, "DetectorName": "Other"}))

    def test_different_value_or_location_blocks(self):
        self.check_result(1, json.dumps({**self.fixture, "Raw": "different"}))
        for key, different in (("commit", "b" * 40), ("file", "other"), ("line", 13)):
            with self.subTest(key=key):
                result = copy.deepcopy(self.fixture)
                result["SourceMetadata"]["Data"]["Git"][key] = different
                self.check_result(1, json.dumps(result))

    def test_malformed_input_also_blocks_with_an_allowed_fixture(self):
        self.check_result(1, json.dumps(self.fixture), "invalid JSON with " + self.value)

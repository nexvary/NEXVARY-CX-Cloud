import copy
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch

from offline_policy import run, unique

HERE = Path(__file__).resolve().parent


class PolicyTest(unittest.TestCase):
    def setUp(self):
        self.fixture = json.loads((HERE / "synthetic.json").read_text())

    def test_scoped_decisions_without_network(self):
        with patch("socket.socket", side_effect=AssertionError("network forbidden")):
            rows = run(self.fixture)
        self.assertEqual([row["decision"] for row in rows], ["exempt"] * 2 + ["deny"] * 3 + ["review_required"] * 4)
        self.assertEqual([row["simulated_charge_micros"] for row in rows], [0, 0] + [None] * 7)
        self.assertTrue(all(not row["dialed"] and not row["ledger_written"] for row in rows))
        self.assertEqual([row["sequence"] for row in rows], list(range(1, 10)))
        self.assertTrue(all(row["requirement"] is None for row in rows[5:]))
        self.assertEqual(rows, run(self.fixture))

    def test_state_exception_is_explicit_and_versioned(self):
        initial = run(self.fixture)
        self.fixture["rules"][0]["states"]["suspended"] = "exempt"
        revised = run(self.fixture)
        self.assertEqual(revised[2]["decision"], "exempt")
        self.assertNotEqual(initial[2]["rules_sha256"], revised[2]["rules_sha256"])
        self.assertEqual(revised[3]["decision"], "deny")

    def test_no_ambient_defaults_or_arbitrary_addresses(self):
        for section in ("rules", "cases"):
            for key in ("country", "policy", "destination", "gateway", "tenant"):
                for value in ("*", "", "LAB-"+key.upper()+"-X0", "sip:fixture@invalid.test"):
                    with self.subTest(section=section, key=key, value=value):
                        bad = copy.deepcopy(self.fixture)
                        bad[section][0][key] = value
                        with self.assertRaises(ValueError):
                            run(bad)

    def test_invalid_review_duplicate_and_missing_state(self):
        with self.assertRaises(ValueError):
            json.loads('{"gateway":"a","gateway":"b"}', object_pairs_hook=unique)
        for mutate in (
            lambda x: x.update(scope="production"),
            lambda x: x["rules"].append(x["rules"][0]),
            lambda x: x["rules"][0].update(requirement=""),
            lambda x: x["rules"][0]["states"].pop("suspended"),
            lambda x: x["cases"][0].update(state="unknown"),
        ):
            bad = copy.deepcopy(self.fixture)
            mutate(bad)
            with self.assertRaises(ValueError):
                run(bad)

    def test_explicit_opt_in_and_exclusive_audit(self):
        with TemporaryDirectory() as tmp:
            path = Path(tmp) / "decisions.jsonl"
            cmd = [sys.executable, "-B", str(HERE / "offline_policy.py"),
                   "--fixture", str(HERE / "synthetic.json"), "--new-audit", str(path)]
            self.assertNotEqual(subprocess.run(cmd, capture_output=True).returncode, 0)
            self.assertFalse(path.exists())
            cmd.append("--offline-synthetic-only")
            subprocess.run(cmd, check=True, capture_output=True)
            first = path.read_bytes()
            self.assertEqual([json.loads(line) for line in first.splitlines()], run(self.fixture))
            self.assertNotEqual(subprocess.run(cmd, capture_output=True).returncode, 0)
            self.assertEqual(path.read_bytes(), first)


if __name__ == "__main__":
    unittest.main()

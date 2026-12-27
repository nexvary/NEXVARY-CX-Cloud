import json
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent


def rows(folder):
    return [json.loads(line) for line in (folder / "acceptance.jsonl").read_text(encoding="utf8").splitlines()]


class Register(unittest.TestCase):
    def test_recovered_android_steps(self):
        runs = json.loads((HERE / "android-docker-steps.json").read_text())
        baseline = runs["52095104017"]["android"]
        self.assertEqual(len(baseline), 16)
        self.assertEqual(set(baseline.values()), {"skipped"})
        for run, sha in [("52098174780", "54d152d"), ("52100132602", "9cb8e41")]:
            with self.subTest(run=run):
                self.assertTrue(runs[run]["commit"].startswith(sha))
                self.assertEqual(runs[run]["counts"], {"success": 99})
                self.assertEqual(runs[run]["android"], dict.fromkeys(baseline, "success"))

    def test_history_and_proof(self):
        previous, current = rows(HERE.parent / "update17"), rows(HERE)
        self.assertEqual(len(previous), 253)
        self.assertEqual(len(set(r["id"] for r in current)), 253)
        self.assertEqual(sum(r["status"] == "VERIFIED" for r in previous), 173)
        report = (HERE / "README.md").read_text(encoding="utf8").splitlines()
        expected = [r["id"] for r in previous if r["status"] != "VERIFIED"]
        self.assertEqual(len(expected), 80)
        self.assertEqual([line.split("|")[1] for line in report if line.startswith(tuple(f"|{i}|" for i in expected))], expected)
        for old, new in zip(previous, current, strict=True):
            for field in ("id", "criterion", "original", "legacy", "prior_source", "prior_result", "baseline"):
                self.assertEqual(old[field], new[field])
            if old["status"] == "VERIFIED":
                self.assertEqual(old, new)
            elif new["status"] == "VERIFIED":
                self.assertRegex(new["commit"], "^[0-9a-f]{40}$")
                self.assertTrue((HERE.parents[2] / new["evidence"]).is_file())
                self.assertNotEqual(new["result"], old["result"])
                self.assertTrue(any(line.startswith(f"|{new['id']}|") and "|متحقق|" in line for line in report))


if __name__ == "__main__":
    unittest.main()

"""Check ID coverage independently against both original requirement sources."""
from collections import Counter
import json
from pathlib import Path
import re
import unittest

HERE = Path(__file__).resolve().parent
TOTALS = dict(Q=42, R=36, V=35, F=39, B=86, X=15)
FLOORS = dict(Q=40, R=24, V=21, F=24, B=24, X=6)
EXPECTED = Counter(f"{key}{i}" for key, count in TOTALS.items() for i in range(1, count+1))
REQUIRED = set("id criterion original legacy baseline status legacy_code prior_result prior_source "
               "layer result commit environment evidence remaining".split())


class Acceptance(unittest.TestCase):
    def test_register(self):
        rows = [json.loads(line) for line in (HERE / "acceptance.jsonl").read_text().splitlines()]
        self.assertEqual(Counter(row["id"] for row in rows), EXPECTED)
        original = (HERE.parent / "PHASE-12-ACCEPTANCE.md").read_text()
        ids = re.findall(r"^- ([QRVFBX]\d+) (.+)$", original, re.M)
        self.assertEqual(Counter(key for key, _ in ids), EXPECTED)
        criteria = dict(ids)
        for block in re.finditer(r"^- ([QRVFBX]\d+) (.*(?:\n+   .*)*)", original, re.M):
            criteria[block[1]] = "\n".join(line.strip() for line in block[2].splitlines() if line.strip())
        register = (HERE.parent / "MASTER-CLOSURE-REGISTER.md").read_text()
        history = re.findall(r"^\|([QRVFBX]\d+)\|.*\|([^|]+)\|$", register, re.M)
        self.assertEqual(Counter(key for key, _ in history), EXPECTED)
        states = set(dict(history).values())
        for row in rows:
            with self.subTest(key=row["id"]):
                self.assertTrue(all(row.get(k) for k in REQUIRED))
                self.assertEqual(row["criterion"], criteria[row["id"]])
                self.assertEqual(row["legacy"], dict(history)[row["id"]])
                self.assertIn(row["status"], states)
                self.assertIn(row["baseline"], states)
                self.assertIn("/blob/", row["original"])
                self.assertIn("#L", row["prior_source"])
                self.assertRegex(row["commit"], r"^[a-f0-9]{40}$")
                if row["status"] != row["baseline"]:
                    self.assertNotEqual(row["layer"], "historical")
        self.assertEqual(Counter(r["id"][0] for r in rows if r["baseline"] == "VERIFIED"), FLOORS)


if __name__ == "__main__":
    unittest.main()

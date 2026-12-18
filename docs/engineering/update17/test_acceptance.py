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


ORIGINAL_OPEN = set("""
Q4 Q23 R2 R3 R5 R6 R7 R11 R13 R14 R22 R24 R25 R29
V1 V2 V5 V7 V12 V13 V15 V19 V20 V21 V24 V25 V34 V35
F2 F5 F9 F11 F12 F14 F16 F21 F23 F24 F25 F26 F35 F36 F39
""".split())


class Acceptance(unittest.TestCase):
    def test_original_cohort(self):
        rows = [json.loads(line) for line in (HERE / "acceptance.jsonl").read_text().splitlines()]
        media = {r["id"]: r for r in rows if r["id"][0] in "QRVF"}
        self.assertEqual({k for k, r in media.items() if r["baseline"] != "VERIFIED"}, ORIGINAL_OPEN)
        self.assertEqual(Counter(media[k]["baseline"] for k in ORIGINAL_OPEN),
                         {"BLOCKED": 27, "PARTIAL": 12, "FIELD TEST REQUIRED": 4})
        for name, ids in [("open-conditions", ORIGINAL_OPEN),
                          ("billing-outbound", {k for k in EXPECTED if k[0] in "BX"})]:
            contents = (HERE / f"{name}.md").read_text()
            self.assertEqual(Counter(re.findall(r"^\| ([QRVFBX]\d+) \|", contents, re.M)), Counter(ids))
        for row in rows:
            self.assertNotIn("Locate or complete implementation", row["remaining"])
        verified = {k for k, r in media.items() if r["status"] == "VERIFIED"}
        print("Closed from 43:", sorted(verified & ORIGINAL_OPEN),
              "remaining:", len(ORIGINAL_OPEN - verified),
              "regressions from 109:", sorted(set(media) - ORIGINAL_OPEN - verified))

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

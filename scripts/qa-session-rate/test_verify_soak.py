from datetime import datetime, timezone
import unittest
from verify_soak import check

NOW = datetime(2026, 12, 28, 8, tzinfo=timezone.utc)
START = "begin 8 hours Sun Dec 27 00:00:00 UTC 2026"


def cycles(hours):
    return [f"elapsed={i*30-23} completed={i} rss_kb=37000" for i in range(1, hours*120+1)]


class SoakEvidence(unittest.TestCase):
    def test_complete_fixture(self):
        lines = [START, *cycles(8), "PASS 8 hours 960 cycles Sun Dec 27 08:00:00 UTC 2026",
                 "begin 24 hours Sun Dec 27 08:00:00 UTC 2026", *cycles(24),
                 "PASS 24 hours 2880 cycles Mon Dec 28 08:00:00 UTC 2026"]
        self.assertEqual([p["status"] for p in check(lines, NOW)], ["PASS", "PASS"])

    def test_incomplete(self):
        current = datetime(2026, 12, 27, 0, 1, tzinfo=timezone.utc)
        self.assertEqual(check([START, *cycles(8)[:2]], current)[0]["status"], "PENDING")

    def test_invalid(self):
        for lines in [[], [START, START], [START, *cycles(8)[:1]], [START, cycles(8)[1]],
                      [START, *cycles(8)[:1], "PASS 8 hours 1 cycles Sun Dec 27 08:00:00 UTC 2026"],
                      [START, "elapsed=90 completed=1 rss_kb=1"], [START, "error"]]:
            with self.subTest(lines=lines), self.assertRaises(ValueError):
                check(lines, NOW)


if __name__ == "__main__":
    unittest.main()

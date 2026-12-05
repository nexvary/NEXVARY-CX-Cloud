import json
import subprocess
import sys
import unittest
from pathlib import Path


class CompatibilityReportTest(unittest.TestCase):
    def test_reports_actual_platform_and_supporting_job_outcomes(self):
        results = {
            'Detection tests — Debian 12': 'success',
            'PHP + PostgreSQL + Redis — Debian 12': 'failure',
            'Detection tests — Debian 13': 'skipped',
            'PHP + PostgreSQL + Redis — Debian 13': 'success',
            'Detection tests — Ubuntu 24.04': 'cancelled',
            'PHP + PostgreSQL + Redis — Ubuntu 24.04': None,
            'Standalone managed profile and Unix permissions': 'success',
            'Existing HTTPS certificate with native Nginx': 'timed_out',
        }
        jobs = [
            {'name': name, 'conclusion': outcome, 'status': 'completed' if outcome else 'queued'}
            for name, outcome in results.items()
        ]
        script = Path(__file__).resolve().parents[1] / 'compatibility-report.py'
        report = subprocess.run(
            [sys.executable, str(script)], input=json.dumps(jobs), text=True, capture_output=True, check=True,
        ).stdout

        for row in (
            '| Debian 12 | Primary | Passed | Failed |',
            '| Debian 13 | Primary | Skipped | Passed |',
            '| Ubuntu 24.04 | Primary | Cancelled | Pending |',
            '| Ubuntu 22.04 | Partial | Untested | Untested |',
            '| Standalone managed profile and Unix permissions | Passed |',
            '| Existing HTTPS certificate with native Nginx | Timed out |',
            '| PostgreSQL — idempotency (Debian 13) | Untested |',
        ):
            self.assertIn(row, report)


if __name__ == '__main__':
    unittest.main()

"""Offline checks for the Phase 12 delivery snapshot."""

import importlib
import unittest
from contextlib import redirect_stdout
from io import StringIO
from unittest.mock import patch

delivery = importlib.import_module("check-phase12-delivery")
SHA = "a" * 40


class DeliveryTest(unittest.TestCase):
    def setUp(self):
        self.head = dict(ref=delivery.BRANCH, sha=SHA, repo={"full_name": delivery.REPO})
        self.runs = [
            dict(path=path, event=event, head_sha=SHA, head_branch=delivery.BRANCH,
                 name=path, status="completed", conclusion="success", html_url="fixture")
            for path, event in delivery.REQUIRED
        ]

    def snapshot(self, remote=SHA, login="nexvary"):
        git = [delivery.BRANCH, SHA, remote + "\trefs/heads/" + delivery.BRANCH]
        api = [dict(login=login), dict(head=self.head, state="open"),
               dict(total_count=len(self.runs), workflow_runs=self.runs)]
        with patch.object(delivery, "read", side_effect=git), patch.object(delivery, "api", side_effect=api), redirect_stdout(StringIO()):
            return delivery.check()

    def test_matching_heads_require_all_baseline_workflows(self):
        self.assertEqual(self.snapshot(), 0)
        self.runs.pop()
        self.assertEqual(self.snapshot(), 2)
        self.runs.clear()
        self.assertEqual(self.snapshot(), 2)

    def test_incomplete_or_unsuccessful_is_never_green(self):
        self.runs[0].update(status="queued", conclusion=None)
        self.assertEqual(self.snapshot(), 2)
        for outcome in ("failure", "cancelled", "skipped"):
            self.runs[1].update(conclusion=outcome)
            self.assertEqual(self.snapshot(), 1)

    def test_rejects_wrong_account_remote_run_or_pr(self):
        with self.assertRaises(SystemExit):
            self.snapshot(login="other")
        with self.assertRaises(SystemExit):
            self.snapshot(remote="b" * 40)
        self.runs[0].update(head_sha="b" * 40)
        with self.assertRaises(SystemExit):
            self.snapshot()
        self.runs[0].update(head_sha=SHA)
        self.head["ref"] = "main"
        with self.assertRaises(SystemExit):
            self.snapshot()


if __name__ == "__main__":
    unittest.main()

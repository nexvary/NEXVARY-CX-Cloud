"""Read-only snapshot of Phase 12 delivery. Run from the CX checkout with gh."""

import json
import subprocess
import sys

REPO = "nexvary/NEXVARY-CX-Cloud"
BRANCH = "feature/pbx-core-production-12"
REQUIRED = {
    (".github/workflows/ci.yml", "push"),
    (".github/workflows/secret-scanning.yml", "push"),
    (".github/workflows/secret-scanning.yml", "pull_request"),
}


def read(*args):
    return subprocess.check_output(args, text=True).strip()


def api(path):
    return json.loads(read("gh", "api", "--hostname", "github.com", path))


def check():
    if api("user")["login"] != "nexvary" or read("git", "branch", "--show-current") != BRANCH:
        sys.exit("Expected nexvary on " + BRANCH)
    sha = read("git", "rev-parse", "HEAD")
    ref = "refs/heads/" + BRANCH
    remote = read("git", "ls-remote", "--exit-code", "https://github.com/" + REPO + ".git", ref)
    pr = api(f"repos/{REPO}/pulls/11")
    head = pr["head"]
    if (remote.split() != [sha, ref] or head["sha"] != sha or head["ref"] != BRANCH
            or head["repo"]["full_name"] != REPO or pr["state"] != "open"):
        sys.exit("Local HEAD, GitHub ref and open PR #11 must agree")
    print("Verified GitHub branch and PR #11 at", sha)
    data = api(f"repos/{REPO}/actions/runs?head_sha={sha}&per_page=100")
    runs = data["workflow_runs"]
    missing = REQUIRED.copy()
    pending = len(runs) != data["total_count"]
    failed = False
    for run in runs:
        if run["head_sha"] != sha:
            sys.exit("Unexpected workflow revision")
        print(run["event"], run["name"], run["conclusion"] or run["status"], run["html_url"])
        if run["head_branch"] == BRANCH:
            missing.discard((run["path"], run["event"]))
        if run["status"] != "completed":
            pending = True
        elif run["conclusion"] != "success":
            failed = True
    for path, event in sorted(missing):
        print("Awaiting", event, path)
    if failed:
        return 1
    if missing or pending:
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(check())

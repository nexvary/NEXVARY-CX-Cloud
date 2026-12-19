"""Render the installer compatibility report from GitHub Actions job results."""

import json
import sys


OUTCOMES = {
    'success': 'Passed',
    'failure': 'Failed',
    'cancelled': 'Cancelled',
    'skipped': 'Skipped',
    'timed_out': 'Timed out',
    'neutral': 'Neutral',
    'action_required': 'Action required',
    'startup_failure': 'Startup failed',
    'stale': 'Stale',
}


def job_result(jobs, name):
    if name not in jobs:
        return 'Untested'
    job = jobs[name]
    if job['status'] != 'completed':
        return 'Pending'
    return OUTCOMES.get(job.get('conclusion'), 'Unknown')


def render(jobs):
    by_name = {job['name']: job for job in jobs}
    if len(jobs) != len(by_name):
        raise ValueError('Expected one current result per job')

    print('''# NEXVARY CX Cloud — OS Compatibility Matrix

## Container checks

| Operating system | Installer policy | OS detection | PHP, PostgreSQL and Redis |
| --- | --- | --- | --- |''')
    for platform in ('Debian 12', 'Debian 13', 'Ubuntu 24.04'):
        detection = job_result(by_name, f'Detection tests — {platform}')
        dependencies = job_result(by_name, f'PHP + PostgreSQL + Redis — {platform}')
        print(f'| {platform} | Primary | {detection} | {dependencies} |')
    print('''| Ubuntu 22.04 | Partial | Untested | Untested |
| Debian 11 | Partial | Untested | Untested |
| CentOS and other RHEL-family distributions | Unsupported | Untested | Untested |

## Supporting checks

| Check | Result |
| --- | --- |''')
    for name in (
        'ShellCheck — installer scripts',
        'Standalone managed profile and Unix permissions',
        'Existing HTTPS certificate with native Nginx',
        'PostgreSQL — idempotency (Debian 13)',
    ):
        print(f'| {name} | {job_result(by_name, name)} |')
    print('''
Container results cover detection and package installation. Native installation,
upgrade, reboot and recovery evidence is recorded in the V1 release scope.''')


if __name__ == '__main__':
    render(json.load(sys.stdin))

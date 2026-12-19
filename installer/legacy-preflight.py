#!/usr/bin/env python3
"""Read-only, secret-safe inventory for a custom-path Laravel deployment."""

from __future__ import annotations

import argparse
import json
import os
import re
import subprocess
import sys
from pathlib import Path
from urllib.parse import urlsplit


SAFE_ENV_KEYS = {
    "APP_URL",
    "APP_ENV",
    "DB_CONNECTION",
    "DB_DATABASE",
    "DB_HOST",
    "FREESWITCH_FUSIONPBX",
    "FREESWITCH_HOST",
}


def parse_env(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    for line in path.read_text(encoding="utf-8", errors="replace").splitlines():
        match = re.match(r"^([A-Za-z_][A-Za-z0-9_]*)=(.*)$", line)
        if not match or match.group(1) not in SAFE_ENV_KEYS:
            continue
        key, value = match.groups()
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in "\"'":
            value = value[1:-1]
        values[key] = value
    return values


def app_framework_version(root: Path) -> str:
    lock = root / "composer.lock"
    if not lock.is_file() or lock.is_symlink():
        return "unknown"
    try:
        packages = json.loads(lock.read_text(encoding="utf-8")).get("packages", [])
    except (OSError, json.JSONDecodeError):
        return "unknown"
    for package in packages:
        if package.get("name") == "laravel/framework":
            return str(package.get("version", "unknown"))
    return "not-found"


def git_revision(root: Path) -> str:
    marker = root / ".git"
    if not marker.exists():
        return "unavailable"
    if marker.is_symlink():
        return "untrusted-git-metadata"
    try:
        result = subprocess.run(
            ["git", "-C", str(root), "rev-parse", "--verify", "HEAD"],
            check=True,
            capture_output=True,
            text=True,
            timeout=3,
            env={**os.environ, "GIT_OPTIONAL_LOCKS": "0"},
        )
    except (OSError, subprocess.SubprocessError):
        return "unavailable"
    value = result.stdout.strip().lower()
    return value if re.fullmatch(r"[0-9a-f]{40}", value) else "unavailable"


def main() -> int:
    parser = argparse.ArgumentParser(
        description="Inventory a custom-path Laravel CX deployment without changing it."
    )
    parser.add_argument("--app-dir", required=True, help="Absolute path to the existing Laravel app")
    args = parser.parse_args()
    supplied = Path(args.app_dir)
    if not supplied.is_absolute() or supplied.is_symlink():
        parser.error("--app-dir must be an absolute, non-symlink path")
    root = supplied.resolve(strict=True)
    if not root.is_dir():
        parser.error("--app-dir must be a directory")
    required = (root / "artisan", root / "composer.json", root / ".env")
    if any(not path.is_file() or path.is_symlink() for path in required):
        parser.error("app-dir must contain regular artisan, composer.json and .env files")

    env = parse_env(root / ".env")
    app_url = urlsplit(env.get("APP_URL", ""))
    host = app_url.hostname or "unknown"
    db_host = env.get("DB_HOST", "")
    fusion = env.get("FREESWITCH_FUSIONPBX", "").lower() in {"1", "true", "yes", "on"}
    switch_host = env.get("FREESWITCH_HOST", "")
    migration_files = sorted((root / "database" / "migrations").glob("*.php"))
    result = {
        "app_path": str(root),
        "app_url_host": host,
        "app_env": env.get("APP_ENV", "unknown"),
        "laravel_framework": app_framework_version(root),
        "git_revision_unverified": git_revision(root),
        "migration_files_on_disk": len(migration_files),
        "db_connection": env.get("DB_CONNECTION", "unknown"),
        "db_name": env.get("DB_DATABASE", "unknown"),
        "db_host_class": "loopback" if db_host in {"127.0.0.1", "localhost", "::1"} else ("unset" if not db_host else "non-loopback"),
        "pbx_mode": "fusionpbx-managed" if fusion else "external-or-unclassified",
        "pbx_host_class": "loopback" if switch_host in {"127.0.0.1", "localhost", "::1"} else ("unset" if not switch_host else "non-loopback"),
        "migration_status": "not-queried-read-only-inventory-only",
        "upgrade_admission": "NO-GO-until-source-schema-backup-and-restore-are-rehearsed",
        "mutations_performed": False,
    }
    print(json.dumps(result, indent=2, sort_keys=True))
    return 0


if __name__ == "__main__":
    sys.exit(main())

#!/usr/bin/env python3
"""Reject Laravel key literals in the current tracked working tree.

This focused, offline check includes tests, documentation, templates and binary
files. It does not scan Git history or replace the general secret scanner.
Diagnostics never contain a matching value or source line.
"""

from __future__ import annotations

import argparse
import base64
import binascii
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
from dataclasses import dataclass


PREFIXED = re.compile(rb"base64:([A-Za-z0-9+/]+={0,2})(?![A-Za-z0-9+/=])")
ASSIGNMENT = re.compile(
    rb"(?<![A-Za-z0-9_])APP_KEY[\"']?[ \t]*(?:=>|=|:)[ \t]*"
    rb"(?:\"([^\"\r\n]*)\"|'([^'\r\n]*)'|([^\s\"'`<>,;)]+))"
)
FALLBACK = re.compile(
    rb"\benv\s*\(\s*(['\"])APP_KEY\1\s*,\s*"
    rb"(?:\"([^\"\r\n]*)\"|'([^'\r\n]*)')"
)
XML_TAG = re.compile(rb"<(?:env|server)\b[^>]*>", re.DOTALL)
XML_NAME = re.compile(rb"\bname\s*=\s*(['\"])APP_KEY\1")
XML_VALUE = re.compile(rb"\bvalue\s*=\s*(?:\"([^\"]*)\"|'([^']*)')", re.DOTALL)
DYNAMIC = re.compile(
    rb"^(?:base64:)?(?:\$\(|\$\{|\$[A-Za-z_][A-Za-z0-9_]*$|\{\{|<[^<>]*>$)"
    rb"|^(?:env|base64_encode|random_bytes)\s*\("
)


@dataclass(frozen=True)
class Finding:
    line: int
    rule: str
    fingerprint: str


class ScanError(Exception):
    """An incomplete scan must fail without exposing subprocess output."""


def _value(match: re.Match[bytes], groups: tuple[int, ...]):
    for group in groups:
        value = match.group(group)
        if value is not None:
            return match.start(group), value
    raise ScanError("Unable to inspect an APP_KEY value.")


def _context_values(data: bytes):
    for match in ASSIGNMENT.finditer(data):
        yield _value(match, (1, 2, 3))
    for match in FALLBACK.finditer(data):
        yield _value(match, (2, 3))
    for tag in XML_TAG.finditer(data):
        if XML_NAME.search(tag.group()):
            value = XML_VALUE.search(tag.group())
            if value:
                offset, raw = _value(value, (1, 2))
                yield tag.start() + offset, raw


def find_literals(data: bytes) -> list[Finding]:
    """Return redacted findings, without retaining keys in result objects."""
    matches: dict[tuple[int, bytes], str] = {}
    for match in PREFIXED.finditer(data):
        try:
            decoded = base64.b64decode(match.group(1), validate=True)
        except (ValueError, binascii.Error):
            continue
        if len(decoded) in (16, 32):
            matches[(match.start(), match.group())] = "laravel-base64-key"

    for offset, value in _context_values(data):
        if not value or DYNAMIC.search(value):
            continue
        if value.startswith(b"base64:"):
            # Empty prefixes are used by runtime generators. A substantial
            # literal is suspicious even if malformed (including 31-byte keys).
            if len(value[7:]) >= 20:
                matches.setdefault((offset, value), "app-key-base64-literal")
        elif len(value) in (16, 32):
            matches[(offset, value)] = "app-key-raw-literal"

    return [
        Finding(
            line=data.count(b"\n", 0, offset) + 1,
            rule=rule,
            fingerprint=hashlib.sha256(value).hexdigest()[:12],
        )
        for (offset, value), rule in sorted(matches.items(), key=lambda item: item[0][0])
    ]


def _git(root: Path, *args: str) -> bytes:
    try:
        return subprocess.run(
            ["git", "-C", os.fspath(root), *args],
            check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        ).stdout
    except (OSError, subprocess.CalledProcessError):
        raise ScanError("Git enumeration failed; no complete scan was performed.") from None


def tracked_paths(root: Path) -> tuple[Path, list[str]]:
    repo_bytes = _git(root, "rev-parse", "--show-toplevel").rstrip(b"\r\n")
    if not repo_bytes:
        raise ScanError("Git returned no repository root.")
    repo = Path(os.fsdecode(repo_bytes))
    entries = _git(repo, "ls-files", "--stage", "-z")
    paths = []
    for entry in entries.split(b"\0"):
        if not entry:
            continue
        try:
            metadata, raw_path = entry.split(b"\t", 1)
            mode, _object_id, stage = metadata.split()
        except ValueError:
            raise ScanError("Git returned an invalid tracked-file record.") from None
        if stage != b"0":
            raise ScanError("Unmerged index entries prevent a complete scan.")
        if mode not in (b"100644", b"100755", b"120000"):
            raise ScanError("Unsupported tracked entry prevents a complete scan.")
        path = os.fsdecode(raw_path)
        if not raw_path or Path(path).is_absolute() or ".." in Path(path).parts:
            raise ScanError("Git returned an unsafe tracked-file path.")
        paths.append(path)
    if not paths:
        raise ScanError("No tracked files found; no complete scan was performed.")
    return repo, paths


def scan_repository(root: Path) -> tuple[int, list[dict[str, object]]]:
    repo, paths = tracked_paths(root)
    findings = []
    for relative in paths:
        path = repo / relative
        try:
            mode = path.lstat().st_mode
            if stat.S_ISLNK(mode):
                # Inspect the tracked link text, never an external link target.
                data = os.fsencode(os.readlink(path))
            elif stat.S_ISREG(mode):
                data = path.read_bytes()
            else:
                raise OSError("Not a regular file or symbolic link")
        except OSError:
            raise ScanError(
                "Cannot read tracked file " + json.dumps(relative, ensure_ascii=True)
                + "; no complete scan was performed."
            ) from None
        for finding in find_literals(data):
            findings.append({
                "path": relative, "line": finding.line,
                "rule": finding.rule, "sha256": finding.fingerprint,
            })
    return len(paths), findings


def main(argv=None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path.cwd())
    args = parser.parse_args(argv)
    try:
        count, findings = scan_repository(args.root)
    except ScanError as error:
        print("APP_KEY scan error: " + str(error), file=sys.stderr)
        return 2
    for finding in findings:
        print(json.dumps(finding, ensure_ascii=True, sort_keys=True))
    if findings:
        print(f"APP_KEY scan failed: {len(findings)} literal(s) in {count} tracked files.")
        return 1
    print(f"APP_KEY scan passed: {count} tracked files; current working tree only.")
    return 0


if __name__ == "__main__":
    sys.exit(main())

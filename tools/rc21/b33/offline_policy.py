"""B33 synthetic policy simulator. No PBX, network, carrier or ledger adapters."""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import sys

SCOPE = "offline-synthetic-only"
KEY = ("tenant", "country", "gateway", "policy", "destination")
STATES = ("funded", "low", "suspended")


def require(valid, reason):
    if not valid:
        raise ValueError(reason)


def unique(pairs):
    obj = {}
    for name, value in pairs:
        require(name not in obj, "duplicate field")
        obj[name] = value
    return obj


def validate_key(item):
    for field in KEY:
        value = item.get(field)
        require(isinstance(value, str) and re.fullmatch("LAB-" + field.upper() + "-[A-Z]{1,20}", value),
                "only named synthetic dimensions are permitted")
    return tuple(item[name] for name in KEY)


def compile_rules(rules):
    require(type(rules) is list and 1 <= len(rules) <= 256, "invalid rules")
    lookup = {}
    for rule in rules:
        require(type(rule) is dict and set(rule) == {*KEY, "requirement", "states"}, "invalid rule")
        key = validate_key(rule)
        require(key not in lookup, "ambiguous rule")
        require(type(rule["requirement"]) is str and re.fullmatch("LAB-REVIEW-[A-Z]{1,20}", rule["requirement"]),
                "synthetic review reference required")
        outcomes = rule["states"]
        require(type(outcomes) is dict and set(outcomes) == set(STATES)
                and all(action in ("deny", "exempt") for action in outcomes.values()), "incomplete state policy")
        lookup[key] = rule
    return lookup


def run(document):
    require(type(document) is dict and set(document) == {"scope", "rules", "cases"}
            and document["scope"] == SCOPE, "invalid simulator scope")
    lookup = compile_rules(document["rules"])
    cases = document["cases"]
    require(type(cases) is list and 1 <= len(cases) <= 512, "invalid cases")
    digest = hashlib.sha256(json.dumps(document["rules"], sort_keys=True, separators=(",", ":")).encode()).hexdigest()
    result = []
    for sequence, case in enumerate(cases, 1):
        require(type(case) is dict and set(case) == {*KEY, "state"}, "invalid case")
        key = validate_key(case)
        require(case["state"] in STATES, "unrecognized balance state")
        rule = lookup.get(key)
        # The simulator never authorizes calls. Missing rules require review and
        # must not silently become a universal exemption or rejection policy.
        decision = rule["states"][case["state"]] if rule else "review_required"
        result.append({
            "scope": SCOPE, "sequence": sequence, "rules_sha256": digest,
            "case": case, "decision": decision,
            "requirement": rule["requirement"] if rule else None,
            "simulated_charge_micros": 0 if decision == "exempt" else None,
            "dialed": False, "ledger_written": False,
        })
    return result


def main(argv):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--offline-synthetic-only", action="store_true", required=True)
    parser.add_argument("--fixture", required=True, type=Path)
    parser.add_argument("--new-audit", required=True, type=Path)
    args = parser.parse_args(argv)
    try:
        require(args.fixture.is_file() and not args.fixture.is_symlink(), "invalid fixture")
        with args.fixture.open("rb") as stream:
            payload = stream.read(262145)
        require(len(payload) <= 262144, "fixture too large")
        decisions = run(json.loads(payload.decode("utf-8"), object_pairs_hook=unique))
        # Never append a second experiment to an earlier audit.
        fd = os.open(args.new_audit, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, "w", encoding="utf-8") as stream:
            for decision in decisions:
                stream.write(json.dumps(decision, separators=(",", ":"), sort_keys=True) + "\n")
            stream.flush()
            os.fsync(stream.fileno())
    except (OSError, ValueError, RecursionError):
        print("Rejected synthetic input or unavailable new audit file.", file=sys.stderr)
        return 2
    print(json.dumps({"scope": SCOPE, "cases": len(decisions), "dialed": 0, "ledger_writes": 0}))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))

#!/usr/bin/env python3
"""Fail on TruffleHog findings except two reviewed historical test fixtures."""

import hashlib
import json
import sys


# Each entry binds the detector result to its original Git location and value.
# See docs/engineering/CURRENT-ACCEPTANCE.md#phase-0-ci-repair.
HISTORICAL_FIXTURES = {
    (
        "5d90d10ae89e5774248723cda1ff56cc7b261779",
        "android/app/src/test/java/com/nexvary/cx/ui/server/AdminPortalTest.kt",
        17,
    ): "0856d1b5dc14187b1593b31000663e4676b6df9a0ee3d2b1689d785fe34bc49a",
    (
        "7292c7be9264480acbb83b042dc84f2277ac1941",
        "tests/Feature/FusionPbxModeTest.php",
        157,
    ): "d60e1356eec3d29ef3226a66402f7c1c105bc51c52efedc430b14e770f701289",
}


def is_historical_fixture(result):
    if (
        result["Verified"] is not False
        or result["DetectorName"] != "URI"
        or not result["VerificationError"]
    ):
        return False

    source = result["SourceMetadata"]["Data"].get("Git", {})
    location = (source.get("commit"), source.get("file"), source.get("line"))
    expected = HISTORICAL_FIXTURES.get(location)
    return expected is not None and hashlib.sha256(result["Raw"].encode()).hexdigest() == expected


def main(lines):
    blocked = 0
    fixtures = 0
    for line in lines:
        try:
            if is_historical_fixture(json.loads(line)):
                fixtures += 1
            else:
                blocked += 1
        except (AttributeError, KeyError, TypeError, ValueError):
            blocked += 1

    print(f"TruffleHog results: {blocked} blocking, {fixtures} reviewed historical test fixtures.")
    return 1 if blocked else 0


if __name__ == "__main__":
    sys.exit(main(sys.stdin))

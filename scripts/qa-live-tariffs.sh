#!/usr/bin/env bash
set -euo pipefail

# Run with mod_xml_cdr delivering to the isolated application's CDR endpoint.
# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

trap cleanup_calls EXIT
trap 'echo "Live tariff lab failed at line $LINENO" >&2' ERR

endpoint a 1001 5190 6564 440
endpoint b 1001 5191 6568 550
first=$(originate a 1001); channels+=("$first")
second=$(originate b 1001); channels+=("$second")
sleep 7.5
[[ "$(fs "uuid_kill $first NORMAL_CLEARING")" == +OK ]]
[[ "$(fs "uuid_kill $second NORMAL_CLEARING")" == +OK ]]
for pid in "${pids[@]}"; do wait "$pid"; done
run_app_fixture scripts/qa-live-tariffs.php "$first" "$second"

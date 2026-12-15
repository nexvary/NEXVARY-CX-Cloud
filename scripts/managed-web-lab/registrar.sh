#!/bin/sh
set -eu
[ -f /.dockerenv ] && [ "${CX_MANAGED_WEB_LAB:-}" = ephemeral ] || exit 1
export QA_GATEWAY_PASSWORD="$(cat /qa/rotated.credential)" QA_GATEWAY_ROTATED_PASSWORD="$(cat /qa/rotated.credential)" QA_GATEWAY_TEST_DIR=/qa
exec python3 scripts/qa-sip-registrar.py

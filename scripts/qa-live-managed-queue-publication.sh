#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

fixture() {
    run_app_fixture scripts/qa-live-managed-queue-publication.php "$1"
}

cleanup() {
    cleanup_calls
    fixture delete
}
trap cleanup EXIT
trap 'printf "Managed queue publication lab failed at line %s.\n" "$LINENO" >&2' ERR

fixture setup
fixture reject
verify_sip_route a 5684 1001 1002 18760 12432 'Managed queue route after validation rejection'
fixture fail-after-activation
verify_sip_route a 5684 1001 1002 18762 12440 'Managed queue route after rollback'
fixture retry
verify_sip_route a 5685 1002 1001 18764 12448 'Managed queue route applied on retry'
verify_sip_route b 5684 1001 1002 18766 12456 'Other tenant retained its managed queue route'

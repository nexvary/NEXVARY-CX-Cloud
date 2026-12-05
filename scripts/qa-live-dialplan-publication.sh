#!/usr/bin/env bash
set -Eeuo pipefail

# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh

fixture() {
    run_app_fixture scripts/qa-live-dialplan-publication.php "$1"
}

cleanup() {
    cleanup_calls
    fixture delete
}
trap cleanup EXIT
trap 'printf "Dialplan publication lab failed at line %s.\n" "$LINENO" >&2' ERR

fixture setup
verify_sip_route a 5686 1001 1002 18770 12464 'Owning tenant dialplan route before the edit'
fixture reject
fixture fail-after-reload
verify_sip_route a 5686 1001 1002 18772 12472 'Owning tenant dialplan route after rollback'
fixture retry
verify_sip_route a 5687 1002 1001 18774 12480 'Owning tenant dialplan route applied on retry'
verify_sip_route b 5686 1002 1001 18776 12488 'Other tenant retained its dialplan route'

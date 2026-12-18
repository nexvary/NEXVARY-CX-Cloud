#!/usr/bin/env bash
set -eu
source scripts/qa-live-outbound-admission.wait.sh
test_dir=$(mktemp -d)
trap 'rm -rf "$test_dir"' EXIT
run=synthetic
printf 'INVITE sip:SECRET\r\nAuthorization: SECRET\r\nSIP/2.0 486 Busy\r\n' > "$test_dir/peer-5610.messages"
check() {
    local result
    if result=$(await_bridge 5680 "$1" "$2" 2); then return 1; fi
    [[ $result == *"$3"* && $result == *INVITE*486* && $result != *SECRET* ]]
}
check 99999999 $$ caller-exit
check $$ 99999999 peer-exit
check $$ $$ deadline
touch "$test_dir/denied-5680"
check $$ $$ denied
touch "$test_dir/answered-5686"
await_bridge 5686 $$ $$ 2

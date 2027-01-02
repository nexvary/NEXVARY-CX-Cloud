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

root=aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa
leg=bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb
fs() {
    case "$1" in
        'show channels as json') cat "$test_dir/listing" ;;
        "uuid_getvar $leg sip_call_id") echo consultation ;;
        *) return 1 ;;
    esac
}
echo '{"rows":[]}' > "$test_dir/listing"
if identify_consultation consultation "$root"; then exit 1; fi
printf '{"rows":[{"direction":"inbound","uuid":"%s"}]}' "$leg" > "$test_dir/listing"
if identify_consultation unrelated "$root"; then exit 1; fi
if identify_consultation consultation "$leg"; then exit 1; fi
identify_consultation consultation "$root"
[[ "$consult" == "$leg" ]]
trace="$test_dir/peer-5610.messages"
printf 'INVITE local\nACK local\n' > "$trace"
if gateway_dialogs_complete "$trace" 1; then exit 1; fi
(
    trap 'exit 0' USR1
    sleep .3
    echo 'BYE local' >> "$trace"
    for _ in {1..25}; do sleep .1; done
    exit 1
) &
finish_gateway_peer "$!" 1
echo 'BYE duplicate' >> "$trace"
if gateway_dialogs_complete "$trace" 1; then exit 1; fi
echo 'PASS delayed gateway drain, duplicates, consultation scope and identity'

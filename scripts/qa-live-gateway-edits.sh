#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=scripts/qa-sip-call-fixture.sh
source scripts/qa-sip-call-fixture.sh
cleanup() {
    cleanup_calls
    run_app_fixture scripts/qa-live-gateway-edits.php delete >/dev/null
}
trap cleanup EXIT
configs=('udp UDP 5291 synthetic' 'tcp TCP 5292 15555550100')
if [[ -n ${QA_SIP_GATEWAY_TLS_CERT:-} ]]; then
    configs+=('tls TLS 5293 15555550100')
fi
for config in "${configs[@]}"; do
    read -r setting transport port caller <<<"$config"
    id=$(run_app_fixture scripts/qa-live-gateway-edits.php "$setting")
    [[ "$id" =~ ^[0-9a-f-]{36}$ ]] || { echo 'Gateway fixture setup did not return a UUID.'; exit 1; }
    "${client[@]}" python3 "$PWD/scripts/qa-gateway-transport.py" "$transport" "$port" "$caller" "${QA_SIP_GATEWAY_TLS_CERT:-}" > "$test_dir/gateway-$port.log" 2>&1 &
    watcher=$!
    pids+=("$watcher")
    for i in {1..25}; do
        grep -q '^ready$' "$test_dir/gateway-$port.log" && break
        sleep .1
    done
    grep -q '^ready$' "$test_dir/gateway-$port.log"
    cause=$(fs "originate {originate_timeout=6,origination_caller_id_number=15555550100}sofia/gateway/nexvary-$id/15555550199 &park()")
    if ! wait "$watcher"; then
        printf 'FreeSWITCH cause: %s\n' "$cause"
        cat "$test_dir/gateway-$port.log"
        exit 1
    fi
    cat "$test_dir/gateway-$port.log"
    [[ "$cause" == '-ERR USER_BUSY' ]]
done

#!/usr/bin/env bash
# Keep the media deadline. Diagnose early termination without printing SIP headers.
await_bridge() {
    local port=$1 caller_process=$2 peer_process=$3 limit=${4:-35}
    local reason=deadline attempt trace
    for ((attempt=0; attempt<=limit; attempt++)); do
        if [[ -f "$test_dir/denied-$port" ]]; then reason=denied; break; fi
        if ! kill -0 "$caller_process" 2>/dev/null; then reason=caller-exit; break; fi
        if ! kill -0 "$peer_process" 2>/dev/null; then reason=peer-exit; break; fi
        if [[ -f "$test_dir/answered-$port" ]]; then reason=answered; break; fi
        if ((attempt < limit)); then sleep .2; fi
    done
    printf '%s call=nexvary-admission-%s-%s@fixture.test state=%s poll=%d\n' "$EPOCHREALTIME" "$run" "$port" "$reason" "$attempt"
    for trace in "$test_dir/caller-$port.messages" "$test_dir/peer-5610.messages"; do
        [[ -f "$trace" ]] || continue
        awk '/^(INVITE|ACK|BYE|CANCEL|OPTIONS|NOTIFY|INFO|UPDATE) / {print $1}
             /^SIP\/2.0 [1-6][0-9][0-9] / {print $2}' "$trace" | tail -20 | sed "s/^/${trace##*\/} /"
    done
    [[ $reason == answered ]]
}

# SIPp counts an auto-answered OPTIONS against -m. Keep the selected gateway
# available until the caller and CDR both finish, then drain the last dialog.
finish_gateway_peer() {
    local pid=$1 count=$2 trace="$test_dir/peer-5610.messages"
    if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
        # shellcheck disable=SC2016
        "${client[@]}" sh -ec '
            pid=$(cat "$1")
            test "$(cat "/proc/$pid/comm")" = sipp
            tr "\000" "\n" <"/proc/$pid/cmdline" | grep -Fxq "$2"
            kill -USR1 "$pid"
        ' sh "$test_dir/endpoint-5610.pid" "$test_dir/endpoint-5610.xml"
    else
        kill -USR1 "$pid"
    fi
    wait "$pid" || return 1
    [[ $(grep -c '^INVITE ' "$trace") == "$count" &&
       $(grep -c '^ACK ' "$trace") == "$count" &&
       $(grep -c '^BYE ' "$trace") == "$count" ]]
}

peer() {
    local port=$1 media=$2 count=$3 scenario="$test_dir/endpoint-$1.xml"
    local -a limit=(-m "$count") auto=(-aa)
    if [[ $count == 0 ]]; then limit=(); fi
    if [[ $port == 5610 ]]; then
        limit=()
        auto=()
    fi
    if [[ $port == 5610 && -n $("${client[@]}" ss -Hlun "sport = :$port") ]]; then return 1; fi
    local -a endpoint_command=("${client[@]}" sipp)
    if [[ -n ${QA_SIP_FS_CONTAINER:-} ]]; then
        endpoint_command=("${client[@]}" sh -c 'echo "$$" > "$1"; shift; exec "$@"' sh "$test_dir/endpoint-$port.pid" sipp)
    fi
    sed "s|__TONE__|$test_dir/550.ulaw|" "$4" > "$scenario"
    "${endpoint_command[@]}" "${auto[@]}" -sf "$scenario" -i 127.0.0.1 -mi 127.0.0.1 -bind_local \
        -p "$port" -min_rtp_port "$media" -max_rtp_port "$((media + 3))" -trace_msg -message_file "$test_dir/peer-$port.messages" "${limit[@]}" -t u1 -timeout 130 -nostdin \
        >"$test_dir/peer-$port.log" 2>&1 &
    pids+=("$!")
    for _ in {1..30}; do
        kill -0 "${pids[-1]}" 2>/dev/null || return 1
        [[ -z $("${client[@]}" ss -Hlun "sport = :$port") ]] || return 0
        sleep .1
    done
    return 1
}
